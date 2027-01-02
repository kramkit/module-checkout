<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Phrase;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\ScopeInterface;

class Config
{
    private const PREFIX = 'kramkit_checkout/general/';
    private const DEFAULT_ACCENT = '#125b50';

    /** @var DirectMethods */
    private readonly DirectMethods $direct;

    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly HostedMethods $hosted,
        ?DirectMethods $direct = null
    ) {
        $this->direct = $direct ?? new DirectMethods();
    }

    /**
     * Resolve an installed direct extension without expanding the hosted catalog.
     *
     * @param string $code
     * @return \KramKit\Checkout\Api\DirectPaymentInterface|null
     */
    public function provider(string $code): ?\KramKit\Checkout\Api\DirectPaymentInterface
    {
        return $this->direct->get($code);
    }

    public function isEnabled(?int $store = null): bool
    {
        return $this->config->isSetFlag(self::PREFIX . 'enabled', ScopeInterface::SCOPE_STORE, $store);
    }

    public function deferLayout(): bool
    {
        return $this->config->isSetFlag(self::PREFIX . 'defer_layout', ScopeInterface::SCOPE_STORE);
    }

    public function showCoupon(?int $store = null): bool
    {
        return $this->config->isSetFlag(self::PREFIX . 'show_coupon', ScopeInterface::SCOPE_STORE, $store);
    }

    public function accent(): string
    {
        $color = (string) $this->value('accent');
        if (!preg_match('/^#[0-9a-fA-F]{6}$/D', $color)) {
            return self::DEFAULT_ACCENT;
        }
        $channels = [];
        foreach ([1, 3, 5] as $offset) {
            $channel = hexdec(substr($color, $offset, 2)) / 255;
            $channels[] = $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }
        $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
        return 1.05 / ($luminance + 0.05) >= 4.5 ? $color : self::DEFAULT_ACCENT;
    }

    public function note(): string
    {
        return trim(strip_tags((string) $this->value('note')));
    }

    private function selectedPayments(?int $store): array
    {
        return array_map('trim', explode(',', (string)$this->value('allowed_payments', $store)));
    }

    /** Yield direct options first so the entry page can skip loading the hosted catalog. */
    private function selectedMethods(?int $store): \Generator
    {
        $selected = $this->selectedPayments($store);
        yield from array_intersect(DirectMethods::BUILT_IN, $selected);
        $providers = $this->direct->codes();
        yield from array_intersect($providers, $selected);
        $hosted = array_diff($selected, DirectMethods::BUILT_IN, $providers, ['']);
        if ($hosted) {
            yield from array_intersect(array_keys($this->hosted->labels()), $hosted);
        }
    }

    public function allowedPayments(?int $store = null): array
    {
        return iterator_to_array($this->selectedMethods($store), false);
    }

    public function allowedPickupPayments(int $store): array
    {
        $selected = array_map('trim', explode(',', (string)$this->value('pickup_hosted_payments', $store)));
        return array_values(array_filter(
            $this->allowedPayments($store),
            fn (string $code): bool => $this->isDirect($code)
                || (in_array($code, $selected, true) && $this->hosted->flow($code) === 'after')
        ));
    }

    public function supportedPayments(): array
    {
        return array_unique(array_merge(
            DirectMethods::BUILT_IN,
            $this->direct->codes(),
            array_keys($this->hosted->labels())
        ));
    }

    public function isDirect(string $code): bool
    {
        return in_array($code, DirectMethods::BUILT_IN, true) || $this->provider($code) !== null;
    }

    public function hostedRoute(string $code): ?string
    {
        return $this->isDirect($code) ? null : $this->hosted->route($code);
    }

    public function paymentGuidance(string $code, int $store): ?Phrase
    {
        $path = $this->hosted->guidancePath($code);
        if ($path === null || !$this->config->isSetFlag($path, ScopeInterface::SCOPE_STORE, $store)) {
            return null;
        }
        if ($this->hosted->flow($code) === 'approval') {
            return __('Enter or approve your payment details in the next step.');
        }
        return __('Follow the instructions on the payment page, then return to this store to check your order status.');
    }

    public function layout(): string
    {
        $value = (string)$this->value('layout');
        return in_array($value, ['guided', 'continuous', 'adaptive'], true) ? $value : 'adaptive';
    }

    public function showComment(?int $store = null): bool
    {
        return $this->settingFlag('show_comment', true, $store);
    }

    public function showNewsletter(?int $store = null): bool
    {
        return $this->settingFlag('show_newsletter', false, $store)
            && !$this->protectedForm('newsletter', 'newsletter', $store);
    }

    public function editCart(?int $store = null): bool
    {
        return $this->settingFlag('edit_cart', true, $store);
    }

    public function showOptional(): bool
    {
        return $this->settingFlag('show_optional', false);
    }

    public function allowResume(): bool
    {
        return $this->settingFlag('allow_resume', true);
    }

    public function defaultShipping(): string
    {
        return $this->value('default_shipping') === 'first' ? 'first' : 'lowest';
    }

    public function defaultPayment(): string
    {
        $code = (string)$this->value('default_payment');
        return in_array($code, $this->allowedPayments(), true) ? $code : '';
    }

    private function settingFlag(string $key, bool $default, ?int $store = null): bool
    {
        $value = $this->value($key, $store);
        return $value === null ? $default : (bool)$value;
    }

    private function enabledMethods(?int $store): \Generator
    {
        foreach ($this->selectedMethods($store) as $code) {
            if ($this->config->isSetFlag("payment/$code/active", ScopeInterface::SCOPE_STORE, $store)
                && ($store === null || $this->isDirect($code) || $this->hosted->available($code, $store))) {
                yield $code;
            }
        }
    }

    public function hasActivePayment(int $store, bool $allowFree, ?Quote $quote = null): bool
    {
        foreach ($this->enabledMethods($store) as $code) {
            if ($allowFree || $code !== 'free') {
                $provider = $this->provider($code);
                if ($quote && $provider && $provider->describe($quote) === null) {
                    continue;
                }
                return true;
            }
        }
        return false;
    }

    public function activePayments(?int $store = null): array
    {
        return iterator_to_array($this->enabledMethods($store), false);
    }

    /** Store configuration only. Cart-specific restrictions are applied when Magento lists methods. */
    public function paymentReadiness(int $store): array
    {
        $selected = $this->selectedPayments($store);
        $catalog = $this->supportedPayments();
        $rows = [];
        foreach (array_unique(array_merge($catalog, $selected)) as $code) {
            if (!preg_match('/^[a-z][a-z0-9_]*$/iD', $code)) {
                continue;
            }
            if (!in_array($code, $catalog, true)) {
                $status = 'missing';
            } elseif (!$this->config->isSetFlag("payment/$code/active", ScopeInterface::SCOPE_STORE, $store)) {
                $status = 'disabled';
            } elseif (!$this->isDirect($code) && !$this->hosted->available($code, $store)) {
                $status = 'setup';
            } else {
                $status = 'ready';
            }
            $rows[$code] = [
                'selected' => in_array($code, $selected, true),
                'status' => $status,
                'flow' => $this->isDirect($code) ? 'direct' :
                    ($status === 'missing' ? 'unknown' : $this->hosted->flow($code)),
            ];
            if ($status === 'setup' && ($issue = $this->hosted->setupIssue($code, $store))) {
                $rows[$code]['issue'] = $issue;
            }
        }
        return $rows;
    }

    public function orderProtected(?int $store = null): bool
    {
        return $this->protectedForm('place_order', 'payment_processing_request', $store);
    }

    public function couponProtected(?int $store = null): bool
    {
        return $this->protectedForm('coupon_code', 'sales_rule_coupon_request', $store);
    }

    public function googleType(string $key, ?int $store = null): string
    {
        return (string)$this->config->getValue('recaptcha_frontend/type_for/' . $key, ScopeInterface::SCOPE_STORE, $store);
    }

    /** Check saved settings without initializing a storefront widget in the admin or CLI area. */
    public function verificationIssue(string $key, int $store): ?string
    {
        $type = $this->googleType($key, $store);
        if ($type === '') {
            return null;
        }
        if (!in_array($type, GoogleCaptcha::TYPES, true)) {
            return (string)__('Choose a supported reCAPTCHA type for this website.');
        }
        foreach (['public_key', 'private_key'] as $setting) {
            $path = "recaptcha_frontend/type_{$type}/{$setting}";
            if (!$this->config->isSetFlag($path, ScopeInterface::SCOPE_STORE, $store)) {
                return (string)__('Set both keys for the selected type under Security > Google reCAPTCHA Storefront.');
            }
        }
        return null;
    }

    private function protectedForm(string $key, string $form, ?int $store): bool
    {
        $scope = ScopeInterface::SCOPE_STORE;
        if ($this->config->getValue('recaptcha_frontend/type_for/' . $key, $scope, $store)) {
            return true;
        }
        $forms = (string)$this->config->getValue('customer/captcha/forms', $scope, $store);
        return $this->config->isSetFlag('customer/captcha/enable', $scope, $store)
            && in_array($form, array_map('trim', explode(',', $forms)), true);
    }

    private function value(string $key, ?int $store = null): mixed
    {
        return $this->config->getValue(self::PREFIX . $key, ScopeInterface::SCOPE_STORE, $store);
    }
}
