<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\Checkout\Helper\Data;
use Magento\Checkout\Model\Session;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Quote\Model\Quote;

class Availability
{
    public function __construct(
        private readonly Config $config,
        private readonly Session $session,
        private readonly CustomerSession $customer,
        private readonly GoogleCaptcha $google,
        private readonly Data $checkout
    ) {
    }

    public function current(): ?Quote
    {
        if (!$this->config->isEnabled() || !$this->checkout->canOnepageCheckout()
            || $this->google->widget(GoogleCaptcha::ORDER) === false) {
            return null;
        }
        $quote = $this->session->getQuote();
        if (!$quote->getId() || !$quote->getIsActive() || !$quote->hasItems() || $quote->getHasError()
            || !$quote->validateMinimumAmount() || $quote->getIsMultiShipping()
            || (int)$quote->getCustomerId() !== (int)$this->customer->getCustomerId()
            || (!$this->customer->isLoggedIn() && !$this->checkout->isAllowedGuestCheckout($quote))) {
            return null;
        }
        return $this->config->hasActivePayment(
            (int)$quote->getStoreId(),
            (float)$quote->getGrandTotal() <= 0,
            $quote
        ) ? $quote : null;
    }

    public function coupon(): bool
    {
        return $this->config->showCoupon() && $this->google->widget(GoogleCaptcha::COUPON) !== false;
    }
}
