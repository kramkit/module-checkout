<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\Delivery;
use KramKit\Checkout\Model\Pickup;
use KramKit\Checkout\Model\Review;
use Magento\Checkout\Api\Data\PaymentDetailsInterface;
use Magento\Checkout\Api\Data\ShippingInformationInterface;
use Magento\Checkout\Api\Data\ShippingInformationInterfaceFactory;
use Magento\Checkout\Api\ShippingInformationManagementInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Model\MethodInterface;
use Magento\Quote\Api\BillingAddressManagementInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\PaymentMethodInterface;
use Magento\Quote\Api\Data\ShippingMethodInterface;
use Magento\Quote\Api\Data\TotalsInterface;
use Magento\Quote\Api\ShipmentEstimationInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Tax\Helper\Data as Tax;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DeliveryTest extends TestCase
{
    private Quote $quote;
    private Address $address;
    private PaymentDetailsInterface $details;

    protected function setUp(): void
    {
        $this->address = $this->createStub(Address::class);
        $this->quote = $this->createStub(Quote::class);
        $this->quote->method('getId')->willReturn(42);
        $this->quote->method('getShippingAddress')->willReturn($this->address);
        $this->quote->method('__call')->willReturnCallback(static fn ($name) => match ($name) {
            'getGrandTotal' => '22.5000',
            'getBaseGrandTotal' => '25.0000',
            'getQuoteCurrencyCode' => 'EUR',
            default => null,
        });
        $this->details = $this->createStub(PaymentDetailsInterface::class);
    }

    private function rate(string $code, float $price, bool $available = true): ShippingMethodInterface
    {
        $rate = $this->createStub(ShippingMethodInterface::class);
        $rate->method('getAvailable')->willReturn($available);
        $rate->method('getCarrierCode')->willReturn($code === 'pickup' ? 'instore' : 'carrier');
        $rate->method('getMethodCode')->willReturn($code);
        $rate->method('getPriceExclTax')->willReturn($price);
        $rate->method('getPriceInclTax')->willReturn($price * 1.2);
        return $rate;
    }

    private function delivery(array $rates, ?bool $includeTax, bool $expectSave = true): Delivery
    {
        $tax = $this->createMock(Tax::class);
        $tax->expects($includeTax === null ? self::never() : self::once())
            ->method('displayShippingPriceIncludingTax')->willReturn((bool)$includeTax);
        $estimator = $this->createStub(ShipmentEstimationInterface::class);
        $estimator->method('estimateByExtendedAddress')->willReturn($rates);
        $info = $this->createStub(ShippingInformationInterface::class);
        foreach (['setShippingAddress', 'setBillingAddress', 'setShippingCarrierCode', 'setShippingMethodCode'] as $setter) {
            $info->method($setter)->willReturnSelf();
        }
        $factory = $this->createStub(ShippingInformationInterfaceFactory::class);
        $factory->method('create')->willReturn($info);
        $shipping = $this->createMock(ShippingInformationManagementInterface::class);
        $shipping->expects($expectSave ? self::once() : self::never())
            ->method('saveAddressInformation')->willReturn($this->details);
        $carts = $this->createStub(CartRepositoryInterface::class);
        $carts->method('getActive')->willReturn($this->quote);
        $config = $this->createStub(Config::class);
        $config->method('defaultShipping')->willReturn('lowest');
        return new Delivery(
            $estimator,
            $factory,
            $shipping,
            $this->createStub(BillingAddressManagementInterface::class),
            $tax,
            $carts,
            $this->createStub(Pickup::class),
            $config
        );
    }

    private function totals(float $grand = 22.5, float $base = 25, string $currency = 'EUR'): TotalsInterface
    {
        $totals = $this->createStub(TotalsInterface::class);
        $totals->method('getGrandTotal')->willReturn($grand);
        $totals->method('getBaseGrandTotal')->willReturn($base);
        $totals->method('getQuoteCurrencyCode')->willReturn($currency);
        return $totals;
    }

    #[DataProvider('prices')]
    public function testRatesUseOneTaxSettingAndReturnCurrentMethods(bool $tax, array $prices): void
    {
        $methods = [$this->createStub(MethodInterface::class)];
        $this->details->method('getTotals')->willReturn($this->totals());
        $this->details->method('getPaymentMethods')->willReturn($methods);
        $delivery = $this->delivery([
            $this->rate('hidden', 1, false), $this->rate('fast', 10), $this->rate('standard', 5),
        ], $tax);
        [$saved, $rates, $available] = $delivery->save($this->quote, $this->address, $this->address, '');
        self::assertSame($this->quote, $saved);
        self::assertSame(['carrier_standard', 'carrier_fast'], array_keys($rates));
        self::assertSame($prices, array_column($rates, 'price'));
        self::assertSame($methods, $available);
    }

    public static function prices(): array
    {
        return [[true, [6.0, 12.0]], [false, [5.0, 10.0]]];
    }

    #[DataProvider('paymentUpdates')]
    public function testPaymentUpdatesOnlyReuseAnUnchangedShipment(
        string $previous,
        float $price,
        bool $matches,
        string $pickup,
        bool $save
    ): void {
        $this->address->method('getShippingMethod')->willReturn($previous);
        $method = $pickup === '' ? 'standard' : 'pickup';
        $carrier = $pickup === '' ? 'carrier' : 'instore';
        $choice = $carrier . '_' . $method;
        $review = $this->createStub(Review::class);
        $review->method('rates')->willReturn([
            $choice => ['carrier' => $carrier, 'method' => $method, 'title' => '', 'price' => 5.0],
        ]);
        $review->method('matchesCart')->willReturn($matches);
        $delivery = $this->delivery([$this->rate($method, $price)], false, $save);
        [$saved, $rates, $methods] = $delivery->save(
            $this->quote,
            $this->address,
            $this->address,
            $choice,
            $pickup,
            $review
        );
        self::assertSame($this->quote, $saved);
        self::assertSame($price, $rates[$choice]['price']);
        self::assertNull($methods);
    }

    public static function paymentUpdates(): array
    {
        return [
            'unchanged' => ['carrier_standard', 5.0, true, '', false],
            'new rate' => ['carrier_standard', 6.0, true, '', true],
            'different method' => ['carrier_other', 5.0, true, '', true],
            'changed quote' => ['carrier_standard', 5.0, false, '', true],
            'pickup' => ['instore_pickup', 5.0, true, 'store', true],
        ];
    }

    public function testNoEligibleRatesDoNotReadTaxConfiguration(): void
    {
        $delivery = $this->delivery([$this->rate('hidden', 1, false)], null, false);
        $this->expectException(LocalizedException::class);
        $delivery->save($this->quote, $this->address, $this->address, '');
    }

    public function testBillingOnlyDoesNotSupplyPaymentMethods(): void
    {
        [, $rates, $methods] = $this->delivery([], null, false)->save($this->quote, $this->address, null, '');
        self::assertSame([], $rates);
        self::assertNull($methods);
    }

    #[DataProvider('fallbacks')]
    public function testIncompleteOrChangedResultsRequireFreshLookup(string $case): void
    {
        $this->details->method('getTotals')->willReturn(match ($case) {
            'missing' => null,
            'total' => $this->totals(20),
            'base' => $this->totals(base: 24),
            'currency' => $this->totals(currency: 'USD'),
            default => $this->totals(),
        });
        $this->details->method('getPaymentMethods')->willReturn(match ($case) {
            'summary' => [$this->createStub(PaymentMethodInterface::class)],
            'absent' => null,
            default => [$this->createStub(MethodInterface::class)],
        });
        $delivery = $this->delivery([$this->rate('standard', 5)], false);
        [, , $methods] = $delivery->save($this->quote, $this->address, $this->address, '');
        self::assertNull($methods);
    }

    public static function fallbacks(): array
    {
        return [['missing'], ['total'], ['base'], ['currency'], ['summary'], ['absent']];
    }
}
