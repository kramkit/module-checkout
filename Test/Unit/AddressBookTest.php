<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\AddressBook;
use KramKit\Checkout\Model\AddressForm;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Model\Session;
use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\TestCase;

class AddressBookTest extends TestCase
{
    private function guest(): array
    {
        $session = $this->createStub(Session::class);
        $session->method('getCustomerId')->willReturn(null);
        $session->method('isLoggedIn')->willReturn(false);
        $customers = $this->createStub(CustomerRepositoryInterface::class);
        $form = $this->createStub(AddressForm::class);
        return [new AddressBook($session, $customers, $form, $this->createStub(CheckoutSession::class), $this->createStub(AddressRepositoryInterface::class)), $this->createStub(Quote::class)];
    }

    public function testGuestCannotSelectAnAccountAddress(): void
    {
        [$book, $quote] = $this->guest();
        self::assertSame([], $book->choices($quote));
        $this->expectException(LocalizedException::class);
        $book->apply($quote, ['saved_address' => '42'], 'address');
    }

    public function testNewAddressClearsPostedFieldsAndSaveFlag(): void
    {
        [$book, $quote] = $this->guest();
        $post = $book->apply($quote, ['saved_billing' => '', 'billing' => ['firstname' => 'Old'], 'save_billing' => '1'], 'billing');
        self::assertSame([], $post['billing']);
        self::assertSame('0', $post['save_billing']);
    }

    public function testUnknownGroupIsRejected(): void
    {
        [$book, $quote] = $this->guest();
        $this->expectException(LocalizedException::class);
        $book->apply($quote, [], 'other');
    }
}
