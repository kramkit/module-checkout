<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class AddressDesign
{
    public const FIELDS = [
        'prefix', 'firstname', 'middlename', 'lastname', 'suffix', 'company', 'vat_id', 'country_id',
        'street', 'city', 'region', 'postcode', 'telephone', 'fax',
    ];
    private const WIDE = ['company', 'vat_id', 'country_id', 'street'];

    public function __construct(private readonly ScopeConfigInterface $config)
    {
    }

    public function layout(): array
    {
        return $this->normalize((string)$this->config->getValue(
            'kramkit_checkout/general/address_design',
            ScopeInterface::SCOPE_STORE
        ));
    }

    public function normalize(string $json): array
    {
        $data = strlen($json) <= 4096 ? json_decode($json, true) : null;
        $result = [];
        if (is_array($data)) {
            foreach ($data as $item) {
                if (!is_array($item) || !isset($item['code']) || !is_string($item['code'])
                    || !in_array($item['code'], self::FIELDS, true) || isset($result[$item['code']])
                ) {
                    continue;
                }
                $width = $item['width'] ?? null;
                $result[$item['code']] = in_array($width, ['full', 'half'], true)
                    ? $width : (in_array($item['code'], self::WIDE, true) ? 'full' : 'half');
            }
        }
        foreach (self::FIELDS as $code) {
            if (!isset($result[$code])) {
                $result[$code] = in_array($code, self::WIDE, true) ? 'full' : 'half';
            }
        }
        return $result;
    }
}
