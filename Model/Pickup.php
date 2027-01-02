<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager;
use Magento\InventoryInStorePickupApi\Api\Data\PickupLocationInterface;
use Magento\Quote\Api\Data\AddressExtensionFactory;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Store\Model\ScopeInterface;

class Pickup
{
    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly Manager $modules,
        private readonly PickupSearch $search,
        private readonly AddressExtensionFactory $addressExtensions
    ) {
    }

    public function enabled(Quote $quote): bool
    {
        return !$quote->isVirtual()
            && $this->modules->isEnabled('Magento_InventoryInStorePickup')
            && $this->modules->isEnabled('Magento_InventoryInStorePickupQuote')
            && $this->modules->isEnabled('Magento_InventoryInStorePickupShipping')
            && $this->config->isSetFlag('carriers/instore/active', ScopeInterface::SCOPE_STORE, $quote->getStoreId());
    }

    /** Null offers a lookup. An empty list means that no location can be selected. */
    public function choices(Quote $quote, string $selected, bool $requested): ?array
    {
        if (!$this->enabled($quote)) {
            return [];
        }
        return $requested || $selected !== '' ? $this->locations($quote) : null;
    }

    public function locations(Quote $quote): array
    {
        $result = [];
        foreach ($this->find($quote) as $location) {
            $result[$location->getPickupLocationCode()] = $this->label($location);
        }
        return $result;
    }

    public function prepare(Quote $quote, Address $address, string $code): Address
    {
        if ($code !== '') {
            foreach ($this->find($quote) as $location) {
                if ($location->getPickupLocationCode() !== $code) {
                    continue;
                }
                $address->setCountryId($location->getCountryId());
                $address->setRegionId($location->getRegionId());
                $address->setRegion($location->getRegion());
                $address->setCity($location->getCity());
                $address->setStreet(preg_split('/\r\n|\r|\n/', (string)$location->getStreet()));
                $address->setPostcode($location->getPostcode());
                $address->setCustomerAddressId(null);
                $address->setSaveInAddressBook(0);
                $address->setSameAsBilling(0);
                $extension = $address->getExtensionAttributes() ?: $this->addressExtensions->create();
                $extension->setPickupLocationCode($code);
                $address->setExtensionAttributes($extension);
                return $address;
            }
        }
        throw new LocalizedException(__('Please select an available pickup location.'));
    }

    public function selected(Quote $quote): string
    {
        if ($quote->isVirtual()) {
            return '';
        }
        $extension = $quote->getShippingAddress()?->getExtensionAttributes();
        return $extension && method_exists($extension, 'getPickupLocationCode')
            ? (string)$extension->getPickupLocationCode() : '';
    }

    public function clear(Address $address): void
    {
        $extension = $address->getExtensionAttributes() ?: $this->addressExtensions->create();
        if (method_exists($extension, 'setPickupLocationCode')) {
            $extension->setPickupLocationCode(null);
            $address->setExtensionAttributes($extension);
        }
    }

    public function verify(Quote $quote): ?string
    {
        if ($quote->isVirtual()) {
            return null;
        }
        $code = $this->selected($quote);
        $pickupMethod = $quote->getShippingAddress()->getShippingMethod() === 'instore_pickup';
        if (!$pickupMethod && $code === '') {
            return null;
        }
        $address = $quote->getShippingAddress();
        if ($pickupMethod && $code !== '') {
            foreach ($this->find($quote) as $location) {
                if ($location->getPickupLocationCode() === $code
                    && $location->getCountryId() === $address->getCountryId()
                    && (int)$location->getRegionId() === (int)$address->getRegionId()
                    && $location->getCity() === $address->getCity()
                    && (string)$location->getPostcode() === (string)$address->getPostcode()
                    && preg_split('/\r\n|\r|\n/', $location->getStreet()) === $address->getStreet()) {
                    return $this->label($location);
                }
            }
        }
        throw new LocalizedException(__('The pickup location has changed. Please choose delivery again.'));
    }

    private function label(PickupLocationInterface $location): string
    {
        return implode(', ', array_filter([
            $location->getName(), $location->getStreet(), $location->getCity(), $location->getPostcode()
        ], static fn ($value) => $value !== null && $value !== ''));
    }

    private function find(Quote $quote): array
    {
        return $this->enabled($quote) ? $this->search->find($quote) : [];
    }
}
