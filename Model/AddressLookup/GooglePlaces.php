<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model\AddressLookup;

use Magento\Framework\Locale\ResolverInterface;

class GooglePlaces
{
    private const ENDPOINT = 'https://places.googleapis.com/v1/places';

    public function __construct(
        private readonly Transport $transport,
        private readonly ResolverInterface $locale
    ) {
    }

    public function find(string $key, string $country, string $query, string $session): array
    {
        $region = $country === 'GB' ? 'uk' : strtolower($country);
        $data = $this->transport->request(
            self::ENDPOINT . ':autocomplete',
            [
                'Content-Type: application/json',
                'X-Goog-Api-Key: ' . $key,
                'X-Goog-FieldMask: suggestions.placePrediction.placeId,suggestions.placePrediction.text.text',
            ],
            json_encode([
                'input' => $query,
                'includedRegionCodes' => [$region],
                'includedPrimaryTypes' => ['street_address', 'premise', 'subpremise'],
                'languageCode' => $this->language(),
                'sessionToken' => $session,
            ], JSON_THROW_ON_ERROR)
        );

        $results = [];
        foreach ((array)($data['suggestions'] ?? []) as $entry) {
            $prediction = $entry['placePrediction'] ?? [];
            $id = $prediction['placeId'] ?? '';
            $text = $prediction['text']['text'] ?? '';
            if (is_string($id) && preg_match('/^[A-Za-z0-9_-]{1,255}$/D', $id) && is_string($text)) {
                $results[] = ['id' => $id, 'label' => $text, 'container' => false];
            }
        }
        return $results;
    }

    public function retrieve(string $key, string $id, string $session): array
    {
        $data = $this->transport->request(
            self::ENDPOINT . '/' . rawurlencode($id) . '?' . http_build_query([
                'sessionToken' => $session,
                'languageCode' => $this->language(),
            ]),
            ['X-Goog-Api-Key: ' . $key, 'X-Goog-FieldMask: postalAddress,addressComponents']
        );
        $postal = $data['postalAddress'] ?? [];
        $components = [];
        foreach ((array)($data['addressComponents'] ?? []) as $component) {
            foreach ((array)($component['types'] ?? []) as $type) {
                if (is_string($type)) {
                    $components[$type] ??= $component;
                }
            }
        }
        $region = $components['administrative_area_level_1'] ?? [];
        return [
            'country' => $postal['regionCode'] ?? $components['country']['shortText'] ?? '',
            'street' => $postal['addressLines'] ?? [],
            'city' => $postal['locality'] ?? $components['locality']['longText']
                ?? $components['postal_town']['longText'] ?? '',
            'postcode' => $postal['postalCode'] ?? $components['postal_code']['longText'] ?? '',
            'region_code' => $region['shortText'] ?? $postal['administrativeArea'] ?? '',
            'region' => $region['longText'] ?? $postal['administrativeArea'] ?? '',
        ];
    }

    private function language(): string
    {
        return str_replace('_', '-', $this->locale->getLocale());
    }
}
