<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\OrderRecovery;
use Magento\Checkout\Model\Session;
use Magento\Framework\DataObject;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class OrderRecoveryTest extends TestCase
{
    private DataObject $markers;
    private Session $session;
    private Quote $quote;
    private ?int $customer = null;

    protected function setUp(): void
    {
        $this->markers = new DataObject([
            'last_quote_id' => 42, 'last_success_quote_id' => 42,
            'last_order_id' => 101, 'last_real_order_id' => '000000101',
        ]);
        $this->session = $this->createStub(Session::class);
        $this->session->method('__call')->willReturnCallback(fn ($method, $args) => $this->markers->$method(...$args));
        $this->quote = $this->createStub(Quote::class);
        $this->quote->method('getId')->willReturn(42);
        $this->quote->method('getStoreId')->willReturn(2);
        $this->quote->method('__call')->willReturnCallback(fn ($method) => match ($method) {
            'getCustomerId' => $this->customer,
            'getQuoteCurrencyCode' => 'EUR',
            'getGrandTotal' => '22.5000',
            default => null,
        });
    }

    private function order(array $changes = []): void
    {
        $payment = $this->createStub(Payment::class);
        $payment->method('getMethod')->willReturn('purchaseorder');
        $order = $this->createStub(Order::class);
        foreach ($changes + [
            'getId' => '101', 'getIncrementId' => '000000101', 'getQuoteId' => 42,
            'getCustomerId' => $this->customer, 'getStoreId' => 2, 'getOrderCurrencyCode' => 'EUR',
            'getGrandTotal' => 22.50, 'getState' => Order::STATE_NEW, 'getPayment' => $payment,
        ] as $method => $value) {
            $order->method($method)->willReturn($value);
        }
        $this->session->method('getLastRealOrder')->willReturn($order);
    }

    private function recover(bool $expected, string $method = 'purchaseorder'): ?int
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($expected ? self::once() : self::never())->method('warning')
            ->with(self::anything(), ['type' => \RuntimeException::class]);
        $model = new OrderRecovery($this->session, $logger);
        return $model->confirmed($this->quote, $method, new \RuntimeException('Observer failed'));
    }

    public function testLateFailureReturnsVerifiedGuestOrder(): void
    {
        $this->order();
        self::assertSame(101, $this->recover(true));
    }

    public function testLateFailureReturnsVerifiedCustomerOrder(): void
    {
        $this->customer = 55;
        $this->order(['getState' => Order::STATE_PROCESSING]);
        self::assertSame(101, $this->recover(true));
    }

    public static function mismatches(): array
    {
        return [
            ['getId', 102], ['getIncrementId', '000000102'], ['getQuoteId', 43], ['getCustomerId', 55],
            ['getStoreId', 3], ['getOrderCurrencyCode', 'USD'], ['getGrandTotal', 25.00], ['getPayment', null],
            ['getState', Order::STATE_CANCELED], ['getState', Order::STATE_PENDING_PAYMENT],
        ];
    }

    #[DataProvider('mismatches')]
    public function testOtherOrUnconfirmedOrdersCannotBecomeSuccess(string $field, mixed $value): void
    {
        $this->order([$field => $value]);
        self::assertNull($this->recover(false));
    }

    public function testMissingSuccessMarkerOrDifferentMethodCannotRecover(): void
    {
        $this->order();
        self::assertNull($this->recover(false, 'checkmo'));
        $this->markers->unsetData('last_success_quote_id');
        self::assertNull($this->recover(false));
    }

    public function testProviderCannotTriggerAnOrderLookup(): void
    {
        $session = $this->createMock(Session::class);
        $session->expects(self::never())->method('getLastRealOrder');
        $recovery = new OrderRecovery($session, $this->createStub(LoggerInterface::class));
        self::assertNull($recovery->confirmed($this->quote, 'paypal_express', new \RuntimeException()));
    }

    public function testLookupFailureLeavesOriginalFailureInControl(): void
    {
        $this->session->method('getLastRealOrder')->willThrowException(new \RuntimeException('Unavailable'));
        self::assertNull($this->recover(false));
    }
}
