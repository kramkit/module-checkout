<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Api\InteractivePaymentInterface;
use KramKit\Checkout\Api\PaymentContinuationInterface;
use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\HostedMethods;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    private function config(array $values): Config
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('getValue')->willReturnCallback(static fn ($path) => $values[$path] ?? null);
        $scope->method('isSetFlag')->willReturnCallback(static fn ($path) => (bool)($values[$path] ?? false));
        return new Config($scope, new HostedMethods());
    }

    public function testUnknownAndInactiveMethodsStayOutOfCheckout(): void
    {
        $config = $this->config([
            'kramkit_checkout/general/allowed_payments' => ' banktransfer,unknown, checkmo,checkmo',
            'payment/unknown/active' => true,
            'payment/checkmo/active' => true,
        ]);
        self::assertSame(['checkmo', 'banktransfer'], $config->allowedPayments());
        self::assertSame(['checkmo'], $config->activePayments());
    }

    public function testOrderAndCouponProtectionsAreIndependent(): void
    {
        $config = $this->config([
            'customer/captcha/enable' => true,
            'customer/captcha/forms' => 'user_login, sales_rule_coupon_request',
        ]);
        self::assertFalse($config->orderProtected());
        self::assertTrue($config->couponProtected());
        $config = $this->config(['recaptcha_frontend/type_for/place_order' => 'recaptcha']);
        self::assertTrue($config->orderProtected());
        self::assertFalse($config->couponProtected());
    }

    public function testProtectedNewsletterStaysOnTheNativeForm(): void
    {
        $config = $this->config([
            'kramkit_checkout/general/show_newsletter' => '1',
            'recaptcha_frontend/type_for/newsletter' => 'recaptcha',
        ]);
        self::assertFalse($config->showNewsletter());
        self::assertFalse($config->orderProtected());
    }

    public function testVerificationDiagnosticsDoNotExposeKeys(): void
    {
        $values = ['recaptcha_frontend/type_for/place_order' => 'invisible'];
        $values['recaptcha_frontend/type_invisible/private_key'] = 'private-test';
        $issue = $this->config($values)->verificationIssue('place_order', 1);
        self::assertStringContainsString('both keys', $issue);
        self::assertStringNotContainsString('private-test', $issue);
        $values['recaptcha_frontend/type_invisible/public_key'] = 'public-test';
        self::assertNull($this->config($values)->verificationIssue('place_order', 1));
        $values['recaptcha_frontend/type_for/coupon_code'] = 'unknown';
        self::assertStringContainsString('supported', $this->config($values)->verificationIssue('coupon_code', 1));
    }

    public function testDirectOnlyConfigurationDoesNotInitializeHostedProviders(): void
    {
        $hosted = $this->createMock(HostedMethods::class);
        $hosted->expects(self::never())->method('labels');
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('getValue')->willReturn('free,checkmo');
        self::assertSame(['checkmo', 'free'], (new Config($scope, $hosted))->allowedPayments());
    }

    public function testPaymentGuidanceUsesTheSelectedAdapterAndStoreView(): void
    {
        $redirect = $this->createStub(PaymentContinuationInterface::class);
        $redirect->method('labels')->willReturn(['gateway_123' => 'Redirect']);
        $approval = $this->createStub(InteractivePaymentInterface::class);
        $approval->method('labels')->willReturn(['gateway_card' => 'Card approval']);
        $hosted = new HostedMethods([], ['redirect' => $redirect, 'approval' => $approval], [
            'redirect' => 'kramkit_checkout/payment_guidance/redirect',
            'approval' => 'kramkit_checkout/payment_guidance/approval',
        ]);
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturnMap([
            ['kramkit_checkout/payment_guidance/redirect', ScopeInterface::SCOPE_STORE, 7, true],
            ['kramkit_checkout/payment_guidance/redirect', ScopeInterface::SCOPE_STORE, 8, false],
            ['kramkit_checkout/payment_guidance/approval', ScopeInterface::SCOPE_STORE, 7, true],
        ]);
        $config = new Config($scope, $hosted);
        self::assertStringContainsString(
            'instructions on the payment page',
            (string)$config->paymentGuidance('gateway_123', 7)
        );
        self::assertStringContainsString(
            'approve your payment details',
            (string)$config->paymentGuidance('gateway_card', 7)
        );
        self::assertNull($config->paymentGuidance('gateway_123', 8));
        self::assertNull($config->paymentGuidance('checkmo', 7));
    }

    public function testColorIsLegibleAndSafeForStyleOutput(): void
    {
        foreach (['#fafafa', 'red', '#123456}body{display:none', '#00000000'] as $value) {
            self::assertSame('#125b50', $this->config(['kramkit_checkout/general/accent' => $value])->accent());
        }
        self::assertSame('#142638', $this->config(['kramkit_checkout/general/accent' => '#142638'])->accent());
    }
    public function testOptionsAndRegisteredPayments(): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $values = [
            'kramkit_checkout/general/allowed_payments' => 'purchaseorder,custom,unknown',
            'kramkit_checkout/general/default_payment' => 'custom',
            'kramkit_checkout/general/layout' => 'continuous',
        ];
        $scope->method('getValue')->willReturnCallback(static fn ($path) => $values[$path] ?? null);
        $config = new Config($scope, new HostedMethods([
            'custom' => ['label' => 'Custom method', 'route' => 'custom/payment/start'],
            'unknown' => ['label' => 'Invalid', 'route' => 'https://example.invalid'],
        ]));
        self::assertNull($config->hostedRoute('unknown'));
        self::assertSame('custom/payment/start', $config->hostedRoute('custom'));
        self::assertSame(['purchaseorder', 'custom'], $config->allowedPayments());
        self::assertSame('custom', $config->defaultPayment());
        self::assertSame('continuous', $config->layout());
        self::assertTrue($config->editCart());
        self::assertTrue($config->showComment());
        self::assertFalse($config->showNewsletter());
        self::assertSame('lowest', $config->defaultShipping());
    }

}
