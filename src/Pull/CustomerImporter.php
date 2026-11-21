<?php
declare(strict_types=1);

namespace ksfraser\FrontAccounting\Square\Pull;

use ksfraser\FrontAccounting\Square\Contracts\CustomerImporterInterface;
use ksfraser\FrontAccounting\Square\Contracts\SettingsInterface;
use ksfraser\FrontAccounting\Square\Exceptions\SquareException;
use ksfraser\FrontAccounting\Square\Infrastructure\SquareClientFactory;
use ksfraser\FrontAccounting\Square\Staging\SquareToDtoMapper;
use ksfraser\FrontAccounting\Square\Staging\IsuStagingGateway;
use Square\SquareClient;
use Square\Exceptions\ApiException;
use Square\Models\Customer as SquareCustomer;
use Square\Models\SearchCustomersRequest;
use Square\Models\CustomerQuery;
use Square\Models\CustomerFilter;
use Ksfraser\StagingDto\StagingCustomer;

/**
 * Imports Square Customers and stages them into ISU staging tables.
 *
 * Customers are pulled via `CustomersApi::listCustomers()` / `searchCustomers()`
 * and staged as `StagingCustomer` DTOs via ISU's `staging:stageCustomer`
 * capability. Duplicate detection is handled by ISU (`source_customer_id`).
 *
 * @package Ksfraser\FrontAccounting\Square\Pull
 * @since 2.4.4
 * @BABOK Related: FR-SQ-021-001 Retrieve customers via CustomersApi::listCustomers()
 * @BABOK Related: FR-SQ-021-002 Stage customers into ISP staging_customers via ISU stageCustomer
 * @BABOK Related: FR-SQ-021-007 Log each customer match decision via ksf_FA_Log
 */
class CustomerImporter implements CustomerImporterInterface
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
     * List customers from Square and stage them into ISU.
     *
     * @param \DateTimeInterface|null $fromDate Optional created-at filter (inclusive)
     * @param \DateTimeInterface|null $toDate Optional created-at filter (exclusive)
     * @param int $limit Page size (max 100)
     * @return array ['staged' => int, 'skipped' => int, 'errors' => array, 'customers' => StagingCustomer[]]
     * @throws SquareException
     */
    public function importCustomers(
        \DateTimeInterface $fromDate = null,
        \DateTimeInterface $toDate = null,
        int $limit = 100
    ): array {
        $result = [
            'staged' => 0,
            'skipped' => 0,
            'errors' => [],
            'customers' => [],
        ];

        $cursor = null;
        do {
            try {
                $request = new SearchCustomersRequest();
                $query = new CustomerQuery();
                $query->setFilter(new CustomerFilter());
                $request->setQuery($query);
                $request->setLimit(min($limit, 100));
                $request->setCursor($cursor);

                $response = $this->client->getCustomersApi()->searchCustomers($request);

                if (!$response->isSuccess()) {
                    $result['errors'][] = 'Customer search failed: ' . json_encode($response->getErrors());
                    break;
                }

                $customers = $response->getResult()->getCustomers() ?? [];
                $cursor = $response->getResult()->getCursor();

                foreach ($customers as $customer) {
                    $staged = $this->stageCustomer($customer);
                    if ($staged !== null) {
                        $result['staged']++;
                        $result['customers'][] = $staged;
                    } else {
                        $result['skipped']++;
                    }
                }
            } catch (ApiException $e) {
                $result['errors'][] = 'Customer API exception: ' . $e->getMessage();
                break;
            }
        } while ($cursor !== null);

        return $result;
    }

    /**
     * Stage a single Square Customer via ISU.
     *
     * @param SquareCustomer $customer
     * @return StagingCustomer|null Null if skipped (duplicate)
     */
    private function stageCustomer(SquareCustomer $customer): ?StagingCustomer
    {
        $customerId = $customer->getId();
        if (!SquareToDtoMapper::hasValidId($customerId)) {
            return null;
        }

        $dto = $this->mapper->mapCustomer($customer);

        $data = $dto;
        $opts = [
            'source' => $this->source,
            'customer' => $dto->toArray(),
        ];

        // Invoke ISU stageCustomer via gateway
        $this->gateway->stageCustomerViaIsu($data, $opts);

        if (!is_array($data) || !isset($data['success']) || $data['success'] !== true) {
            $error = is_array($data) ? ($data['error'] ?? 'unknown error') : 'no response';
            if (function_exists('ksf_log')) {
                \ksf_log('square', 'error', 'Customer staging failed via ISU', [
                    'customer_id' => $customerId,
                    'error' => $error,
                ]);
            }
            return null;
        }

        if (function_exists('ksf_log')) {
            \ksf_log('square', 'info', 'Customer staged via ISU', [
                'customer_id' => $customerId,
                'email' => $dto->getEmail(),
                'source_customer_id' => $customerId,
            ]);
        }

        return $dto;
    }

    /**
     * Import a single customer by ID.
     *
     * @param string $customerId Square customer ID
     * @return StagingCustomer|null
     * @throws SquareException
     */
    public function importCustomer(string $customerId): ?StagingCustomer
    {
        try {
            $response = $this->client->getCustomersApi()->retrieveCustomer($customerId);
            if (!$response->isSuccess()) {
                if (function_exists('ksf_log')) {
                    \ksf_log('square', 'error', 'Customer retrieve failed', [
                        'customer_id' => $customerId,
                        'errors' => $response->getErrors(),
                    ]);
                }
                return null;
            }

            $customer = $response->getResult()->getCustomer();
            if ($customer === null) {
                return null;
            }

            return $this->stageCustomer($customer);
        } catch (ApiException $e) {
            throw SquareException::apiError('retrieveCustomer', $e->getMessage());
        }
    }
}
