<?php
declare(strict_types=1);

namespace KramKit\Checkout\Block\Adminhtml;

use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\GoogleCaptcha;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

class Readiness extends Field
{
    public function __construct(
        Context $context,
        private readonly Config $checkout,
        private readonly ScopeConfigInterface $scope,
        private readonly StoreManagerInterface $stores,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    protected function _getElementHtml(AbstractElement $element)
    {
        $code = (string)$this->getRequest()->getParam('store');
        if (!$code) {
            return '<p>' . $this->escapeHtml(__('Select a store view and save changes to see its readiness.')) . '</p>';
        }
        try {
            $id = (int)$this->stores->getStore($code)->getId();
        } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
            return '<p>' . $this->escapeHtml(__('Store view not found.')) . '</p>';
        }
        $flag = fn(string $path): bool => $this->scope->isSetFlag($path, ScopeInterface::SCOPE_STORE, $id);
        $active = $this->checkout->activePayments($id);
        $paid = array_values(array_diff($active, ['free']));
        $lines = [
            __('Store view: %1', $code),
            __('Checkout enabled: %1', $this->checkout->isEnabled($id) ? __('Yes') : __('No')),
            __('One-page checkout enabled: %1', $flag('checkout/options/onepage_checkout_enabled') ? __('Yes') : __('No')),
            __('Guest checkout enabled: %1', $flag('checkout/options/guest_checkout') ? __('Yes') : __('No')),
            __('Selected active paid methods: %1', $paid ? implode(', ', $paid) : __('None')),
            __('Selected active free method: %1', in_array('free', $active, true) ? __('Yes') : __('No')),
            __('Order CAPTCHA protection: %1', $this->checkout->orderProtected($id) ? __('Yes') : __('No')),
            __('Coupon CAPTCHA protection: %1', $this->checkout->couponProtected($id) ? __('Yes') : __('No')),
            __('Coupon field requested: %1', $this->checkout->showCoupon($id) ? __('Yes') : __('No')),
        ];
        if (!$this->checkout->isEnabled($id)) {
            $lines[] = __('Enable checkout when ready.');
        }
        if (!$flag('checkout/options/onepage_checkout_enabled')) {
            $lines[] = __('Enable one-page checkout in Sales > Checkout > Checkout Options to use this checkout.');
        }
        if (!$active) {
            $lines[] = __('Select a supported method below and enable it under Payment Methods.');
        } elseif (!$paid) {
            $lines[] = __('Only zero-total orders qualify. Select and enable a supported paid method for other orders.');
        }
        if ($this->checkout->orderProtected($id)) {
            $issue = $this->checkout->verificationIssue(GoogleCaptcha::ORDER, $id);
            $lines[] = $issue ? __('Orders use regular checkout. %1', $issue) : __('Test order verification on the storefront.');
        }
        if ($this->checkout->couponProtected($id) && $this->checkout->showCoupon($id)) {
            $issue = $this->checkout->verificationIssue(GoogleCaptcha::COUPON, $id);
            $lines[] = $issue ? __('Apply coupons in the cart. %1', $issue) : __('Test coupon verification on the storefront.');
        }
        if (!$flag('checkout/options/guest_checkout')) {
            $lines[] = __('Guest checkout is disabled. Shoppers must sign in.');
        }
        $lines[] = __('Cart and payment eligibility are checked during checkout. Save changes to refresh this overview.');
        return '<p>' . implode('<br/>', array_map(fn($line) => $this->escapeHtml($line), $lines)) . '</p>';
    }
}
