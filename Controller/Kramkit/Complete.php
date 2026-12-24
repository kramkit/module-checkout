<?php
declare(strict_types=1);

namespace KramKit\Checkout\Controller\Kramkit;

use KramKit\Checkout\Model\Availability;
use KramKit\Checkout\Model\NativeCaptcha;
use KramKit\Checkout\Model\Payment;
use KramKit\Checkout\Model\Review;
use KramKit\Checkout\Model\Terms;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Psr\Log\LoggerInterface;

class Complete implements HttpPostActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly Validator $formKey,
        private readonly Availability $availability,
        private readonly Terms $terms,
        private readonly Review $review,
        private readonly Payment $payment,
        private readonly NativeCaptcha $captcha,
        private readonly RedirectFactory $redirect,
        private readonly ManagerInterface $messages,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): Redirect
    {
        $result = $this->redirect->create()->setHeader('Cache-Control', 'private, no-store', true);
        $post = $this->request->getPostValue();
        $nonce = $post['approval'] ?? null;
        if (!$this->request->isSecure() || !$this->formKey->validate($this->request)
            || !is_string($nonce) || strlen($nonce) !== 48 || !($quote = $this->availability->current())) {
            return $result->setPath('checkout/cart');
        }
        try {
            $terms = $this->terms->active();
            $action = $post['action'] ?? '';
            if ($action === 'change' || $action === 'standard') {
                $this->payment->cancelApproval($quote, $terms, $nonce);
                if ($action === 'standard') {
                    $this->review->clear();
                    return $result->setPath('checkout', ['_query' => ['standard' => 1]]);
                }
                return $result->setPath('checkout');
            }
            $this->captcha->validateInput(NativeCaptcha::PAYMENT, $post['captcha'] ?? null);
            $input = is_array($post['provider'] ?? null) ? $post['provider'] : [];
            $route = $this->payment->complete($quote, $terms, $nonce, $input);
            return $route ? $result->setPath($route['route'], $route['params'])
                : $result->setPath('checkout/onepage/success');
        } catch (\Throwable $error) {
            $this->logger->warning('Payment approval did not complete.', ['type' => $error::class]);
            $this->messages->addErrorMessage(
                __('We could not confirm the payment. Check your order before trying again.')
            );
            return $result->setPath('checkout/cart');
        }
    }
}
