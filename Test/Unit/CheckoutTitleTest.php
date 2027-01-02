<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Plugin\CheckoutTitle;
use Magento\Checkout\Controller\Action;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Framework\View\Page\Title;
use Magento\Framework\View\Result\Page;
use PHPUnit\Framework\TestCase;

class CheckoutTitleTest extends TestCase
{
    private function action(
        string $path = '/checkout/',
        bool $get = true,
        ?string $standard = null,
        string $controller = 'index',
        string $name = 'index'
    ): Action {
        $request = $this->createStub(Http::class);
        $request->method('getControllerName')->willReturn($controller);
        $request->method('getActionName')->willReturn($name);
        $request->method('getOriginalPathInfo')->willReturn($path);
        $request->method('getParam')->willReturn($standard);
        $request->method('isGet')->willReturn($get);
        $action = $this->createStub(Action::class);
        $action->method('getRequest')->willReturn($request);
        return $action;
    }

    private function plugin(Title $title, bool $enabled = true, bool $defer = true): CheckoutTitle
    {
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn($enabled);
        $config->method('deferLayout')->willReturn($defer);
        return new CheckoutTitle($config, $title);
    }

    public function testOnlyFirstTitleLookupAndOnlyMatchingPageAreDeferred(): void
    {
        $config = $this->createStub(PageConfig::class);
        $page = $this->createStub(Page::class);
        $page->method('getConfig')->willReturn($config);
        $shared = $this->createStub(Title::class);
        $normal = $this->createStub(Title::class);
        $plugin = $this->plugin($shared);
        $lookup = static fn () => $plugin->aroundGetTitle($config, static fn () => $normal);
        self::assertSame($normal, $lookup());
        foreach (['/checkout/', '/checkout/index', '/checkout/index/index/'] as $path) {
            $execute = static function () use ($lookup, $page, $shared, $normal) {
                self::assertSame($shared, $lookup());
                self::assertSame($normal, $lookup());
                return $page;
            };
            self::assertSame($page, $plugin->aroundExecute($this->action($path), $execute));
            self::assertSame($normal, $lookup());
            self::assertTrue($plugin->consume($page));
            self::assertFalse($plugin->consume($page));
        }
    }

    public function testOtherRequestsAndDisabledSettingsKeepTheNativeBuilder(): void
    {
        $normal = $this->createStub(Title::class);
        $shared = $this->createStub(Title::class);
        $config = $this->createStub(PageConfig::class);
        $plugin = $this->plugin($shared);
        foreach ([
            [$this->action(get: false), $plugin],
            [$this->action(standard: '1'), $plugin],
            [$this->action('/checkout/cart/'), $plugin],
            [$this->action(controller: 'cart'), $plugin],
            [$this->action(name: 'success'), $plugin],
            [$this->action(), $this->plugin($shared, enabled: false)],
            [$this->action(), $this->plugin($shared, defer: false)],
        ] as [$action, $subject]) {
            $execute = static fn () => $subject->aroundGetTitle($config, static fn () => $normal);
            self::assertSame($normal, $subject->aroundExecute($action, $execute));
        }
    }

    public function testRedirectsExceptionsAndReplacedResultsDoNotLeakState(): void
    {
        $config = $this->createStub(PageConfig::class);
        $normal = $this->createStub(Title::class);
        $plugin = $this->plugin($this->createStub(Title::class));
        $lookup = static fn () => $plugin->aroundGetTitle($config, static fn () => $normal);
        $page = $this->createStub(Page::class);
        $page->method('getConfig')->willReturn($config);
        $redirect = new \stdClass();
        foreach ([$redirect, $this->createStub(Page::class), $page] as $result) {
            $execute = static function () use ($lookup, $result) {
                $lookup();
                return $result;
            };
            self::assertSame($result, $plugin->aroundExecute($this->action(), $execute));
            self::assertFalse($plugin->consume($result === $page ? $this->createStub(Page::class) : $page));
            self::assertFalse($plugin->consume($page));
        }
        try {
            $plugin->aroundExecute($this->action(), static function () use ($lookup) {
                $lookup();
                throw new \RuntimeException('Controller failure');
            });
            self::fail('Expected the controller exception.');
        } catch (\RuntimeException $error) {
            self::assertSame('Controller failure', $error->getMessage());
        }
        self::assertSame($normal, $lookup());
        self::assertFalse($plugin->consume($page));
    }
}
