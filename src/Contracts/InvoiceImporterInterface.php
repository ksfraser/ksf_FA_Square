<?php
declare(strict_types=1);

namespace ksfraser\FrontAccounting\Square\Contracts;

use Ksfraser\StagingDto\StagingInvoice;
use Square\Models\Invoice as SquareInvoice;

/**
 * Contract for importing Square invoices into ISU staging.
 *
 * @package Ksfraser\FrontAccounting\Square\Contracts
 * @since 2.4.4
 * @BABOK Related: FR-SQ-023-001 through FR-SQ-023-007
 */
interface InvoiceImporterInterface
{
    /**
     * List invoices from Square and stage them into ISU.
     *
     * @param \DateTimeInterface|null $fromDate Optional created-at filter (inclusive)
     * @param \DateTimeInterface|null $toDate Optional created-at filter (exclusive)
     * @param string|null $locationId Optional Square location filter
     * @param int $limit Page size
     * @return array ['staged' => int, 'skipped' => int, 'errors' => array, 'invoices' => StagingInvoice[]]
     */
    public function importInvoices(
        \DateTimeInterface $fromDate = null,
        \DateTimeInterface $toDate = null,
        ?string $locationId = null,
        int $limit = 200
    ): array;

    /**
     * Import a single invoice by Square ID.
     *
     * @param string $invoiceId Square invoice ID
     * @return StagingInvoice|null
     */
    public function importInvoice(string $invoiceId): ?StagingInvoice;
}
