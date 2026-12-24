<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\GoogleCaptcha;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Validation\ValidationResult;
use Magento\ReCaptchaUi\Model\CaptchaTypeResolverInterface;
use Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface;
use Magento\ReCaptchaUi\Model\UiConfigResolverInterface;
use Magento\ReCaptchaUi\Model\ValidationConfigResolverInterface;
use Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigInterface;
use Magento\ReCaptchaValidationApi\Api\ValidatorInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class GoogleCaptchaTest extends TestCase
{
    private Config&Stub $config;
    private CaptchaTypeResolverInterface&Stub $types;
    private IsCaptchaEnabledInterface&Stub $enabled;
    private UiConfigResolverInterface&Stub $settings;
    private ValidationConfigResolverInterface&MockObject $validation;
    private ValidatorInterface&MockObject $validator;
    private GoogleCaptcha $captcha;

    protected function setUp(): void
    {
        parent::setUp();
        $this->config = $this->createStub(Config::class);
        $this->types = $this->createStub(CaptchaTypeResolverInterface::class);
        $this->enabled = $this->createStub(IsCaptchaEnabledInterface::class);
        $this->settings = $this->createStub(UiConfigResolverInterface::class);
        $this->validation = $this->createMock(ValidationConfigResolverInterface::class);
        $this->validator = $this->createMock(ValidatorInterface::class);
        $this->captcha = new GoogleCaptcha(
            $this->config,
            $this->types,
            $this->enabled,
            $this->settings,
            $this->validation,
            $this->validator
        );
    }

    public function testUnconfiguredActionDoesNotRequireVerification(): void
    {
        $this->validator->expects(self::never())->method('isValid');
        $this->validation->expects(self::never())->method('get');

        self::assertNull($this->captcha->widget(GoogleCaptcha::ORDER));
        $this->captcha->verify(GoogleCaptcha::ORDER, null);
    }

    #[DataProvider('unusableSettings')]
    public function testConfiguredActionFailsClosedWithUnusableSettings(?string $type, bool $enabled, array $ui): void
    {
        $this->config->method('googleType')->willReturn('recaptcha');
        $this->types->method('getCaptchaTypeFor')->willReturn($type);
        $this->enabled->method('isCaptchaEnabledFor')->willReturn($enabled);
        $this->settings->method('get')->willReturn($ui);
        $this->validation->expects(self::never())->method('get');
        $this->validator->expects(self::never())->method('isValid');

        self::assertFalse($this->captcha->widget(GoogleCaptcha::ORDER));
        $this->expectException(LocalizedException::class);
        $this->captcha->verify(GoogleCaptcha::ORDER, [GoogleCaptcha::ORDER => 'test-response']);
    }

    public static function unusableSettings(): array
    {
        return [
            'no public key' => ['recaptcha', true, ['rendering' => ['sitekey' => '']]],
            'Magento reports incomplete keys' => ['recaptcha', false, ['rendering' => ['sitekey' => 'public-test']]],
            'Magento omits the configured type' => [null, true, ['rendering' => ['sitekey' => 'public-test']]],
            'Magento resolves a different type' => ['invisible', true, ['rendering' => ['sitekey' => 'public-test']]],
        ];
    }

    public function testCheckboxWidgetOnlyExposesAllowedPublicSettings(): void
    {
        $this->validation->expects(self::never())->method('get');
        $this->validator->expects(self::never())->method('isValid');
        $this->configure('recaptcha', [
            'sitekey' => 'public-test',
            'private_key' => 'private-test',
            'theme' => 'dark',
            'size' => 'compact',
            'badge' => 'unsupported',
            'hl' => 'en',
        ]);

        self::assertSame([
            'key' => GoogleCaptcha::ORDER,
            'type' => 'recaptcha',
            'sitekey' => 'public-test',
            'theme' => 'dark',
            'compact' => true,
            'badge' => 'bottomright',
            'lang' => 'en',
        ], $this->captcha->widget(GoogleCaptcha::ORDER));
    }

    #[DataProvider('nonCheckboxTypes')]
    public function testSupportedNonCheckboxTypesUseTheirConfiguredWidget(string $type): void
    {
        $this->validation->expects(self::never())->method('get');
        $this->validator->expects(self::never())->method('isValid');
        $this->configure($type, ['sitekey' => 'public-test', 'badge' => 'inline']);

        $widget = $this->captcha->widget(GoogleCaptcha::COUPON);
        self::assertIsArray($widget);
        self::assertSame($type, $widget['type']);
        self::assertSame(GoogleCaptcha::COUPON, $widget['key']);
        self::assertSame('inline', $widget['badge']);
    }

    public static function nonCheckboxTypes(): array
    {
        return [['invisible'], ['recaptcha_v3']];
    }

    #[DataProvider('invalidResponses')]
    public function testInvalidResponseDoesNotReachMagento(mixed $responses): void
    {
        $this->configure('recaptcha', ['sitekey' => 'public-test']);
        $this->validation->expects(self::never())->method('get');
        $this->validator->expects(self::never())->method('isValid');

        $this->expectException(LocalizedException::class);
        $this->captcha->verify(GoogleCaptcha::ORDER, $responses);
    }

    public static function invalidResponses(): array
    {
        return [
            'missing' => [null],
            'wrong action' => [[GoogleCaptcha::COUPON => 'test-response']],
            'malformed container' => ['test-response'],
            'nested input' => [[GoogleCaptcha::ORDER => ['test-response']]],
            'blank' => [[GoogleCaptcha::ORDER => ' ']],
            'oversized' => [[GoogleCaptcha::ORDER => str_repeat('A', 16385)]],
        ];
    }

    public function testVerificationUsesTheMagentoConfigAndResponseForTheAction(): void
    {
        $this->configure('recaptcha_v3', ['sitekey' => 'public-test']);
        $config = $this->createStub(ValidationConfigInterface::class);
        $this->validation->expects(self::once())->method('get')->with(GoogleCaptcha::COUPON)->willReturn($config);
        $this->validator->expects(self::once())->method('isValid')->with('coupon-response', $config)
            ->willReturn(new ValidationResult([]));

        $this->captcha->verify(GoogleCaptcha::COUPON, [
            GoogleCaptcha::ORDER => 'order-response',
            GoogleCaptcha::COUPON => 'coupon-response',
        ]);
    }

    public function testUnsuccessfulMagentoValidationRejectsTheResponse(): void
    {
        $this->configure('recaptcha', ['sitekey' => 'public-test']);
        $this->validation->expects(self::once())->method('get')
            ->willReturn($this->createStub(ValidationConfigInterface::class));
        $this->validator->expects(self::once())->method('isValid')
            ->willReturn(new ValidationResult(['test failure']));

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Verification failed.');
        $this->captcha->verify(GoogleCaptcha::ORDER, [GoogleCaptcha::ORDER => 'test-response']);
    }

    public function testWidgetResolverExceptionFailsClosed(): void
    {
        $this->types->method('getCaptchaTypeFor')->willThrowException(new \RuntimeException('test resolver failure'));
        $this->validation->expects(self::never())->method('get');
        $this->validator->expects(self::never())->method('isValid');

        self::assertFalse($this->captcha->widget(GoogleCaptcha::ORDER));
        $this->expectException(LocalizedException::class);
        $this->captcha->verify(GoogleCaptcha::ORDER, [GoogleCaptcha::ORDER => 'test-response']);
    }

    public function testValidatorExceptionFailsClosed(): void
    {
        $this->configure('recaptcha', ['sitekey' => 'public-test']);
        $this->validation->expects(self::once())->method('get')
            ->willReturn($this->createStub(ValidationConfigInterface::class));
        $this->validator->expects(self::once())->method('isValid')
            ->willThrowException(new \RuntimeException('test validator failure'));

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Verification is temporarily unavailable.');
        $this->captcha->verify(GoogleCaptcha::ORDER, [GoogleCaptcha::ORDER => 'test-response']);
    }

    private function configure(string $type, array $rendering): void
    {
        $this->config->method('googleType')->willReturn($type);
        $this->types->method('getCaptchaTypeFor')->willReturn($type);
        $this->enabled->method('isCaptchaEnabledFor')->willReturn(true);
        $this->settings->method('get')->willReturn(['rendering' => $rendering]);
    }
}
