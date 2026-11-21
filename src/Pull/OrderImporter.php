<?php
declare(strict_types=1);

namespace ksfraser\FrontAccounting\Square\Pull;

use ksfraser\FrontAccounting\Square\Contracts\OrderImporterInterface;
use ksfraser\FrontAccounting\Square\Contracts\SettingsInterface;
use ksfraser\FrontAccounting\Square\Exceptions\SquareException;
use Square\SquareClient;
use Square\Exceptions\ApiException;
use Square\Models\Order;
use Square\Models\SearchOrdersRequest;
use Square\Models\SearchOrdersQuery;
use Square\Models\SearchOrdersFilter;
use Square\Models\SearchOrdersDateTimeFilter;
use Square\Models\TimeRange;

class OrderImporter implements OrderImporterInterface
{
    /**
     * @var SquareClient
     */
    private $client;

    /**
     * @var SettingsInterface
     */
    private $settings;

    /**
     * @param SquareClient $client
     * @param SettingsInterface $settings
     * @since 2.0.0
     * @BABOK Related: FR-SQ-001
     */
    public function __construct(SquareClient $client, SettingsInterface $settings)
    {
        $this->client = $client;
        $this->settings = $settings;
    }

    /**
     * @BABOK Related: NFR-ISU-007
     * @BABOK Related: FR-SQ-003-001 Retrieve payments via PaymentsApi::listPayments (date-filtered)
     * @BABOK Related: FR-SQ-021-001 Retrieve customers via CustomersApi::listCustomers (planned)
     */
    public function listPayments(
        \DateTimeInterface $from,
        \DateTimeInterface $to,
        ?string $locationId = null
    ): array {
        $payments = [];
        $cursor = null;

        // Square endTime is exclusive for range queries. Add 1 day to cover
        // the full "to" date (e.g. "2026-11-30" → endTime at 2026-12-01T00:00:00Z).
        // Force UTC so the \Z suffix is truthful regardless of server timezone.
        $utc = new \DateTimeZone('UTC');
        $fromUtc = clone $from;
        if ($fromUtc instanceof \DateTimeImmutable) {
            $fromUtc = $fromUtc->setTimezone($utc);
        } else {
            $fromUtc->setTimezone($utc);
        }
        $endTime = clone $to;
        if ($endTime instanceof \DateTimeImmutable) {
            $endTime = $endTime->modify('+1 day')->setTimezone($utc);
        } else {
            $endTime = new \DateTime($endTime->format('Y-m-d') . ' +1 day', $utc);
        }

        $queryWindow = [
            'begin_time' => $fromUtc->format('Y-m-d\TH:i:s\Z'),
            'end_time' => $endTime->format('Y-m-d\TH:i:s\Z'),
            'location_filter' => $locationId,
        ];
        if (function_exists('ksf_log')) {
            \ksf_log('square', 'info', 'Square listPayments: querying API', $queryWindow);
        }

        try {
            do {
                // Don't pass locationId to the API — Square sandbox ignores it.
                // Filter locally after fetching instead.
                $response = $this->client->getPaymentsApi()->listPayments(
                    $fromUtc->format('Y-m-d\TH:i:s\Z'),
                    $endTime->format('Y-m-d\TH:i:s\Z'),
                    null,
                    $cursor,
                    null,
                    100
                );

                if ($response->isSuccess()) {
                    $result = $response->getResult();
                    $pagePayments = $result->getPayments() ?? [];
                    foreach ($pagePayments as $payment) {
                        if ($locationId === null
                            || $payment->getLocationId() === $locationId
                        ) {
                            $payments[] = $payment;
                        }
                    }
                    $cursor = $result->getCursor();
                } else {
                    if (function_exists('ksf_log')) {
                        \ksf_log('square', 'error', 'Square listPayments: API request failed', [
                            'query' => $queryWindow,
                            'errors' => $result !== null ? $result->getErrors() : [],
                        ]);
                    }
                    break;
                }
            } while ($cursor !== null);

            $fetched = array_map([$this, 'paymentSummary'], $payments);
            if (function_exists('ksf_log')) {
                \ksf_log('square', 'info', 'Square listPayments: payments fetched from API', [
                    'query' => $queryWindow,
                    'payment_count' => count($payments),
                    'location_filter' => $locationId,
                    'payments' => $fetched,
                ]);
            }

            return $payments;
        } catch (ApiException $e) {
            if (function_exists('ksf_log')) {
                \ksf_log('square', 'error', 'Square listPayments: API exception', [
                    'query' => $queryWindow,
                    'error' => $e->getMessage(),
                ]);
            }
            throw SquareException::apiError('listPayments', $e->getMessage());
        }
    }

