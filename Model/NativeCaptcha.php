<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Captcha\Helper\Data as CaptchaHelper;
use Magento\Captcha\Model\DefaultModel;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\Exception\LocalizedException;

class NativeCaptcha
{
    public const PAYMENT = 'payment_processing_request';
    public const COUPON = 'sales_rule_coupon_request';
    public const MAX_ANSWER_LENGTH = 255;

    public function __construct(
        private readonly CaptchaHelper $captcha,
        private readonly UserContextInterface $userContext,
        private readonly CustomerRepositoryInterface $customers
    ) {
    }

    /** @return array{formId: string, image: string, caseSensitive: bool}|null */
    public function challenge(string $formId): ?array
    {
        $this->checkForm($formId);
        $customerId = (int)$this->userContext->getUserId();
        $login = $customerId && $this->userContext->getUserType() === UserContextInterface::USER_TYPE_CUSTOMER
            ? $this->customers->getById($customerId)->getEmail() : null;

        /** @var DefaultModel $captcha */
        $captcha = $this->captcha->getCaptcha($formId);
        if (!$captcha->isRequired($login)) {
            return null;
        }

        $captcha->generate();
        return [
            'formId' => $formId,
            'image' => $captcha->getImgSrc(),
            'caseSensitive' => (bool)$captcha->isCaseSensitive(),
        ];
    }

    /**
     * The native payment service and coupon observer validate and consume the answer.
     * Reject malformed POST data before it reaches Magento's string resolver.
     */
    public function validateInput(string $formId, mixed $posted): void
    {
        $this->checkForm($formId);
        if ($posted === null) {
            return;
        }
        if (!is_array($posted)) {
            throw new LocalizedException(__('Enter the CAPTCHA code and try again.'));
        }
        $answer = $posted[$formId] ?? '';
        if (!is_string($answer) || strlen($answer) > self::MAX_ANSWER_LENGTH) {
            throw new LocalizedException(__('Enter the CAPTCHA code and try again.'));
        }
    }

    private function checkForm(string $formId): void
    {
        if ($formId !== self::PAYMENT && $formId !== self::COUPON) {
            throw new LocalizedException(__('Choose a valid CAPTCHA form.'));
        }
    }
}
