<?php
declare(strict_types=1);

namespace KramKit\Checkout\Controller\Kramkit;

use KramKit\Checkout\Block\Checkout;
use KramKit\Checkout\Model\Availability;
use KramKit\Checkout\Model\HostedMethods;
use KramKit\Checkout\Model\NativeCaptcha;
use KramKit\Checkout\Model\Review;
use KramKit\Checkout\Model\Terms;
use Magento\Csp\Helper\CspNonceProvider;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;

class Approve implements HttpGetActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly Availability $availability,
        private readonly Review $review,
        private readonly Terms $terms,
        private readonly HostedMethods $hosted,
        private readonly NativeCaptcha $captcha,
        private readonly LayoutInterface $layout,
        private readonly CspNonceProvider $nonces,
        private readonly RawFactory $raw,
        private readonly RedirectFactory $redirect
    ) {
    }

    public function execute(): ResultInterface
    {
        try {
            $quote = $this->availability->current();
            if (!$quote || !$this->request->isSecure()) {
                return $this->redirect->create()->setPath('checkout/cart');
            }
            $approval = $this->review->approval($quote, $this->terms->active());
            $code = $approval['code'];
            $adapter = $this->hosted->interactive($code);
            if (!$adapter || !$this->hosted->eligible($quote, $code)
                || !preg_match('/^[A-Za-z][A-Za-z0-9]*_[A-Za-z][A-Za-z0-9]*$/D', $adapter->module())) {
                return $this->redirect->create()->setPath('checkout');
            }
            $body = $this->layout->createBlock(Template::class)
                ->setTemplate($adapter->module() . '::provider.phtml')->toHtml();
            $page = $this->layout->createBlock(Checkout::class)->setData([
                'quote' => $quote,
                'title' => $this->hosted->labels()[$code],
                'nonce' => $approval['nonce'],
                'provider_module' => $adapter->module(),
                'provider_body' => $body,
                'provider_config' => json_encode($approval['public'], JSON_THROW_ON_ERROR),
                'script_nonce' => $this->nonces->generateNonce(),
                'captcha' => $this->captcha->challenge(NativeCaptcha::PAYMENT),
            ])->setTemplate('KramKit_Checkout::approve.phtml')->toHtml();
            return $this->raw->create()
                ->setHeader('Content-Type', 'text/html; charset=UTF-8', true)
                ->setHeader('Cache-Control', 'private, no-store, max-age=0', true)
                ->setHeader('X-Robots-Tag', 'noindex, nofollow', true)
                ->setHeader('Referrer-Policy', 'strict-origin', true)
                ->setHeader('Cross-Origin-Opener-Policy', 'same-origin-allow-popups', true)
                ->setContents($page);
        } catch (\Throwable) {
            return $this->redirect->create()->setPath('checkout');
        }
    }
}
