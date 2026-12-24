<?php
declare(strict_types=1);

namespace KramKit\Checkout\Api;

use Magento\Quote\Model\Quote;

/** @api Supply structured, server-generated provider data for a Magento order with a local continuation. */
interface OrderPaymentDataInterface extends PaymentContinuationInterface
{
    /** No untrusted form data or redirect parameters are passed to this method. */
    public function orderData(Quote $quote, string $code): array;
}
