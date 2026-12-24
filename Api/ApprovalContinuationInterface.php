<?php
declare(strict_types=1);

namespace KramKit\Checkout\Api;

use Magento\Quote\Model\Quote;

/** @api Providers that may require another action once Magento has placed the order. */
interface ApprovalContinuationInterface extends InteractivePaymentInterface
{
    /** Prepare a local status check before placement. */
    public function continuation(Quote $quote, string $code): array;
}
