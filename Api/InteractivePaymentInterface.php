<?php
declare(strict_types=1);

namespace KramKit\Checkout\Api;

use Magento\Quote\Model\Quote;

/** @api A provider approval page between review and Magento placement. */
interface InteractivePaymentInterface extends CartEligibilityInterface
{
    /** @return array<string,string> */
    public function labels(): array;

    public function available(string $code, int $storeId): bool;

    /** Magento module containing the provider template and deferred script. */
    public function module(): string;

    /**
     * Called once on a protected submission. Only public settings reach the browser.
     *
     * @return array{public: array, private: array}
     */
    public function start(Quote $quote, string $code): array;

    /** Verify the provider reference before returning allowlisted data to the Magento payment method. */
    public function additionalData(Quote $quote, string $code, array $private, array $input): array;
}
