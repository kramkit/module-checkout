<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\AlternativeCheckout;
use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\OrderFields;
use KramKit\Checkout\Model\Pickup;
use KramKit\Checkout\Model\Terms;
use Magento\Checkout\Helper\Data as CheckoutHelper;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Multishipping\Helper\Data as MultishippingHelper;
use Magento\Payment\Model\MethodList;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Vault\Api\Data\PaymentTokenFactoryInterface;
use Magento\Vault\Api\Data\PaymentTokenInterface;
use Magento\Vault\Model\CustomerTokenManagement;
use Magento\Vault\Model\VaultPaymentInterface;
use PHPUnit\Framework\TestCase;

class AlternativeCheckoutTest extends TestCase
{
    private const HIDDEN = ['multishipping' => false, 'vault' => false];

    private bool $loggedIn = true;
    private bool $secure = true;
    private bool $active = true;
    private bool $needsFields = false;
    private bool $verifyOrder = false;
    private bool $hasTerms = false;
    private bool $nativeMulti = true;
    private bool $nativeCheckout = true;
    private bool $moduleFailure = false;
    private string $shippingMethod = 'carrier_delivery';
    private int $storeId = 4;
    private int $sessionQuoteId = 20;
    private int $customerId = 9;
    private int $total = 100;
    private array $flags = ['multishipping' => true, 'vault' => true];
    private array $modules = ['Magento_Multishipping', 'Magento_Vault'];
    private array $resolved = [];
    private array $cards = [];
    private array $methods = [];
    private AlternativeCheckout $choices;
    private Quote $quote;

    protected function setUp(): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturnCallback(
            fn (string $path, string $scopeType, int $store): bool => $scopeType === ScopeInterface::SCOPE_STORE
                && $store === 4 && ($this->flags[basename($path)] ?? false)
        );
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturnCallback(fn (string $code): bool => in_array($code, $this->modules, true));

