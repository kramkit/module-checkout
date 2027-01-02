<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\AddressForm;
use KramKit\Checkout\Model\AddressLookup\GooglePlaces;
use KramKit\Checkout\Model\AddressLookup\Loqate;
use KramKit\Checkout\Model\AddressLookup\Settings;
use KramKit\Checkout\Model\AddressLookup\StreetSuggestions;
use KramKit\Checkout\Model\AddressLookup\Transport;
use Magento\Checkout\Model\Session;
use Magento\Directory\Model\ResourceModel\Region\Collection;
use Magento\Directory\Model\ResourceModel\Region\CollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Locale\ResolverInterface;
use PHPUnit\Framework\TestCase;

class StreetSuggestionsTest extends TestCase
{
    private const SEARCH = '28dc71728bc449b69cb9b1108123b1de';

    public function testLocalModeNeverRetrievesCredentialsOrUsesTheTransport(): void
    {
        $transport = $this->createMock(Transport::class);
        $transport->expects(self::never())->method('request');
        $lookup = $this->lookup('local', $transport);
        self::assertSame(['suggestions' => []], $lookup->find('CA', '47 Rue', self::SEARCH));
        self::assertSame(['suggestions' => []], $lookup->choose('CA', self::SEARCH, '47 Rue'));
    }

    public function testGoogleDetailsAreCountryCheckedAndCanBeSelectedOnlyOnce(): void
    {
        $transport = $this->createMock(Transport::class);
        $transport->expects(self::exactly(2))->method('request')->willReturnCallback(
            function (string $url, array $headers, ?string $payload = null): array {
                self::assertContains('X-Goog-Api-Key: fixture-key-123', $headers);
                if ($payload !== null) {
                    $request = json_decode($payload, true, 32, JSON_THROW_ON_ERROR);
                    self::assertSame('47 Rue', $request['input']);
                    self::assertSame(['ca'], $request['includedRegionCodes']);
                    self::assertSame(self::SEARCH, $request['sessionToken']);
                    self::assertSame('fr-CA', $request['languageCode']);
                    self::assertSame('https://places.googleapis.com/v1/places:autocomplete', $url);
                    return ['suggestions' => [['placePrediction' => [
                        'placeId' => 'synthetic-id',
                        'text' => ['text' => '47 Rue des Étoiles'],
                    ]]]];
                }
                self::assertSame(
                    'https://places.googleapis.com/v1/places/synthetic-id?sessionToken=' . self::SEARCH . '&languageCode=fr-CA',
                    $url
                );
                return [
                    'postalAddress' => [
                        'regionCode' => 'CA',
                        'addressLines' => ['47 Rue des Étoiles', 'Unité 4'],
                        'locality' => 'Montréal',
                        'postalCode' => 'H1H 1H1',
                    ],
                    'addressComponents' => [
                        ['types' => ['administrative_area_level_1', 'political'], 'shortText' => 'QC', 'longText' => 'Québec'],
                    ],
                ];
            }
        );
        $lookup = $this->lookup('google', $transport);
        self::assertSame(['suggestions' => []], $lookup->find('FR', '47 Rue', self::SEARCH));
        self::assertSame(['suggestions' => []], $lookup->choose('CA', self::SEARCH, '47 Rue'));

        $response = $lookup->find('CA', '47 Rue', self::SEARCH);
        self::assertSame('google', $response['provider']);
        [$item] = $response['suggestions'];
        self::assertSame('47 Rue des Étoiles', $item['label']);
        self::assertSame(['label', 'token', 'more'], array_keys($item));
        self::assertSame(['suggestions' => []], $lookup->choose('US', $item['token'], '47 Rue'));
        self::assertSame([
            'country_id' => 'CA',
            'street' => ['47 Rue des Étoiles', 'Unité 4'],
            'city' => 'Montréal',
            'postcode' => 'H1H 1H1',
            'region' => 'Québec',
            'region_id' => '74',
        ], $lookup->choose('CA', $item['token'], '47 Rue')['address']);
        self::assertSame(['suggestions' => []], $lookup->choose('CA', $item['token'], '47 Rue'));
    }

