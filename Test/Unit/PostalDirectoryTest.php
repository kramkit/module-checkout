<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\AddressForm;
use KramKit\Checkout\Model\AddressLookup\Settings;
use KramKit\Checkout\Model\PostalDirectory;
use Magento\Directory\Model\ResourceModel\Region\Collection;
use Magento\Directory\Model\ResourceModel\Region\CollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;

class PostalDirectoryTest extends TestCase
{
    public function testFiltersAndLimitsDirectory(): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn("US|10001|New York\nCA|10002|Other\nUS|10003|Bad|unknown\n" . implode("\n", array_map(static fn ($n) => "US|100$n|Town", range(10, 22))));
        $form = $this->createStub(AddressForm::class);
        $form->method('countries')->willReturn(['US' => 'United States']);
        $collection = $this->createStub(Collection::class);
        $collection->method('addCountryFilter')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator([]));
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);
        $directory = new PostalDirectory($config, $form, $factory, $this->createStub(Settings::class));
        self::assertTrue($directory->enabled());
        self::assertSame([], $directory->suggest('US', '1'));
        self::assertSame([], $directory->suggest('CA', '10'));
        $results = $directory->suggest('US', '10');
        self::assertCount(10, $results);
        self::assertSame(['postcode' => '10001', 'city' => 'New York', 'region_id' => ''], $results[0]);
    }
}
