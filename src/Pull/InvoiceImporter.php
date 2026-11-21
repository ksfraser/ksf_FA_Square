<?php
declare(strict_types=1);

namespace ksfraser\FrontAccounting\Square\Pull;

use ksfraser\FrontAccounting\Square\Contracts\InvoiceImporterInterface;
use ksfraser\FrontAccounting\Square\Contracts\SettingsInterface;
use ksfraser\FrontAccounting\Square\Exceptions\SquareException;
use ksfraser\FrontAccounting\Square\Staging\SquareToDtoMapper;
use ksfraser\FrontAccounting\Square\Staging\IsuStagingGateway;
use Square\SquareClient;
use Square\Exceptions\ApiException;
use Square\Models\Invoice as SquareInvoice;
use Square\Models\ListInvoicesRequest;
use Square\Models\SortField as InvoiceSortField;
use Square\Models\SortOrder as InvoiceSortOrder;
use Ksfraser\StagingDto\StagingInvoice;

/**
 * Imports Square Invoices and stages them into ISU staging tables.
 *
 * Invoices (including draft/unpaid awaiting payment) are pulled via
 * `InvoicesApi::listInvoices()` and staged as `StagingInvoice` DTOs via
 * ISU's `STAGE_ENTITY` hook capability. Invoices originally created in FA
 * (via square_invoice payment term) should match 100% on customer/branch/
 * line items/date/amount during ISP review.
 *
 * @package Ksfraser\FrontAccounting\Square\Pull
 * @since 2.4.4
 * @BABOK Related: FR-SQ-023-001 Retrieve invoices via InvoicesApi::listInvoices()/SearchInvoices()
 * @BABOK Related: FR-SQ-023-002 Stage invoices into ISP staging_invoices via ISU stageEntity
 * @BABOK Related: FR-SQ-023-007 Log each invoice match decision via ksf_FA_Log
 */
class InvoiceImporter implements InvoiceImporterInterface
{
    /** @var SquareClient */
    private $client;

    /** @var SettingsInterface */
    private $settings;

    /** @var SquareToDtoMapper */
    private $mapper;

    /** @var IsuStagingGateway */
    private $gateway;

    /** @var string */
    private $source = 'square';

    public function __construct(
        SquareClient $client,
        SettingsInterface $settings,
        SquareToDtoMapper $mapper = null,
        IsuStagingGateway $gateway = null
    ) {
        $this->client = $client;
        $this->settings = $settings;
        $this->mapper = $mapper ?? new SquareToDtoMapper();
        $this->gateway = $gateway ?? new IsuStagingGateway();
    }

    /**
     * List invoices from Square and stage them into ISU.
     *
     * @param \DateTimeInterface|null $fromDate Optional created-at filter (inclusive)
     * @param \DateTimeInterface|null $toDate Optional created-at filter (exclusive)
     * @param string|null $locationId Optional Square location filter
     * @param int $limit Page size
     * @return array ['staged' => int, 'skipped' => int, 'errors' => array, 'invoices' => StagingInvoice[]]
     * @throws SquareException
     */
    public function importInvoices(
        \DateTimeInterface $fromDate = null,
        \DateTimeInterface $toDate = null,
        ?string $locationId = null,
        int $limit = 200
    ): array {
        $result = [
            'staged' => 0,
            'skipped' => 0,
            'errors' => [],
            'invoices' => [],
        ];

        $cursor = null;
        do {
            try {
                $request = new ListInvoicesRequest();
                $request->setLocationId($locationId);
                $request->setCursor($cursor);
                $request->setLimit($limit);

                if ($fromDate !== null) {
                    $request->setCreatedAtBeginTime($fromDate->format('Y-m-d\TH:i:s\Z'));
                }
                if ($toDate !== null) {
                    $request->setCreatedAtEndTime($toDate->format('Y-m-d\TH:i:s\Z'));
                }
                if ($fromDate !== null || $toDate !== null) {
                    $request->setSortField(InvoiceSortField::CREATED_AT);
                    $request->setSortOrder(InvoiceSortOrder::ASC);
                }

                $response = $this->client->getInvoicesApi()->listInvoices($request);

                if (!$response->isSuccess()) {
                    $result['errors'][] = 'Invoice list failed: ' . json_encode($response->getErrors());
                    break;
                }

                $invoices = $response->getResult()->getInvoices() ?? [];
                $cursor = $response->getResult()->getCursor();

                foreach ($invoices as $invoice) {
                    $staged = $this->stageInvoice($invoice);
                    if ($staged !== null) {
                        $result['staged']++;
                        $result['invoices'][] = $staged;
                    } else {
                        $result['skipped']++;
                    }
                }
            } catch (ApiException $e) {
                $result['errors'][] = 'Invoice API exception: ' . $e->getMessage();
                break;
            }
        } while ($cursor !== null);

        return $result;
    }

    /**
     * Stage a single Square Invoice via ISU STAGE_ENTITY hook.
     *
     * @param SquareInvoice $invoice
     * @return StagingInvoice|null Null if skipped
     */
    private function stageInvoice(SquareInvoice $invoice): ?StagingInvoice
    {
        $invoiceId = $invoice->getId();
        if (!SquareToDtoMapper::hasValidId($invoiceId)) {
            return null;
        }

        $dto = $this->mapper->mapInvoice($invoice);

        $data = $dto;
        $opts = [
            'source' => $this->source,
            'entity_type' => 'invoice',
            'invoice' => $dto->toArray(),
        ];

        $this->gateway->invokeStageEntity($data, $opts);

        if (!is_array($data) || !isset($data['success']) || $data['success'] !== true) {
            $error = is_array($data) ? ($data['error'] ?? 'unknown error') : 'no response';
            if (function_exists('ksf_log')) {
                \ksf_log('square', 'error', 'Invoice staging failed via ISU', [
                    'invoice_id' => $invoiceId,
                    'error' => $error,
                ]);
            }
            return null;
        }

        if (function_exists('ksf_log')) {
            \ksf_log('square', 'info', 'Invoice staged via ISU', [
                'invoice_id' => $invoiceId,
                'status' => $dto->getStatus(),
                'source_invoice_id' => $invoiceId,
            ]);
        }

        return $dto;
    }

    /**
     * Import a single invoice by ID.
     *
     * @param string $invoiceId Square invoice ID
     * @return StagingInvoice|null
     * @throws SquareException
     */
    public function importInvoice(string $invoiceId): ?StagingInvoice
    {
        try {
            $response = $this->client->getInvoicesApi()->getInvoice($invoiceId);
            if (!$response->isSuccess()) {
                if (function_exists('ksf_log')) {
                    \ksf_log('square', 'error', 'Invoice retrieve failed', [
                        'invoice_id' => $invoiceId,
                        'errors' => $response->getErrors(),
                    ]);
                }
                return null;
            }

            $invoice = $response->getResult()->getInvoice();
            if ($invoice === null) {
                return null;
            }

            return $this->stageInvoice($invoice);
        } catch (ApiException $e) {
            throw SquareException::apiError('getInvoice', $e->getMessage());
        }
    }
}
