<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\AddressForm;
use Magento\Customer\Api\AddressMetadataInterface;
use Magento\Customer\Api\Data\AttributeMetadataInterface;
use Magento\Directory\Helper\Data;
use Magento\Directory\Model\AllowedCountries;
use Magento\Directory\Model\ResourceModel\Country\Collection as Countries;
use Magento\Directory\Model\ResourceModel\Country\CollectionFactory as CountriesFactory;
use Magento\Directory\Model\ResourceModel\Region\Collection as Regions;
use Magento\Directory\Model\ResourceModel\Region\CollectionFactory as RegionsFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

class AddressFormTest extends TestCase
{
    private function form(?Countries $countries = null, array $codes = ['GB']): AddressForm
    {
        $attribute = $this->createStub(AttributeMetadataInterface::class);
        $attribute->method('getStoreLabel')->willReturn('Address field');
        $attribute->method('isRequired')->willReturn(true);
        $attribute->method('isVisible')->willReturn(false);
        $attribute->method('getValidationRules')->willReturn([]);
        $metadata = $this->createStub(AddressMetadataInterface::class);
        $optional = $this->createStub(AttributeMetadataInterface::class);
        $optional->method('isRequired')->willReturn(false);
        $optional->method('isVisible')->willReturn(false);
        $metadata->method('getAttributeMetadata')->willReturnCallback(
            static fn ($field) => in_array($field, ['prefix', 'suffix', 'middlename', 'fax', 'vat_id'], true)
                ? $optional : $attribute
        );
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn('2');
        $allowed = $this->createStub(AllowedCountries::class);
        $allowed->method('getAllowedCountries')->willReturn($codes);
        $countries ??= $this->createStub(Countries::class);
        $countries->method('toOptionArray')->willReturn([
            ['value' => 'GB', 'label' => 'United Kingdom'],
            ['value' => 'US', 'label' => 'United States'],
        ]);
        $countryFactory = $this->createStub(CountriesFactory::class);
        $countryFactory->method('create')->willReturn($countries);
        $regions = $this->createStub(Regions::class);
        $regions->method('addCountryFilter')->willReturnSelf();
        $regions->method('getIterator')->willReturn(new \ArrayIterator([]));
        $regionFactory = $this->createStub(RegionsFactory::class);
        $regionFactory->method('create')->willReturn($regions);
        $directory = $this->createStub(Data::class);
        $directory->method('getCountriesWithStatesRequired')->willReturn([]);
        $directory->method('getCountriesWithOptionalZip')->willReturn(['GB']);
        return new AddressForm($metadata, $config, $allowed, $countryFactory, $regionFactory, $directory);
    }

    public function testNormalizesUnicodeAndDiscardsUnlistedFields(): void
    {
        $result = $this->form()->normalize([
            'firstname' => ' Zoë ', 'lastname' => '李', 'company' => 'Shop', 'street' => [' Main 1 '],
            'city' => 'Paris', 'country_id' => 'GB', 'telephone' => '123', 'email' => 'x@example.org',
            'region' => '', 'postcode' => '', 'customer_address_id' => 42,
        ]);
        self::assertSame('Zoë', $result['firstname']);
        self::assertSame(['Main 1'], $result['street']);
        self::assertArrayNotHasKey('email', $result);
        self::assertArrayNotHasKey('customer_address_id', $result);
    }

    public function testOnlyAllowedCountriesAreLoadedAndTranslatedOnce(): void
    {
        $countries = $this->createMock(Countries::class);
        $countries->expects(self::once())->method('addFieldToFilter')->with('country_id', ['in' => ['GB']]);
        $form = $this->form($countries);
        self::assertSame(['GB' => 'United Kingdom'], $form->countries());
        self::assertSame(['GB' => 'United Kingdom'], $form->countries());
    }

    public function testEmptyAllowlistDoesNotLoadTheCountryDirectory(): void
    {
        $countries = $this->createMock(Countries::class);
        $countries->expects(self::never())->method('toOptionArray');
        self::assertSame([], $this->form($countries, [])->countries());
    }

    public function testRejectsCountryOutsideAllowedList(): void
    {
        $this->expectException(LocalizedException::class);
        $this->form()->normalize(['country_id' => 'US']);
    }
}
