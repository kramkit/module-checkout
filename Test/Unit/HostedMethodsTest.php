<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Api\PaymentContinuationInterface;
use KramKit\Checkout\Model\HostedMethods;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\TestCase;

class HostedMethodsTest extends TestCase
{
    public function testRegistrationFiltersInvalidEntriesAndCachesProviderLabels(): void
    {
        $provider = $this->createMock(PaymentContinuationInterface::class);
        $provider->expects(self::once())->method('labels')->willReturn([
            'hosted' => 'Hosted payment', 'bad-code' => 'Invalid', 'blank' => ' ', 'wrong' => 42,
        ]);
        $registry = new HostedMethods([
            'redirect' => ['route' => 'gateway/payment/start', 'label' => 'Redirect'],
            'invalid' => ['route' => 'https://example.com', 'label' => 'Invalid'],
            'empty' => ['route' => 'gateway/payment/start', 'label' => ''],
        ], [new \stdClass(), $provider]);
        $expected = ['redirect' => 'Redirect', 'hosted' => 'Hosted payment'];
        self::assertSame($expected, $registry->labels());
        self::assertSame($expected, $registry->labels());
        self::assertSame('gateway/payment/start', $registry->route('redirect'));
        self::assertNull($registry->route('missing'));
    }

    public function testNativeRouteAndFirstProviderTakePrecedence(): void
    {
        $first = $this->createMock(PaymentContinuationInterface::class);
        $first->method('labels')->willReturn(['native' => 'Overridden', 'hosted' => 'First']);
        $first->expects(self::once())->method('available')->with('hosted', 7)->willReturn(true);
        $second = $this->createMock(PaymentContinuationInterface::class);
        $second->method('labels')->willReturn(['hosted' => 'Second']);
        $second->expects(self::never())->method('available');
        $registry = new HostedMethods(['native' => ['route' => 'gateway/payment/start', 'label' => 'Native']],
            ['first' => $first, 'second' => $second], [
                'first' => 'kramkit_checkout/payment_guidance/first',
                'second' => 'kramkit_checkout/payment_guidance/second',
            ]);
        self::assertSame(['native' => 'Native', 'hosted' => 'First'], $registry->labels());
        self::assertSame('kramkit_checkout/payment_guidance/first', $registry->guidancePath('hosted'));
        self::assertNull($registry->guidancePath('native'));
        self::assertNull($registry->guidancePath('missing'));
        self::assertTrue($registry->available('native', 7));
        self::assertTrue($registry->available('hosted', 7));
        self::assertFalse($registry->available('missing', 7));
    }

    public function testPreparationReceivesQuoteAndUsesItsStore(): void
    {
        $quote = $this->createStub(Quote::class);
        $quote->method('getStoreId')->willReturn(7);
        $provider = $this->createMock(PaymentContinuationInterface::class);
        $provider->method('labels')->willReturn(['hosted' => 'Hosted']);
        $provider->expects(self::once())->method('available')->with('hosted', 7)->willReturn(true);
        $next = ['route' => 'gateway/payment/start', 'params' => ['reference' => 'AbC_123-xyz']];
        $provider->expects(self::once())->method('prepare')->with($quote, 'hosted')->willReturn($next);
        self::assertSame($next, (new HostedMethods([], [$provider]))->prepare($quote, 'hosted'));
    }

    public function testUnavailableAndMissingAdaptersCannotPrepare(): void
    {
        $provider = $this->createMock(PaymentContinuationInterface::class);
        $provider->method('labels')->willReturn(['disabled' => 'Disabled']);
        $provider->method('available')->willReturn(false);
        $provider->expects(self::never())->method('prepare');
        $registry = new HostedMethods(['native' => ['route' => 'gateway/payment/start', 'label' => 'Native']],
            [$provider, null]);
        foreach (['disabled', 'missing', 'native'] as $code) {
            try {
                $registry->prepare($this->createStub(Quote::class), $code);
                self::fail('Unavailable or missing adapters must not prepare a payment.');
            } catch (LocalizedException $error) {
                self::assertSame('Choose an available payment method.', $error->getMessage());
            }
        }
    }

    public function testRejectsUnsafeRoutesAndParameters(): void
    {
        $route = 'gateway/payment/start';
        $invalid = [];
        foreach (['https://example.com', '//example.com/path', '/gateway/payment/start',
            'gateway/payment/start?x=1', 'gateway/payment/start#fragment', 'gateway/../start',
            'gateway/payment/start/extra', '', null] as $unsafe) {
            $invalid[] = ['route' => $unsafe, 'params' => []];
        }
        $invalid[] = ['route' => $route, 'params' => 'reference'];
        $invalid[] = ['route' => $route];
        foreach ([['_secure' => '1'], ['_direct' => 'external'], ['_query' => 'x'],
            ['_current' => '1'], ['_store' => '2'], ['_fragment' => 'x'],
            ['bad-key' => 'x'], [0 => 'x'], ['reference' => ''], ['reference' => 123],
            ['reference' => 'a/b'], ['reference' => 'a?b'], ['reference' => 'a#b'],
            ['reference' => str_repeat('a', 513)]] as $params) {
            $invalid[] = ['route' => $route, 'params' => $params];
        }
        foreach ($invalid as $next) {
            $provider = $this->createStub(PaymentContinuationInterface::class);
            $provider->method('labels')->willReturn(['hosted' => 'Hosted']);
            $provider->method('available')->willReturn(true);
            $provider->method('prepare')->willReturn($next);
            try {
                (new HostedMethods([], [$provider]))->prepare($this->createStub(Quote::class), 'hosted');
                self::fail('Unsafe continuation data must be rejected: ' . json_encode($next));
            } catch (LocalizedException $error) {
                self::assertNotSame('', $error->getMessage());
            }
        }
    }
}
