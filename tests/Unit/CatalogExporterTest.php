<?php
declare(strict_types=1);

namespace ksfraser\FrontAccounting\Square\Tests\Unit;

use ksfraser\FrontAccounting\Square\Push\CatalogExporter;
use ksfraser\FrontAccounting\Square\Contracts\SettingsInterface;
use ksfraser\FrontAccounting\Square\Exceptions\SquareException;
use PHPUnit\Framework\TestCase;
use Square\SquareClient;
use Square\Models\CatalogObject;
use Square\Models\CatalogItem;
use Square\Models\CatalogItemVariation;
use Square\Models\Money;

class CatalogExporterTest extends TestCase
{
    private $mockClient;
    private $mockSettings;
    private $mockCatalogApi;
    private $exporter;

    protected function setUp(): void
    {
        $this->mockClient = $this->createMock(SquareClient::class);
        $this->mockSettings = $this->createMock(SettingsInterface::class);
        $this->mockCatalogApi = $this->createMock(\Square\Apis\CatalogApi::class);

        $this->mockClient->method('getCatalogApi')->willReturn($this->mockCatalogApi);

        $this->exporter = new CatalogExporter($this->mockClient, $this->mockSettings);
        $this->exporter->setProductAttributesActive(true);
    }

    public function testUpsertProduct(): void
    {
        $mockSearchResponse = $this->createMock(\Square\Http\ApiResponse::class);
        $mockSearchResult = $this->createMock(\Square\Models\SearchCatalogObjectsResponse::class);
        $mockSearchResponse->method('isSuccess')->willReturn(true);
        $mockSearchResponse->method('getResult')->willReturn($mockSearchResult);
        $mockSearchResult->method('getObjects')->willReturn([]);

        $mockResponse = $this->createMock(\Square\Http\ApiResponse::class);
        $mockResult = $this->createMock(\Square\Models\UpsertCatalogObjectResponse::class);
        $expectedObject = new CatalogObject('ITEM', '#TEST-SKU');
        $expectedObject->setItemData(new CatalogItem());

        $mockResponse->method('isSuccess')->willReturn(true);
        $mockResponse->method('getResult')->willReturn($mockResult);
        $mockResult->method('getCatalogObject')->willReturn($expectedObject);

        $this->mockCatalogApi->method('searchCatalogObjects')->willReturn($mockSearchResponse);
        $this->mockCatalogApi->expects($this->exactly(2))
            ->method('upsertCatalogObject')
            ->willReturn($mockResponse);

        $result = $this->exporter->upsertProduct('TEST-SKU', 'Test Item', 'Test Description', 'General', 1000);

        $this->assertSame($expectedObject, $result);
    }

    public function testUpsertProductFailure(): void
    {
        $mockSearchResponse = $this->createMock(\Square\Http\ApiResponse::class);
        $mockSearchResult = $this->createMock(\Square\Models\SearchCatalogObjectsResponse::class);
        $mockSearchResponse->method('isSuccess')->willReturn(true);
        $mockSearchResponse->method('getResult')->willReturn($mockSearchResult);
        $mockSearchResult->method('getObjects')->willReturn([]);

        $mockResponse = $this->createMock(\Square\Http\ApiResponse::class);
        $mockResponse->method('isSuccess')->willReturn(false);

        $this->mockCatalogApi->method('searchCatalogObjects')->willReturn($mockSearchResponse);
        $this->mockCatalogApi->method('upsertCatalogObject')->willReturn($mockResponse);

        $this->expectException(SquareException::class);
        $this->exporter->upsertProduct('TEST-SKU', 'Test', 'Test', 'Cat', 1000);
    }

    public function testBatchUpsertProducts(): void
    {
        $mockResponse = $this->createMock(\Square\Http\ApiResponse::class);
        $mockResult = $this->createMock(\Square\Models\BatchUpsertCatalogObjectsResponse::class);

        $products = [
            ['sku' => 'SKU-1', 'name' => 'Item 1', 'price_cents' => 1000],
            ['sku' => 'SKU-2', 'name' => 'Item 2', 'price_cents' => 2000],
        ];

        $mockResponse->method('isSuccess')->willReturn(true);
        $mockResponse->method('getResult')->willReturn($mockResult);
        $mockResult->method('getObjects')->willReturn([new CatalogObject('ITEM', '#SKU-1')]);

        $this->mockCatalogApi->expects($this->once())
            ->method('batchUpsertCatalogObjects')
            ->willReturn($mockResponse);

        $result = $this->exporter->batchUpsertProducts($products);
        $this->assertCount(1, $result);
    }