        $customer = $this->createStub(CustomerSession::class);
        $customer->method('isLoggedIn')->willReturnCallback(fn (): bool => $this->loggedIn);
        $customer->method('getCustomerId')->willReturn(9);
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturnCallback(fn (): int => $this->storeId);
        $store->method('getWebsiteId')->willReturn(2);
        $store->method('isCurrentlySecure')->willReturnCallback(fn (): bool => $this->secure);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);

        $checkout = $this->createStub(CheckoutHelper::class);
        $checkout->method('canOnepageCheckout')->willReturnCallback(fn (): bool => $this->nativeCheckout);
        $payments = $this->createStub(MethodList::class);
        $payments->method('getAvailableMethods')->willReturnCallback(fn (): array => $this->methods);
        $config = $this->createStub(Config::class);
        $config->method('orderProtected')->willReturnCallback(fn (): bool => $this->verifyOrder);
        $questions = $this->createStub(OrderFields::class);
        $questions->method('requiresReview')->willReturnCallback(fn (): bool => $this->needsFields);
        $terms = $this->createStub(Terms::class);
        $terms->method('active')->willReturnCallback(fn (): array => $this->hasTerms ? ['agreement'] : []);

        $this->quote = $this->createStub(Quote::class);
        $this->quote->method('getId')->willReturn(20);
        $this->quote->method('getStoreId')->willReturn(4);
        $this->quote->method('getIsActive')->willReturnCallback(fn (): bool => $this->active);
        $this->quote->method('hasItems')->willReturn(true);
        $this->quote->method('__call')->willReturnCallback(fn (string $method): ?int => match ($method) {
            'getCustomerId' => $this->customerId,
            'getGrandTotal' => $this->total,
            default => null,
        });
        $address = $this->createStub(Address::class);
        $address->method('getShippingMethod')->willReturnCallback(fn (): string => $this->shippingMethod);
        $this->quote->method('getShippingAddress')->willReturn($address);

        $sessionQuote = $this->createStub(Quote::class);
        $sessionQuote->method('getId')->willReturnCallback(fn (): int => $this->sessionQuoteId);
        $multishipping = $this->createStub(MultishippingHelper::class);
        $multishipping->method('getQuote')->willReturn($sessionQuote);
        $multishipping->method('isMultishippingCheckoutAvailable')->willReturnCallback(fn (): bool => $this->nativeMulti);
        $tokens = $this->createStub(CustomerTokenManagement::class);
        $tokens->method('getCustomerSessionTokens')->willReturnCallback(fn (): array => $this->cards);
        $services = $this->createStub(ObjectManagerInterface::class);
        $services->method('get')->willReturnCallback(function (string $name) use ($multishipping, $tokens): object {
            $this->resolved[] = $name;
            if ($this->moduleFailure && $name === MultishippingHelper::class) {
                throw new \RuntimeException('Native service unavailable.');
            }
            return match ($name) {
                MultishippingHelper::class => $multishipping,
                CustomerTokenManagement::class => $tokens,
            };
        });
        $this->choices = new AlternativeCheckout(
            $scope,
            $modules,
            $customer,
            $stores,
            $checkout,
            $payments,
            $config,
            $questions,
            $terms,
            $this->createStub(Pickup::class),
            $services
        );

        $method = $this->createStub(VaultPaymentInterface::class);
        $method->method('getProviderCode')->willReturn('card_gateway');
        $this->methods = [$method];
        $this->cards = [$this->card()];
    }

    public function testInactiveFeaturesDoNotResolveOptionalServices(): void
    {
        $this->flags = ['multishipping' => false, 'vault' => true];
        $this->modules = ['Magento_Multishipping'];

        self::assertSame(self::HIDDEN, $this->choices->choices($this->quote));
        self::assertSame([], $this->resolved);
    }

    public function testOnlyAnOwnedActiveCartInTheCurrentSecureStoreCanUseTheLinks(): void
    {
        $this->loggedIn = false;
        self::assertSame(self::HIDDEN, $this->choices->choices($this->quote));
        $this->loggedIn = true;
        $this->customerId = 10;
        self::assertSame(self::HIDDEN, $this->choices->choices($this->quote));
        $this->customerId = 9;
        $this->active = false;
        self::assertSame(self::HIDDEN, $this->choices->choices($this->quote));
        $this->active = true;
        $this->secure = false;
        self::assertSame(self::HIDDEN, $this->choices->choices($this->quote));
        $this->secure = true;
        $this->storeId = 5;
        self::assertSame(self::HIDDEN, $this->choices->choices($this->quote));
        $this->storeId = 4;
        $this->needsFields = true;
        self::assertSame(self::HIDDEN, $this->choices->choices($this->quote));
        self::assertSame([], $this->resolved);
    }

    public function testNativeMultishippingUsesTheSessionCartAndNativeEligibility(): void
    {
        $this->flags['vault'] = false;
        self::assertSame(['multishipping' => true, 'vault' => false], $this->choices->choices($this->quote));
        $this->sessionQuoteId = 21;
        self::assertSame(self::HIDDEN, $this->choices->choices($this->quote));
        $this->sessionQuoteId = 20;
        $this->nativeMulti = false;
        self::assertSame(self::HIDDEN, $this->choices->choices($this->quote));
    }

    public function testSplitShippingPreservesPickupAndCheckoutControls(): void
    {
        $this->shippingMethod = 'instore_pickup';
        self::assertSame(['multishipping' => false, 'vault' => true], $this->choices->choices($this->quote));
        $this->shippingMethod = 'carrier_delivery';
        $this->verifyOrder = true;
        self::assertSame(['multishipping' => false, 'vault' => true], $this->choices->choices($this->quote));
        $this->verifyOrder = false;
        $this->hasTerms = true;
        self::assertSame(['multishipping' => false, 'vault' => true], $this->choices->choices($this->quote));
    }

    public function testVaultUsesOnlyAnEligibleOwnedCardAndReturnsOnlyBooleans(): void
    {
        $this->flags['multishipping'] = false;
        $this->cards = [
            $this->card(customer: 10),
            $this->card(website: 3),
            $this->card(provider: 'another_gateway'),
            $this->card(type: PaymentTokenFactoryInterface::TOKEN_TYPE_ACCOUNT),
        ];
        self::assertSame(self::HIDDEN, $this->choices->choices($this->quote));
        $this->cards[] = $this->card(website: null);
        self::assertSame(['multishipping' => false, 'vault' => true], $this->choices->choices($this->quote));
        $this->total = 0;
        self::assertSame(self::HIDDEN, $this->choices->choices($this->quote));
        $this->total = 100;
        $this->nativeCheckout = false;
        self::assertSame(self::HIDDEN, $this->choices->choices($this->quote));
        $this->nativeCheckout = true;
        $this->methods = [];
        $this->resolved = [];
        self::assertSame(self::HIDDEN, $this->choices->choices($this->quote));
        self::assertSame([], $this->resolved);
    }

    public function testUnavailableMultishippingServiceDoesNotHideVault(): void
    {
        $this->moduleFailure = true;
        self::assertSame(['multishipping' => false, 'vault' => true], $this->choices->choices($this->quote));
    }

    private function card(
        int $customer = 9,
        ?int $website = 2,
        string $type = PaymentTokenFactoryInterface::TOKEN_TYPE_CREDIT_CARD,
        string $provider = 'card_gateway'
    ): PaymentTokenInterface {
        $card = $this->createMock(PaymentTokenInterface::class);
        $card->method('getCustomerId')->willReturn($customer);
        $card->method('getWebsiteId')->willReturn($website);
        $card->method('getType')->willReturn($type);
        $card->method('getPaymentMethodCode')->willReturn($provider);
        $card->expects(self::never())->method('getGatewayToken');
        $card->expects(self::never())->method('getPublicHash');
        $card->expects(self::never())->method('getTokenDetails');
        return $card;
    }
}
