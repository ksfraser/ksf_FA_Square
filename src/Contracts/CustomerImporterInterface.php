<?php
declare(strict_types=1);

namespace ksfraser\FrontAccounting\Square\Contracts;

use Ksfraser\StagingDto\StagingCustomer;
use Square\Models\Customer as SquareCustomer;

/**
 * Contract for importing Square customers into ISU staging.
 *
 * Implementations pull customers from the Square API and stage them as
 * StagingCustomer DTOs via ISU's staging:stageCustomer capability.
 *
 * @package Ksfraser\FrontAccounting\Square\Contracts
 * @since 2.4.4
 * @BABOK Related: FR-SQ-021-001 through FR-SQ-021-007
 */
interface CustomerImporterInterface
{
    /**
     * List customers from Square and stage them into ISU.
     *
     * @param \DateTimeInterface|null $fromDate Optional created-at filter (inclusive)
     * @param \DateTimeInterface|null $toDate Optional created-at filter (exclusive)
     * @param int $limit Page size (max 200)
     * @return array ['staged' => int, 'skipped' => int, 'errors' => array, 'customers' => StagingCustomer[]]
     */
    public function importCustomers(
        \DateTimeInterface $fromDate = null,
        \DateTimeInterface $toDate = null,
        int $limit = 200
    ): array;

    /**
     * Import a single customer by Square ID.
     *
     * @param string $customerId Square customer ID
     * @return StagingCustomer|null
     */
    public function importCustomer(string $customerId): ?StagingCustomer;
}
