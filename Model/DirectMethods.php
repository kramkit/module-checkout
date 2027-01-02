<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use KramKit\Checkout\Api\DirectPaymentInterface;

/** Explicitly registered on-site methods extend the store allowlist without changing its defaults. */
class DirectMethods
{
    public const BUILT_IN = ['checkmo', 'banktransfer', 'cashondelivery', 'purchaseorder', 'free'];

    /**
     * @param array<string,DirectPaymentInterface> $providers
     */
    public function __construct(private readonly array $providers = [])
    {
        foreach ($providers as $code => $provider) {
            if (!is_string($code) || !preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $code)
                || in_array($code, self::BUILT_IN, true) || !$provider instanceof DirectPaymentInterface
            ) {
                throw new \InvalidArgumentException('Invalid direct checkout payment provider.');
            }
        }
    }

    /**
     * Return custom codes only.
     *
     * @return string[]
     */
    public function codes(): array
    {
        return array_keys($this->providers);
    }

    /**
     * Resolve only the exact code registered by the merchant's installed extension.
     *
     * @param string $code
     * @return DirectPaymentInterface|null
     */
    public function get(string $code): ?DirectPaymentInterface
    {
        return $this->providers[$code] ?? null;
    }
}
