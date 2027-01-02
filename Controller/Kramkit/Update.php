<?php
declare(strict_types=1);

namespace KramKit\Checkout\Controller\Kramkit;

use KramKit\Checkout\Model\AddressBook;
use KramKit\Checkout\Model\Availability;
use KramKit\Checkout\Model\CartEditor;
use KramKit\Checkout\Model\OrderExtras;
use KramKit\Checkout\Model\Pickup;
use KramKit\Checkout\Model\Delivery;
use KramKit\Checkout\Model\Details;
use KramKit\Checkout\Model\GoogleCaptcha;
use KramKit\Checkout\Model\NativeCaptcha;
use KramKit\Checkout\Model\Payment;
use KramKit\Checkout\Model\Renderer;
use KramKit\Checkout\Model\Review;
use KramKit\Checkout\Model\Terms;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\CouponManagementInterface;
use Magento\Quote\Model\Quote;
use Psr\Log\LoggerInterface;

class Update implements HttpPostActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly Validator $formKey,
        private readonly RedirectFactory $redirect,
        private readonly Availability $availability,
        private readonly CartRepositoryInterface $carts,
        private readonly CouponManagementInterface $coupons,
        private readonly Details $details,
        private readonly AddressBook $book,
        private readonly CartEditor $editor,
        private readonly OrderExtras $extras,
        private readonly Pickup $pickup,
        private readonly Delivery $delivery,
        private readonly GoogleCaptcha $google,
        private readonly NativeCaptcha $native,
        private readonly Payment $payment,
        private readonly Terms $terms,
        private readonly Review $review,
        private readonly Renderer $renderer,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): ResultInterface
    {
        if (!$this->formKey->validate($this->request) || !($quote = $this->availability->current())) {
            return $this->redirect->create()->setPath('checkout/cart');
        }
        $post = $this->request->getPostValue();
        $action = is_string($post['action'] ?? null) ? $post['action'] : '';
        // A mobile review posts choices only. Build address fields on demand if placement fails.
        $state = ['pickup_requested' => $action === 'locations' || isset($post['pickup'])];
        if (isset($post['address']) || !in_array($action, ['options', 'place'], true)) {
            $state['details'] = $this->details->read($quote, $post);
        }
        $token = is_string($post['review'] ?? null) ? $post['review'] : '';
        $shipping = is_string($post['shipping'] ?? null) ? $post['shipping'] : '';
        $method = is_string($post['payment'] ?? null) ? $post['payment'] : '';
        $before = (float)$quote->getGrandTotal();
        $number = is_string($post['po_number'] ?? null) ? $post['po_number'] : '';
        // A payment change posts the old form. Only echo its PO for the same selected method.
        $referenceMethod = (string)$quote->getPayment()->getMethod();
        $state['po_number'] = mb_check_encoding($number, 'UTF-8') ? mb_substr($number, 0, 64) : '';
        $state['extras'] = $this->extras->read($quote, $post);
        $state['answers'] = is_array($post['answers'] ?? null) ? array_filter($post['answers'], 'is_string') : [];
        $state['coupon'] = is_string($post['coupon'] ?? null) ? mb_substr($post['coupon'], 0, 255) : '';
        $state['couponOpen'] = $action === 'apply' || $action === 'refresh_captcha:' . NativeCaptcha::COUPON;
        try {
            if (in_array($action, ['fields', 'edit', 'locations', 'load_address', 'load_billing'], true)) {
                if ($action === 'load_address' || $action === 'load_billing') {
                    $post = $this->book->apply($quote, $post, substr($action, 5));
                    $state['details'] = $this->details->read($quote, $post);
                }
                $this->review->clear();
                return $this->renderer->render($quote, $state);
            }
            if ($token !== '' || in_array($action, ['options', 'place'], true)) {
                $reviewedTerms = $this->terms->active();
                $this->review->check($quote, $reviewedTerms, $token);
                $state['accepted'] = is_array($post['agreements'] ?? null) ? $post['agreements'] : [];
                if (isset($post['address'])) {
                    try {
                        $this->details->verifySaved($quote, $state['details']);
                    } catch (LocalizedException $error) {
                        $this->review->clear();
                        throw $error;
                    }
                }
                if ($action !== 'place') {
                    $state['details'] = $this->details->read($quote);
                    $address = $quote->isVirtual() ? $quote->getBillingAddress() : $quote->getShippingAddress();
                    foreach ($address->getTotals() as $code => $total) {
                        if (is_numeric($total->getValue())) {
                            $state['previous'][$code] = (float)$total->getValue();
                        }
                    }
                }
            }
            if (in_array($action, ['refresh_captcha:' . NativeCaptcha::COUPON, 'refresh_captcha:' . NativeCaptcha::PAYMENT], true)) {
                if ($token !== '') {
                    $state += $this->renderer->restore($quote, $token);
                }
                return $this->renderer->render($quote, $state);
            }
            if ($action === 'apply' || $action === 'remove') {
                if ($action === 'apply' && $this->availability->coupon()) {
                    $this->native->validateInput(NativeCaptcha::COUPON, $post['captcha'] ?? null);
                    $this->google->verify(GoogleCaptcha::COUPON, $post['verification'] ?? null);
                }
                $quote = $this->coupon($quote, $action, $post['coupon'] ?? '');
                $state['coupon'] = '';
                $state['notice'] = $action === 'apply' ? __('Discount code applied.') : __('Discount code removed.');
            } elseif (preg_match('/^(quantity|delete_item):([1-9][0-9]*)$/D', $action, $match)) {
                $post['item'] = $match[2];
                $quote = $this->editor->update($quote, $match[1], $post);
                if (!$quote->hasItems()) {
                    $this->review->clear();
                    return $this->redirect->create()->setPath('checkout/cart');
                }
                $quote = $this->carts->getActive((int)$quote->getId());
                $state['notice'] = __('Cart updated.');
            } elseif ($action === 'place') {
                if (array_key_exists('po_number', $post) && !is_string($post['po_number'])) {
                    throw new LocalizedException(__('Enter a valid purchase order number.'));
                }
                if ($shipping !== (string)$quote->getShippingAddress()->getShippingMethod()
                    || $method !== $quote->getPayment()->getMethod()) {
                    throw new LocalizedException(__('Update your delivery and payment choices before placing the order.'));
                }
                foreach ($quote->getAllVisibleItems() as $item) {
                    $qty = $post['qty'][$item->getId()] ?? $item->getQty();
                    if (!is_numeric($qty) || (float)$qty !== (float)$item->getQty()) {
                        throw new LocalizedException(__('Update the quantity in your order summary first.'));
                    }
                }
                $state['extras']['pickup_location'] = $this->pickup->verify($quote);
                $this->native->validateInput(NativeCaptcha::PAYMENT, $post['captcha'] ?? null);
                $this->google->verify(GoogleCaptcha::ORDER, $post['verification'] ?? null);
                $state['extras']['answers'] = $post['answers'] ?? [];
                $state['extras']['questions_version'] = $post['questions_version'] ?? '';
                $route = $this->payment->place(
                    $quote,
                    is_array($post['agreements'] ?? null) ? $post['agreements'] : [],
                    $number,
                    $state['extras']
                );
                if ($route !== null) {
                    return $this->redirect->create()->setPath($route['route'], $route['params']);
                }
                $this->extras->afterOrder($quote, $state['extras']);
                try {
                    $this->book->saveRequested($quote);
                } catch (\Throwable) {
                    $this->logger->warning('Order placed, but the address book could not be updated.');
                }
                return $this->redirect->create()->setPath('checkout/onepage/success');
            } elseif (!in_array($action, ['review', 'options'], true)) {
                throw new LocalizedException(__('Choose a checkout action.'));
            }

            if ($token === '' && $action !== 'review') {
                return $this->renderer->render($quote, $state);
            }
            if ($action === 'review') {
                $this->review->clear();
                $method = (string)$quote->getPayment()->getMethod();
                $shipping = $quote->isVirtual() ? '' : (string)$quote->getShippingAddress()->getShippingMethod();
            }
            $details = $state['details'];
            [$billTo, $shipTo] = $this->details->validate($details, $quote->isVirtual(), $quote);
            $paymentChange = $action === 'options' && $method !== '' && $method !== $referenceMethod
                && !isset($post['address']) && !isset($post['billing']);
            [$quote, $rates, $available] = $this->delivery->save(
                $quote,
                $billTo,
                $shipTo,
                $shipping,
                $details['pickup'],
                $paymentChange ? $this->review : null
            );
            $this->details->verifySaved($quote, $details);
            [$quote, $methods] = $this->payment->select($quote, $method, $available);
            if ($referenceMethod !== (string)$quote->getPayment()->getMethod()) {
                $state['po_number'] = '';
            }
            if (($method !== '' && !isset($methods[$method])) || ($shipping !== '' && !isset($rates[$shipping]))) {
                $state['notice'] = trim(($state['notice'] ?? '') . ' ' . __(
                    'An earlier option is unavailable. Check your delivery, payment and total before ordering.'
                ));
            }
            $state['details'] = $this->details->read($quote);
            $terms = $this->terms->active();
            if ($terms !== ($reviewedTerms ?? []) || $before !== (float)$quote->getGrandTotal()) {
                unset($state['accepted']);
            }
            $state += [
                'rates' => $rates,
                'methods' => $methods,
                'terms' => $terms,
                'review' => $this->review->issue($quote, $terms, $rates, $methods),
                'before' => $before,
            ];
        } catch (\Magento\Framework\Exception\RuntimeException $error) {
            $this->logger->error('Checkout dependency failed.', ['type' => $error::class]);
            $state['error'] = __('This checkout is temporarily unavailable. Use standard checkout.');
        } catch (LocalizedException $error) {
            $state['error'] = $error->getMessage();
            if ($token !== '' && $token === $this->review->token()) {
                $state += $this->renderer->restore($quote, $token);
            }
        } catch (\Throwable $error) {
            $this->logger->error('Checkout update failed.', ['type' => $error::class]);
            $state['error'] = __('We could not confirm this update. Check your order status before trying again.');
        }
        return $this->renderer->render($quote, $state);
    }

    private function coupon(Quote $quote, string $action, mixed $code): Quote
    {
        if (!$this->availability->coupon()) {
            throw new LocalizedException(__('Use the cart to manage discount codes.'));
        }
        $id = (int)$quote->getId();
        if ($action === 'remove') {
            $this->coupons->remove($id);
        } else {
            if (!is_string($code) || trim($code) === '' || strlen($code) > 255) {
                throw new LocalizedException(__('Enter a valid discount code.'));
            }
            $this->coupons->set($id, trim($code));
        }
        return $this->carts->getActive($id);
    }
}
