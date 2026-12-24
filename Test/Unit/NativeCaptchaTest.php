<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\NativeCaptcha;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Captcha\Helper\Data as CaptchaHelper;
use Magento\Captcha\Model\DefaultModel;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NativeCaptchaTest extends TestCase
{
    public function testGuestWithoutRequiredChallengeDoesNotGenerateImage(): void
    {
        $helper = $this->createMock(CaptchaHelper::class);
        $model = $this->createMock(DefaultModel::class);
        $context = $this->createStub(UserContextInterface::class);
        $customers = $this->createMock(CustomerRepositoryInterface::class);

        $context->method('getUserId')->willReturn(null);
        $customers->expects(self::never())->method('getById');
        $helper->expects(self::once())->method('getCaptcha')->with(NativeCaptcha::PAYMENT)->willReturn($model);
        $model->expects(self::once())->method('isRequired')->with(null)->willReturn(false);
        $model->expects(self::never())->method('generate');

        self::assertNull((new NativeCaptcha($helper, $context, $customers))->challenge(NativeCaptcha::PAYMENT));
    }

    public function testCustomerChallengeUsesNativeAccountAndImage(): void
    {
        $helper = $this->createMock(CaptchaHelper::class);
        $model = $this->createMock(DefaultModel::class);
        $context = $this->createStub(UserContextInterface::class);
        $customers = $this->createMock(CustomerRepositoryInterface::class);
        $customer = $this->createStub(CustomerInterface::class);

        $context->method('getUserId')->willReturn(42);
        $context->method('getUserType')->willReturn(UserContextInterface::USER_TYPE_CUSTOMER);
        $customer->method('getEmail')->willReturn('shopper@example.com');
        $customers->expects(self::once())->method('getById')->with(42)->willReturn($customer);
        $helper->expects(self::once())->method('getCaptcha')->with(NativeCaptcha::COUPON)->willReturn($model);
        $model->expects(self::once())->method('isRequired')->with('shopper@example.com')->willReturn(true);
        $model->expects(self::once())->method('generate');
        $model->expects(self::never())->method('isCorrect');
        $model->method('getImgSrc')->willReturn('https://store.example/media/captcha/shop/challenge.png');
        $model->method('isCaseSensitive')->willReturn('1');

        self::assertSame([
            'formId' => NativeCaptcha::COUPON,
            'image' => 'https://store.example/media/captcha/shop/challenge.png',
            'caseSensitive' => true,
        ], (new NativeCaptcha($helper, $context, $customers))->challenge(NativeCaptcha::COUPON));
    }

    public function testUnknownFormDoesNotReachMagento(): void
    {
        $helper = $this->createMock(CaptchaHelper::class);
        $helper->expects(self::never())->method('getCaptcha');
        $this->expectException(LocalizedException::class);
        (new NativeCaptcha(
            $helper,
            $this->createStub(UserContextInterface::class),
            $this->createStub(CustomerRepositoryInterface::class)
        ))->challenge('user_login');
    }

    #[DataProvider('malformedAnswers')]
    public function testMalformedInputFailsBeforeNativeValidation(mixed $posted): void
    {
        $this->expectException(LocalizedException::class);
        (new NativeCaptcha(
            $this->createStub(CaptchaHelper::class),
            $this->createStub(UserContextInterface::class),
            $this->createStub(CustomerRepositoryInterface::class)
        ))->validateInput(NativeCaptcha::PAYMENT, $posted);
    }

    public static function malformedAnswers(): array
    {
        return [
            'non-array parameters' => ['ABC'],
            'nested input' => [[NativeCaptcha::PAYMENT => ['ABC']]],
            'long input' => [[NativeCaptcha::PAYMENT => str_repeat('A', NativeCaptcha::MAX_ANSWER_LENGTH + 1)]],
        ];
    }
}
