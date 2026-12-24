<?php
declare(strict_types=1);

namespace KramKit\Checkout\Block\Adminhtml;

use KramKit\Checkout\Model\Config;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

class PaymentPicker extends Field
{
    public function __construct(
        Context $context,
        private readonly Config $checkout,
        private readonly StoreManagerInterface $stores,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    protected function _getElementHtml(AbstractElement $element)
    {
        $html = parent::_getElementHtml($element);
        $store = (string)$this->getRequest()->getParam('store');
        $rows = [];
        if ($store !== '') {
            try {
                $rows = $this->checkout->paymentReadiness((int)$this->stores->getStore($store)->getId());
            } catch (NoSuchEntityException) {
                return $html;
            }
        }
        $id = $element->getHtmlId() . '_filter';
        $settings = [
            'target' => $element->getHtmlId(),
            'rows' => $rows,
            'text' => [
                'search' => (string)__('Find a provider, method or code'),
                'all' => (string)__('All methods'),
                'selected' => (string)__('Selected'),
                'ready' => (string)__('Configured'),
                'setup' => (string)__('Check provider settings'),
                'disabled' => (string)__('Disabled in Magento'),
                'missing' => (string)__('Missing payment module'),
                'issues' => (string)__('Selected methods to check'),
                'counts' => (string)__('%1 shown · %2 selected'),
                'direct' => (string)__('Direct'),
                'approval' => (string)__('Provider approval before order'),
                'before' => (string)__('Redirect before order'),
                'after' => (string)__('Redirect after order'),
                'hint' => (string)__('Local settings only. Test country, currency, totals and provider return with a cart.'),
                'scope' => (string)__('Select a store view to inspect its saved provider configuration.'),
            ],
        ];
        $init = json_encode(
            ['#' . $id => ['KramKit_Checkout/js/payment-picker' => $settings]],
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
        );
        $css = $this->escapeUrl($this->getViewFileUrl('KramKit_Checkout::css/payment-picker.css'));
        return $html . '<link rel="stylesheet" href="' . $css . '">'
            . '<div class="kk-payments" id="' . $this->escapeHtmlAttr($id) . '"></div>'
            . '<script type="text/x-magento-init">' . $init . '</script>';
    }
}
