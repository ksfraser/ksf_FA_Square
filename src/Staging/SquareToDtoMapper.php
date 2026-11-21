<?php
declare(strict_types=1);

namespace ksfraser\FrontAccounting\Square\Staging;

use ksfraser\FrontAccounting\Square\Exceptions\SquareException;
use Ksfraser\StagingDto\StagingCustomer;
use Ksfraser\StagingDto\StagingOrder;
use Ksfraser\StagingDto\StagingInvoice;
use Ksfraser\StagingDto\StagingProduct;
use Ksfraser\StagingDto\StagingCoupon;
use Ksfraser\StagingDto\StagingDiscount;
use Ksfraser\StagingDto\StagingLineItem;
use Square\Models\Customer as SquareCustomer;
use Square\Models\Order as SquareOrder;
use Square\Models\Invoice as SquareInvoice;
use Square\Models\CatalogObject as SquareCatalogObject;
use Square\Models\CatalogItem as SquareCatalogItem;
use Square\Models\CatalogItemVariation as SquareCatalogItemVariation;
use Square\Models\CatalogDiscount as SquareCatalogDiscount;
use Square\Models\OrderLineItem as SquareOrderLineItem;
use Square\Models\InvoicePaymentRequest as SquareInvoicePaymentRequest;

/**
 * Maps Square SDK models to ksfraser/staging-dto DTOs for ISU staging.
 *
 * All DTOs are immutable value objects; Square-specific fields are preserved
 * in the `raw_json` field of the underlying ISU staging record.
 *
 * @package Ksfraser\FrontAccounting\Square\Staging
 * @since 2.4.4
 * @BABOK Related: FR-SQ-020-001 through FR-SQ-020-005 (DTO creation)
 * @BABOK Related: FR-SQ-021-002, FR-SQ-022-002, FR-SQ-023-002, FR-SQ-024-002, FR-SQ-025-002
 */
class SquareToDtoMapper
{
    /** @var string Source identifier for Square */
    const SOURCE = 'square';

    /**
     * Map a Square Customer to a StagingCustomer DTO.
     *
     * @param SquareCustomer $customer
     * @return StagingCustomer
     */
    public function mapCustomer(SquareCustomer $customer): StagingCustomer
    {
        $addresses = [];
        $addr = $customer->getAddress();
        if ($addr !== null) {
            $addresses[] = [
                'address_line_1' => $addr->getAddressLine1() ?? '',
                'address_line_2' => $addr->getAddressLine2() ?? '',
                'locality' => $addr->getLocality() ?? '',
                'administrative_district_level_1' => $addr->getAdministrativeDistrictLevel1() ?? '',
                'postal_code' => $addr->getPostalCode() ?? '',
                'country' => $addr->getCountry() ?? '',
            ];
        }

        $givenName = $customer->getGivenName() ?? '';
        $familyName = $customer->getFamilyName() ?? '';
        $company = $customer->getCompanyName() ?? '';

        return new StagingCustomer(
            self::SOURCE,
            $customer->getId(),
            $customer->getEmailAddress() ?? '',
            $customer->getPhoneNumber() ?? '',
            $givenName,
            $familyName,
            $company,
            $addresses,
            $customer->getCreatedAt() ?? ''
        );
    }

    /**
     * Map a Square Order to a StagingOrder DTO.
     *
     * @param SquareOrder $order
     * @param array $lineItems StagingLineItem[] (mapped separately)
     * @return StagingOrder
     */
    public function mapOrder(SquareOrder $order, array $lineItems = []): StagingOrder
    {
        $totalMoney = $order->getTotalMoney();
        $currency = $totalMoney !== null ? $totalMoney->getCurrency() : 'USD';
        $amount = $totalMoney !== null ? $totalMoney->getAmount() / 100 : 0.0;

        $dtoLineItems = [];
        foreach ($lineItems as $item) {
            if ($item instanceof StagingLineItem) {
                $dtoLineItems[] = $item;
            }
        }

        return new StagingOrder(
            self::SOURCE,
            $order->getId(),
            $amount,
            $currency,
            $order->getState() ?? 'open',
            'card',
            $dtoLineItems,
            $order->getCustomerId() ?? '',
            [],
            [],
            $order->getCreatedAt() ?? ''
        );
    }

    /**
     * Map Square order line items to StagingLineItem DTOs.
     *
     * @param SquareOrderLineItem[] $lineItems
     * @param string $transactionSourceId Parent order/source ID
     * @return StagingLineItem[]
     */
    public function mapOrderLineItems(array $lineItems, string $transactionSourceId): array
    {
        $dtoItems = [];
        foreach ($lineItems as $item) {
            $basePrice = $item->getBasePriceMoney();
            $unitPrice = $basePrice !== null ? $basePrice->getAmount() / 100 : 0.0;
            $tax = $item->getTotalTaxMoney();
            $taxAmount = $tax !== null ? $tax->getAmount() / 100 : 0.0;
            $discount = $item->getTotalDiscountMoney();
            $discountAmount = $discount !== null ? $discount->getAmount() / 100 : 0.0;

            $dtoItems[] = new StagingLineItem(
                self::SOURCE,
                $item->getUid() ?? '',
                $transactionSourceId,
                $item->getCatalogObjectId() ?? '',
                $item->getName() ?? '',
                $item->getName() ?? '',
                (int) $item->getQuantity(),
                $unitPrice,
                $discountAmount,
                $taxAmount
            );
        }

        return $dtoItems;
    }

