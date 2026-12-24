<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\ReCaptchaUi\Model\CaptchaTypeResolverInterface;
use Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface;
use Magento\ReCaptchaUi\Model\UiConfigResolverInterface;
use Magento\ReCaptchaUi\Model\ValidationConfigResolverInterface;
use Magento\ReCaptchaValidationApi\Api\ValidatorInterface;

/** Resolve each action against the website and let Magento validate its challenge. */
class GoogleCaptcha
{
    public const ORDER = 'place_order';
    public const COUPON = 'coupon_code';
    public const TYPES = ['recaptcha', 'invisible', 'recaptcha_v3'];
    private array $widgets = [];

    public function __construct(
        private readonly Config $config,
        private readonly CaptchaTypeResolverInterface $types,
        private readonly IsCaptchaEnabledInterface $enabled,
        private readonly UiConfigResolverInterface $settings,
        private readonly ValidationConfigResolverInterface $validation,
        private readonly ValidatorInterface $validator
    ) {
    }

    /** null means no challenge, false means the protected action needs the regular checkout. */
    public function widget(string $key): array|false|null
    {
        if (!array_key_exists($key, $this->widgets)) {
            try {
                $this->widgets[$key] = $this->resolve($key);
            } catch (\Throwable) {
                $this->widgets[$key] = false;
            }
        }
        return $this->widgets[$key];
    }

    private function resolve(string $key): array|false|null
    {
        if (!in_array($key, [self::ORDER, self::COUPON], true)) {
            return false;
        }
        $type = (string)$this->types->getCaptchaTypeFor($key);
        if ($type !== $this->config->googleType($key)) {
            return false;
        }
        if ($type === '') {
            return null;
        }
        if (!in_array($type, self::TYPES, true)
            || !$this->enabled->isCaptchaEnabledFor($key)) {
            return false;
        }
        $options = $this->settings->get($key)['rendering'] ?? [];
        if (empty($options['sitekey']) || !is_string($options['sitekey'])) {
            return false;
        }
        return [
            'key' => $key,
            'type' => $type,
            'sitekey' => $options['sitekey'],
            'theme' => ($options['theme'] ?? null) === 'dark' ? 'dark' : 'light',
            'compact' => ($options['size'] ?? null) === 'compact',
            'badge' => in_array($options['badge'] ?? '', ['bottomright', 'bottomleft', 'inline'], true)
                ? $options['badge'] : 'bottomright',
            'lang' => (string)($options['hl'] ?? ''),
        ];
    }

    public function verify(string $key, mixed $responses): void
    {
        $widget = $this->widget($key);
        if ($widget === null) {
            return;
        }
        $answer = is_array($responses) ? ($responses[$key] ?? null) : null;
        if (!$widget || !is_string($answer) || trim($answer) === '' || strlen($answer) > 16384) {
            throw new LocalizedException(__('Complete the verification for this action and try again.'));
        }
        try {
            $valid = $this->validator->isValid($answer, $this->validation->get($key))->isValid();
        } catch (\Throwable) {
            throw new LocalizedException(__('Verification is temporarily unavailable. Try again or use standard checkout.'));
        }
        if (!$valid) {
            throw new LocalizedException(__('Verification failed. Complete a new challenge and try again.'));
        }
    }
}
