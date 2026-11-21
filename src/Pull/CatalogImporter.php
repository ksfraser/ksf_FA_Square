<?php
declare(strict_types=1);

namespace ksfraser\FrontAccounting\Square\Pull;

use ksfraser\FrontAccounting\Square\Contracts\CatalogImporterInterface;
use ksfraser\FrontAccounting\Square\Contracts\SettingsInterface;
use ksfraser\FrontAccounting\Square\Exceptions\SquareException;
use ksfraser\FrontAccounting\Square\Staging\SquareToDtoMapper;
use ksfraser\FrontAccounting\Square\Staging\IsuStagingGateway;
use Square\SquareClient;
use Square\Exceptions\ApiException;
use Square\Models\CatalogObject as SquareCatalogObject;
use Square\Models\CatalogItem as SquareCatalogItem;
use Square\Models\CatalogItemVariation as SquareCatalogItemVariation;
use Square\Models\CatalogDiscount as SquareCatalogDiscount;
use Square\Models\CatalogObjectType as SquareCatalogObjectType;
use Square\Models\SearchCatalogObjectsRequest;
use Square\Models\SearchCatalogObjectsQuery;
use Ksfraser\StagingDto\StagingProduct;
use Ksfraser\StagingDto\StagingCoupon;
use Ksfraser\StagingDto\StagingDiscount;

/**
 * Imports Square Catalog objects (products, coupons, discounts) and stages
 * them into ISU staging tables.
 *
 * Products not in FA stock_master are staged for one-at-a-time review and
 * category assignment. Coupons/discounts are staged pending a dedicated FA
 * coupon/discount module.
 *
 * @package Ksfraser\FrontAccounting\Square\Pull
 * @since 2.4.4
 * @BABOK Related: FR-SQ-024-001 Retrieve catalog objects via CatalogApi::listCatalog()/SearchCatalogObjects()
 * @BABOK Related: FR-SQ-024-002 Stage products into ISP staging_products via ISU stageEntity
 * @BABOK Related: FR-SQ-025-001 Retrieve discounts via CatalogApi::searchCatalogObjects(type=DISCOUNT)
 * @BABOK Related: FR-SQ-025-002 Stage discounts into ISP staging_coupons/staging_discounts via ISU stageEntity
 * @BABOK Related: FR-SQ-024-007 Log each product match/create decision via ksf_FA_Log
 * @BABOK Related: FR-SQ-025-005 Log each discount staging decision via ksf_FA_Log
 */
class CatalogImporter implements CatalogImporterInterface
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
     * Import catalog objects and stage products/coupons/discounts into ISU.
     *
     * @param array $objectTypes Filter by object types (ITEM, ITEM_VARIATION, DISCOUNT, CATEGORY, TAX)
     * @param int $limit Page size (max 1000)
     * @return array ['staged' => int, 'skipped' => int, 'errors' => array, 'products' => StagingProduct[], 'coupons' => StagingCoupon[], 'discounts' => StagingDiscount[]]
     * @throws SquareException
     */
    public function importCatalog(array $objectTypes = null, int $limit = 1000): array
    {
        $result = [
            'staged' => 0,
            'skipped' => 0,
            'errors' => [],
            'products' => [],
            'coupons' => [],
            'discounts' => [],
        ];

        if ($objectTypes === null) {
            $objectTypes = ['ITEM', 'ITEM_VARIATION', 'DISCOUNT'];
        }

        $cursor = null;
        do {
            try {
                $query = new SearchCatalogObjectsQuery();
                $query->setLimit($limit);
                $query->setCursor($cursor);

                $typesFilter = [];
                foreach ($objectTypes as $type) {
                    $typesFilter[] = new SquareCatalogObjectType($type);
                }
                if (!empty($typesFilter)) {
                    $query->setObjectTypes($typesFilter);
                }

                $request = new SearchCatalogObjectsRequest();
                $request->setQuery($query);

                $response = $this->client->getCatalogApi()->searchCatalogObjects($request);

                if (!$response->isSuccess()) {
                    $result['errors'][] = 'Catalog search failed: ' . json_encode($response->getErrors());
                    break;
                }

                $objects = $response->getResult()->getObjects() ?? [];
                $cursor = $response->getResult()->getCursor();

                foreach ($objects as $object) {
                    $type = $object->getType();

                    if ($type === 'ITEM' || $type === 'ITEM_VARIATION') {
                        $product = $this->mapper->mapProduct($object);
                        if ($product !== null) {
                            $staged = $this->stageEntity($product, 'product');
                            if ($staged) {
                                $result['staged']++;
                                $result['products'][] = $product;
                            } else {
                                $result['skipped']++;
                            }
                        }
                    } elseif ($type === 'DISCOUNT') {
                        if ($object instanceof SquareCatalogDiscount) {
                            $coupon = $this->mapper->mapCoupon($object);
                            $discount = $this->mapper->mapDiscount($object);

                            $staged = $this->stageEntity($coupon, 'coupon');
                            if ($staged) {
                                $result['staged']++;
                                $result['coupons'][] = $coupon;
                            } else {
                                $result['skipped']++;
                            }

                            $staged = $this->stageEntity($discount, 'discount');
                            if ($staged) {
                                $result['staged']++;
                                $result['discounts'][] = $discount;
                            } else {
                                $result['skipped']++;
                            }
                        }
                    }
                }
            } catch (ApiException $e) {
                $result['errors'][] = 'Catalog API exception: ' . $e->getMessage();
                break;
            }
        } while ($cursor !== null);

        return $result;
    }

    /**
     * Stage a DTO via ISU STAGE_ENTITY hook.
     *
     * @param object $dto StagingDto
     * @param string $entityType 'product', 'coupon', or 'discount'
     * @return bool True if staged successfully
     */
    private function stageEntity($dto, string $entityType): bool
    {
        $data = $dto;
        $opts = [
            'source' => $this->source,
            'entity_type' => $entityType,
            $entityType => $dto->toArray(),
        ];

        $this->gateway->invokeStageEntity($data, $opts);

        if (!is_array($data) || !isset($data['success']) || $data['success'] !== true) {
            $error = is_array($data) ? ($data['error'] ?? 'unknown error') : 'no response';
            $sourceId = $dto->getSourceId();
            if (function_exists('ksf_log')) {
                \ksf_log('square', 'error', "Square {$entityType} staging failed via ISU", [
                    'source_id' => $sourceId,
                    'entity_type' => $entityType,
                    'error' => $error,
                ]);
            }
            return false;
        }

        $sourceId = $dto->getSourceId();
        if (function_exists('ksf_log')) {
            \ksf_log('square', 'info', "Square {$entityType} staged via ISU", [
                'source_id' => $sourceId,
                'entity_type' => $entityType,
            ]);
        }

        return true;
    }
}
