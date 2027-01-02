<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\Customer\Api\AddressMetadataInterface;
use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Directory\Model\AllowedCountries;
use Magento\Directory\Model\ResourceModel\Country\CollectionFactory as CountryCollectionFactory;
use Magento\Directory\Model\ResourceModel\Region\CollectionFactory as RegionCollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\ScopeInterface;

class AddressForm
{
    private ?array $metadataFields = null;
    private ?array $countryOptions = null;
    private array $regionOptions = [];

    public function __construct(
        private AddressMetadataInterface $metadata,
        private ScopeConfigInterface $config,
        private AllowedCountries $allowedCountries,
        private CountryCollectionFactory $countryFactory,
        private RegionCollectionFactory $regionFactory,
        private DirectoryHelper $directory
    ) {
    }

    public function fields(): array
    {
        if ($this->metadataFields !== null) {
            return $this->metadataFields;
        }
        $result = [];
        foreach (['prefix', 'firstname', 'middlename', 'lastname', 'suffix', 'company', 'street', 'city', 'country_id', 'region', 'postcode', 'telephone', 'vat_id', 'fax'] as $code) {
            if ($code === 'vat_id' && !$this->config->isSetFlag(
                'customer/create_account/vat_frontend_visibility',
                ScopeInterface::SCOPE_STORE
            )) {
                continue;
            }
            $attribute = $this->metadata->getAttributeMetadata($code);
            if (in_array($code, ['prefix', 'middlename', 'suffix', 'vat_id', 'fax', 'company', 'telephone'], true)
                && !$attribute->isVisible() && !$attribute->isRequired()) {
                continue;
            }
            $max = 255;
            foreach ($attribute->getValidationRules() ?: [] as $rule) {
                if ($rule->getName() === 'max_text_length' && (int)$rule->getValue() > 0) {
                    $max = (int)$rule->getValue();
                }
            }
            $result[$code] = ['label' => (string)($attribute->getStoreLabel() ?: $attribute->getFrontendLabel()), 'required' => (bool)$attribute->isRequired(), 'max' => $max];
        }
        return $this->metadataFields = $result;
    }

    public function countries(): array
    {
        if ($this->countryOptions !== null) {
            return $this->countryOptions;
        }
        $allowed = $this->allowedCountries->getAllowedCountries(ScopeInterface::SCOPE_STORE);
        $result = [];
        if (!$allowed) {
            return $this->countryOptions = [];
        }
        $countries = $this->countryFactory->create();
        $countries->addFieldToFilter('country_id', ['in' => array_values($allowed)]);
        $allowed = array_fill_keys($allowed, true);
        foreach ($countries->toOptionArray(false) as $option) {
            if (is_string($option['value']) && isset($allowed[$option['value']])) {
                $result[$option['value']] = (string)$option['label'];
            }
        }
        return $this->countryOptions = $result;
    }

    public function regionsFor(string $country): array
    {
        if (!isset($this->countries()[$country])) {
            return [];
        }
        if (!isset($this->regionOptions[$country])) {
            $options = [];
            foreach ($this->regionFactory->create()->addCountryFilter($country) as $region) {
                $options[(int)$region->getId()] = (string)$region->getName();
            }
            $this->regionOptions[$country] = $options;
        }
        return $this->regionOptions[$country];
    }

    public function requiredRegions(): array
    {
        return $this->directory->getCountriesWithStatesRequired();
    }

    public function optionalPostcodes(): array
    {
        return $this->directory->getCountriesWithOptionalZip();
    }

    public function streetLines(): int
    {
        return max(1, min(4, (int)$this->config->getValue('customer/address/street_lines', ScopeInterface::SCOPE_STORE)));
    }

    public function normalize(array $input): array
    {
        $fields = $this->fields();
        $countries = $this->countries();
        $country = $input['country_id'] ?? '';
        if (!is_string($country) || !isset($countries[$country])) {
            throw new LocalizedException(__('Please select a valid country.'));
        }
        $regions = $this->regionsFor($country);
        $regionId = $input['region_id'] ?? '';
        if (!is_scalar($regionId) || ($regionId !== '' && (!ctype_digit((string)$regionId) || !isset($regions[(int)$regionId])))) {
            throw new LocalizedException(__('Please select a valid region.'));
        }
        $result = [];
        foreach ($fields as $code => $field) {
            $value = $input[$code] ?? ($code === 'street' ? [] : '');
            if ($code === 'street') {
                if (!is_array($value) || count($value) > $this->streetLines()) {
                    throw new LocalizedException(__('Please enter a valid street address.'));
                }
                $lines = [];
                foreach ($value as $line) {
                    $lines[] = $this->clean($line, $field['max'], $field['label']);
                }
                if ($field['required'] && ($lines[0] ?? '') === '') {
                    throw new LocalizedException(__('Please enter %1.', $field['label']));
                }
                $result[$code] = $lines;
                continue;
            }
            $value = $this->clean($value, $field['max'], $field['label']);
            $required = $field['required'];
            if ($code === 'postcode') {
                $required = !in_array($country, $this->optionalPostcodes(), true);
            }
            if ($code === 'region') {
                $required = in_array($country, $this->requiredRegions(), true);
            }
            if ($code === 'region' && $regionId !== '') {
                $value = $regions[(int)$regionId];
            }
            if ($code === 'region' && $regions && $regionId === '' && ($required || $value !== '')) {
                throw new LocalizedException(__('Please select a valid region.'));
            }
            if ($required && $value === '') {
                throw new LocalizedException(__('Please enter %1.', $field['label']));
            }
            $result[$code] = $value;
        }
        if ($regionId !== '') {
            $result['region_id'] = (int)$regionId;
        }
        return $result;
    }

    private function clean($value, int $max, string $label): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new LocalizedException(__('Please enter a valid value for %1.', $label));
        }
        $value = trim($value);
        if (mb_strlen($value, 'UTF-8') > $max || preg_match('/[\x00-\x1F\x7F]/u', $value)) {
            throw new LocalizedException(__('Please enter a valid value for %1.', $label));
        }
        return $value;
    }
}
