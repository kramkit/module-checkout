<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model\AddressLookup;

use Magento\Framework\Locale\ResolverInterface;

class Loqate
{
    private const ENDPOINT = 'https://api.addressy.com/Capture/Interactive/';

    public function __construct(
        private readonly Transport $transport,
        private readonly ResolverInterface $locale
    ) {
    }

    public function find(string $key, string $country, string $query, string $container = ''): array
    {
        $data = $this->request('Find/v1.20/json6.ws', [
            'Key' => $key,
            'Text' => $query,
            'Countries' => $country,
            'Container' => $container,
            'Limit' => 8,
            'IsMiddleware' => 'true',
            'Language' => substr($this->locale->getLocale(), 0, 2),
        ]);

        $results = [];
        foreach ((array)($data['Items'] ?? []) as $item) {
            $id = $item['Id'] ?? '';
            $label = $item['Text'] ?? '';
            $description = $item['Description'] ?? '';
            if (!is_string($id) || $id === '' || strlen($id) > 512 || !is_string($label)
                || !is_string($description) || $label === '' || !is_string($item['Type'] ?? null)) {
                continue;
            }
            $results[] = [
                'id' => $id,
                'label' => $label . ($description === '' ? '' : ', ' . $description),
                'container' => $item['Type'] !== 'Address',
            ];
        }
        return $results;
    }

    public function retrieve(string $key, string $id): array
    {
        $data = $this->request('Retrieve/v1.30/json6.ws', ['Key' => $key, 'Id' => $id]);
        $address = $data['Items'][0] ?? [];
        $street = [];
        for ($line = 1; $line <= 5; $line++) {
            $value = $address['Line' . $line] ?? '';
            if ($value !== '') {
                $street[] = $value;
            }
        }
        return [
            'country' => $address['CountryIso2'] ?? '',
            'street' => $street,
            'city' => $address['City'] ?? '',
            'postcode' => $address['PostalCode'] ?? '',
            'region_code' => $address['ProvinceCode'] ?? '',
            'region' => ($address['ProvinceName'] ?? '') ?: ($address['Province'] ?? ''),
        ];
    }

    private function request(string $operation, array $parameters): array
    {
        return $this->transport->request(
            self::ENDPOINT . $operation,
            ['Content-Type: application/x-www-form-urlencoded'],
            http_build_query($parameters, '', '&', PHP_QUERY_RFC3986)
        );
    }
}
