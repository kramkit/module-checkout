<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use DateTimeImmutable;
use IntlDateFormatter;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\ScopeInterface;

class DeliveryCalendar
{
    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly TimezoneInterface $timezone
    ) {
    }

    public function dates(Quote $quote): array
    {
        if ($quote->isVirtual()) {
            return [];
        }
        $method = (string)$quote->getShippingAddress()->getShippingMethod();
        if ($method === '') {
            return [];
        }
        $store = (int)$quote->getStoreId();
        $dates = $this->schedule($store, $method);
        if (!$dates) {
            return [];
        }
        $locale = (string)$this->config->getValue('general/locale/code', ScopeInterface::SCOPE_STORE, $store);
        $result = [];
        foreach ($dates as $date) {
            $result[$date->format('Y-m-d')] = $this->timezone->formatDateTime(
                $date,
                IntlDateFormatter::MEDIUM,
                IntlDateFormatter::NONE,
                $locale ?: null,
                $date->getTimezone()->getName()
            );
        }
        return $result;
    }

    /** @return DateTimeImmutable[] Built-in calendar only. A checkout adapter may replace the selector. */
    public function schedule(int $store, string $method, ?DateTimeImmutable $at = null): array
    {
        $rules = (string)$this->config->getValue(
            'kramkit_checkout/general/delivery_calendar',
            ScopeInterface::SCOPE_STORE,
            $store
        );
        if (trim($rules) === '') {
            return [];
        }
        $blackouts = (string)$this->config->getValue(
            'kramkit_checkout/general/delivery_blackouts',
            ScopeInterface::SCOPE_STORE,
            $store
        );
        $instant = $at === null ? null : \DateTime::createFromImmutable($at);
        $now = DateTimeImmutable::createFromInterface($this->timezone->scopeDate($store, $instant, true));
        return $this->calculate($rules, $blackouts, $method, $now);
    }

    public static function rule(string $line): ?array
    {
        $parts = array_map('trim', explode('|', $line));
        if (count($parts) !== 4 || !preg_match('/^(?:\*|[a-zA-Z0-9_.-]+)$/D', $parts[0])
            || !preg_match('/^(?:[0-9]|[12][0-9]|30)$/D', $parts[1])
            || !preg_match('/^[1-7]{1,7}$/D', $parts[2])
            || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $parts[3])
        ) {
            return null;
        }
        return $parts;
    }

    /** @return DateTimeImmutable[] */
    public function calculate(string $rules, string $blackouts, string $method, DateTimeImmutable $now): array
    {
        $exact = null;
        $wildcard = null;
        foreach (preg_split('/\R/', $rules) as $line) {
            $parts = self::rule($line);
            if ($parts === null) {
                continue;
            }
            if ($parts[0] === $method && $exact === null) {
                $exact = $parts;
            } elseif ($parts[0] === '*' && $wildcard === null) {
                $wildcard = $parts;
            }
        }
        $rule = $exact ?? $wildcard;
        if ($rule === null || $method === '') {
            return [];
        }
        $excluded = DeliveryBlackouts::intervals($blackouts, $method);
        $days = (int)$rule[1] + ($now->format('H:i') >= $rule[3] ? 1 : 0);
        $candidate = $now->setTime(12, 0)->modify('+' . $days . ' days');
        $result = [];
        for ($i = 0; $i < 366 && count($result) < 7; $i++) {
            $date = $candidate->format('Y-m-d');
            while (key($excluded) !== null && current($excluded) < $date) {
                next($excluded);
            }
            if (str_contains($rule[2], $candidate->format('N'))
                && (key($excluded) === null || $date < key($excluded))) {
                $result[] = $candidate;
            }
            $candidate = $candidate->modify('+1 day');
        }
        return $result;
    }
}
