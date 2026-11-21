<?php
declare(strict_types=1);

namespace ksfraser\FrontAccounting\Square\Contracts;

use Ksfraser\StagingDto\StagingProduct;
use Ksfraser\StagingDto\StagingCoupon;
use Ksfraser\StagingDto\StagingDiscount;

/**
 * Contract for importing Square catalog objects into ISU staging.
 *
 * @package Ksfraser\FrontAccounting\Square\Contracts
 * @since 2.4.4
 * @BABOK Related: FR-SQ-024-001 through FR-SQ-024-007
 * @BABOK Related: FR-SQ-025-001 through FR-SQ-025-005
 */
interface CatalogImporterInterface
{
    /**
     * Import catalog objects and stage products/coupons/discounts into ISU.
     *
     * @param array $objectTypes Filter by object types (ITEM, ITEM_VARIATION, DISCOUNT, CATEGORY, TAX)
     * @param int $limit Page size (max 1000)
     * @return array ['staged' => int, 'skipped' => int, 'errors' => array, 'products' => StagingProduct[], 'coupons' => StagingCoupon[], 'discounts' => StagingDiscount[]]
     */
    public function importCatalog(array $objectTypes = null, int $limit = 1000): array;
}