    private static function paymentSummary(\Square\Models\Payment $payment): array
    {
        $summary = [
            'payment_id' => $payment->getId(),
            'order_id' => $payment->getOrderId(),
            'location_id' => $payment->getLocationId(),
            'created_at' => $payment->getCreatedAt(),
            'customer_id' => $payment->getCustomerId(),
            'status' => $payment->getStatus(),
        ];
        $total = $payment->getTotalMoney();
        if ($total !== null) {
            $summary['total_amount'] = $total->getAmount() / 100;
            $summary['currency'] = $total->getCurrency();
        }
        $refunded = $payment->getRefundedMoney();
        if ($refunded !== null) {
            $summary['refunded_amount'] = $refunded->getAmount() / 100;
        }
        $card = $payment->getCardDetails();
        if ($card !== null && $card->getCard() !== null) {
            $summary['card_brand'] = $card->getCard()->getCardBrand();
            $summary['card_entry_method'] = $card->getEntryMethod();
        }
        return $summary;
    }

    /**
     * @BABOK Related: NFR-ISU-007
     * @BABOK Related: FR-SQ-003-002 Retrieve order details via OrdersApi::retrieveOrder
     */
    public function getPaymentWithOrder(string $paymentId): array
    {
        try {
            $response = $this->client->getPaymentsApi()->getPayment($paymentId);

            if (!$response->isSuccess()) {
                throw SquareException::apiError(
                    'getPayment',
                    "Payment {$paymentId} not found",
                    $response->getErrors()
                );
            }

            $payment = $response->getResult()->getPayment();
            if (function_exists('ksf_log')) {
                \ksf_log('square', 'info', 'Square getPaymentWithOrder: payment fetched from API', [
                    'payment_id' => $paymentId,
                    'payment' => $this->paymentSummary($payment),
                ]);
            }
            $order = null;

            if ($payment->getOrderId() !== null) {
                $order = $this->getOrder($payment->getOrderId());
            }

            if (function_exists('ksf_log')) {
                \ksf_log('square', 'info', 'Square getPaymentWithOrder: order lookup complete', [
                    'payment_id' => $paymentId,
                    'order_id' => $payment->getOrderId(),
                    'order_found' => $order !== null,
                ]);
            }

            return ['payment' => $payment, 'order' => $order];
        } catch (ApiException $e) {
            throw SquareException::apiError('getPayment', $e->getMessage());
        }
    }

    /**
     * @BABOK Related: NFR-ISU-007
     * @BABOK Related: FR-SQ-003-002 Retrieve order details via OrdersApi::retrieveOrder
     */
    public function getOrder(string $orderId): ?Order
    {
        try {
            $response = $this->client->getOrdersApi()->retrieveOrder($orderId);

            if (!$response->isSuccess()) {
                if (function_exists('ksf_log')) {
                    \ksf_log('square', 'warning', 'Square getOrder: order not found in API', [
                        'order_id' => $orderId,
                    ]);
                }
                return null;
            }

            $order = $response->getResult()->getOrder();
            if (function_exists('ksf_log')) {
                \ksf_log('square', 'info', 'Square getOrder: order fetched from API', [
                    'order_id' => $orderId,
                    'order' => $this->orderSummary($order),
                ]);
            }

            return $order;
        } catch (ApiException $e) {
            if (function_exists('ksf_log')) {
                \ksf_log('square', 'error', 'Square getOrder: API exception', [
                    'order_id' => $orderId,
                    'error' => $e->getMessage(),
                ]);
            }
            throw SquareException::apiError('retrieveOrder', $e->getMessage());
        }
    }

