<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use KramKit\Checkout\Block\Checkout;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\View\LayoutInterface;
use Magento\Quote\Model\Quote;

class Renderer
{
    public function __construct(
        private readonly RawFactory $factory,
        private readonly LayoutInterface $layout,
        private readonly Config $config,
        private readonly Http $request,
        private readonly Review $review,
        private readonly Terms $terms,
        private readonly PaymentFactory $payments,
        private readonly Pickup $pickup
    ) {
    }

    public function render(Quote $quote, array $state = []): Raw
    {
        if (!$state && $this->config->allowResume() && $this->review->token() !== '') {
            $state = $this->restore($quote, $this->review->token());
        }
        $partial = $this->request->isPost() && $this->request->getHeader('X-Checkout-Fragment') === 'form';
        $template = $partial ? 'form' : 'checkout';
        $block = $this->layout->createBlock(Checkout::class);
        $block->setData('quote', $quote)->setData('state', $state);
        return $this->factory->create()
            ->setHeader('Content-Type', 'text/html; charset=UTF-8', true)
            ->setHeader('Cache-Control', 'private, no-store, max-age=0, must-revalidate', true)
            ->setHeader('X-Robots-Tag', 'noindex, nofollow', true)
            ->setHeader('Referrer-Policy', 'same-origin', true)
            ->setContents(Markup::compact($block->setTemplate('KramKit_Checkout::' . $template . '.phtml')->toHtml()));
    }

    /** Restore only server-verified selections. Consent and optional notes are never restored on GET. */
    public function restore(Quote $quote, string $token): array
    {
        try {
            $terms = $this->terms->active();
            $this->review->check($quote, $terms, $token);
            $this->pickup->verify($quote);
            $methods = $this->payments->create()->options($quote);
            $rates = $this->review->rates();
            if (!isset($methods[$quote->getPayment()->getMethod()])
                || (!$quote->isVirtual() && !isset($rates[$quote->getShippingAddress()->getShippingMethod()]))) {
                return [];
            }
            return [
                'review' => $token, 'before' => (float)$quote->getGrandTotal(), 'terms' => $terms,
                'methods' => $methods, 'rates' => $rates,
            ];
        } catch (LocalizedException) {
            return [];
        }
    }
}
