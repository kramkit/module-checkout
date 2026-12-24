<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\Review;
use Magento\Checkout\Model\Session;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Payment;
use PHPUnit\Framework\TestCase;

class ReviewTest extends TestCase
{
    private DataObject $storage;
    private Quote $quote;
    private Review $review;
    private float $amount = 19.99;

    protected function setUp(): void
    {
        $storage = $this->storage = new DataObject();
        $session = $this->createStub(Session::class);
        $session->method('__call')->willReturnCallback(static fn ($method, $args) => $storage->$method(...$args));
        $session->method('getData')->willReturnCallback(static fn ($key) => $storage->getData($key));
        $this->review = new Review($session);

        $address = $this->createStub(Address::class);
        $address->method('getStreet')->willReturn(['Main Street']);
        $this->quote = $this->createStub(Quote::class);
        $this->quote->method('getBillingAddress')->willReturn($address);
        $this->quote->method('getShippingAddress')->willReturn($address);
        $this->quote->method('getAllItems')->willReturn([]);
        $this->quote->method('getPayment')->willReturn($this->createStub(Payment::class));
        $this->quote->method('__call')->willReturnCallback(fn ($name) => $name === 'getGrandTotal' ? $this->amount : null);
    }

    public function testNewReviewReplacesOldOne(): void
    {
        $expired = $this->review->issue($this->quote, []);
        $token = $this->review->issue($this->quote, []);
        self::assertNotSame($token, $expired);
        $this->review->check($this->quote, [], $token);
        $this->expectException(LocalizedException::class);
        $this->review->check($this->quote, [], $expired);
    }

    public function testUpdatedTermsRequireConfirmation(): void
    {
        $token = $this->review->issue($this->quote, ['first version']);
        $this->expectException(LocalizedException::class);
        $this->review->check($this->quote, ['revised terms'], $token);
    }

    public function testTotalChangeDuringPaymentStopsOrderSubmission(): void
    {
        $this->review->begin($this->quote);
        $this->amount = 22.00;
        $this->expectException(LocalizedException::class);
        $this->review->verifyBeforeSubmit($this->quote);
    }

    public function testReviewCannotBeReplayedAfterStartingPayment(): void
    {
        $token = $this->review->issue($this->quote, []);
        $this->review->begin($this->quote);
        $this->review->finish();
        $this->review->verifyBeforeSubmit($this->quote);
        $this->expectException(LocalizedException::class);
        $this->review->check($this->quote, [], $token);
    }

    public function testSessionReviewRetainsRatesAndScopesExtrasToTheAttempt(): void
    {
        $rates = ['ground' => ['price' => 3.0]];
        $token = $this->review->issue($this->quote, [], $rates);
        self::assertSame($token, $this->review->token());
        self::assertSame($rates, $this->review->rates());
        $note = ['comment' => 'Call at the gate'];
        $this->review->begin($this->quote, $note);
        self::assertSame('', $this->review->token());
        self::assertSame([], $this->review->rates());
        self::assertSame($note, $this->review->verifyBeforeSubmit($this->quote));
        $this->review->finish();
        self::assertNull($this->review->verifyBeforeSubmit($this->quote));
    }

    public function testApprovalRotatesTheReviewAndCanBeClaimedOnlyOnce(): void
    {
        $old = $this->review->issue($this->quote, ['policy'], ['ground']);
        $expires = $this->storage->getData('kramkit_checkout_review')['expires'];
        $this->review->pause($this->quote, ['code' => 'card', 'nonce' => 'untrusted']);
        $approval = $this->review->approval($this->quote, ['policy']);
        self::assertSame('', $this->review->token());
        self::assertSame($expires, $this->storage->getData('kramkit_checkout_review')['expires']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{48}$/D', $approval['nonce']);
        self::assertSame($approval, $this->review->claim($this->quote, ['policy'], $approval['nonce']));
        self::assertSame(['ground'], $this->review->rates());
        self::assertNotSame($old, $this->review->token());
        $this->review->check($this->quote, ['policy'], $this->review->token());
        $this->expectException(LocalizedException::class);
        $this->review->claim($this->quote, ['policy'], $approval['nonce']);
    }

    public function testInvalidAttemptDoesNotInvalidateAnUnrelatedApproval(): void
    {
        $token = $this->review->issue($this->quote, []);
        $this->review->pause($this->quote, ['code' => 'card']);
        $approval = $this->review->approval($this->quote, []);
        try {
            $this->review->claim($this->quote, [], $token);
            self::fail('The old review token was accepted.');
        } catch (LocalizedException) {
            self::assertSame($approval, $this->review->approval($this->quote, []));
        }
        $this->expectException(LocalizedException::class);
        $this->review->check($this->quote, [], $token);
    }

    public function testApprovalIsBoundToPriceAndTerms(): void
    {
        $this->review->issue($this->quote, ['current']);
        $this->review->pause($this->quote, []);
        $nonce = $this->review->approval($this->quote, ['current'])['nonce'];
        try {
            $this->review->claim($this->quote, ['revised'], $nonce);
            self::fail('Revised terms were accepted.');
        } catch (LocalizedException) {
            self::assertSame($nonce, $this->review->approval($this->quote, ['current'])['nonce']);
        }
        $this->amount += 0.01;
        $this->expectException(LocalizedException::class);
        $this->review->claim($this->quote, ['current'], $nonce);
    }

    public function testApprovalCannotExtendTheReviewLifetime(): void
    {
        $this->review->issue($this->quote, []);
        $this->review->pause($this->quote, []);
        $entry = $this->storage->getData('kramkit_checkout_review');
        $entry['expires'] = time() - 1;
        $this->storage->setData('kramkit_checkout_review', $entry);
        $this->expectException(LocalizedException::class);
        $this->review->claim($this->quote, [], $entry['approval']['nonce']);
    }

    public function testSessionReviewHasLimitedLifetime(): void
    {
        $token = $this->review->issue($this->quote, []);
        $entry = $this->storage->getData('kramkit_checkout_review');
        self::assertLessThanOrEqual(time() + 900, $entry['expires']);
        $entry['expires'] = time() - 1;
        $this->storage->setData('kramkit_checkout_review', $entry);
        $this->expectException(LocalizedException::class);
        $this->review->check($this->quote, [], $token);
    }

    public function testLimiterRejectionKeepsTheOriginalConfirmationAndExpiry(): void
    {
        $token = $this->review->issue($this->quote, ['policy']);
        $saved = $this->storage->getData('kramkit_checkout_review');
        $this->review->begin($this->quote);
        $this->review->rejectedByLimiter($this->quote);
        $this->review->finish();
        $this->review->check($this->quote, ['policy'], $token);
        self::assertSame($saved, $this->storage->getData('kramkit_checkout_review'));
    }

    public function testLimiterCannotRestoreAChangedCart(): void
    {
        $this->review->issue($this->quote, []);
        $this->review->begin($this->quote);
        $this->amount += 5;
        $this->review->rejectedByLimiter($this->quote);
        $this->review->finish();
        self::assertSame('', $this->review->token());
    }
}
