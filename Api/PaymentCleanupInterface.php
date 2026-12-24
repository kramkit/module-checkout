<?php
declare(strict_types=1);

namespace KramKit\Checkout\Api;

use Magento\Quote\Model\Quote;

/** @api Release provider-specific quote data when a shopper leaves a pending payment. */
interface PaymentCleanupInterface
{
    /** Return true if the caller needs to save the quote. Leave unrelated payment data intact. */
    public function discard(Quote $quote, string $code): bool;
}
