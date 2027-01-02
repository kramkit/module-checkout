<?php
declare(strict_types=1);

namespace KramKit\Checkout\Api;

use Magento\Quote\Model\Quote;

/**
 * A native on-site method with a buyer-specific policy and purchase order field.
 * The adapter supplies text only. Checkout retains the native placement and agreement checks.
 */
interface DirectPaymentInterface
{
    /**
     * Provide the translated name for the configuration list without touching a customer session.
     *
     * @return string
     */
    public function label(): string;

    /**
     * Return null for an ineligible cart. Revision identifies the policy the buyer is accepting.
     *
     * @param Quote $quote
     * @return array{instructions: string, reference_required: bool, revision: string}|null
     */
    public function describe(Quote $quote): ?array;

    /**
     * Validate the submitted value against current policy before consuming a review.
     *
     * @param Quote $quote
     * @param string $value
     * @return string|null
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function reference(Quote $quote, string $value): ?string;
}
