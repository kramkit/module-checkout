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
        self::assertSame([], $pickup->choices($quote, '', true));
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
        self::assertNull($pickup->verify($quote));
        self::assertSame('', $pickup->selected($quote));
    }

    public function testDeliverySkipsInventoryUntilPickupIsRequestedOrAlreadySelected(): void
    {
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn(true);
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn(true);
        $quote = $this->createStub(Quote::class);
        $location = $this->createStub(PickupLocationInterface::class);
        $location->method('getPickupLocationCode')->willReturn('shop');
        $location->method('getName')->willReturn('Local store');
        $search = $this->createMock(PickupSearch::class);
        $search->expects(self::exactly(2))->method('find')->with($quote)->willReturn([], [$location]);
        $pickup = new Pickup($config, $modules, $search, $this->createStub(AddressExtensionFactory::class));
        self::assertNull($pickup->choices($quote, '', false));
        self::assertSame([], $pickup->choices($quote, '', true));
        self::assertSame(['shop' => 'Local store'], $pickup->choices($quote, 'shop', false));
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

    public function testConfirmationUsesOnlyTheRevalidatedLocation(): void
    {
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn(true);
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn(true);
        $location = $this->createStub(PickupLocationInterface::class);
        $location->method('getPickupLocationCode')->willReturn('shop-1');
        $location->method('getName')->willReturn('Main shop');
        $address = $this->createStub(Address::class);
        $address->method('getShippingMethod')->willReturn('instore_pickup');
        foreach (['getCountryId' => 'FR', 'getCity' => 'Paris', 'getPostcode' => '75001'] as $method => $value) {
            $location->method($method)->willReturn($value);
            $address->method($method)->willReturn($value);
        }
        $location->method('getStreet')->willReturn("1 Rue du Marché
Suite 2");
        $address->method('getStreet')->willReturn(['1 Rue du Marché', 'Suite 2'], ['Old address']);
        $quote = $this->createStub(Quote::class);
        $quote->method('getShippingAddress')->willReturn($address);
        $search = $this->createStub(PickupSearch::class);
        $search->method('find')->willReturn([$location]);
        $pickup = $this->getMockBuilder(Pickup::class)
            ->setConstructorArgs([$config, $modules, $search, $this->createStub(AddressExtensionFactory::class)])
            ->onlyMethods(['selected'])->getMock();
        $pickup->expects(self::exactly(2))->method('selected')->willReturn('shop-1');
        self::assertSame("Main shop, 1 Rue du Marché
Suite 2, Paris, 75001", $pickup->verify($quote));
        $this->expectException(LocalizedException::class);
        $pickup->verify($quote);
    }

    public function testDisabledIntegrationRejectsLocation(): void
    {
        $this->expectException(LocalizedException::class);
        $this->disabled()->prepare($this->createStub(Quote::class), $this->createStub(Address::class), 'foreign');
    }
}
