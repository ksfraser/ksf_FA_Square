<?php
declare(strict_types=1);

namespace ksfraser\FrontAccounting\Square\Staging;

use ksfraser\FrontAccounting\Square\Config\Settings;
use ksfraser\FrontAccounting\Square\Exceptions\SquareException;
use ksfraser\FrontAccounting\Square\Infrastructure\SquareClientFactory;
use ksfraser\FrontAccounting\Square\Pull\CustomerImporter;
use ksfraser\FrontAccounting\Square\Pull\InvoiceImporter;
use ksfraser\FrontAccounting\Square\Pull\CatalogImporter;
use ksfraser\FrontAccounting\Square\Pull\OrderImporter;
use Square\SquareClient;
use Ksfraser\StagingDto\StagingCustomer;
use Ksfraser\StagingDto\StagingInvoice;
use Ksfraser\StagingDto\StagingProduct;

/**
 * Orchestrates Square import staging through ISU.
 *
 * Coordinates CustomerImporter, InvoiceImporter, CatalogImporter and
 * OrderImporter to pull Square data and stage it via ISU's staging hooks.
 * Each importer logs its activity via ksf_FA_Log for audit/troubleshooting.
 *
 * @package Ksfraser\FrontAccounting\Square\Staging
 * @since 2.4.4
 * @BABOK Related: FR-SQ-020-006 Square calls ISU stageEntity hook with DTOs
 * @BABOK Related: FR-SQ-020-007 Square calls ISU stagingExists hook to check duplicates
 * @BABOK Related: FR-SQ-021-007, FR-SQ-022-008, FR-SQ-023-007, FR-SQ-024-007, FR-SQ-025-005 (logging)
 */
class SquareImportService
{
    /** @var Settings */
    private $settings;

    /** @var SquareClient */
    private $client;

    /** @var SquareToDtoMapper */
    private $mapper;

    /** @var IsuStagingGateway */
    private $gateway;

    /** @var CustomerImporter */
    private $customerImporter;

    /** @var InvoiceImporter */
    private $invoiceImporter;

    /** @var CatalogImporter */
    private $catalogImporter;

    /** @var OrderImporter */
    private $orderImporter;

    /** @var string */
    private $tablePrefix = '0_';

    public function __construct(
        Settings $settings,
        SquareClient $client = null,
        SquareToDtoMapper $mapper = null,
        IsuStagingGateway $gateway = null,
        CustomerImporter $customerImporter = null,
        InvoiceImporter $invoiceImporter = null,
        CatalogImporter $catalogImporter = null,
        OrderImporter $orderImporter = null
    ) {
        $this->settings = $settings;
        $this->client = $client ?? SquareClientFactory::create($settings);
        $this->mapper = $mapper ?? new SquareToDtoMapper();
        $this->gateway = $gateway ?? new IsuStagingGateway();
        $this->customerImporter = $customerImporter ?? new CustomerImporter($this->client, $settings, $this->mapper, $this->gateway);
        $this->invoiceImporter = $invoiceImporter ?? new InvoiceImporter($this->client, $settings, $this->mapper, $this->gateway);
        $this->catalogImporter = $catalogImporter ?? new CatalogImporter($this->client, $settings, $this->mapper, $this->gateway);
        $this->orderImporter = $orderImporter ?? new OrderImporter($this->client, $settings);
    }

    /**
     * Import all Square customers and stage them into ISU.
     *
     * @param \DateTimeInterface|null $fromDate
     * @param \DateTimeInterface|null $toDate
     * @return array Import result
     */
    public function importCustomers(
        \DateTimeInterface $fromDate = null,
        \DateTimeInterface $toDate = null
    ): array {
        if (function_exists('ksf_log')) {
            \ksf_log('square', 'info', 'Square import customers started', [
                'from_date' => $fromDate ? $fromDate->format('Y-m-d') : null,
                'to_date' => $toDate ? $toDate->format('Y-m-d') : null,
                'environment' => $this->settings->getEnvironment(),
            ]);
        }

        $result = $this->customerImporter->importCustomers($fromDate, $toDate);

        if (function_exists('ksf_log')) {
            \ksf_log('square', 'info', 'Square import customers completed', [
                'staged' => $result['staged'],
                'skipped' => $result['skipped'],
                'errors' => count($result['errors']),
            ]);
        }

        return $result;
    }

    /**
     * Import all Square invoices and stage them into ISU.
     *
     * @param \DateTimeInterface|null $fromDate
     * @param \DateTimeInterface|null $toDate
     * @param string|null $locationId
     * @return array Import result
     */
    public function importInvoices(
        \DateTimeInterface $fromDate = null,
        \DateTimeInterface $toDate = null,
        ?string $locationId = null
    ): array {
        if (function_exists('ksf_log')) {
            \ksf_log('square', 'info', 'Square import invoices started', [
                'from_date' => $fromDate ? $fromDate->format('Y-m-d') : null,
                'to_date' => $toDate ? $toDate->format('Y-m-d') : null,
                'location_filter' => $locationId,
                'environment' => $this->settings->getEnvironment(),
            ]);
        }

        $result = $this->invoiceImporter->importInvoices($fromDate, $toDate, $locationId);

        if (function_exists('ksf_log')) {
            \ksf_log('square', 'info', 'Square import invoices completed', [
                'staged' => $result['staged'],
                'skipped' => $result['skipped'],
                'errors' => count($result['errors']),
            ]);
        }

        return $result;
    }

