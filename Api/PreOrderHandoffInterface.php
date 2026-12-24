<?php
declare(strict_types=1);

namespace KramKit\Checkout\Api;

/**
 * @api A provider that owns order creation after the shopper leaves checkout.
 *
 * The protected submission may start the installed provider's own checkout and
 * return a short-lived local action. Only the provider may reserve the cart.
 * It owns order placement, recovery, return processing and payment verification.
 */
interface PreOrderHandoffInterface extends PaymentContinuationInterface
{
}
