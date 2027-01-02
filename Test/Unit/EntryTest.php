<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\Availability;
use KramKit\Checkout\Model\AvailabilityFactory;
use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\Renderer;
use KramKit\Checkout\Model\RendererFactory;
use KramKit\Checkout\Plugin\CheckoutTitle;
use KramKit\Checkout\Plugin\Entry;
use Magento\Framework\App\FrontControllerInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\View\LayoutFactory;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Framework\View\Result\Page;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class EntryTest extends TestCase
{
    public static function scenarios(): array
    {
        return [
            'standalone' => [true, true, false],
            'ordinary layout' => [false, true, false],
            'unavailable' => [true, false, false],
            'rendering error' => [true, true, true],
        ];
    }

    #[DataProvider('scenarios')]
    public function testNativePageSurvivesFallback(bool $deferred, bool $available, bool $fails): void
    {
        $request = $this->createStub(Http::class);
        $request->method('isGet')->willReturn(true);
        $request->method('getOriginalPathInfo')->willReturn('/checkout/');
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn(true);
        $page = $this->createStub(Page::class);
        $pageConfig = $this->createMock(PageConfig::class);
        $page->method('getConfig')->willReturn($pageConfig);
        $pageConfig->expects($deferred && (!$available || $fails) ? self::once() : self::never())
            ->method('publicBuild');

        $title = $this->createStub(CheckoutTitle::class);
        $title->method('consume')->willReturn($deferred);
        $layout = $this->createStub(LayoutInterface::class);
        $layouts = $this->createMock(LayoutFactory::class);
        $layouts->expects($available && $deferred ? self::once() : self::never())
            ->method('create')->willReturn($layout);

        $quote = $this->createStub(Quote::class);
        $availability = $this->createStub(Availability::class);
        $availability->method('current')->willReturn($available ? $quote : null);
        $factory = $this->createStub(AvailabilityFactory::class);
        $factory->method('create')->willReturn($availability);

        $raw = $this->createStub(Raw::class);
        $renderer = $this->createStub(Renderer::class);
        if ($fails) {
            $renderer->method('render')->willThrowException(new \RuntimeException('Template failed'));
        } else {
            $renderer->method('render')->willReturn($raw);
        }
        $renderers = $this->createMock(RendererFactory::class);
        $renderers->expects($available ? self::once() : self::never())->method('create')
            ->with($deferred ? ['layout' => $layout] : [])->willReturn($renderer);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($fails ? self::once() : self::never())->method('error');

        $entry = new Entry($config, $factory, $renderers, $logger, $title, $layouts);
        $result = $entry->afterDispatch($this->createStub(FrontControllerInterface::class), $page, $request);
        self::assertSame($available && !$fails ? $raw : $page, $result);
    }
}
