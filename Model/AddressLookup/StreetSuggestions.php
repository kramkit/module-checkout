<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model\AddressLookup;

use KramKit\Checkout\Model\AddressForm;
use Magento\Checkout\Model\Session;
use Magento\Directory\Model\ResourceModel\Region\CollectionFactory;

class StreetSuggestions
{
    private const SESSION_KEY = 'kramkit_address_suggestions';
    private const BUDGET_KEY = 'kramkit_address_suggestion_budget';
    private const RESULT_LIMIT = 8;

    public function __construct(
        private readonly Settings $settings,
        private readonly GooglePlaces $google,
        private readonly Loqate $loqate,
        private readonly Session $checkout,
        private readonly AddressForm $form,
        private readonly CollectionFactory $regions
    ) {
    }

    public function find(string $country, string $query, string $search): array
    {
        $query = $this->text($query, 128);
        $provider = $this->settings->provider();
        $key = $this->settings->credential($provider);
        $quote = (int)$this->checkout->getQuoteId();
        if (mb_strlen($query, 'UTF-8') < 4 || !preg_match('/^[0-9a-f]{32}$/D', $search)
            || !$quote || $key === '' || !$this->allowsCountry($country) || !$this->takeRequest()) {
            return ['suggestions' => []];
        }

        $items = $provider === 'google'
            ? $this->google->find($key, $country, $query, $search)
            : $this->loqate->find($key, $country, $query);
        return $this->publish($items, $country, $provider, $quote, $search);
    }

    public function choose(string $country, string $token, string $query): array
    {
        if (!preg_match('/^[0-9a-f]{32}$/D', $token)) {
            return ['suggestions' => []];
        }
        $provider = $this->settings->provider();
        $key = $this->settings->credential($provider);
        $quote = (int)$this->checkout->getQuoteId();
        $entries = $this->entries();
        $candidate = $entries[$token] ?? null;
        if ($candidate === null || $candidate['provider'] !== $provider || $candidate['country'] !== $country
            || !$quote || $candidate['quote'] !== $quote || $key === '' || !$this->allowsCountry($country)
            || !$this->takeRequest()) {
            return ['suggestions' => []];
        }

        $search = $candidate['search'];
        $this->checkout->setData(self::SESSION_KEY, array_filter(
            $entries,
            static fn (array $entry): bool => $entry['search'] !== $search
        ));
        if ($candidate['container']) {
            $query = $this->text($query, 128);
            if (mb_strlen($query, 'UTF-8') < 4) {
                return ['suggestions' => []];
            }
            return $this->publish(
                $this->loqate->find($key, $country, $query, $candidate['id']),
                $country,
                $provider,
                $quote,
                $search
            );
        }

        $details = $provider === 'google'
            ? $this->google->retrieve($key, $candidate['id'], $search)
            : $this->loqate->retrieve($key, $candidate['id']);
        return ['address' => $this->address($country, $details)];
    }

    private function publish(array $items, string $country, string $provider, int $quote, string $search): array
    {
        $entries = array_filter(
            $this->entries(),
            static fn (array $entry): bool => $entry['search'] !== $search
        );
        $results = [];
        $expires = time() + 120;
        foreach ($items as $item) {
            $label = $this->text($item['label'], 360);
            if ($label === '') {
                continue;
            }
            $token = bin2hex(random_bytes(16));
            $entries[$token] = [
                'expires' => $expires,
                'quote' => $quote,
                'country' => $country,
                'provider' => $provider,
                'search' => $search,
                'id' => $item['id'],
                'container' => $item['container'],
            ];
            $results[] = ['label' => $label, 'token' => $token, 'more' => $item['container']];
            if (count($results) === self::RESULT_LIMIT) {
                break;
            }
        }
        $this->checkout->setData(self::SESSION_KEY, array_slice($entries, -32, null, true));
        return ['suggestions' => $results, 'provider' => $provider];
    }

    private function entries(): array
    {
        $now = time();
        return array_filter(
            (array)$this->checkout->getData(self::SESSION_KEY),
            static fn (array $entry): bool => $entry['expires'] >= $now
        );
    }

    private function takeRequest(): bool
    {
        $now = time();
        $recent = array_filter(
            (array)$this->checkout->getData(self::BUDGET_KEY),
            static fn (int $request): bool => $request > $now - 60
        );
        if (count($recent) >= 45) {
            return false;
        }
        $recent[] = $now;
        $this->checkout->setData(self::BUDGET_KEY, array_values($recent));
        return true;
    }

    private function allowsCountry(string $country): bool
    {
        return preg_match('/^[A-Z]{2}$/D', $country) && isset($this->form->countries()[$country]);
    }

    private function address(string $country, array $details): ?array
    {
        if ($country !== $this->text($details['country'] ?? '', 2)) {
            return null;
        }
        $fields = $this->form->fields();
        $streetLimit = $fields['street']['max'];
        $street = [];
        foreach ((array)($details['street'] ?? []) as $line) {
            if (($line = $this->text($line, $streetLimit)) === '') {
                return null;
            }
            $street[] = $line;
        }
        $city = $this->text($details['city'] ?? '', $fields['city']['max']);
        if ($street === [] || $city === '') {
            return null;
        }
        $count = $this->form->streetLines();
        if (count($street) > $count) {
            $last = implode(', ', array_slice($street, $count - 1));
            if ($this->text($last, $streetLimit) === '') {
                return null;
            }
            $street = [...array_slice($street, 0, $count - 1), $last];
        }

        $region = $this->text($details['region'] ?? '', $fields['region']['max']);
        $regionCode = $this->text($details['region_code'] ?? '', $fields['region']['max']);
        return [
            'country_id' => $country,
            'street' => $street,
            'city' => $city,
            'postcode' => $this->text($details['postcode'] ?? '', $fields['postcode']['max']),
            'region' => $region,
            'region_id' => $this->matchRegion($country, $regionCode, $region),
        ];
    }

    private function matchRegion(string $country, string $code, string $name): string
    {
        $code = mb_strtolower($code, 'UTF-8');
        $name = mb_strtolower($name, 'UTF-8');
        if (str_starts_with($code, strtolower($country) . '-')) {
            $code = substr($code, 3);
        }
        if ($code === '' && $name === '') {
            return '';
        }
        $idsByCode = $idsByName = [];
        foreach ($this->regions->create()->addCountryFilter($country) as $region) {
            if ($code !== '' && mb_strtolower((string)$region->getCode(), 'UTF-8') === $code) {
                $idsByCode[] = (string)$region->getId();
            }
            if ($name !== '' && in_array($name, [
                mb_strtolower((string)$region->getName(), 'UTF-8'),
                mb_strtolower((string)$region->getDefaultName(), 'UTF-8'),
            ], true)) {
                $idsByName[] = (string)$region->getId();
            }
        }
        $ids = $idsByCode ?: $idsByName;
        return count($ids) === 1 ? $ids[0] : '';
    }

    private function text(mixed $value, int $max): string
    {
        if (!is_string($value) || strlen($value) > 4 * $max || !mb_check_encoding($value, 'UTF-8')
            || preg_match('/[\x00-\x1F\x7F]/u', $value)) {
            return '';
        }
        $value = trim($value);
        return mb_strlen($value, 'UTF-8') <= $max ? $value : '';
    }
}
