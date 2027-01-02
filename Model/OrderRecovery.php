<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\Checkout\Model\Session;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

/** Magento may finish an order before a checkout_submit_all_after observer fails. */
class OrderRecovery
{
    public function __construct(
        private readonly Session $session,
        private readonly LoggerInterface $logger
    ) {
    }

    public function confirmed(Quote $quote, string $method, \Throwable $error): ?int
    {
        // Provider integrations must decide their own payment and redirect outcomes.
        if (!in_array($method, DirectMethods::BUILT_IN, true)) {
            return null;
        }
        try {
            $id = (int)$quote->getId();
            if ($id <= 0 || $id !== (int)$this->session->getLastSuccessQuoteId()
                || $id !== (int)$this->session->getLastQuoteId()) {
                return null;
            }
            $order = $this->session->getLastRealOrder();
            if (!$order || !(int)$order->getId() || !$order->getIncrementId()
                || (int)$order->getId() !== (int)$this->session->getLastOrderId()
                || $order->getIncrementId() !== $this->session->getLastRealOrderId()
                || (int)$order->getQuoteId() !== $id
                || (int)$order->getStoreId() !== (int)$quote->getStoreId()
                || (int)$order->getCustomerId() !== (int)$quote->getCustomerId()
                || (string)$order->getOrderCurrencyCode() !== (string)$quote->getQuoteCurrencyCode()
                || (float)$order->getGrandTotal() !== (float)$quote->getGrandTotal()
                || !in_array($order->getState(), [Order::STATE_NEW, Order::STATE_PROCESSING, Order::STATE_COMPLETE], true)
                || $order->getPayment()?->getMethod() !== $method) {
                return null;
            }
        } catch (\Throwable) {
            // Preserve the original placement failure when order verification is unavailable.
            return null;
        }
        $this->logger->warning('Checkout completed before a late placement exception.', ['type' => $error::class]);
        return (int)$order->getId();
    }
}