    /**
     * Import Square catalog objects (products, coupons, discounts) into ISU.
     *
     * @param array $objectTypes
     * @return array Import result
     */
    public function importCatalog(array $objectTypes = null): array
    {
        if (function_exists('ksf_log')) {
            \ksf_log('square', 'info', 'Square import catalog started', [
                'object_types' => $objectTypes,
                'environment' => $this->settings->getEnvironment(),
            ]);
        }

        $result = $this->catalogImporter->importCatalog($objectTypes);

        if (function_exists('ksf_log')) {
            \ksf_log('square', 'info', 'Square import catalog completed', [
                'staged' => $result['staged'],
                'skipped' => $result['skipped'],
                'errors' => count($result['errors']),
                'products' => count($result['products']),
                'coupons' => count($result['coupons']),
                'discounts' => count($result['discounts']),
            ]);
        }

        return $result;
    }

    /**
     * Import Square orders by date range and stage them into ISU.
     *
     * Orders are fetched via OrdersApi::searchOrders, mapped to StagingOrder
     * DTOs with line items, and staged via ISU STAGE_ENTITY.
     *
     * @param \DateTimeInterface $fromDate Inclusive start (UTC)
     * @param \DateTimeInterface $toDate Exclusive end (UTC)
     * @param string|null $locationId Optional Square location filter
     * @return array Import result
     */
    public function importOrders(
        \DateTimeInterface $fromDate,
        \DateTimeInterface $toDate,
        ?string $locationId = null
    ): array {
        $result = [
            'staged' => 0,
            'skipped' => 0,
            'errors' => [],
            'orders' => [],
        ];

        if (function_exists('ksf_log')) {
            \ksf_log('square', 'info', 'Square import orders started', [
                'from_date' => $fromDate->format('Y-m-d'),
                'to_date' => $toDate->format('Y-m-d'),
                'location_filter' => $locationId,
                'environment' => $this->settings->getEnvironment(),
            ]);
        }

        try {
            $orders = $this->orderImporter->searchOrders($fromDate, $toDate, $locationId);

            foreach ($orders as $order) {
                $orderId = $order->getId();
                if (!SquareToDtoMapper::hasValidId($orderId)) {
                    continue;
                }

                $lineItems = $order->getLineItems() ?? [];
                $dtoLineItems = $this->mapper->mapOrderLineItems($lineItems, $orderId);
                $dto = $this->mapper->mapOrder($order, $dtoLineItems);

                $data = $dto;
                $opts = [
                    'source' => 'square',
                    'entity_type' => 'order',
                    'order' => $dto->toArray(),
                ];

                $this->gateway->invokeStageEntity($data, $opts);

                if (is_array($data) && isset($data['success']) && $data['success'] === true) {
                    $result['staged']++;
                    $result['orders'][] = $dto;
                    if (function_exists('ksf_log')) {
                        \ksf_log('square', 'info', 'Square order staged via ISU', [
                            'order_id' => $orderId,
                            'source_order_id' => $orderId,
                        ]);
                    }
                } else {
                    $error = is_array($data) ? ($data['error'] ?? 'unknown error') : 'no response';
                    $result['skipped']++;
                    $result['errors'][] = [
                        'order_id' => $orderId,
                        'error' => $error,
                    ];
                    if (function_exists('ksf_log')) {
                        \ksf_log('square', 'error', 'Square order staging failed via ISU', [
                            'order_id' => $orderId,
                            'error' => $error,
                        ]);
                    }
                }
            }
        } catch (SquareException $e) {
            $result['errors'][] = ['error' => $e->getMessage()];
            if (function_exists('ksf_log')) {
                \ksf_log('square', 'error', 'Square import orders exception', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if (function_exists('ksf_log')) {
            \ksf_log('square', 'info', 'Square import orders completed', [
                'staged' => $result['staged'],
                'skipped' => $result['skipped'],
                'errors' => count($result['errors']),
            ]);
        }

        return $result;
    }

    /**
     * Run a full import of all entity types for a date range.
     *
     * @param \DateTimeInterface $fromDate
     * @param \DateTimeInterface $toDate
     * @param string|null $locationId
     * @return array Combined results
     */
    public function importAll(
        \DateTimeInterface $fromDate,
        \DateTimeInterface $toDate,
        ?string $locationId = null
    ): array {
        return [
            'customers' => $this->importCustomers($fromDate, $toDate),
            'orders' => $this->importOrders($fromDate, $toDate, $locationId),
            'invoices' => $this->importInvoices($fromDate, $toDate, $locationId),
            'catalog' => $this->importCatalog(),
        ];
    }
}
