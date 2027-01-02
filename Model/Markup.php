<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Framework\View\Asset\Repository;

/** Compact generated HTML without touching user input, preformatted text or CSP-sensitive content. */
class Markup
{
    /** Only embed the self-contained assets shipped with this module. */
    public static function bundledAsset(Repository $assets, ReadInterface $root, string $path): ?string
    {
        if (!in_array($path, ['css/checkout.css', 'js/checkout.js', 'js/pickup.js', 'js/suggest.js'], true)) {
            return null;
        }
        try {
            $asset = $assets->createAsset('KramKit_Checkout::' . $path);
            $source = $asset->getSourceFile();
            if ($source !== dirname(__DIR__) . '/view/frontend/web/' . $path) {
                return null;
            }
            // Magento already resolved and preprocessed the asset in getSourceFile().
            $content = trim($root->readFile($root->getRelativePath($source)));
        } catch (\Exception) {
            // Static deployments can serve published files even when source lookup fails.
            return null;
        }
        if (!$content || preg_match('~</(?:script|style)\b~i', $content)
            || ($path === 'css/checkout.css' && preg_match('~@import|url\s*\(~i', $content))) {
            return null;
        }
        return $content;
    }

    public static function compact(string $html): string
    {
        $pattern = '~<(textarea|pre|script|style)\b[^>]*>.*?</\1\s*>(*SKIP)(*F)|'
            . '^[ \t]+(?=<)|</option>(?=<option[ >])~ims';
        return preg_replace($pattern, '', $html) ?? $html;
    }
}
