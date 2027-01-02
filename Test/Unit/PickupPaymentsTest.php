<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Api\InteractivePaymentInterface;
use KramKit\Checkout\Api\PaymentContinuationInterface;
use KramKit\Checkout\Api\PreOrderHandoffInterface;
use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\DateConfirmation;
use KramKit\Checkout\Model\HostedMethods;
use KramKit\Checkout\Model\OrderFields;
use KramKit\Checkout\Model\OrderRecovery;
use KramKit\Checkout\Model\Payment;
use KramKit\Checkout\Model\Review;
use KramKit\Checkout\Model\Source\PickupPayments;
use Magento\Checkout\Api\AgreementsValidatorInterface;
use Magento\Checkout\Api\GuestPaymentInformationManagementInterface;
use Magento\Checkout\Api\PaymentInformationManagementInterface;
use Magento\Checkout\Api\PaymentProcessingRateLimiterInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Model\MethodInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\PaymentExtensionFactory;
use Magento\Quote\Api\Data\PaymentInterfaceFactory;
use Magento\Quote\Api\PaymentMethodManagementInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteIdToMaskedQuoteIdInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\TestCase;

class PickupPaymentsTest extends TestCase
{
    private HostedMethods $registry;
    private Config $config;
    private array $selected = [];

    protected function setUp(): void
    {
        $after = $this->createStub(PaymentContinuationInterface::class);
        $after->method('available')->willReturn(true);
        $after->method('labels')->willReturn([
            'bank' => 'Bank',
            'wallet' => 'Wallet',
            'other' => 'Other',
            'checkmo' => 'Duplicate direct method',
        ]);
        $before = $this->createStub(PreOrderHandoffInterface::class);
        $before->method('labels')->willReturn(['express' => 'Express']);
        $approval = $this->createStub(InteractivePaymentInterface::class);
        $approval->method('labels')->willReturn(['card' => 'Card']);
        $this->registry = new HostedMethods(
            ['route' => ['route' => 'payment/provider/start', 'label' => 'Redirect']],
            [$after, $before, $approval]
        );
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('getValue')->willReturnCallback(function ($path, $scope, $store) {
            self::assertSame(ScopeInterface::SCOPE_STORE, $scope);
            return match ($path) {
                'kramkit_checkout/general/allowed_payments' => 'checkmo,bank,wallet,route,express,card',
                'kramkit_checkout/general/default_payment' => '',
                'kramkit_checkout/general/pickup_hosted_payments' => $this->selected[$store] ?? null,
            };
        });
        $this->config = new Config($scope, $this->registry);
    }

    public function testExistingStoreKeepsDirectMethodsOnlyForPickup(): void
    {
        self::assertSame(['checkmo'], $this->config->allowedPickupPayments(1));
        self::assertContains('express', $this->config->allowedPayments(1));
        self::assertContains('bank', $this->config->allowedPayments(1));
    }

    public function testStoreSelectionIsAnIntersectionAndCanBeRevoked(): void
    {
        $this->selected[1] = ' bank,bank,other,missing';
        $this->selected[2] = 'wallet';
        self::assertSame(['checkmo', 'bank'], $this->config->allowedPickupPayments(1));
        self::assertSame(['checkmo', 'wallet'], $this->config->allowedPickupPayments(2));
        $this->selected[1] = '';
        self::assertSame(['checkmo'], $this->config->allowedPickupPayments(1));
    }

    public function testImportedConfigurationCannotEnableAnEarlierHandoff(): void
    {
        $this->selected[1] = 'card,express,route';
        self::assertSame(['checkmo'], $this->config->allowedPickupPayments(1));
    }

    private function pickupQuote(string $code): Quote
    {
        $address = $this->createStub(Quote\Address::class);
        $address->method('getShippingMethod')->willReturn('instore_pickup');
        $selected = $this->createStub(Quote\Payment::class);
        $selected->method('getMethod')->willReturn($code);
        $quote = $this->createStub(Quote::class);
        $quote->method('getId')->willReturn(42);
        $quote->method('validateMinimumAmount')->willReturn(true);
        $quote->method('getStoreId')->willReturn(1);
        $quote->method('getShippingAddress')->willReturn($address);
        $quote->method('getPayment')->willReturn($selected);
        $quote->method('__call')->willReturnCallback(static fn ($name) => match ($name) {
            'getGrandTotal' => 15,
            'setTotalsCollectedFlag' => $quote,
            default => null,
        });
        return $quote;
    }

    private function payment(PaymentMethodManagementInterface $methods, Quote $quote): Payment
    {
        $carts = $this->createStub(CartRepositoryInterface::class);
        $carts->method('getActive')->willReturn($quote);
        return new Payment(
            $this->config,
            $carts,
            $methods,
            $this->createStub(PaymentInterfaceFactory::class),
            $this->createStub(PaymentExtensionFactory::class),
            $this->createStub(QuoteIdToMaskedQuoteIdInterface::class),
            $this->createStub(PaymentInformationManagementInterface::class),
            $this->createStub(GuestPaymentInformationManagementInterface::class),
            $this->createStub(AgreementsValidatorInterface::class),
            $this->registry,
            $this->createStub(OrderFields::class),
            $this->createStub(PaymentProcessingRateLimiterInterface::class),
            $this->createStub(Review::class),
            $this->createStub(DateConfirmation::class),
            $this->createStub(OrderRecovery::class)
        );
    }

    public function testShippingMethodsAreReusedOnceAndPlacementChecksPermissionAgain(): void
    {
        $this->selected[1] = 'bank';
        $quote = $this->pickupQuote('bank');
        $method = $this->createStub(MethodInterface::class);
        $method->method('getCode')->willReturn('bank');
        $excluded = $this->createStub(MethodInterface::class);
        $excluded->method('getCode')->willReturn('wallet');
        $methods = $this->createMock(PaymentMethodManagementInterface::class);
        $unselected = $this->createMock(MethodInterface::class);
        $unselected->method('getCode')->willReturn('checkmo');
        $unselected->expects(self::never())->method('getConfigData');
        $methods->expects(self::once())->method('getList')->with(42)->willReturn([$unselected, $method]);
        $payment = $this->payment($methods, $quote);
        [, $options] = $payment->select($quote, 'bank', [$method, $excluded]);
        self::assertSame(['bank'], array_keys($options));
        $this->selected[1] = '';
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('This payment method is no longer available.');
        $payment->place($quote, [], '', []);
    }

    public function testPaymentChangeRechecksAvailabilityAfterRecalculation(): void
    {
        $this->selected[1] = 'bank';
        $quote = $this->pickupQuote('checkmo');
        $method = $this->createStub(MethodInterface::class);
        $method->method('getCode')->willReturn('bank');
        $methods = $this->createMock(PaymentMethodManagementInterface::class);
        $methods->expects(self::once())->method('getList')->with(42)->willReturn([]);
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Check your cart and choose an available payment method.');
        $this->payment($methods, $quote)->select($quote, 'bank', [$method]);
    }

    public function testEmptyShippingListCannotBeReplacedByAnotherLookup(): void
    {
        $quote = $this->pickupQuote('checkmo');
        $methods = $this->createMock(PaymentMethodManagementInterface::class);
        $methods->expects(self::never())->method('getList');
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Use standard checkout');
        $this->payment($methods, $quote)->select($quote, 'checkmo', []);
    }

    public function testAdminOnlyListsInstalledPostOrderMethods(): void
    {
        $source = new PickupPayments($this->registry, $this->config);
        self::assertSame(['bank', 'wallet', 'other'], array_column($source->toOptionArray(), 'value'));
    }
}
