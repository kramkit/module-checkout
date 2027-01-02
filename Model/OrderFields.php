<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use KramKit\Checkout\Api\OrderFieldProviderInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\ScopeInterface;

class OrderFields
{
    /** @param OrderFieldProviderInterface[] $providers */
    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly DeliveryCalendar $calendar,
        private readonly array $providers = []
    ) {
    }

    /** A wallet may select a carrier after leaving checkout. Check all carrier rules. */
    public function requiresReview(int $store): bool
    {
        if ($this->providers) {
            return true;
        }
        $rules = (string)$this->config->getValue(
            'kramkit_checkout/general/order_fields',
            ScopeInterface::SCOPE_STORE,
            $store
        );
        foreach (preg_split('/\R/u', $rules) ?: [] as $line) {
            if (trim($line) !== '' && trim(explode('|', $line)[2] ?? '') !== 'optional') {
                return true;
            }
        }
        return false;
    }

    public function fields(Quote $quote): array
    {
        $fields = [];
        $dates = $this->calendar->dates($quote);
        if ($dates) {
            $pickup = $quote->getShippingAddress()->getShippingMethod() === 'instore_pickup';
            $fields['requested_date'] = [
                'label' => (string)($pickup ? __('Preferred pickup date') : __('Preferred delivery date')),
                'required' => false,
                'options' => $dates,
            ];
        }
        $rules = (string)$this->config->getValue(
            'kramkit_checkout/general/order_fields',
            ScopeInterface::SCOPE_STORE,
            $quote->getStoreId()
        );
        if (trim($rules) !== '') {
            $method = $quote->isVirtual() ? 'virtual' : (string)$quote->getShippingAddress()->getShippingMethod();
            $fields += $this->questions($rules, $method);
        }
        foreach ($this->providers as $provider) {
            foreach ($provider->fields($quote) as $key => $field) {
                if (isset($fields[$key]) || !preg_match('/^[a-z][a-z0-9_]{0,47}$/D', (string)$key)
                    || !is_string($field['label'] ?? null) || trim($field['label']) === ''
                    || !is_array($field['options'] ?? null) || !is_bool($field['required'] ?? null)) {
                    throw new LocalizedException(__('Check the order field settings or use standard checkout.'));
                }
                $fields[$key] = $field;
            }
        }
        return $fields;
    }

    public function questions(string $rules, string $method): array
    {
        $fields = [];
        foreach (preg_split('/\R/u', $rules) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            [$name, $label, $mode, $choices, $scope] = array_pad($parts, 5, '');
            $options = [];
            if ($choices !== '') {
                foreach (array_map('trim', explode(',', $choices)) as $option) {
                    if ($option === '' || mb_strlen($option) > 80 || isset($options[$option])) {
                        throw new LocalizedException(__('Use distinct choices of 1 to 80 characters.'));
                    }
                    $options[$option] = $option;
                }
            }
            if (count($parts) > 5 || !preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $name)
                || $name === 'requested_date' || isset($fields[$name]) || $label === '' || mb_strlen($label) > 80
                || !in_array($mode, ['optional', 'required'], true) || count($options) > 25
                || !preg_match('/^(?:\*|[a-zA-Z0-9_.-]*)$/D', $scope) || strip_tags($line) !== $line) {
                throw new LocalizedException(__('Check the order question names, labels, modes and delivery methods.'));
            }
            if ($method === '*' || $scope === '' || $scope === '*' || $scope === $method) {
                $fields[$name] = ['label' => $label, 'required' => $mode === 'required', 'options' => $options];
            }
        }
        if (count($fields) > 10) {
            throw new LocalizedException(__('Configure up to ten order questions.'));
        }
        return $fields;
    }

    public function signature(array $fields): string
    {
        return $fields ? hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR)) : '';
    }

    /** Recheck labels, options, carrier and local date availability on the payment request. */
    public function answers(array $fields, mixed $revision, mixed $values): string
    {
        if ($this->signature($fields) !== ($revision ?? '')) {
            throw new LocalizedException(__('Order questions or dates changed. Check the latest options and try again.'));
        }
        $lines = [];
        foreach ($fields as $name => $field) {
            $answer = is_array($values) ? ($values[$name] ?? '') : '';
            $answer = is_string($answer) ? trim($answer) : null;
            if ($answer === '' && !$field['required']) {
                continue;
            }
            if ($answer === null || $answer === '' || mb_strlen($answer) > 160 || preg_match('/[\x00-\x1f\x7f<>]/', $answer)
                || ($field['options'] && !isset($field['options'][$answer]))) {
                throw new LocalizedException(__('Check the value for %1.', $field['label']));
            }
            $display = $name === 'requested_date' ? $answer : ($field['options'][$answer] ?? $answer);
            $lines[] = $field['label'] . ' — ' . $display;
        }
        return implode("\n", $lines);
    }
}
