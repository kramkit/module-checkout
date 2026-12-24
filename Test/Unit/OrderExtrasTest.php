<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\OrderExtras;
use Magento\Customer\Api\AccountManagementInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Validator\EmailAddress;
use Magento\Newsletter\Model\SubscriptionManagerInterface;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\TestCase;

class OrderExtrasTest extends TestCase
{
    public function testReadRequiresExplicitOptInAndCleansComment(): void
    {
        $config = $this->createStub(Config::class);
        $config->method('showComment')->willReturn(true);
        $config->method('showNewsletter')->willReturn(true);
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(true);
        $editor = new OrderExtras($config, $scope, $this->createStub(SubscriptionManagerInterface::class),
            $this->createStub(AccountManagementInterface::class), $this->createStub(EmailAddress::class));
        $quote = $this->createStub(Quote::class);
        self::assertSame(['comment' => 'Hello', 'subscribe' => false],
            $editor->read($quote, ['comment' => '<b>Hello</b>', 'subscribe' => 'yes']));
        self::assertTrue($editor->read($quote, ['subscribe' => '1'])['subscribe']);
    }

    public function testNoSubscriptionWithoutExplicitOptIn(): void
    {
        $manager = $this->createMock(SubscriptionManagerInterface::class);
        $manager->expects(self::never())->method('subscribe');
        $manager->expects(self::never())->method('subscribeCustomer');
        $editor = new OrderExtras($this->createStub(Config::class), $this->createStub(ScopeConfigInterface::class),
            $manager, $this->createStub(AccountManagementInterface::class), $this->createStub(EmailAddress::class));
        $editor->afterOrder($this->createStub(Quote::class), ['subscribe' => false]);
    }

    public function testGuestPolicySuppressesOptIn(): void
    {
        $config = $this->createStub(Config::class);
        $config->method('showNewsletter')->willReturn(true);
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturnCallback(static fn ($path) => $path === 'newsletter/general/active');
        $editor = new OrderExtras($config, $scope, $this->createStub(SubscriptionManagerInterface::class),
            $this->createStub(AccountManagementInterface::class), $this->createStub(EmailAddress::class));
        self::assertFalse($editor->canSubscribe($this->createStub(Quote::class)));
    }
    public function testSubmitAppliesSanitizedCommentInQuoteStore(): void
    {
        $config = $this->createMock(Config::class);
        $config->expects(self::exactly(2))->method('showComment')->with(17)->willReturn(true);
        $editor = new OrderExtras($config, $this->createStub(ScopeConfigInterface::class),
            $this->createStub(SubscriptionManagerInterface::class), $this->createStub(AccountManagementInterface::class),
            $this->createStub(EmailAddress::class));
        $quote = $this->createMock(Quote::class);
        $quote->method('getStoreId')->willReturn(17);
        $quote->expects(self::once())->method('setCustomerNote')->with('Delivery note');
        $quote->expects(self::once())->method('setCustomerNoteNotify')->with(false);
        $editor->applyAtSubmit($quote, ['comment' => '<b>Delivery note</b>']);
    }

    public function testNewsletterUsesQuoteStoreAndSwallowsFailures(): void
    {
        $config = $this->createMock(Config::class);
        $config->expects(self::once())->method('showNewsletter')->with(17)->willThrowException(new \RuntimeException());
        $editor = new OrderExtras($config, $this->createStub(ScopeConfigInterface::class),
            $this->createStub(SubscriptionManagerInterface::class), $this->createStub(AccountManagementInterface::class),
            $this->createStub(EmailAddress::class));
        $quote = $this->createStub(Quote::class);
        $quote->method('getStoreId')->willReturn(17);
        $editor->afterOrder($quote, ['subscribe' => true]);
    }

}
