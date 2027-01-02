<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\Express;
use KramKit\Checkout\Model\OrderFields;
use KramKit\Checkout\Model\Pickup;
use KramKit\Checkout\Model\Review;
use KramKit\Checkout\Model\Terms;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\Store;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ExpressTest extends TestCase
{
    #[DataProvider('contexts')]
    public function testOnlyEligibleCartsReceiveAOneTimeOffer(string $case): void
    {
        $wallets = $case === 'wallets';
        $offered = $case === 'eligible' ? [Express::PAYPAL] : [];
        if ($wallets) {
            $offered = array_keys(array_filter(Express::BUTTONS, 'class_exists'));
        }
        $store = $this->createStub(Store::class);
        $store->method('isCurrentlySecure')->willReturn($case !== 'http');
        $quote = $this->createStub(Quote::class);
        $quote->method('getStore')->willReturn($store);
        $quote->method('getStoreId')->willReturn(2);
        $quote->method('isVirtual')->willReturn($case === 'virtual');
        $quote->method('__call')->willReturnCallback(static fn ($name) => match ($name) {
            'getGrandTotal' => $case === 'free' ? 0.0 : 10.0,
            'getIsMultiShipping' => $case === 'multi',
            default => null,
        });
        $address = $this->createStub(Quote\Address::class);
        $address->method('getShippingMethod')->willReturn($case === 'pickup' ? 'instore_pickup' : '');
        $quote->method('getShippingAddress')->willReturn($address);
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturnCallback(static function ($path, $scope, $id) use ($case) {
            self::assertSame(2, $id);
            if ($case === 'wallets') {
                return !str_contains($path, 'paypal');
            }
            return $case !== 'disabled' && !str_contains($path, 'braintree')
                && !($case === 'hidden' && str_ends_with($path, 'visible_on_cart'));
        });
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn($case !== 'uninstalled');
        $config = $this->createStub(Config::class);
        $config->method('orderProtected')->willReturn($case === 'captcha');
        $config->method('allowedPayments')->willReturn($case === 'disallowed' ? [] : [Express::PAYPAL]);
        $terms = $this->createStub(Terms::class);
        $terms->method('active')->willReturn($case === 'terms' ? [['manual' => true]] : []);
        $questions = $this->createStub(OrderFields::class);
        $questions->method('requiresReview')->willReturn($case === 'questions');
        $pickup = $this->createStub(Pickup::class);
        $pickup->method('selected')->willReturn($case === 'retained pickup' ? 'store' : '');
        $review = $this->createMock(Review::class);
        $review->expects($offered ? self::once() : self::never())
            ->method('offerExpress')->with($quote, $offered)->willReturn('offer');
        $express = new Express($scope, $modules, $config, $terms, $questions, $pickup, $review);
        [$token, $options] = $express->offer($quote);
        self::assertSame($offered ? 'offer' : '', $token);
        self::assertSame($offered, array_keys($options));
    }

    public static function contexts(): array
    {
        return array_map(static fn ($name) => [$name], [
            'eligible', 'wallets', 'http', 'virtual', 'free', 'multi', 'pickup', 'retained pickup', 'disabled',
            'uninstalled', 'disallowed', 'hidden', 'captcha', 'questions', 'terms',
        ]);
    }
}
