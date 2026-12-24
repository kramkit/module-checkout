<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Api\ApprovalContinuationInterface;
use KramKit\Checkout\Api\CartEligibilityInterface;
use KramKit\Checkout\Api\InteractivePaymentInterface;
use KramKit\Checkout\Api\PaymentContinuationInterface;
use KramKit\Checkout\Api\PaymentSetupInterface;
use KramKit\Checkout\Api\PreOrderHandoffInterface;
use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\HostedMethods;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class PaymentIntegrationTest extends TestCase
{
    public function testEntrySkipsHostedCatalogWhenADirectMethodQualifies(): void
    {
        $registry = $this->createMock(HostedMethods::class);
        $registry->expects(self::never())->method('labels');
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn('hosted,free,checkmo');
        $config->method('isSetFlag')->willReturn(true);
        self::assertTrue((new Config($config, $registry))->hasActivePayment(7, false));
    }

    public function testEntrySkipsFreeForPaidCartsAndStopsAtFirstUsableProvider(): void
    {
        $registry = $this->createMock(HostedMethods::class);
        $registry->expects(self::once())->method('labels')->willReturn(['a' => 'First', 'b' => 'Second']);
        $registry->expects(self::once())->method('available')->with('a', 7)->willReturn(true);
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn('missing,free,a,b');
        $config->method('isSetFlag')->willReturn(true);
        $merchant = new Config($config, $registry);
        self::assertTrue($merchant->hasActivePayment(7, true));
        self::assertTrue($merchant->hasActivePayment(7, false));
    }

    public function testApprovalCannotBypassTheProviderPage(): void
    {
        $adapter = $this->createStub(InteractivePaymentInterface::class);
        $adapter->method('labels')->willReturn(['card' => 'Card']);
        $adapter->method('available')->willReturn(true);
        $adapter->method('supports')->willReturn(true);
        $registry = new HostedMethods([], [$adapter]);
        $quote = $this->createStub(Quote::class);
        self::assertSame('approval', $registry->flow('card'));
        self::assertSame($adapter, $registry->interactive('card'));
        self::assertFalse($registry->beforeOrder('card'));
        self::assertNull($registry->afterApproval($quote, 'card'));
        $this->expectException(LocalizedException::class);
        $registry->prepare($quote, 'card');
    }

    public function testOnlyLocalContinuationsAreAllowedAfterApproval(): void
    {
        $adapter = $this->createStub(ApprovalContinuationInterface::class);
        $adapter->method('labels')->willReturn(['card' => 'Card']);
        $adapter->method('continuation')->willReturn(['route' => 'https://example.invalid/pay', 'params' => []]);
        $this->expectException(LocalizedException::class);
        (new HostedMethods([], [$adapter]))->afterApproval($this->createStub(Quote::class), 'card');
    }

    public function testReadinessExplainsLocalSetupAndNeverDisplaysAnException(): void
    {
        $adapter = $this->createMockForIntersectionOfInterfaces([
            InteractivePaymentInterface::class, PaymentSetupInterface::class,
        ]);
        $adapter->method('labels')->willReturn(['card' => 'Card', 'wallet' => 'Wallet']);
        $adapter->method('available')->willReturn(false);
        $adapter->expects(self::exactly(2))->method('setupIssue')->willReturnCallback(static function ($code) {
            if ($code === 'card') {
                return 'Check the card environment.';
            }
            throw new RuntimeException('Secret from a provider.');
        });
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn('card,wallet');
        $config->method('isSetFlag')->willReturn(true);
        $rows = (new Config($config, new HostedMethods([], [$adapter])))->paymentReadiness(7);
        self::assertSame('Check the card environment.', $rows['card']['issue']);
        self::assertSame('approval', $rows['card']['flow']);
        self::assertSame('setup', $rows['wallet']['status']);
        self::assertArrayNotHasKey('issue', $rows['wallet']);
    }

    public function testEligibilityCheckIsAppliedAgainBeforePlacement(): void
    {
        $adapter = $this->createMockForIntersectionOfInterfaces([
            PaymentContinuationInterface::class, CartEligibilityInterface::class,
        ]);
        $adapter->method('labels')->willReturn(['hosted' => 'Hosted']);
        $adapter->method('available')->willReturn(true);
        $adapter->expects(self::exactly(2))->method('supports')->willReturn(true, false);
        $adapter->expects(self::never())->method('prepare');
        $registry = new HostedMethods([], [$adapter]);
        $quote = $this->createStub(Quote::class);
        self::assertTrue($registry->eligible($quote, 'hosted'));
        $this->expectException(LocalizedException::class);
        $registry->prepare($quote, 'hosted');
    }

    public function testProviderReferencesStaySeparateFromRedirectParameters(): void
    {
        $provider = $this->createStub(PaymentContinuationInterface::class);
        $provider->method('labels')->willReturn(['hosted' => 'Hosted']);
        $provider->method('available')->willReturn(true);
        $result = ['route' => 'test/checkout/start', 'params' => [], 'additional_data' => ['redirect_token' => 'ref_A']];
        $provider->method('prepare')->willReturn($result + ['other' => 'never forward']);
        $registry = new HostedMethods([], [$provider]);
        self::assertSame($result, $registry->prepare($this->createStub(Quote::class), 'hosted'));
        self::assertFalse($registry->beforeOrder('hosted'));
    }

    public function testRejectsUnboundedOrInvalidPaymentData(): void
    {
        foreach ([null, 'bad', ['name' => []], ['_query' => 'x'], ['reference' => 'a/b'],
            ['reference' => str_repeat('a', 513)], array_fill(0, 9, 'x')] as $value) {
            $provider = $this->createStub(PaymentContinuationInterface::class);
            $provider->method('labels')->willReturn(['hosted' => 'Hosted']);
            $provider->method('available')->willReturn(true);
            $provider->method('prepare')->willReturn([
                'route' => 'test/checkout/start', 'params' => [], 'additional_data' => $value,
            ]);
            try {
                (new HostedMethods([], [$provider]))->prepare($this->createStub(Quote::class), 'hosted');
                self::fail('Invalid data reached the payment object.');
            } catch (LocalizedException $error) {
                self::assertSame('Invalid payment reference data.', $error->getMessage());
            }
        }
    }

    public function testProviderOwnedOrderCanOnlyPrepareALocalAction(): void
    {
        $provider = $this->createStub(PreOrderHandoffInterface::class);
        $provider->method('labels')->willReturn(['before' => 'Before']);
        $provider->method('available')->willReturn(true);
        $provider->method('prepare')->willReturn([
            'route' => 'test/checkout/start', 'params' => [], 'additional_data' => ['reference' => 'no'],
        ]);
        $registry = new HostedMethods([], [$provider]);
        self::assertTrue($registry->beforeOrder('before'));
        $this->expectException(LocalizedException::class);
        $registry->prepare($this->createStub(Quote::class), 'before');
    }

    public function testLocalDiagnosticsIncludeMissingAndFailingProvidersWithoutSecrets(): void
    {
        $broken = $this->createStub(PaymentContinuationInterface::class);
        $broken->method('labels')->willThrowException(new RuntimeException('provider exception'));
        $provider = $this->createStub(PaymentContinuationInterface::class);
        $provider->method('labels')->willReturn(['offline' => 'Unavailable']);
        $provider->method('available')->willThrowException(new RuntimeException('private configuration'));
        $registry = new HostedMethods([
            'express' => ['label' => 'Express', 'route' => 'gateway/start/order'],
        ], [$broken, $provider]);
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn('offline,express,missing,checkmo');
        $config->method('isSetFlag')->willReturnCallback(static fn ($path, $scope, $store) =>
            $store === 12 && $path !== 'payment/checkmo/active');
        $merchant = new Config($config, $registry);
        $states = $merchant->paymentReadiness(12);
        self::assertSame('setup', $states['offline']['status']);
        self::assertSame('missing', $states['missing']['status']);
        self::assertSame('disabled', $states['checkmo']['status']);
        self::assertSame('before', $states['express']['flow']);
        self::assertSame('ready', $states['express']['status']);
        self::assertFalse($states['free']['selected']);
        self::assertSame(['express'], $merchant->activePayments(12));
        self::assertStringNotContainsString('private', json_encode($states));
    }
}
