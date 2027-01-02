<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\ScopeInterface;

/** Cart shortcuts belong to the native provider. They never submit a KramKit review. */
class Express
{
    public const PAYPAL = 'paypal_express';
    public const BUTTONS = [
        'braintree_applepay' => \PayPal\Braintree\Block\ApplePay\Shortcut\Button::class,
        'braintree_googlepay' => \PayPal\Braintree\Block\GooglePay\Shortcut\Button::class,
    ];

    public function __construct(
        private readonly ScopeConfigInterface $scope,
        private readonly Manager $modules,
        private readonly Config $config,
        private readonly Terms $terms,
        private readonly OrderFields $questions,
        private readonly Pickup $pickup,
        private readonly Review $review
    ) {
    }

    public function offer(Quote $quote): array
    {
        $choices = $this->choices($quote);
        $token = $choices ? $this->review->offerExpress($quote, array_keys($choices)) : '';
        return [$token, $token === '' ? [] : $choices];
    }

    public function choices(Quote $quote): array
    {
        $store = (int)$quote->getStoreId();
        $enabled = fn (string $key) => $this->scope->isSetFlag($key, ScopeInterface::SCOPE_STORE, $store);
        if (!$enabled('kramkit_checkout/express/enabled') || !$quote->getStore()->isCurrentlySecure()
            || $quote->isVirtual() || (float)$quote->getGrandTotal() <= 0 || $quote->getIsMultiShipping()
            || $quote->getShippingAddress()->getShippingMethod() === 'instore_pickup'
            || $this->pickup->selected($quote) !== '' || $this->config->orderProtected($store)
            || $this->terms->active() || $this->questions->requiresReview($store)) {
            return [];
        }
        $choices = [];
        if ($enabled('kramkit_checkout/express/paypal') && $this->modules->isEnabled('Magento_Paypal')
            && $enabled('payment/paypal_express/active') && $enabled('payment/paypal_express/visible_on_cart')
            && in_array(self::PAYPAL, $this->config->allowedPayments($store), true)) {
            $choices[self::PAYPAL] = __('PayPal');
        }
        if ($this->modules->isEnabled('PayPal_Braintree') && $enabled('payment/braintree/active')) {
            foreach (self::BUTTONS as $code => $class) {
                if ($enabled('kramkit_checkout/express/' . $code) && $enabled("payment/$code/active")
                    && $enabled("payment/$code/display_on_cart") && class_exists($class)) {
                    $choices[$code] = $code === 'braintree_applepay' ? __('Apple Pay') : __('Google Pay');
                }
            }
        }
        return $choices;
    }
}