    /**
     * Map a Square Invoice to a StagingInvoice DTO.
     *
     * @param SquareInvoice $invoice
     * @param array $lineItems StagingLineItem[] (mapped separately)
     * @return StagingInvoice
     */
    public function mapInvoice(SquareInvoice $invoice, array $lineItems = []): StagingInvoice
    {
        $totalMoney = $invoice->getTotalMoney();
        $currency = $totalMoney !== null ? $totalMoney->getCurrency() : 'USD';
        $amount = $totalMoney !== null ? $totalMoney->getAmount() / 100 : 0.0;

        $dtoLineItems = [];
        foreach ($lineItems as $item) {
            if ($item instanceof StagingLineItem) {
                $dtoLineItems[] = $item;
            }
        }

        return new StagingInvoice(
            self::SOURCE,
            $invoice->getId(),
            $amount,
            $currency,
            $invoice->getStatus() ?? 'draft',
            'card',
            $dtoLineItems,
            $invoice->getCustomerId() ?? '',
            $invoice->getDueDate() ?? '',
            $invoice->getCreatedAt() ?? ''
        );
    }

    /**
     * Map a Square CatalogObject to a StagingProduct DTO.
     *
     * @param SquareCatalogObject $object
     * @return StagingProduct|null Returns null if object is not an item/variation
     */
    public function mapProduct(SquareCatalogObject $object): ?StagingProduct
    {
        $type = $object->getType();
        if ($type !== 'ITEM' && $type !== 'ITEM_VARIATION') {
            return null;
        }

        $itemData = $object->getItemData();
        $variationData = $object->getItemVariationData();

        $sku = '';
        $name = $object->getPresentAtLocationIds() !== null ? '' : '';
        $description = '';
        $price = 0.0;

        if ($itemData !== null) {
            $name = $itemData->getName() ?? '';
            $description = $itemData->getDescription() ?? '';
            $sku = $itemData->getProductType() ?? '';
        }

        if ($variationData !== null) {
            $sku = $variationData->getSku() ?? $sku;
            $itemPrice = $variationData->getItemPriceMoney();
            $price = $itemPrice !== null ? $itemPrice->getAmount() / 100 : 0.0;
            if ($name === '' && $itemData !== null) {
                $name = $itemData->getName() ?? '';
            }
        }

        $categories = [];
        $categoryIds = $itemData !== null ? $itemData->getCategoryIds() : [];
        if (is_array($categoryIds)) {
            $categories = array_values($categoryIds);
        }

        return new StagingProduct(
            self::SOURCE,
            $object->getId(),
            $sku,
            $name,
            $description,
            $price,
            0.0,
            $categories,
            [],
            $object->getCreatedAt() ?? ''
        );
    }

    /**
     * Map a Square CatalogDiscount to a StagingCoupon DTO.
     *
     * @param SquareCatalogDiscount $discount
     * @return StagingCoupon
     */
    public function mapCoupon(SquareCatalogDiscount $discount): StagingCoupon
    {
        $discountType = $discount->getDiscountType() ?? 'percentage';
        $type = strtolower($discountType) === 'fixed_percentage' || strtolower($discountType) === 'percentage'
            ? 'percentage'
            : 'fixed_amount';

        $amountMoney = $discount->getAmountMoney();
        $amount = $amountMoney !== null ? $amountMoney->getAmount() / 100 : 0.0;

        return new StagingCoupon(
            self::SOURCE,
            $discount->getId(),
            $discount->getName() ?? '',
            $type,
            $amount,
            0,
            '',
            $discount->getCreatedAt() ?? ''
        );
    }

    /**
     * Map a Square CatalogDiscount to a StagingDiscount DTO.
     *
     * @param SquareCatalogDiscount $discount
     * @return StagingDiscount
     */
    public function mapDiscount(SquareCatalogDiscount $discount): StagingDiscount
    {
        $discountType = $discount->getDiscountType() ?? 'percentage';
        $type = strtolower($discountType) === 'fixed_percentage' || strtolower($discountType) === 'percentage'
            ? 'percentage'
            : 'fixed_amount';

        $amountMoney = $discount->getAmountMoney();
        $amount = $amountMoney !== null ? $amountMoney->getAmount() / 100 : 0.0;

        return new StagingDiscount(
            self::SOURCE,
            $discount->getId(),
            $discount->getName() ?? '',
            $type,
            $amount,
            $discount->getName() ?? '',
            $discount->getCreatedAt() ?? ''
        );
    }

    /**
     * Build a raw_json payload preserving Square-specific fields for a payment.
     *
     * @param array $squareData
     * @return string JSON string
     */
    public function squareRawJson(array $squareData): string
    {
        return json_encode($squareData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Validate that a Square model has a usable ID.
     *
     * @param string $id
     * @return bool
     */
    public static function hasValidId(string $id): bool
    {
        return $id !== '' && $id !== null;
    }
}
