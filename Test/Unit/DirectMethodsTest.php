<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Api\DirectPaymentInterface;
use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\DirectMethods;
use KramKit\Checkout\Model\HostedMethods;
use KramKit\Checkout\Model\Source\DefaultPayment;
use KramKit\Checkout\Model\Source\Payments;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\TestCase;

class DirectMethodsTest extends TestCase
{
    public function testRegistryResolvesOnlyExactRegisteredCodesWithoutReadingBuyerPolicy(): void
    {
        $provider = $this->createMock(DirectPaymentInterface::class);
        $provider->expects(self::never())->method('label');
        $provider->expects(self::never())->method('describe');
        $provider->expects(self::never())->method('reference');
        $longCode = 'a' . str_repeat('b', 63);
        $registry = new DirectMethods(['trade_credit' => $provider, $longCode => $provider]);

        self::assertSame(['trade_credit', $longCode], $registry->codes());
        self::assertSame($provider, $registry->get('trade_credit'));
        self::assertSame($provider, $registry->get($longCode));
        foreach (['Trade_credit', ' trade_credit', 'trade_credit ', 'missing', 'checkmo'] as $code) {
            self::assertNull($registry->get($code));
        }
        self::assertSame([], (new DirectMethods())->codes());
    }

    public function testRegistryRejectsReservedUnsafeAndInvalidProviderRegistrations(): void
    {
        $provider = $this->createStub(DirectPaymentInterface::class);
        $registrations = [
            ['' => $provider],
            [0 => $provider],
            ['Trade_credit' => $provider],
            ['_trade_credit' => $provider],
            ['trade-credit' => $provider],
            ["trade_credit\n" => $provider],
            [str_repeat('a', 65) => $provider],
            ['trade_credit' => new \stdClass()],
            ['trade_credit' => null],
        ];
        foreach (DirectMethods::BUILT_IN as $code) {
            $registrations[] = [$code => $provider];
        }

        foreach ($registrations as $registration) {
            try {
                new DirectMethods($registration);
                self::fail('An invalid registration was accepted.');
            } catch (\InvalidArgumentException $error) {
                self::assertSame('Invalid direct checkout payment provider.', $error->getMessage());
            }
        }
    }

    public function testRegistrationDoesNotSelectAnExtensionOrChangeBuiltInDefaults(): void
    {
        $registry = new DirectMethods(['trade_credit' => $this->createStub(DirectPaymentInterface::class)]);
        $hosted = $this->createMock(HostedMethods::class);
        $hosted->expects(self::never())->method('labels');
        $config = new Config($this->scope([
            'kramkit_checkout/general/allowed_payments' => implode(',', DirectMethods::BUILT_IN),
            'kramkit_checkout/general/default_payment' => 'trade_credit',
        ]), $hosted, $registry);

        self::assertSame(DirectMethods::BUILT_IN, $config->allowedPayments());
        self::assertSame('', $config->defaultPayment());
    }

    public function testSelectedDirectMethodSupportsTheAllowlistAndDefaultWithoutHostedSetup(): void
    {
        $provider = $this->createMock(DirectPaymentInterface::class);
        $provider->expects(self::never())->method('describe');
        $provider->expects(self::never())->method('reference');
        $hosted = $this->createMock(HostedMethods::class);
        foreach (['labels', 'route', 'available', 'setupIssue'] as $method) {
            $hosted->expects(self::never())->method($method);
        }
        $config = new Config($this->scope([
            'kramkit_checkout/general/allowed_payments' => ' trade_credit,checkmo,trade_credit ',
            'kramkit_checkout/general/default_payment' => 'trade_credit',
        ], ['payment/trade_credit/active' => [7 => true]]), $hosted,
            new DirectMethods(['trade_credit' => $provider]));

        self::assertSame($provider, $config->provider('trade_credit'));
        self::assertTrue($config->isDirect('trade_credit'));
        self::assertTrue($config->isDirect('checkmo'));
        self::assertFalse($config->isDirect('missing'));
        self::assertSame(['checkmo', 'trade_credit'], $config->allowedPayments(7));
        self::assertSame('trade_credit', $config->defaultPayment());
        self::assertSame(['trade_credit'], $config->activePayments(7));
        self::assertTrue($config->hasActivePayment(7, false));
        self::assertNull($config->hostedRoute('trade_credit'));
    }

    public function testAnActiveDirectMethodLetsEntrySkipAnUnneededHostedCatalog(): void
    {
        $hosted = $this->createMock(HostedMethods::class);
        $hosted->expects(self::never())->method('labels');
        $hosted->expects(self::never())->method('available');
        $config = new Config($this->scope([
            'kramkit_checkout/general/allowed_payments' => 'hosted,trade_credit',
        ], ['payment/trade_credit/active' => [7 => true]]), $hosted,
            new DirectMethods(['trade_credit' => $this->createStub(DirectPaymentInterface::class)]));

        self::assertTrue($config->hasActivePayment(7, false));
    }

