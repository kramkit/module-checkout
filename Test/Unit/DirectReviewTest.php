<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Api\DirectPaymentInterface;
use KramKit\Checkout\Model\DirectMethods;
use KramKit\Checkout\Model\Review;
use Magento\Checkout\Model\Session;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Payment;
use PHPUnit\Framework\TestCase;

class DirectReviewTest extends TestCase
{
    private const METHOD = 'trade_credit';
    private const QUOTE_ID = 42;

    private DataObject $storage;
    private Quote $quote;
    private Review $review;
    private ?string $revision = 'net-30';

    protected function setUp(): void
    {
        $storage = $this->storage = new DataObject();
        $session = $this->createStub(Session::class);
        $session->method('__call')->willReturnCallback(static fn ($method, $args) => $storage->$method(...$args));
        $session->method('getData')->willReturnCallback(static fn ($key) => $storage->getData($key));

        $provider = $this->createStub(DirectPaymentInterface::class);
        $provider->method('describe')->willReturnCallback(
            fn (Quote $quote) => $this->revision === null ? null : $this->policy($this->revision)
        );
        $this->review = new Review($session, new DirectMethods([self::METHOD => $provider]));

        $address = $this->createStub(Address::class);
        $address->method('getStreet')->willReturn(['Market Street']);
        $payment = $this->createStub(Payment::class);
        $payment->method('getMethod')->willReturn(self::METHOD);
        $this->quote = $this->createStub(Quote::class);
        $this->quote->method('getId')->willReturn(self::QUOTE_ID);
        $this->quote->method('getBillingAddress')->willReturn($address);
        $this->quote->method('getShippingAddress')->willReturn($address);
        $this->quote->method('getAllItems')->willReturn([]);
        $this->quote->method('getPayment')->willReturn($payment);
    }

    public function testReviewBindsTheRenderedPolicyRevision(): void
    {
        $this->revision = 'net-15';
        $token = $this->review->issue($this->quote, [], [], [self::METHOD => $this->policy('net-30')]);

        $this->revision = 'net-30';
        $this->review->check($this->quote, [], $token);

        $this->revision = 'net-15';
        $this->expectException(LocalizedException::class);
        $this->review->check($this->quote, [], $token);
    }

    public function testReviewRejectsAnIneligibleDirectMethod(): void
    {
        $token = $this->review->issue($this->quote, []);
        $this->revision = null;

        $this->expectException(LocalizedException::class);
        $this->review->check($this->quote, [], $token);
    }

    public function testBeginRejectsPolicyChangedAfterCheck(): void
    {
        $token = $this->review->issue($this->quote, []);
        $this->review->check($this->quote, [], $token);
        $this->revision = 'net-15';

        try {
            $this->review->begin($this->quote, [], 'PO-1042');
            self::fail('Placement started after the payment terms changed.');
        } catch (LocalizedException) {
            self::assertNull($this->review->directReview());
            self::assertSame($token, $this->review->token());
        }
    }

    public function testBeginExposesDirectReviewUntilFinish(): void
    {
        $token = $this->review->issue($this->quote, []);
        $this->review->check($this->quote, [], $token);
        self::assertNull($this->review->directReview());

        $this->review->begin($this->quote, [], 'PO-1042');
        self::assertSame('', $this->review->token());
        self::assertSame([
            'method' => self::METHOD,
            'quote_id' => self::QUOTE_ID,
            'store_id' => 0,
            'customer_id' => 0,
            'base_total' => null,
            'total' => null,
            'revision' => 'net-30',
            'reference' => 'PO-1042',
        ], $this->review->directReview());

        $this->review->finish();
        self::assertNull($this->review->directReview());
        self::assertSame('', $this->review->token());
    }

    public function testLimiterRestoresConfirmationWithTheOriginalPaymentRevision(): void
    {
        $terms = ['Trade credit agreement'];
        $token = $this->review->issue($this->quote, $terms);
        $saved = $this->storage->getData('kramkit_checkout_review');
        $this->review->check($this->quote, $terms, $token);
        $this->review->begin($this->quote, [], 'PO-1042');
        $this->review->rejectedByLimiter($this->quote);
        $this->review->finish();

        self::assertSame($saved, $this->storage->getData('kramkit_checkout_review'));
        self::assertSame($token, $this->review->token());
        self::assertNull($this->review->directReview());
        $this->review->check($this->quote, $terms, $token);

        $this->revision = 'net-15';
        $this->expectException(LocalizedException::class);
        $this->review->check($this->quote, $terms, $token);
    }

    private function policy(string $revision): array
    {
        return [
            'instructions' => 'Use your purchase order number.',
            'reference_required' => true,
            'revision' => $revision,
        ];
    }
}
