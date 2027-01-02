<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\Checkout\Model\Session;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\Order;
use Magento\Store\Model\StoreManagerInterface;

/** Carry the reviewed date and pickup location to the matching Magento success page without parsing order notes. */
class DateConfirmation implements ArgumentInterface
{
    private const KEY = 'kramkit_checkout_date_confirmation';
    private const CART = 'kramkit_checkout_refresh_cart';

    public function __construct(
        private readonly Session $session,
        private readonly StoreManagerInterface $stores
    ) {
    }

    /** Capture the store-formatted option only after OrderFields has validated all answers. */
    public function selection(array $fields, mixed $answers): ?array
    {
        $value = $answers['requested_date'] ?? null;
        $date = is_string($value) ? trim($value) : '';
        $display = $fields['requested_date']['options'][$date] ?? null;
        if (!is_string($display) || $display === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
            return null;
        }
        return ['date' => $date, 'display' => $display];
    }

    /** A provider may place its own order. Keep only a hint to reload Magento's cart on return. */
    public function rememberCart(Quote $quote): void
    {
        try {
            $this->session->setData(self::CART, [(int)$quote->getId(), (int)$quote->getStoreId()]);
        } catch (\Throwable) {
            // Refreshing the mini cart is optional even if the provider already started payment.
        }
    }

    public function consumeCartRefresh(): bool
    {
        $cart = $this->session->getData(self::CART);
        if (!$cart) {
            return false;
        }
        $this->session->unsetData(self::CART);
        return (int)$this->session->getLastOrderId() > 0
            && $cart === [(int)$this->session->getLastQuoteId(), (int)$this->stores->getStore()->getId()];
    }

    public function remember(Quote $quote, int $orderId, ?array $selection, ?string $location = null): void
    {
        try {
            $pickup = $quote->getShippingAddress()->getShippingMethod() === 'instore_pickup';
            $location = $pickup ? $location : null;
            if ((!$selection && !$location) || $orderId <= 0) {
                $this->session->unsetData(self::KEY);
                if ($orderId > 0) {
                    $this->rememberCart($quote);
                }
                return;
            }
            $this->session->setData(self::KEY, [
                'order' => $orderId,
                'quote' => (int)$quote->getId(),
                'store' => (int)$quote->getStoreId(),
                'pickup' => $pickup,
                'location' => $location,
                'date' => $selection['date'] ?? null,
                'display' => $selection['display'] ?? null,
            ]);
        } catch (\Throwable) {
            // Magento already placed the order. A missing receipt detail must never prompt another attempt.
        }
    }

    public function consume(): ?array
    {
        $data = $this->session->getData(self::KEY);
        if (!is_array($data)) {
            return null;
        }
        $this->session->unsetData(self::KEY);
        if ($data['order'] !== (int)$this->session->getLastOrderId()
            || $data['quote'] !== (int)$this->session->getLastQuoteId()
            || $data['store'] !== (int)$this->stores->getStore()->getId()) {
            return null;
        }
        return $data;
    }

    /** Only a matching KramKit checkout can add details to Magento's success page. */
    public function consumeSuccess(): ?array
    {
        $request = $this->consume();
        if (!$this->consumeCartRefresh() && !$request) {
            return null;
        }
        return [
            'request' => $request,
            'delivery' => $this->delivery(!empty($request['pickup'])),
        ];
    }

    private function delivery(bool $pickup): ?array
    {
        try {
            // A gateway may have changed the shipping method or total after the handoff.
            $order = $this->session->getLastRealOrder();
            if (!$order || !(int)$order->getId()
                || (int)$order->getId() !== (int)$this->session->getLastOrderId()
                || (int)$order->getQuoteId() !== (int)$this->session->getLastQuoteId()
                || (int)$order->getStoreId() !== (int)$this->stores->getStore()->getId()
                || $order->getIsVirtual() || $order->getState() === Order::STATE_CANCELED
                || !$order->getShippingMethod()
                || ($order->getShippingMethod() === 'instore_pickup' && !$pickup)
                || trim((string)$order->getShippingDescription()) === '') {
                return null;
            }
            return [
                'method' => $order->getShippingDescription(),
                'total' => $order->formatPriceTxt($order->getGrandTotal()),
                'pending' => $order->getState() === Order::STATE_PENDING_PAYMENT,
            ];
        } catch (\Throwable) {
            // An unavailable order or currency must not prevent confirmation or the cart refresh.
            return null;
        }
    }
}
