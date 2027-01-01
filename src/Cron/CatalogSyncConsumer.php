<?php
declare(strict_types=1);

namespace ksfraser\FrontAccounting\Square\Cron;

use ksfraser\FrontAccounting\Square\Config\Settings;
use ksfraser\FrontAccounting\Square\DAO\LocationMappingDAO;
use ksfraser\FrontAccounting\Square\DAO\ProductAttributesDAO;
use ksfraser\FrontAccounting\Square\DAO\SquareTokenDAO;
use ksfraser\FrontAccounting\Square\DAO\StockMasterDAO;
use ksfraser\FrontAccounting\Square\Exceptions\SquareException;
use ksfraser\FrontAccounting\Square\Infrastructure\SquareClientFactory;
use ksfraser\FrontAccounting\Square\Push\CatalogExporter;
use ksfraser\FrontAccounting\Square\Services\TaxRateResolver;
use ksfraser\FrontAccounting\Square\ValueObjects\SquarePrice;

class CatalogSyncConsumer
{
    public const DEFAULT_DELAY_MINUTES = 5;
    public const CRON_HOOK = 'ksf_square_cron_sync_item';

    /** @var callable|null */
    private $scheduler;

    /** @var int */
    private $delayMinutes;

    /**
     * @param callable|null $scheduler function(string $jobKey, string $module, string $hook, string $description, int $delayMinutes, array $payload): void
     */
    public function __construct($scheduler = null, ?int $delayMinutes = null)
    {
        $this->scheduler = $scheduler;
        $this->delayMinutes = $delayMinutes !== null ? max(1, $delayMinutes) : self::DEFAULT_DELAY_MINUTES;
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<int,string>
     */
    public static function extractStockIds(array $payload): array
    {
        $candidates = [];
        $sources = [$payload];
        if (isset($payload['post']) && is_array($payload['post'])) {
            $sources[] = $payload['post'];
        }
        foreach ($sources as $src) {
            foreach (['stock_id', 'parent_stock_id', 'item_id', 'stock_ids', 'variation_stock_ids'] as $key) {
                if (!isset($src[$key])) {
                    continue;
                }
                $value = $src[$key];
                if (is_array($value)) {
                    foreach ($value as $item) {
                        if (is_scalar($item)) {
                            $candidates[] = (string)$item;
                        }
                    }
                } elseif (is_scalar($value)) {
                    foreach (explode(',', (string)$value) as $part) {
                        $candidates[] = $part;
                    }
                }
            }
        }
        $ids = [];
        foreach ($candidates as $candidate) {
            $id = trim($candidate);
            if ($id !== '') {
                $ids[$id] = true;
            }
        }
        return array_keys($ids);
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function handleAfterSave(array $payload): array
    {
        $queued = [];
        $action = isset($payload['action']) ? (string)$payload['action'] : '';
        foreach (self::extractStockIds($payload) as $stockId) {
            $this->queueItemSync($stockId, $action);
            $queued[] = $stockId;
        }
        return ['queued' => $queued, 'delay_minutes' => $this->delayMinutes];
    }

    public function queueItemSync(string $stockId, string $trigger = ''): void
    {
        $stockId = trim($stockId);
        if ($stockId === '') {
            return;
        }
        $scheduler = $this->scheduler;
        if ($scheduler === null) {
            $scheduler = [$this, 'defaultScheduler'];
        }
        call_user_func(
            $scheduler,
            'square.item.' . $stockId,
            'ksf_FA_Square',
            self::CRON_HOOK,
            'Sync ' . $stockId . ' to Square after product save',
            $this->delayMinutes,
            ['stock_id' => $stockId, 'trigger' => $trigger]
        );
    }

    /**
     * @return array<string,mixed>
     */
    public function defaultScheduler(
        string $jobKey,
        string $module,
        string $hook,
        string $description,
        int $delayMinutes,
        array $payload
    ): void {
        $cronRepoClass = 'Ksfraser\\FrontAccounting\\Cron\\CronJobRepository';
        if (!class_exists($cronRepoClass)) {
            $base = dirname(__DIR__, 3);
            foreach ([$base . '/ksf_FA_Cron/src/Cron/CronJobRepository.php', $base . '/fa_modules/ksf_FA_Cron/src/Cron/CronJobRepository.php'] as $cronFile) {
                if (file_exists($cronFile)) {
                    require_once $cronFile;
                    break;
                }
            }
        }
        if (!class_exists($cronRepoClass)) {
            throw new SquareException('ksf_FA_Cron is required to queue Square product updates');
        }
        $tablePrefix = defined('TB_PREF') ? TB_PREF : '0_';
        $repo = new $cronRepoClass($tablePrefix);
        $repo->ensureTable();
        $repo->scheduleOnce($jobKey, $module, $hook, $description, $delayMinutes, $payload);
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function handleCronSync(array $payload): array
    {
        $stockId = trim((string)($payload['stock_id'] ?? ''));
        if ($stockId === '') {
            return ['error' => 'Missing stock_id in cron payload'];
        }
        return $this->syncItem($stockId);
    }

    /**
     * @return array<string,mixed>
     */
    public function syncItem(string $stockId): array
    {
        $tablePrefix = defined('TB_PREF') ? TB_PREF : '0_';
        $settings = Settings::fromFADatabase($tablePrefix);
        $client = SquareClientFactory::create($settings);
        $env = $settings->getEnvironment();

        $stockMasterDao = new StockMasterDAO($tablePrefix);
        $item = $stockMasterDao->getItemForSync($stockId);
        if ($item === null) {
            return ['message' => 'Skipped: stock item not found in FA (' . $stockId . ')'];
        }

        $sku = $stockMasterDao->getItemSku($stockId) ?? $stockId;
        $currency = function_exists('get_company_pref') ? (string)get_company_pref('curr_default') : 'CAD';
        if ($currency === '') {
            $currency = 'CAD';
        }
        $price = $stockMasterDao->getItemPrice($stockId, $currency, 0);
        $squarePrice = SquarePrice::fromDollars((float)$price);
        $priceCents = $squarePrice->getCents();

        $taxResolver = new TaxRateResolver();
        $taxRate = $taxResolver->resolveForItem(!empty($item['exempt']), $settings->getDefaultTaxGroup());

        $attributesDao = new ProductAttributesDAO($tablePrefix);
        $attributes = [
            'measurement_unit_id'  => $attributesDao->getMeasurementUnitId($stockId),
            'custom_attributes'    => $attributesDao->getCustomAttributes($stockId),
            'modifier_lists'       => $attributesDao->getModifierLists($stockId),
            'category_parent_name' => null,
            'fulfillment'          => $attributesDao->getFulfillment($stockId),
            'upc'                  => $attributesDao->getUpc($stockId),
        ];
        $categoryId = isset($item['category_id']) ? (int)$item['category_id'] : 0;
        if ($categoryId > 0) {
            $parentCategoryId = $attributesDao->getCategoryParent($categoryId);
            if ($parentCategoryId !== null) {
                $parentName = $stockMasterDao->getCategoryName((int)$parentCategoryId);
                if ($parentName !== null && $parentName !== '') {
                    $attributes['category_parent_name'] = $parentName;
                }
            }
        }

        $squareTokenDao = new SquareTokenDAO($tablePrefix, $env);
        $squareTokenDao->ensureTableExists();
        $tokenRow = $squareTokenDao->getTokenByStockId($stockId);
        $exporter = new CatalogExporter($client, $settings);

        $existingItem = null;
        if ($tokenRow && !empty($tokenRow['square_catalog_object_id'])) {
            $existingItem = $exporter->retrieveCatalogObject((string)$tokenRow['square_catalog_object_id']);
        }
        if ($existingItem === null) {
            $existingItem = $exporter->searchProductBySku($sku);
        }

        if ($existingItem !== null) {
            $itemData = $existingItem->getItemData();
            $variations = ($itemData !== null && $itemData->getVariations() !== null) ? $itemData->getVariations() : [];
            $keepId = $tokenRow['square_variation_id'] ?? ($variations[0]->getId() ?? null);
            $extraIds = [];
            foreach ($variations as $variation) {
                if ($variation->getId() !== $keepId) {
                    $extraIds[] = $variation->getId();
                }
            }
            if (!empty($extraIds)) {
                $exporter->batchDeleteCatalogObjects($extraIds);
            }
        }

        $catalogObject = $exporter->upsertProduct(
            $sku,
            $item['description'],
            $item['description'],
            $item['cat_description'] ?? 'General',
            $priceCents,
            $currency,
            $item['tax_name'] ?? '',
            $taxRate,
            $existingItem,
            $attributes
        );

        $itemData = $catalogObject->getItemData();
        $variationId = null;
        $imageIds = null;
        if ($itemData !== null) {
            $variations = $itemData->getVariations();
            if ($variations !== null && count($variations) > 0) {
                $variationId = $variations[0]->getId();
            }
            if (method_exists($itemData, 'getImageIds') && $itemData->getImageIds() !== null) {
                $imageIds = implode(',', $itemData->getImageIds());
            }
        }
        $squareTokenDao->upsertToken(
            $stockId,
            $sku,
            $catalogObject->getId(),
            $variationId,
            $squareTokenDao->getFaLastUpdated($stockId),
            $priceCents,
            $imageIds
        );

        $locMappingDao = new LocationMappingDAO($tablePrefix);
        $locMappingDao->ensureTableExists();
        $allLocationsMapping = $locMappingDao->getAllLocationsMapping();
        if ($allLocationsMapping !== null) {
            $qoh = $locMappingDao->getQohForLocations($stockId, null);
            $exporter->pushInventory($catalogObject->getId(), $allLocationsMapping, (float)$qoh);
        } else {
            $mappings = $locMappingDao->getMappingsBySquareLocation();
            $changes = [];
            foreach ($mappings as $squareLocId => $faLocCodes) {
                $changes[] = [
                    'catalog_object_id' => $catalogObject->getId(),
                    'location_id' => $squareLocId,
                    'quantity' => (float)$locMappingDao->getQohForLocations($stockId, $faLocCodes),
                ];
            }
            if (!empty($changes)) {
                $exporter->batchPushInventory($changes);
            }
        }

        return [
            'message' => 'Synced ' . $stockId . ' -> ' . $catalogObject->getId(),
            'catalog_object_id' => $catalogObject->getId(),
            'price_cents' => $priceCents,
        ];
    }
}
