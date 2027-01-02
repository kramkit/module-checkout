<?php
declare(strict_types=1);

namespace KramKit\Checkout\Controller\Kramkit;

use KramKit\Checkout\Model\Availability;
use KramKit\Checkout\Model\Express;
use KramKit\Checkout\Model\Review;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Event\ManagerInterface as Events;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\View\Result\PageFactory;
use Magento\Quote\Api\PaymentMethodManagementInterface;
use Magento\Quote\Model\Quote;
use Psr\Log\LoggerInterface;

class Wallet implements HttpPostActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly Validator $formKey,
        private readonly Availability $availability,
        private readonly Express $express,
        private readonly Review $review,
        private readonly PaymentMethodManagementInterface $methods,
        private readonly PageFactory $pages,
        private readonly RedirectFactory $redirects,
        private readonly ManagerInterface $messages,
        private readonly Events $events,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): ResultInterface
    {
        $value = $this->request->getPostValue('wallet');
        if (!$this->formKey->validate($this->request) || !is_string($value)) {
            return $this->unavailable();
        }

        [$code, $token] = array_pad(explode(':', $value, 2), 2, '');
        try {
            $quote = $this->availability->current();
            if (!$quote || !$this->review->claimExpress($quote, $code, $token)) {
                return $this->unavailable();
            }
            $choices = $this->express->choices($quote);
            if (!isset($choices[$code])) {
                return $this->unavailable();
            }
            foreach ($this->methods->getList($quote->getId()) as $method) {
                if ($method->getCode() === $code) {
                    if ($code === Express::PAYPAL) {
                        $redirect = $this->redirects->create()->setPath('paypal/express/start', [
                            '_secure' => true, 'button' => 1,
                        ]);
                        return $this->handoff($quote, $redirect);
                    }
                    $page = $this->pages->create();
                    $page->setHeader('Cache-Control', 'private, no-store, max-age=0', true);
                    $page->setHeader('X-Robots-Tag', 'noindex, nofollow', true);
                    $page->getConfig()->getTitle()->set(__('Continue with %1', $choices[$code]));
                    $layout = $page->getLayout();
                    $container = $layout->getBlock('kramkit.express.wallet');
                    if (!$container) {
                        return $this->unavailable();
                    }
                    $button = $layout->createBlock(Express::BUTTONS[$code]);
                    $button->setIsCart(true);
                    if (!$button->isActive()) {
                        return $this->unavailable();
                    }
                    $html = $button->toHtml();
                    if (trim($html) === '') {
                        return $this->unavailable();
                    }
                    $container->setData('wallet_button', $html);
                    return $this->handoff($quote, $page);
                }
            }
        } catch (\Throwable $error) {
            $this->logger->warning('Could not start express checkout.', ['type' => $error::class]);
        }
        return $this->unavailable();
    }

    private function handoff(Quote $quote, ResultInterface $result): ResultInterface
    {
        try {
            $this->events->dispatch('kramkit_checkout_wallet_prepared', ['quote' => $quote]);
        } catch (\Throwable $error) {
            $this->logger->warning('Wallet handoff observer failed.', ['type' => $error::class]);
        }
        return $result;
    }

    private function unavailable(): ResultInterface
    {
        $this->messages->addNoticeMessage(__('Express checkout is unavailable. Check your cart or use regular checkout.'));
        return $this->redirects->create()->setPath('checkout/cart');
    }
}
