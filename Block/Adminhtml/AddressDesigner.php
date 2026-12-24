<?php
declare(strict_types=1);

namespace KramKit\Checkout\Block\Adminhtml;

use KramKit\Checkout\Model\AddressDesign;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

class AddressDesigner extends Field
{
    protected function _getElementHtml(AbstractElement $element)
    {
        $html = parent::_getElementHtml($element);
        $labels = [
            __('Prefix'), __('First Name'), __('Middle Name'), __('Last Name'), __('Suffix'), __('Company'),
            __('VAT Number'), __('Country'), __('Street Address'), __('City'), __('State/Province'),
            __('Postal Code'), __('Phone Number'), __('Fax'),
        ];
        $items = [];
        foreach (AddressDesign::FIELDS as $i => $code) {
            $items[] = ['code' => $code, 'label' => (string)$labels[$i]];
        }
        $config = [
            'inputId' => $element->getHtmlId(),
            'items' => $items,
            'text' => [
                'up' => (string)__('Move %1 up'),
                'down' => (string)__('Move %1 down'),
                'width' => (string)__('Width of %1'),
                'half' => (string)__('Half width'),
                'full' => (string)__('Full width'),
                'default' => (string)__('Default'),
                'compact' => (string)__('Compact'),
                'business' => (string)__('Business'),
                'reset' => (string)__('Reset'),
                'preview' => (string)__('Live preview'),
                'hint' => (string)__('Arrange fields and choose their width. Hidden address attributes remain hidden.'),
            ],
        ];
        $id = $element->getHtmlId() . '_designer';
        $init = json_encode(
            ['#' . $id => ['KramKit_Checkout/js/address-designer' => $config]],
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
        );
        $css = $this->escapeUrl($this->getViewFileUrl('KramKit_Checkout::css/address-designer.css'));
        return $html . '<link rel="stylesheet" href="' . $css . '">'
            . '<div id="' . $this->escapeHtmlAttr($id) . '"></div><script type="text/x-magento-init">'
            . $init . '</script>';
    }
}
