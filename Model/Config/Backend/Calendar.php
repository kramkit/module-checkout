<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model\Config\Backend;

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
            foreach (preg_split('/[,\r\n]+/', $raw) as $entry) {
                $date = trim($entry);
                if ($date !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $match)
                    || !checkdate((int)$match[2], (int)$match[3], (int)$match[1]))) {
                    throw new LocalizedException(__('Enter each unavailable date as YYYY-MM-DD.'));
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
