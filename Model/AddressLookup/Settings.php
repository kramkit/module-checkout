<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model\AddressLookup;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;

class Settings
{
    private const PATH = 'kramkit_checkout/experience/';

    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    public function provider(): string
    {
        $provider = $this->config->getValue(self::PATH . 'address_provider', ScopeInterface::SCOPE_STORE);
        return in_array($provider, ['google', 'loqate'], true) ? $provider : '';
    }

    public function credential(string $provider): string
    {
        $field = match ($provider) {
            'google' => 'google_places_key',
            'loqate' => 'loqate_key',
            default => '',
        };
        if ($field === '') {
            return '';
        }

        $stored = (string)$this->config->getValue(self::PATH . $field, ScopeInterface::SCOPE_STORE);
        if ($stored === '') {
            return '';
        }
        try {
            $key = trim($this->encryptor->decrypt($stored));
        } catch (\Exception) {
            return '';
        }
        return preg_match('/^[A-Za-z0-9_-]{10,200}$/D', $key) ? $key : '';
    }

    public function enabled(): bool
    {
        return $this->credential($this->provider()) !== '';
    }
}
