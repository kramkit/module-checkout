<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Controller\Kramkit\Wallet;
use KramKit\Checkout\Model\Availability;
use KramKit\Checkout\Model\Express;
use KramKit\Checkout\Model\Review;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Event\ManagerInterface as Events;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Page\Config;
use Magento\Framework\View\Page\Title;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Quote\Api\Data\PaymentMethodInterface;
use Magento\Quote\Api\PaymentMethodManagementInterface;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class WalletTest extends TestCase
{
    #[DataProvider('cases')]
    public function testNativeHandoffRechecksEligibility(string $code, string $case): void
    {
        if (isset(Express::BUTTONS[$code]) && !class_exists(Express::BUTTONS[$code])) {
            self::markTestSkipped('Optional Braintree extension unavailable.');
        }
        $request = $this->createStub(Http::class);
        $request->method('getPostValue')->willReturn($code . ':offer');
        $key = $this->createStub(Validator::class);
        $key->method('validate')->willReturn($case !== 'csrf');
        $quote = $this->createStub(Quote::class);
        $quote->method('getId')->willReturn(27);
        $availability = $this->createMock(Availability::class);
        $availability->expects($case === 'csrf' ? self::never() : self::once())->method('current')->willReturn($quote);
        $review = $this->createStub(Review::class);
        $review->method('claimExpress')->willReturn($case !== 'expired');
        $express = $this->createStub(Express::class);
        $express->method('choices')->willReturn($case === 'disabled' ? [] : [$code => 'Wallet']);
        $method = $this->createStub(PaymentMethodInterface::class);
        $method->method('getCode')->willReturn($case === 'removed' ? 'different' : $code);
        $methods = $this->createMock(PaymentMethodManagementInterface::class);
        $checkList = !in_array($case, ['csrf', 'expired', 'disabled'], true);
        $methods->expects($checkList ? self::once() : self::never())->method('getList')->with(27)->willReturn([$method]);
        $pages = $this->createMock(PageFactory::class);
        $redirects = $this->createMock(RedirectFactory::class);
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects($case === 'ok' ? self::never() : self::once())->method('addNoticeMessage');
        $showWallet = $checkList && $code !== Express::PAYPAL && $case !== 'removed';
        if ($showWallet) {
            $page = $this->createMock(Page::class);
            $pages->expects(self::once())->method('create')->willReturn($page);
            $page->expects(self::exactly(2))->method('setHeader');
            $config = $this->createStub(Config::class);
            $config->method('getTitle')->willReturn($this->createStub(Title::class));
            $page->method('getConfig')->willReturn($config);
            $layout = $this->createMock(LayoutInterface::class);
            $page->method('getLayout')->willReturn($layout);
            $container = $this->createMock(Template::class);
            $layout->expects(self::once())->method('getBlock')->with('kramkit.express.wallet')->willReturn($container);
            $button = $this->createMock(Express::BUTTONS[$code]);
            $layout->expects(self::once())->method('createBlock')->with(Express::BUTTONS[$code])->willReturn($button);
            $button->method('isActive')->willReturn($case !== 'inactive');
            $button->expects($case === 'inactive' ? self::never() : self::once())->method('toHtml')
                ->willReturn($case === 'empty' ? '' : '<button>Wallet</button>');
            $container->expects($case === 'ok' ? self::once() : self::never())->method('setData')
                ->with('wallet_button', '<button>Wallet</button>');
        } else {
            $pages->expects(self::never())->method('create');
        }

        if ($showWallet && $case === 'ok') {
            $redirects->expects(self::never())->method('create');
            $expected = $page;
        } else {
            $expected = $this->createMock(Redirect::class);
            $redirects->expects(self::once())->method('create')->willReturn($expected);
            $args = $case === 'ok' ? ['paypal/express/start', ['_secure' => true, 'button' => 1]] : ['checkout/cart'];
            $expected->expects(self::once())->method('setPath')->with(...$args)->willReturnSelf();
        }
        $events = $this->createMock(Events::class);
        $events->expects($case === 'ok' ? self::once() : self::never())->method('dispatch')
            ->with('kramkit_checkout_wallet_prepared', ['quote' => $quote]);
        $action = new Wallet(
            $request, $key, $availability, $express, $review, $methods, $pages, $redirects, $messages, $events, new NullLogger()
        );
        self::assertSame($expected, $action->execute());
    }

    public static function cases(): iterable
    {
        foreach (['ok', 'csrf', 'expired', 'disabled', 'removed'] as $case) {
            yield 'PayPal ' . $case => [Express::PAYPAL, $case];
        }
        foreach (array_keys(Express::BUTTONS) as $code) {
            foreach (['ok', 'inactive', 'empty'] as $case) {
                yield $code . ' ' . $case => [$code, $case];
            }
        }
    }
}
