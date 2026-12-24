<?php
declare(strict_types=1);

namespace KramKit\Checkout\Api;

use Magento\Quote\Model\Quote;

/** @api Additional provider restrictions for a cart already accepted by Magento. */
interface CartEligibilityInterface
{
    /** Do not create a transaction, refresh credentials or change the cart here. */
    public function supports(Quote $quote, string $code): bool;
}