    public function testLoqateContainerDrillDownRejectsAnAddressFromAnotherCountry(): void
    {
        $transport = $this->createMock(Transport::class);
        $transport->expects(self::exactly(3))->method('request')->willReturnCallback(
            static function (string $url, array $headers, string $payload): array {
                self::assertSame(['Content-Type: application/x-www-form-urlencoded'], $headers);
                parse_str($payload, $body);
                self::assertSame('fixture-key-123', $body['Key']);
                self::assertStringNotContainsString($body['Key'], $url);
                if (str_contains($url, '/Find/')) {
                    self::assertSame('CA', $body['Countries']);
                    self::assertSame('true', $body['IsMiddleware']);
                    $group = $body['Container'] === '';
                    return ['Items' => [[
                        'Id' => $group ? 'CA|group' : 'CA|address',
                        'Type' => $group ? 'Street' : 'Address',
                        'Text' => '47 Rue des Étoiles',
                        'Description' => $group ? '3 adresses' : 'Montréal H1H 1H1',
                    ]]];
                }
                self::assertSame('CA|address', $body['Id']);
                return ['Items' => [['CountryIso2' => 'US', 'Line1' => '47 Rue des Étoiles', 'City' => 'Montréal']]];
            }
        );
        $lookup = $this->lookup('loqate', $transport);
        $group = $lookup->find('CA', '47 Rue', self::SEARCH)['suggestions'][0];
        self::assertTrue($group['more']);
        $address = $lookup->choose('CA', $group['token'], '47 Rue')['suggestions'][0];
        self::assertFalse($address['more']);
        self::assertSame(['address' => null], $lookup->choose('CA', $address['token'], '47 Rue'));
    }

    public function testRequiresQuoteAndCapsRequestsForTheSession(): void
    {
        $transport = $this->createMock(Transport::class);
        $transport->expects(self::exactly(45))->method('request')->willReturn([]);
        $anonymous = $this->lookup('google', $transport, 0);
        self::assertSame(['suggestions' => []], $anonymous->find('CA', '47 Rue', self::SEARCH));
        $lookup = $this->lookup('google', $transport);
        for ($index = 0; $index < 45; $index++) {
            self::assertSame(['suggestions' => [], 'provider' => 'google'], $lookup->find('CA', '47 Rue', self::SEARCH));
        }
        self::assertSame(['suggestions' => []], $lookup->find('CA', '47 Rue', self::SEARCH));
    }

    private function lookup(string $provider, Transport $transport, int $quote = 7): StreetSuggestions
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnMap([
            ['kramkit_checkout/experience/address_provider', 'store', null, $provider],
            ['kramkit_checkout/experience/google_places_key', 'store', null, 'encrypted-fixture'],
            ['kramkit_checkout/experience/loqate_key', 'store', null, 'encrypted-fixture'],
        ]);
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->expects($provider === 'local' ? self::never() : self::atLeastOnce())
            ->method('decrypt')->with('encrypted-fixture')->willReturn('fixture-key-123');
        $locale = $this->createStub(ResolverInterface::class);
        $locale->method('getLocale')->willReturn('fr_CA');
        $session = $this->createStub(Session::class);
        $session->method('getQuoteId')->willReturn($quote);
        $state = [];
        $session->method('getData')->willReturnCallback(static function (string $key) use (&$state): mixed {
            return $state[$key] ?? null;
        });
        $session->method('__call')->willReturnCallback(static function (string $method, array $arguments) use (&$state): void {
            self::assertSame('setData', $method);
            $state[$arguments[0]] = $arguments[1];
        });
        $form = $this->createStub(AddressForm::class);
        $form->method('countries')->willReturn(['CA' => 'Canada', 'US' => 'United States']);
        $form->method('fields')->willReturn(array_fill_keys(['street', 'city', 'postcode', 'region'], ['max' => 255]));
        $form->method('streetLines')->willReturn(2);
        $collection = $this->createStub(Collection::class);
        $collection->method('addCountryFilter')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator([new class {
            public function getCode(): string
            {
                return 'QC';
            }

            public function getName(): string
            {
                return 'Québec';
            }

            public function getDefaultName(): string
            {
                return 'Quebec';
            }

            public function getId(): int
            {
                return 74;
            }
        }]));
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        return new StreetSuggestions(
            new Settings($config, $encryptor),
            new GooglePlaces($transport, $locale),
            new Loqate($transport, $locale),
            $session,
            $form,
            $factory
        );
    }
}
