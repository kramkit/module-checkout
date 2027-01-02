<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use KramKit\Checkout\Model\AddressLookup\Settings;
use Magento\Directory\Model\ResourceModel\Region\CollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\ScopeInterface;

class PostalDirectory
{
    private const PATH = 'kramkit_checkout/general/postal_directory';

    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly AddressForm $form,
        private readonly CollectionFactory $regions,
        private readonly Settings $lookup
    ) {
    }

    public function enabled(): bool
    {
        return $this->localEnabled() || $this->streetEnabled();
    }

    public function localEnabled(): bool
    {
        return trim((string)$this->config->getValue(self::PATH, ScopeInterface::SCOPE_STORE)) !== '';
    }

    public function streetEnabled(): bool
    {
        return $this->lookup->enabled();
    }

    public function validate(string $data): void
    {
        if (strlen($data) > 65535) {
            throw new LocalizedException(__('Limit the local postcode directory to 65,535 bytes.'));
        }
        $codes = [];
        foreach (preg_split('/\R/u', $data) ?: [] as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            [$country, $postcode, $city, $region] = array_pad($parts, 4, '');
            if (count($parts) > 4 || !preg_match('/^[A-Z]{2}$/D', $country)
                || mb_strlen($postcode) < 2 || mb_strlen($postcode) > 32
                || $city === '' || mb_strlen($city) > 255 || strip_tags($line) !== $line) {
                throw new LocalizedException(__('Check the country, postcode and city on line %1.', $index + 1));
            }
            if ($region !== '') {
                $codes[$country] ??= $this->regionCodes($country);
                if (!isset($codes[$country][$region])) {
                    throw new LocalizedException(__('Use the Magento region code for %1 on line %2.', $country, $index + 1));
                }
            }
        }
    }

    private function regionCodes(string $country): array
    {
        $codes = [];
        foreach ($this->regions->create()->addCountryFilter($country) as $region) {
            $codes[(string)$region->getCode()] = (int)$region->getId();
        }
        return $codes;
    }

    public function suggest(string $country, string $prefix): array
    {
        $prefix = trim($prefix);
        if (strlen($prefix) > 128 || !mb_check_encoding($prefix, 'UTF-8') || mb_strlen($prefix) < 2
            || mb_strlen($prefix) > 32 || !isset($this->form->countries()[$country])) {
            return [];
        }
        $codes = null;
        $result = [];
        $data = (string)$this->config->getValue(self::PATH, ScopeInterface::SCOPE_STORE);
        foreach (preg_split('/\R/u', $data) ?: [] as $line) {
            $parts = array_map('trim', explode('|', $line));
            if (count($parts) < 3 || count($parts) > 4) {
                continue;
            }
            [$rowCountry, $postcode, $city] = $parts;
            $code = $parts[3] ?? '';
            if ($rowCountry !== $country || $city === '' || mb_strlen($city) > 255 || mb_strlen($postcode) > 32
                || mb_stripos($postcode, $prefix) !== 0) {
                continue;
            }
            if ($code !== '') {
                $codes ??= $this->regionCodes($country);
                if (!isset($codes[$code])) {
                    continue;
                }
            }
            $result[$line] = ['postcode' => $postcode, 'city' => $city, 'region_id' => $code === '' ? '' : (string)$codes[$code]];
            if (count($result) >= 10) {
                break;
            }
        }
        return array_values($result);
    }
}
