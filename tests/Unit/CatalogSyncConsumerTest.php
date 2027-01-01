<?php
declare(strict_types=1);

namespace ksfraser\FrontAccounting\Square\Tests\Unit;

use ksfraser\FrontAccounting\Square\Cron\CatalogSyncConsumer;
use PHPUnit\Framework\TestCase;

class CatalogSyncConsumerTest extends TestCase
{
    public function testExtractStockIdsFromPostAndCollections(): void
    {
        $ids = CatalogSyncConsumer::extractStockIds([
            'action' => 'generate_variations',
            'stock_id' => 'ITEM-1',
            'post' => [
                'stock_id' => 'ITEM-1',
                'variation_stock_ids' => ['ITEM-2', 'ITEM-3'],
                'parent_stock_id' => 'ITEM-1',
            ],
        ]);
        $this->assertSame(['ITEM-1', 'ITEM-2', 'ITEM-3'], $ids);
    }

    public function testHandleAfterSaveEnqueuesDebouncedJobPerStockId(): void
    {
        $calls = [];
        $scheduler = function ($jobKey, $module, $hook, $description, $delay, $payload) use (&$calls) {
            $calls[] = compact('jobKey', 'module', 'hook', 'description', 'delay', 'payload');
        };
        $consumer = new CatalogSyncConsumer($scheduler, 7);

        $result = $consumer->handleAfterSave([
            'action' => 'upsert_shipping_attributes',
            'post' => ['stock_id' => 'ABC-1'],
        ]);

        $this->assertSame(['queued' => ['ABC-1'], 'delay_minutes' => 7], $result);
        $this->assertCount(1, $calls);
        $this->assertSame('square.item.ABC-1', $calls[0]['jobKey']);
        $this->assertSame('ksf_FA_Square', $calls[0]['module']);
        $this->assertSame(CatalogSyncConsumer::CRON_HOOK, $calls[0]['hook']);
        $this->assertSame(7, $calls[0]['delay']);
        $this->assertSame(['stock_id' => 'ABC-1', 'trigger' => 'upsert_shipping_attributes'], $calls[0]['payload']);
    }

    public function testHandleAfterSaveIgnoresPayloadsWithoutStockIds(): void
    {
        $calls = [];
        $consumer = new CatalogSyncConsumer(function () use (&$calls) { $calls[] = true; });
        $result = $consumer->handleAfterSave(['action' => 'upsert_category', 'post' => ['category_id' => 4]]);
        $this->assertSame(['queued' => [], 'delay_minutes' => CatalogSyncConsumer::DEFAULT_DELAY_MINUTES], $result);
        $this->assertCount(0, $calls);
    }

    public function testHandleCronSyncRejectsMissingStockId(): void
    {
        $consumer = new CatalogSyncConsumer();
        $result = $consumer->handleCronSync([]);
        $this->assertSame(['error' => 'Missing stock_id in cron payload'], $result);
    }
}
