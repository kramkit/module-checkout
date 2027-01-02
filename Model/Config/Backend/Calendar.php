<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model\Config\Backend;

use KramKit\Checkout\Model\DeliveryBlackouts;
use KramKit\Checkout\Model\DeliveryCalendar;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class Calendar extends Value
{
    public function beforeSave()
    {
        $raw = (string)$this->getValue();
        $seen = [];
        if (str_ends_with((string)$this->getPath(), '/delivery_blackouts')) {
            foreach (DeliveryBlackouts::entries($raw) as $index => $entry) {
                if (DeliveryBlackouts::parse($entry) === null) {
                    throw new LocalizedException(__(
                        'Check unavailable date %1. Use YYYY-MM-DD or method|YYYY-MM-DD..YYYY-MM-DD with the start date first.',
                        $index + 1
                    ));
                }
            }
        } else {
            foreach (preg_split('/\R/', $raw) as $index => $line) {
                if (trim($line) === '') {
                    continue;
                }
                $rule = DeliveryCalendar::rule($line);
                if (!$rule || isset($seen[$rule[0]])) {
                    throw new LocalizedException(__('Check delivery rule %1. Use one valid rule per method.', $index + 1));
                }
                $seen[$rule[0]] = true;
            }
        }
        return parent::beforeSave();
    }
}
