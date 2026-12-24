<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\Pickup;
use KramKit\Checkout\Model\PickupSearch;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager;
use Magento\InventoryInStorePickupApi\Api\Data\PickupLocationInterface;
use Magento\Quote\Api\Data\AddressExtensionFactory;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use PHPUnit\Framework\TestCase;

class PickupTest extends TestCase
{
    private function disabled(): Pickup
    {
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn(false);
        return new Pickup(
            $this->createStub(ScopeConfigInterface::class), $modules,
            $this->createStub(PickupSearch::class),
            $this->createStub(AddressExtensionFactory::class)
        );
    }

    public function testDisabledIntegrationReturnsNoLocations(): void
    {
        $pickup = $this->disabled();
        $quote = $this->createStub(Quote::class);
        self::assertFalse($pickup->enabled($quote));
        self::assertSame([], $pickup->locations($quote));
        self::assertSame('', $pickup->selected($quote));
    }

    public function testUnavailablePickupMethodIsRejectedBeforePlacement(): void
    {
        $address = $this->createStub(Address::class);
        $address->method('getShippingMethod')->willReturn('instore_pickup');
        $address->method('getExtensionAttributes')->willReturn(null);
        $quote = $this->createStub(Quote::class);
        $quote->method('getShippingAddress')->willReturn($address);
        $this->expectException(LocalizedException::class);
        $this->disabled()->verify($quote);
    }

    public function testOrdinaryDeliveryNeedsNoPickupValidation(): void
    {
        $address = $this->createStub(Address::class);
        $address->method('getShippingMethod')->willReturn('flatrate_flatrate');
        $address->method('getExtensionAttributes')->willReturn(null);
        $quote = $this->createStub(Quote::class);
        $quote->method('getShippingAddress')->willReturn($address);
        $pickup = $this->disabled();
        $pickup->verify($quote);
        self::assertSame('', $pickup->selected($quote));
    }

    public function testEnabledLocationsComeFromSearchResults(): void
    {
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn(true);
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn(true);
        $location = $this->createStub(PickupLocationInterface::class);
        $location->method('getPickupLocationCode')->willReturn('shop-1');
        $location->method('getName')->willReturn('Main shop');
        $location->method('getCity')->willReturn('Paris');
        $search = $this->createStub(PickupSearch::class);
        $search->method('find')->willReturn([$location]);
        $pickup = new Pickup($config, $modules, $search, $this->createStub(AddressExtensionFactory::class));
        self::assertSame(['shop-1' => 'Main shop, Paris'], $pickup->locations($this->createStub(Quote::class)));
    }

    public function testDisabledIntegrationRejectsLocation(): void
    {
        $this->expectException(LocalizedException::class);
        $this->disabled()->prepare($this->createStub(Quote::class), $this->createStub(Address::class), 'foreign');
    }
}