    public function testPushInventory(): void
    {
        $mockInventoryApi = $this->createMock(\Square\Apis\InventoryApi::class);
        $mockResponse = $this->createMock(\Square\Http\ApiResponse::class);

        $mockResponse->method('isSuccess')->willReturn(true);
        $mockInventoryApi->method('batchChangeInventory')->willReturn($mockResponse);
        $this->mockClient->method('getInventoryApi')->willReturn($mockInventoryApi);

        $this->exporter->pushInventory('OBJ-001', 'LOC-001', 10.0);
        $this->assertTrue(true);
    }

    public function testGetInventoryCount(): void
    {
        $mockInventoryApi = $this->createMock(\Square\Apis\InventoryApi::class);
        $mockResponse = $this->createMock(\Square\Http\ApiResponse::class);
        $mockResult = $this->createMock(\Square\Models\RetrieveInventoryCountResponse::class);
        $mockCount = $this->createMock(\Square\Models\InventoryCount::class);

        $mockCount->method('getQuantity')->willReturn('42');
        $mockResponse->method('isSuccess')->willReturn(true);
        $mockResponse->method('getResult')->willReturn($mockResult);
        $mockResult->method('getCounts')->willReturn([$mockCount]);
        $this->mockClient->method('getInventoryApi')->willReturn($mockInventoryApi);
        $mockInventoryApi->method('retrieveInventoryCount')->willReturn($mockResponse);

        $result = $this->exporter->getInventoryCount('OBJ-001', 'LOC-001');
        $this->assertNotNull($result);
        $this->assertSame('42', $result->getQuantity());
    }

    public function testDeleteProduct(): void
    {
        $mockResponse = $this->createMock(\Square\Http\ApiResponse::class);
        $mockResponse->method('isSuccess')->willReturn(true);

        $this->mockCatalogApi->expects($this->once())
            ->method('deleteCatalogObject')
            ->willReturn($mockResponse);

        $this->exporter->deleteProduct('OBJ-001');
        $this->assertTrue(true);
    }

    public function testSearchProductBySku(): void
    {
        $mockResponse = $this->createMock(\Square\Http\ApiResponse::class);
        $mockResult = $this->createMock(\Square\Models\SearchCatalogObjectsResponse::class);
        $expectedObject = new CatalogObject('ITEM', '#FOUND');

        $mockResponse->method('isSuccess')->willReturn(true);
        $mockResponse->method('getResult')->willReturn($mockResult);
        $mockResult->method('getObjects')->willReturn([$expectedObject]);

        $this->mockCatalogApi->expects($this->once())
            ->method('searchCatalogObjects')
            ->willReturn($mockResponse);

        $result = $this->exporter->searchProductBySku('FOUND');
        $this->assertSame($expectedObject, $result);
    }

    public function testSearchProductBySkuNotFound(): void
    {
        $mockResponse = $this->createMock(\Square\Http\ApiResponse::class);
        $mockResult = $this->createMock(\Square\Models\SearchCatalogObjectsResponse::class);

        $mockResponse->method('isSuccess')->willReturn(true);
        $mockResponse->method('getResult')->willReturn($mockResult);
        $mockResult->method('getObjects')->willReturn([]);

        $this->mockCatalogApi->method('searchCatalogObjects')->willReturn($mockResponse);

        $result = $this->exporter->searchProductBySku('NONEXIST');
        $this->assertNull($result);
    }

    public function testListAllItems(): void
    {
        $mockResponse = $this->createMock(\Square\Http\ApiResponse::class);
        $mockResult = $this->createMock(\Square\Models\ListCatalogResponse::class);
        $objects = [new CatalogObject('ITEM', '#1'), new CatalogObject('ITEM', '#2')];

        $mockResponse->method('isSuccess')->willReturn(true);
        $mockResponse->method('getResult')->willReturn($mockResult);
        $mockResult->method('getObjects')->willReturn($objects);
        $mockResult->method('getCursor')->willReturn(null);

        $this->mockCatalogApi->expects($this->once())
            ->method('listCatalog')
            ->willReturn($mockResponse);

        $result = $this->exporter->listAllItems();
        $this->assertCount(2, $result);
    }