    public function testCreditOnlyStoreFallsBackWhenTheCurrentCartIsNotEligible(): void
    {
        $quote = $this->createStub(Quote::class);
        $provider = $this->createMock(DirectPaymentInterface::class);
        $provider->expects(self::exactly(2))->method('describe')->with($quote)
            ->willReturnOnConsecutiveCalls(null, [
                'instructions' => 'Due in 30 days.',
                'reference_required' => true,
                'revision' => 'active',
            ]);
        $config = new Config($this->scope([
            'kramkit_checkout/general/allowed_payments' => 'trade_credit',
        ], ['payment/trade_credit/active' => [7 => true]]), $this->createStub(HostedMethods::class),
            new DirectMethods(['trade_credit' => $provider]));

        self::assertFalse($config->hasActivePayment(7, false, $quote));
        self::assertTrue($config->hasActivePayment(7, false, $quote));
    }

    public function testStoreActivationAndRemovedProviderAreReflectedInReadiness(): void
    {
        $provider = $this->createMock(DirectPaymentInterface::class);
        $provider->expects(self::never())->method('describe');
        $provider->expects(self::never())->method('reference');
        $hosted = $this->createMock(HostedMethods::class);
        $hosted->method('labels')->willReturn([]);
        $hosted->expects(self::never())->method('available');
        $hosted->expects(self::never())->method('setupIssue');
        $scope = $this->scope([
            'kramkit_checkout/general/allowed_payments' => 'trade_credit,removed_provider',
            'kramkit_checkout/general/default_payment' => 'removed_provider',
        ], [
            'payment/trade_credit/active' => [7 => true, 8 => false],
            'payment/removed_provider/active' => [7 => true, 8 => true],
        ]);
        $config = new Config($scope, $hosted, new DirectMethods(['trade_credit' => $provider]));

        self::assertSame(['trade_credit'], $config->allowedPayments(7));
        self::assertSame('', $config->defaultPayment());
        self::assertSame(['trade_credit'], $config->activePayments(7));
        self::assertSame([], $config->activePayments(8));
        self::assertTrue($config->hasActivePayment(7, false));
        self::assertFalse($config->hasActivePayment(8, false));
        $active = $config->paymentReadiness(7);
        $inactive = $config->paymentReadiness(8);
        self::assertSame(['selected' => true, 'status' => 'ready', 'flow' => 'direct'], $active['trade_credit']);
        self::assertSame(['selected' => true, 'status' => 'disabled', 'flow' => 'direct'], $inactive['trade_credit']);
        self::assertSame(
            ['selected' => true, 'status' => 'missing', 'flow' => 'unknown'],
            $active['removed_provider']
        );
        self::assertSame($active['removed_provider'], $inactive['removed_provider']);
        self::assertFalse($active['checkmo']['selected']);
    }

    public function testAdminPaymentAndDefaultListsIncludeDirectLabelsWithoutBuyerAccessOrDuplicates(): void
    {
        $provider = $this->createMock(DirectPaymentInterface::class);
        $provider->expects(self::exactly(2))->method('label')->willReturn('Trade credit');
        $provider->expects(self::never())->method('describe');
        $provider->expects(self::never())->method('reference');
        $hosted = $this->createStub(HostedMethods::class);
        $hosted->method('labels')->willReturn([
            'trade_credit' => 'Hosted duplicate',
            'checkmo' => 'Built-in duplicate',
            'redirect' => 'Hosted payment',
        ]);
        $registry = new DirectMethods(['trade_credit' => $provider]);
        $source = new Payments($hosted, $registry);
        $options = $source->toOptionArray();
        $codes = [...DirectMethods::BUILT_IN, 'trade_credit', 'redirect'];

        self::assertSame($codes, array_column($options, 'value'));
        self::assertSame('Trade credit', $options[5]['label']);
        self::assertSame('Hosted payment', $options[6]['label']);
        $defaults = (new DefaultPayment($source))->toOptionArray();
        self::assertSame(['', ...$codes], array_column($defaults, 'value'));
        self::assertSame('Automatic', (string)$defaults[0]['label']);
        self::assertEquals($options, array_slice($defaults, 1));
        $supported = new Config($this->scope([]), $hosted, $registry);
        self::assertSame($codes, array_values($supported->supportedPayments()));
    }

    private function scope(array $values, array $active = []): ScopeConfigInterface
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('getValue')->willReturnCallback(
            static fn ($path, $type, $store) => $type === ScopeInterface::SCOPE_STORE ? ($values[$path] ?? null) : null
        );
        $scope->method('isSetFlag')->willReturnCallback(
            static fn ($path, $type, $store) => $type === ScopeInterface::SCOPE_STORE
                && ($active[$path][$store] ?? false)
        );
        return $scope;
    }
}
