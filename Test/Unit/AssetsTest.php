<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use PHPUnit\Framework\TestCase;

class AssetsTest extends TestCase
{
    public function testStorefrontAssetBudget(): void
    {
        $path = dirname(__DIR__, 2) . '/view/frontend/web/';
        $js = file_get_contents($path . 'js/checkout.js');
        $css = file_get_contents($path . 'css/checkout.css');
        self::assertLessThan(5120, strlen($js));
        self::assertLessThan(16384, strlen($css) + strlen($js));
        self::assertDoesNotMatchRegularExpression('/\b(localStorage|sessionStorage|eval|require|define)\b/', $js);
        self::assertStringNotContainsString('@import', $css);
        self::assertStringNotContainsString('grecaptcha', $js);
        foreach (['suggest' => 5120, 'pickup' => 2048] as $feature => $limit) {
            $asset = file_get_contents($path . 'js/' . $feature . '.js');
            self::assertLessThan($limit, strlen($asset));
            self::assertDoesNotMatchRegularExpression('/\b(localStorage|sessionStorage|eval)\b|https?:\/\//', $asset);
        }
        $verification = file_get_contents($path . 'js/verification.js');
        self::assertLessThan(4096, strlen($verification));
        self::assertDoesNotMatchRegularExpression('/\b(localStorage|sessionStorage|eval)\b/', $verification);
    }
}
