<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Block\Checkout;
use KramKit\Checkout\Model\Markup;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Framework\View\Asset\LocalInterface;
use Magento\Framework\View\Asset\Repository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MarkupTest extends TestCase
{
    #[DataProvider('assets')]
    public function testOnlySelfContainedModuleAssetsCanBeEmbedded(string $file, string $body, ?string $expected): void
    {
        $source = dirname(__DIR__, 2) . '/view/frontend/web/' . $file;
        $asset = $this->createMock(LocalInterface::class);
        $asset->expects(self::once())->method('getSourceFile')->willReturn($source);
        $asset->expects(self::never())->method('getContent');
        $assets = $this->createMock(Repository::class);
        $assets->expects(self::once())->method('createAsset')->with('KramKit_Checkout::' . $file)->willReturn($asset);
        $root = $this->createMock(ReadInterface::class);
        $root->expects(self::once())->method('getRelativePath')->with($source)->willReturn('resolved');
        $root->expects(self::once())->method('readFile')->with('resolved')->willReturn($body);
        self::assertSame($expected, Markup::bundledAsset($assets, $root, $file));
    }

    public static function assets(): array
    {
        return [
            'styles' => ['css/checkout.css', ' body { color: teal } ', 'body { color: teal }'],
            'script' => ['js/checkout.js', 'run()', 'run()'],
            'pickup' => ['js/pickup.js', 'filter()', 'filter()'],
            'suggest' => ['js/suggest.js', 'suggest()', 'suggest()'],
            'unsafe suggestion' => ['js/suggest.js', '</script>', null],
            'relative URL' => ['css/checkout.css', 'body { background: URL(logo.svg) }', null],
            'import' => ['css/checkout.css', '@import "print.css"', null],
            'closing style tag' => ['css/checkout.css', '/* </Style> */', null],
            'closing script tag' => ['js/checkout.js', 'const tag = "</ScRiPt >"', null],
            'empty' => ['js/checkout.js', '  ', null],
        ];
    }

    public function testOptionalListenersRunBeforeTheFormAndOverridesUsePublishedFiles(): void
    {
        $block = $this->getMockBuilder(Checkout::class)->disableOriginalConstructor()
            ->onlyMethods(['inlineAsset'])->getMock();
        $override = false;
        $block->expects(self::exactly(6))->method('inlineAsset')
            ->willReturnCallback(static function (string $file) use (&$override): ?string {
                return $override && $file === 'js/pickup.js' ? null : $file;
            });
        self::assertSame(
            "js/suggest.js\n;\njs/pickup.js\n;\njs/checkout.js",
            $block->inlineScripts(true, true)
        );
        self::assertSame('js/checkout.js', $block->inlineScripts(false, false));
        $override = true;
        self::assertNull($block->inlineScripts(true, true));
    }

    public function testOverriddenAndUnresolvedAssetsKeepTheirPublishedUrls(): void
    {
        $asset = $this->createStub(LocalInterface::class);
        $asset->method('getSourceFile')->willReturn('/theme/KramKit_Checkout/web/css/checkout.css');
        $assets = $this->createMock(Repository::class);
        $assets->expects(self::exactly(2))->method('createAsset')->willReturnCallback(
            static fn ($id) => $id === 'KramKit_Checkout::css/checkout.css' ? $asset : throw new \RuntimeException()
        );
        $root = $this->createMock(ReadInterface::class);
        $root->expects(self::never())->method('readFile');
        foreach (['css/checkout.css', 'js/checkout.js', 'js/verification.js', '../checkout.js'] as $file) {
            self::assertNull(Markup::bundledAsset($assets, $root, $file));
        }
    }

    public function testWhitespaceAndClosingTagsRemainIntactInSensitiveElements(): void
    {
        $sample = "\n    <option>A</option><option>B</option>\n   ";
        foreach (['textarea', 'pre', 'script', 'style'] as $tag) {
            $input = "<$tag class=\"keep\">$sample</$tag>";
            self::assertSame($input, Markup::compact($input));
        }
        self::assertSame("\n<option>A<option>B</option>\n   ", Markup::compact($sample));
        self::assertSame('<p>First <b>second</b></p>', Markup::compact('   <p>First <b>second</b></p>'));
    }
}
