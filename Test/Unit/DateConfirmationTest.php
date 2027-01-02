<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\DateConfirmation;
use Magento\Checkout\Model\Session;
use Magento\Framework\DataObject;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Sales\Model\Order;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DateConfirmationTest extends TestCase
{
    private DataObject $storage;
    private DateConfirmation $confirmation;
    private Quote $quote;
    private ?Order $order = null;
    private int $storeId = 7;
    private string $shipping = 'flatrate_flatrate';

    protected function setUp(): void
    {
        $storage = $this->storage = new DataObject(['last_order_id' => 18, 'last_quote_id' => 26]);
        $session = $this->createStub(Session::class);
        $session->method('__call')->willReturnCallback(static fn ($method, $args) => $storage->$method(...$args));
        $session->method('getData')->willReturnCallback(static fn ($key) => $storage->getData($key));
        $session->method('getLastRealOrder')->willReturnCallback(fn () => $this->order);
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturnCallback(fn () => $this->storeId);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $this->confirmation = new DateConfirmation($session, $stores);
        $address = $this->createStub(Address::class);
        $address->method('getShippingMethod')->willReturnCallback(fn () => $this->shipping);
        $this->quote = $this->createStub(Quote::class);
        $this->quote->method('getId')->willReturn(26);
        $this->quote->method('getStoreId')->willReturn(7);
        $this->quote->method('getShippingAddress')->willReturn($address);
    }

    public function testDisplaysTheServerOptionOnceWithoutOtherAnswers(): void
    {
        $fields = ['requested_date' => ['options' => ['2028-02-29' => '29 février 2028']]];
        $selection = $this->confirmation->selection($fields, [
            'requested_date' => ' 2028-02-29 ', 'display' => 'other', 'note' => 'private',
        ]);
        self::assertSame(['date' => '2028-02-29', 'display' => '29 février 2028'], $selection);
        $this->confirmation->remember($this->quote, 18, $selection);
        $data = $this->confirmation->consume();
        self::assertSame('29 février 2028', $data['display']);
        self::assertFalse($data['pickup']);
        self::assertArrayNotHasKey('note', $data);
        self::assertNull($this->confirmation->consume());
    }

    public function testPickupAndOrdersWithoutDates(): void
    {
        $this->shipping = 'instore_pickup';
        $selection = ['date' => '2027-01-03', 'display' => 'Jan 3, 2027'];
        $this->confirmation->remember($this->quote, 18, $selection);
        self::assertTrue($this->confirmation->consume()['pickup']);
        $this->confirmation->remember($this->quote, 18, $selection);
        $this->confirmation->remember($this->quote, 19, null);
        self::assertNull($this->confirmation->consume());
    }

    public function testPickupLocationIsShownOnceEvenWithoutADate(): void
    {
        $this->shipping = 'instore_pickup';
        $location = 'Riverside, 10 Rue du Marché, Paris, 75001';
        $this->confirmation->remember($this->quote, 18, null, $location);
        $data = $this->confirmation->consume();
        self::assertSame($location, $data['location']);
        self::assertNull($data['date']);
        self::assertNull($data['display']);
        self::assertNull($this->confirmation->consume());
    }

    public function testDeliveryDiscardsAnyPickupLocation(): void
    {
        $date = ['date' => '2027-01-03', 'display' => 'Jan 3, 2027'];
        $this->confirmation->remember($this->quote, 18, $date, 'Old location');
        self::assertNull($this->confirmation->consume()['location']);
        $this->confirmation->remember($this->quote, 18, null, 'Old location');
        self::assertNull($this->confirmation->consume());
    }

    public function testProviderHandoffRequestsOneRefreshWithoutReceiptDetails(): void
    {
        $this->confirmation->rememberCart($this->quote);
        self::assertNull($this->confirmation->consume());
        self::assertTrue($this->confirmation->consumeCartRefresh());
        self::assertFalse($this->confirmation->consumeCartRefresh());
    }

    public function testOrderWithoutADateAlsoRefreshesTheCart(): void
    {
        $this->confirmation->remember($this->quote, 18, null);
        self::assertNull($this->confirmation->consume());
        self::assertTrue($this->confirmation->consumeCartRefresh());
    }

    public function testUnrelatedSuccessDiscardsARefreshRequest(): void
    {
        foreach ([[0, 26, 7], [18, 30, 7], [18, 26, 8]] as [$order, $quote, $store]) {
            $this->confirmation->rememberCart($this->quote);
            $this->storage->setLastOrderId($order)->setLastQuoteId($quote);
            $this->storeId = $store;
            self::assertFalse($this->confirmation->consumeCartRefresh());
            $this->storage->setLastOrderId(18)->setLastQuoteId(26);
            $this->storeId = 7;
            self::assertFalse($this->confirmation->consumeCartRefresh());
        }
    }

    #[DataProvider('mismatches')]
    public function testAConfirmationCannotMoveBetweenOrders(int $order, int $quote, int $store): void
    {
        $this->confirmation->remember($this->quote, 18, ['date' => '2027-01-03', 'display' => 'Jan 3, 2027']);
        $this->storage->setLastOrderId($order)->setLastQuoteId($quote);
        $this->storeId = $store;
        self::assertNull($this->confirmation->consume());
        $this->storage->setLastOrderId(18)->setLastQuoteId(26);
        $this->storeId = 7;
        self::assertNull($this->confirmation->consume());
    }

    public static function mismatches(): array
    {
        return [[17, 26, 7], [18, 27, 7], [18, 26, 8]];
    }

    public function testUnavailableSessionCannotTurnAPlacedOrderIntoAFailedAttempt(): void
    {
        $session = $this->createMock(Session::class);
        $session->expects(self::once())->method('__call')->with('setData', self::anything())
            ->willThrowException(new \RuntimeException('Session unavailable'));
        $confirmation = new DateConfirmation($session, $this->createStub(StoreManagerInterface::class));
        $confirmation->remember($this->quote, 18, ['date' => '2027-01-03', 'display' => 'Jan 3, 2027']);
    }

    public function testOnlyOfferedDatesCanBeConfirmed(): void
    {
        $fields = ['requested_date' => ['options' => ['2027-01-03' => 'Jan 3, 2027']]];
        foreach ([null, [], ['requested_date' => ''], ['requested_date' => ['2027-01-03']],
            ['requested_date' => '2027-01-04'], ['comment' => 'Preferred delivery date — 2027-01-03']] as $values) {
            self::assertNull($this->confirmation->selection($fields, $values));
        }
        self::assertNull($this->confirmation->selection([], ['requested_date' => '2027-01-03']));
    }

    private function placedOrder(array $overrides = []): Order
    {
        $order = $this->createStub(Order::class);
        foreach ($overrides + [
            'getId' => '18',
            'getQuoteId' => '26',
            'getStoreId' => '7',
            'getIsVirtual' => false,
            'getShippingMethod' => 'carrier_standard',
            'getShippingDescription' => 'Courier & parcel',
            'getGrandTotal' => '22.5000',
            'getState' => Order::STATE_PROCESSING,
        ] as $method => $value) {
            $order->method($method)->willReturn($value);
        }
        $order->method('formatPriceTxt')->willReturnCallback(static function ($amount) {
            self::assertSame('22.5000', $amount);
            return '22,50 €';
        });
        return $order;
    }

    public function testProviderReturnShowsFinalDeliveryAndOrderCurrencyOnce(): void
    {
        $this->order = $this->placedOrder();
        self::assertNull($this->confirmation->consumeSuccess());
        $this->confirmation->rememberCart($this->quote);
        $success = $this->confirmation->consumeSuccess();
        self::assertNull($success['request']);
        self::assertSame([
            'method' => 'Courier & parcel', 'total' => '22,50 €', 'pending' => false,
        ], $success['delivery']);
        self::assertNull($this->confirmation->consumeSuccess());
    }

    public function testPendingPaymentKeepsTheRequestedDate(): void
    {
        $this->order = $this->placedOrder(['getState' => Order::STATE_PENDING_PAYMENT]);
        $this->confirmation->remember($this->quote, 18, ['date' => '2027-01-03', 'display' => 'Jan 3, 2027']);
        $success = $this->confirmation->consumeSuccess();
        self::assertSame('2027-01-03', $success['request']['date']);
        self::assertTrue($success['delivery']['pending']);
        self::assertNull($this->confirmation->consumeSuccess());
    }

    public function testOnlyMatchingPhysicalDeliveriesShowOrderDetails(): void
    {
        foreach ([
            ['getId' => 21], ['getQuoteId' => 31], ['getStoreId' => 8], ['getIsVirtual' => true],
            ['getState' => Order::STATE_CANCELED], ['getShippingMethod' => 'instore_pickup'],
            ['getShippingMethod' => null], ['getShippingDescription' => ' '],
        ] as $changes) {
            $this->order = $this->placedOrder($changes);
            $this->confirmation->rememberCart($this->quote);
            self::assertSame(['request' => null, 'delivery' => null], $this->confirmation->consumeSuccess());
        }
    }

    public function testMatchingPickupShowsFinalTotalAndPendingStatusOnce(): void
    {
        $this->shipping = 'instore_pickup';
        $this->order = $this->placedOrder([
            'getShippingMethod' => $this->shipping,
            'getShippingDescription' => 'Store pickup',
            'getState' => Order::STATE_PENDING_PAYMENT,
        ]);
        $this->confirmation->remember($this->quote, 18, null, 'Market Square');
        $success = $this->confirmation->consumeSuccess();
        self::assertSame('Market Square', $success['request']['location']);
        self::assertSame([
            'method' => 'Store pickup', 'total' => '22,50 €', 'pending' => true,
        ], $success['delivery']);
        self::assertNull($this->confirmation->consumeSuccess());
    }

    public function testUnavailableOrderDoesNotLoseThePickupInstructions(): void
    {
        $this->shipping = 'instore_pickup';
        $this->confirmation->remember($this->quote, 18, null, 'Market Square');
        $success = $this->confirmation->consumeSuccess();
        self::assertNull($success['delivery']);
        self::assertSame('Market Square', $success['request']['location']);
    }

    public function testFailedOrderReadKeepsTheDateAndDoesNotRepeatTheConfirmation(): void
    {
        $this->order = $this->createStub(Order::class);
        $this->order->method('getId')->willThrowException(new \RuntimeException('Unavailable order'));
        $this->confirmation->remember($this->quote, 18, ['date' => '2027-01-03', 'display' => 'Jan 3, 2027']);
        $success = $this->confirmation->consumeSuccess();
        self::assertNull($success['delivery']);
        self::assertSame('Jan 3, 2027', $success['request']['display']);
        self::assertNull($this->confirmation->consumeSuccess());
    }
}
