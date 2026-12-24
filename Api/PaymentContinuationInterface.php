<?php
declare(strict_types=1);

namespace KramKit\Checkout\Api;

use Magento\Quote\Model\Quote;

/** @api Hosted payment providers. A pre-order integration must also implement PreOrderHandoffInterface. */
interface PaymentContinuationInterface
{
    /** @return array<string, string> Magento method code to admin label */
    public function labels(): array;

    /** This check supplements Magento's cart-specific list of available methods. */
    public function available(string $code, int $storeId): bool;

    /**
     * Prepare the local next action before placement. Do not charge a payment method or submit an order.
     *
     * Only server-generated payment references belong in additional_data.
     * Magento receives them on the payment object and the redirect excludes them.
     *
     * @return array{route: string, params: array<string, string>, additional_data?: array<string, string>}
     */
    public function prepare(Quote $quote, string $code): array;
}
