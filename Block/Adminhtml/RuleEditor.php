<?php
declare(strict_types=1);

namespace KramKit\Checkout\Block\Adminhtml;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

class RuleEditor extends Field
{
    protected function _getElementHtml(AbstractElement $element)
    {
        $id = $element->getHtmlId() . '_editor';
        $config = [
            'inputId' => $element->getHtmlId(),
            'type' => match (true) {
                str_ends_with($element->getHtmlId(), '_delivery_calendar') => 'calendar',
                str_ends_with($element->getHtmlId(), '_delivery_blackouts') => 'blackouts',
                default => 'questions',
            },
            'text' => [
                'addQuestion' => (string)__('Add question'),
                'addCalendar' => (string)__('Add delivery rule'),
                'addBlackout' => (string)__('Add unavailable dates'),
                'remove' => (string)__('Remove'),
                'question' => (string)__('Question %1'),
                'rule' => (string)__('Delivery rule %1'),
                'blackout' => (string)__('Unavailable dates %1'),
                'startDate' => (string)__('Start date'),
                'endDate' => (string)__('End date (optional)'),
                'invalidMethod' => (string)__('Enter a shipping method code or * for all methods.'),
                'invalidStartDate' => (string)__('Enter a valid start date.'),
                'invalidEndDate' => (string)__('Enter a valid end date on or after the start date.'),
                'invalidBlackouts' => (string)__('Review the unavailable date entries before saving.'),
                'code' => (string)__('Question code'),
                'label' => (string)__('Question label'),
                'requirement' => (string)__('Requirement'),
                'required' => (string)__('Required'),
                'optional' => (string)__('Optional'),
                'choices' => (string)__('Choices, separated by commas'),
                'method' => (string)__('Delivery method'),
                'lead' => (string)__('Lead time in calendar days'),
                'weekdays' => (string)__('Available weekdays'),
                'cutoff' => (string)__('Daily cutoff time'),
                'advanced' => (string)__('Edit plain text'),
                'done' => (string)__('Return to structured editor'),
                'unsupported' => (string)__('This line cannot be edited here. Use plain text to review it.'),
                'separator' => (string)__('The vertical bar and line breaks are not allowed in a field.'),
                'anyMethod' => (string)__('Use * for all methods'),
                'codeExample' => (string)__('delivery_note'),
                'labelExample' => (string)__('Delivery instructions'),
                'newLabel' => (string)__('New question'),
                'choiceExample' => (string)__('Leave empty for a text answer'),
                'days' => [(string)__('Mon'), (string)__('Tue'), (string)__('Wed'), (string)__('Thu'),
                    (string)__('Fri'), (string)__('Sat'), (string)__('Sun')],
            ],
        ];
        $init = json_encode(
            ['#' . $id => ['KramKit_Checkout/js/rule-editor' => $config]],
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
        );
        $css = $this->escapeUrl($this->getViewFileUrl('KramKit_Checkout::css/rule-editor.css'));
        return parent::_getElementHtml($element) . '<link rel="stylesheet" href="' . $css . '">'
            . '<div id="' . $this->escapeHtmlAttr($id) . '"></div><script type="text/x-magento-init">'
            . $init . '</script>';
    }
}