    private static function orderSummary(\Square\Models\Order $order): array
    {
        $summary = [
            'order_id' => $order->getId(),
            'location_id' => $order->getLocationId(),
            'created_at' => $order->getCreatedAt(),
            'customer_id' => $order->getCustomerId(),
            'state' => $order->getState(),
        ];
        $total = $order->getTotalMoney();
        if ($total !== null) {
            $summary['total_amount'] = $total->getAmount() / 100;
            $summary['currency'] = $total->getCurrency();
        }
        $lineItems = $order->getLineItems();
        $summary['line_item_count'] = is_array($lineItems) ? count($lineItems) : 0;
        return $summary;
    }

    /**
     * @BABOK Related: NFR-ISU-007
     */
    public function getOrders(array $orderIds): array
    {
        try {
            $response = $this->client->getOrdersApi()->batchRetrieveOrders(
                new \Square\Models\BatchRetrieveOrdersRequest($orderIds)
            );

            if (!$response->isSuccess()) {
                throw SquareException::apiError(
                    'batchRetrieveOrders',
                    'Failed to retrieve orders',
                    $response->getErrors()
                );
            }

            return $response->getResult()->getOrders() ?? [];
        } catch (ApiException $e) {
            throw SquareException::apiError('batchRetrieveOrders', $e->getMessage());
        }
    }

    /**
     * Search orders by date range via OrdersApi::searchOrders.
     *
     * Square searchOrders requires at least one location_id filter.
     *
     * @param \DateTimeInterface $fromDate Inclusive start (UTC)
     * @param \DateTimeInterface $toDate Exclusive end (UTC)
     * @param string|null $locationId Optional Square location filter
     * @param int $limit Page size (max 500)
     * @return \Square\Models\Order[]
     * @throws SquareException
     */
    public function searchOrders(
        \DateTimeInterface $fromDate,
        \DateTimeInterface $toDate,
        ?string $locationId = null,
        int $limit = 500
    ): array {
        $orders = [];
        $cursor = null;

        $dateTimeFilter = new \Square\Models\SearchOrdersDateTimeFilter();
        $timeRange = new \Square\Models\TimeRange(
            $fromDate->format('Y-m-d\TH:i:s\Z'),
            $toDate->format('Y-m-d\TH:i:s\Z')
        );
        $dateTimeFilter->setCreatedAt($timeRange);

        $filter = new \Square\Models\SearchOrdersFilter();
        $filter->setDateTimeFilter($dateTimeFilter);

        if ($locationId !== null) {
            $filter->setLocationIds([$locationId]);
        }

        $query = new \Square\Models\SearchOrdersQuery();
        $query->setFilter($filter);
        $query->setLimit($limit);

        $request = new \Square\Models\SearchOrdersRequest();
        $request->setQuery($query);
        $request->setCursor($cursor);
        $request->setLimit($limit);

        do {
            try {
                $response = $this->client->getOrdersApi()->searchOrders($request);

                if (!$response->isSuccess()) {
                    if (function_exists('ksf_log')) {
                        \ksf_log('square', 'error', 'Square searchOrders: API request failed', [
                            'from_date' => $fromDate->format('Y-m-d'),
                            'to_date' => $toDate->format('Y-m-d'),
                            'location_id' => $locationId,
                            'errors' => $response->getErrors(),
                        ]);
                    }
                    break;
                }

                $result = $response->getResult();
                $pageOrders = $result->getOrders() ?? [];
                foreach ($pageOrders as $order) {
                    $orders[] = $order;
                }

                $cursor = $result->getCursor();
                if ($cursor !== null) {
                    $request->setCursor($cursor);
                }
            } catch (ApiException $e) {
                if (function_exists('ksf_log')) {
                    \ksf_log('square', 'error', 'Square searchOrders: API exception', [
                        'from_date' => $fromDate->format('Y-m-d'),
                        'to_date' => $toDate->format('Y-m-d'),
                        'location_id' => $locationId,
                        'error' => $e->getMessage(),
                    ]);
                }
                throw SquareException::apiError('searchOrders', $e->getMessage());
            }
        } while ($cursor !== null);

        return $orders;
    }
}