    public function testBatchPushInventory(): void
    {
        $mockInventoryApi = $this->createMock(\Square\Apis\InventoryApi::class);
        $mockResponse = $this->createMock(\Square\Http\ApiResponse::class);

        $mockResponse->method('isSuccess')->willReturn(true);
        $mockInventoryApi->method('batchChangeInventory')->willReturn($mockResponse);
        $this->mockClient->method('getInventoryApi')->willReturn($mockInventoryApi);

        $changes = [
            ['catalog_object_id' => 'OBJ-1', 'location_id' => 'LOC-1', 'quantity' => 5],
            ['catalog_object_id' => 'OBJ-2', 'location_id' => 'LOC-2', 'quantity' => 10],
        ];

        $this->exporter->batchPushInventory($changes);
        $this->assertTrue(true);
    }

    public function testUploadImageWithRealFile(): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD extension required for image upload test');
        }

        $tempDir = sys_get_temp_dir() . '/sq_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $imgPath = $tempDir . '/test-product.jpg';
        $img = \imagecreatetruecolor(200, 150);
        $bg = \imagecolorallocate($img, 255, 0, 0);
        \imagefill($img, 0, 0, $bg);
        \imagejpeg($img, $imgPath, 90);
        \imagedestroy($img);

        $mockResponse = $this->createMock(\Square\Http\ApiResponse::class);
        $mockResponse->method('isSuccess')->willReturn(true);

        $this->mockCatalogApi->expects($this->once())
            ->method('createCatalogImage')
            ->willReturn($mockResponse);

        $result = $this->exporter->uploadImage('OBJ-001', 'test-product', 'Test Product', $tempDir, 0, true);

        unlink($imgPath);
        rmdir($tempDir);

        $this->assertTrue($result);
    }

    public function testUploadImageReturnsFalseWhenFileMissing(): void
    {
        $result = $this->exporter->uploadImage('OBJ-001', 'nonexistent', 'N/A', '/tmp/no_images', 0);

        $this->assertFalse($result);
    }

    public function testUploadImageReturnsFalseWhenNotJpeg(): void
    {
        if (!function_exists('imagecreatefromjpeg')) {
            $this->markTestSkipped('GD extension required for image load test');
        }

        $tempDir = sys_get_temp_dir() . '/sq_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        $imgPath = $tempDir . '/bad-file.jpg';
        file_put_contents($imgPath, 'not a real jpeg');

        $result = $this->exporter->uploadImage('OBJ-001', 'bad-file', 'Bad', $tempDir, 0);

        unlink($imgPath);
        rmdir($tempDir);

        $this->assertFalse($result);
    }

    /**
     * Stubs searchCatalogObjects to always return no existing objects so the
     * exporter takes the create path for categories.
     */
    private function stubEmptyCategorySearch(): void
    {
        $mockSearchResponse = $this->createMock(\Square\Http\ApiResponse::class);
        $mockSearchResult = $this->createMock(\Square\Models\SearchCatalogObjectsResponse::class);
        $mockSearchResponse->method('isSuccess')->willReturn(true);
        $mockSearchResponse->method('getResult')->willReturn($mockSearchResult);
        $mockSearchResult->method('getObjects')->willReturn([]);
        $this->mockCatalogApi->method('searchCatalogObjects')->willReturn($mockSearchResponse);
    }

    /**
     * Mocks upsertCatalogObject to return success, capturing every request and
     * mapping the response object by the client-assigned id.
     *
     * @param array<string, CatalogObject> $objectsById Client id -> response object
     * @param array|null                   $captured   Requests captured by reference
     */
    private function mockSuccessUpserts(array $objectsById = [], ?array &$captured = null): void
    {
        $this->mockCatalogApi->method('upsertCatalogObject')->willReturnCallback(function ($request) use (&$captured, $objectsById) {
            if ($captured !== null) {
                $captured[] = $request;
            }
            $obj = $request->getObject();
            $mockResponse = $this->createMock(\Square\Http\ApiResponse::class);
            $mockResult = $this->createMock(\Square\Models\UpsertCatalogObjectResponse::class);
            $mockResponse->method('isSuccess')->willReturn(true);
            $mockResponse->method('getResult')->willReturn($mockResult);
            $mockResult->method('getCatalogObject')->willReturn($objectsById[$obj->getId()] ?? $obj);
            return $mockResponse;
        });
    }

    private function capturedItemRequest(array $captured): ?\Square\Models\UpsertCatalogObjectRequest
    {
        foreach ($captured as $request) {
            if ($request->getObject()->getType() === 'ITEM') {
                return $request;
            }
        }
        return null;
    }

    public function testUpsertProductSetsMeasurementUnitIdFromAttributes(): void
    {
        $this->stubEmptyCategorySearch();
        $captured = [];
        $this->mockSuccessUpserts([], $captured);

        $this->exporter->upsertProduct('TEST-SKU', 'Test Item', 'Test Description', 'General', 1000, 'CAD', '', 0.0, null, [
            'measurement_unit_id' => 'g:Weight',
        ]);

        $itemRequest = $this->capturedItemRequest($captured);
        $this->assertNotNull($itemRequest);
        $variation = $itemRequest->getObject()->getItemData()->getVariations()[0];
        $this->assertSame('g:Weight', $variation->getItemVariationData()->getMeasurementUnitId());
    }

    public function testUpsertProductSetsCustomAttributeValuesFromAttributes(): void
    {
        $this->stubEmptyCategorySearch();
        $captured = [];
        $this->mockSuccessUpserts([], $captured);

        $this->exporter->upsertProduct('TEST-SKU', 'Test Item', 'Test Description', 'General', 1000, 'CAD', '', 0.0, null, [
            'custom_attributes' => [
                ['attr_key' => 'brand', 'attr_value' => 'Acme'],
                ['attr_key' => 'origin', 'attr_value' => 'CA'],
            ],
        ]);

        $itemRequest = $this->capturedItemRequest($captured);
        $this->assertNotNull($itemRequest);
        $values = $itemRequest->getObject()->getCustomAttributeValues();
        $this->assertArrayHasKey('brand', $values);
        $this->assertSame('Acme', $values['brand']->getStringValue());
        $this->assertArrayHasKey('origin', $values);
        $this->assertSame('CA', $values['origin']->getStringValue());
    }

    public function testUpsertProductAddsModifierListInfoFromAttributes(): void
    {
        $this->stubEmptyCategorySearch();
        $captured = [];
        $this->mockSuccessUpserts([
            '#modlist_1' => new CatalogObject('MODIFIER_LIST', 'MODLIST-1'),
        ], $captured);

        $this->exporter->upsertProduct('TEST-SKU', 'Test Item', 'Test Description', 'General', 1000, 'CAD', '', 0.0, null, [
            'modifier_lists' => [
                [
                    'id' => 1,
                    'name' => 'Size',
                    'selection_type' => 'SINGLE',
                    'modifier_type' => 'NON_ALCOHOL',
                    'min_selected_modifiers' => 1,
                    'max_selected_modifiers' => 1,
                    'ordinal' => 0,
                    'modifiers' => [
                        ['id' => 10, 'name' => 'Small', 'price' => '0.00', 'on_by_default' => 0, 'ordinal' => 0, 'hidden_online' => 0],
                        ['id' => 11, 'name' => 'Large', 'price' => '2.50', 'on_by_default' => 1, 'ordinal' => 1, 'hidden_online' => 0],
                    ],
                ],
            ],
        ]);

        $modListRequest = null;
        foreach ($captured as $request) {
            if ($request->getObject()->getType() === 'MODIFIER_LIST') {
                $modListRequest = $request;
            }
        }
        $this->assertNotNull($modListRequest);
        $listData = $modListRequest->getObject()->getModifierListData();
        $this->assertSame('Size', $listData->getName());
        $this->assertSame('SINGLE', $listData->getSelectionType());
        $modifiers = $listData->getModifiers();
        $this->assertCount(2, $modifiers);
        $this->assertSame('Small', $modifiers[0]->getModifierData()->getName());
        $this->assertNull($modifiers[0]->getModifierData()->getPriceMoney());
        $this->assertSame('Large', $modifiers[1]->getModifierData()->getName());
        $this->assertSame(250, $modifiers[1]->getModifierData()->getPriceMoney()->getAmount());
        $this->assertSame('CAD', $modifiers[1]->getModifierData()->getPriceMoney()->getCurrency());

        $itemRequest = $this->capturedItemRequest($captured);
        $this->assertNotNull($itemRequest);
        $infos = $itemRequest->getObject()->getItemData()->getModifierListInfo();
        $this->assertCount(1, $infos);
        $this->assertSame('MODLIST-1', $infos[0]->getModifierListId());
        $this->assertSame(1, $infos[0]->getMinSelectedModifiers());
        $this->assertSame(1, $infos[0]->getMaxSelectedModifiers());
    }

    public function testUpsertProductSetsCategoryParentOnNewCategory(): void
    {
        $this->stubEmptyCategorySearch();
        $captured = [];
        $this->mockSuccessUpserts([
            '#Parent' => new CatalogObject('CATEGORY', 'PARENT-CAT-1'),
        ], $captured);

        $this->exporter->upsertProduct('TEST-SKU', 'Test Item', 'Test Description', 'Child', 1000, 'CAD', '', 0.0, null, [
            'category_parent_name' => 'Parent',
        ]);

        $childRequest = null;
        foreach ($captured as $request) {
            $obj = $request->getObject();
            if ($obj->getType() === 'CATEGORY' && $obj->getCategoryData()->getName() === 'Child') {
                $childRequest = $request;
            }
        }
        $this->assertNotNull($childRequest);
        $this->assertSame('PARENT-CAT-1', $childRequest->getObject()->getCategoryData()->getParentCategory()->getId());
    }

    public function testUpsertProductMapsServiceFulfillmentFromAttributes(): void
    {
        $this->stubEmptyCategorySearch();
        $captured = [];
        $this->mockSuccessUpserts([], $captured);

        $this->exporter->upsertProduct('TEST-SKU', 'Test Item', 'Test Description', 'General', 1000, 'CAD', '', 0.0, null, [
            'fulfillment' => [
                'product_type'             => 'SERVICE',
                'service_duration_minutes' => 90,
            ],
        ]);

        $itemRequest = $this->capturedItemRequest($captured);
        $this->assertNotNull($itemRequest);
        $itemData = $itemRequest->getObject()->getItemData();
        $this->assertSame('APPOINTMENTS_SERVICE', $itemData->getProductType());
        $variation = $itemData->getVariations()[0];
        $this->assertSame(5400, $variation->getItemVariationData()->getServiceDuration());
    }

    public function testUpsertProductMapsRegularFulfillmentWithoutDuration(): void
    {
        $this->stubEmptyCategorySearch();
        $captured = [];
        $this->mockSuccessUpserts([], $captured);

        $this->exporter->upsertProduct('TEST-SKU', 'Test Item', 'Test Description', 'General', 1000, 'CAD', '', 0.0, null, [
            'fulfillment' => [
                'product_type'             => 'REGULAR',
                'service_duration_minutes' => null,
            ],
        ]);

        $itemRequest = $this->capturedItemRequest($captured);
        $this->assertNotNull($itemRequest);
        $itemData = $itemRequest->getObject()->getItemData();
        $this->assertSame('REGULAR', $itemData->getProductType());
        $variation = $itemData->getVariations()[0];
        $this->assertNull($variation->getItemVariationData()->getServiceDuration());
    }

    public function testUpsertProductSetsModifierListTypeAndOrdinal(): void
    {
        $this->stubEmptyCategorySearch();
        $captured = [];
        $this->mockSuccessUpserts([
            '#modlist_1' => new CatalogObject('MODIFIER_LIST', 'MODLIST-1'),
        ], $captured);

        $this->exporter->upsertProduct('TEST-SKU', 'Test Item', 'Test Description', 'General', 1000, 'CAD', '', 0.0, null, [
            'modifier_lists' => [
                [
                    'id' => 1,
                    'name' => 'Alcohol',
                    'selection_type' => 'SINGLE',
                    'modifier_type' => 'ALCOHOL',
                    'min_selected_modifiers' => null,
                    'max_selected_modifiers' => null,
                    'ordinal' => 2,
                    'modifiers' => [],
                ],
            ],
        ]);

        $modListRequest = null;
        foreach ($captured as $request) {
            if ($request->getObject()->getType() === 'MODIFIER_LIST') {
                $modListRequest = $request;
            }
        }
        $this->assertNotNull($modListRequest);
        $listData = $modListRequest->getObject()->getModifierListData();
        $this->assertSame('ALCOHOL', $listData->getModifierType());
        $this->assertSame(2, $listData->getOrdinal());
    }

    public function testUpsertProductSetsUpcFromAttributes(): void
    {
        $this->stubEmptyCategorySearch();
        $captured = [];
        $this->mockSuccessUpserts([], $captured);

        $this->exporter->upsertProduct('TEST-SKU', 'Test Item', 'Test Description', 'General', 1000, 'CAD', '', 0.0, null, [
            'upc' => '123456789012',
        ]);

        $itemRequest = $this->capturedItemRequest($captured);
        $this->assertNotNull($itemRequest);
        $variation = $itemRequest->getObject()->getItemData()->getVariations()[0];
        $this->assertSame('123456789012', $variation->getItemVariationData()->getUpc());
    }

    public function testUpsertProductMapsFulfillmentFlagsFromAttributes(): void
    {
        $this->stubEmptyCategorySearch();
        $captured = [];
        $this->mockSuccessUpserts([], $captured);

        $this->exporter->upsertProduct('TEST-SKU', 'Test Item', 'Test Description', 'General', 1000, 'CAD', '', 0.0, null, [
            'fulfillment' => [
                'product_type'             => 'SERVICE',
                'service_duration_minutes' => 60,
                'available_for_booking'    => 1,
                'sellable'                 => 0,
                'stockable'                => 1,
            ],
        ]);

        $itemRequest = $this->capturedItemRequest($captured);
        $this->assertNotNull($itemRequest);
        $variation = $itemRequest->getObject()->getItemData()->getVariations()[0];
        $variationData = $variation->getItemVariationData();
        $this->assertTrue($variationData->getAvailableForBooking());
        $this->assertFalse($variationData->getSellable());
        $this->assertTrue($variationData->getStockable());
    }

    public function testUpsertProductNoVariationsWhenProductAttributesInactive(): void
    {
        $this->stubEmptyCategorySearch();
        $captured = [];
        $this->mockSuccessUpserts([], $captured);

        $this->exporter->setProductAttributesActive(false);

        $this->exporter->upsertProduct('TEST-SKU', 'Test Item', 'Test Description', 'General', 1000, 'CAD', '', 0.0, null, [
            'measurement_unit_id' => 'g:Weight',
            'custom_attributes' => [
                ['attr_key' => 'brand', 'attr_value' => 'Acme'],
            ],
        ]);

        $itemRequest = $this->capturedItemRequest($captured);
        $this->assertNotNull($itemRequest);
        $itemData = $itemRequest->getObject()->getItemData();
        $this->assertNotNull($itemData);
        $variations = $itemData->getVariations();
        $this->assertNotNull($variations);
        $this->assertCount(1, $variations);
        $variationData = $variations[0]->getItemVariationData();
        $this->assertSame('TEST-SKU', $variationData->getSku());
        $this->assertSame(1000, $variationData->getPriceMoney()->getAmount());
    }

    public function testUpsertProductVariationsWhenProductAttributesActive(): void
    {
        $this->stubEmptyCategorySearch();
        $captured = [];
        $this->mockSuccessUpserts([], $captured);

        $this->exporter->setProductAttributesActive(true);

        $this->exporter->upsertProduct('TEST-SKU', 'Test Item', 'Test Description', 'General', 1000, 'CAD', '', 0.0, null, []);

        $itemRequest = $this->capturedItemRequest($captured);
        $this->assertNotNull($itemRequest);
        $itemData = $itemRequest->getObject()->getItemData();
        $this->assertNotNull($itemData);
        $variations = $itemData->getVariations();
        $this->assertNotNull($variations);
        $this->assertCount(1, $variations);
    }

    public function testBatchDeleteCatalogObjects(): void
    {
        $mockResponse = $this->createMock(\Square\Http\ApiResponse::class);
        $mockResponse->method('isSuccess')->willReturn(true);

        $this->mockCatalogApi->expects($this->once())
            ->method('batchDeleteCatalogObjects')
            ->willReturn($mockResponse);

        $this->exporter->batchDeleteCatalogObjects(['VAR-1', 'VAR-2']);
        $this->assertTrue(true);
    }
}
