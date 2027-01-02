<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use KramKit\Checkout\Api\PaymentCleanupInterface;
use Magento\Checkout\Api\AgreementsValidatorInterface;
use Magento\Checkout\Api\Exception\PaymentProcessingRateLimitExceededException;
use Magento\Checkout\Api\GuestPaymentInformationManagementInterface;
use Magento\Checkout\Api\PaymentInformationManagementInterface;
use Magento\Checkout\Api\PaymentProcessingRateLimiterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\PaymentExtensionFactory;
use Magento\Quote\Api\Data\PaymentInterfaceFactory;
use Magento\Quote\Api\PaymentMethodManagementInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteIdToMaskedQuoteIdInterface;

class Payment
{
    public function __construct(
        private readonly Config $config,
        private readonly CartRepositoryInterface $carts,
        private readonly PaymentMethodManagementInterface $methods,
        private readonly PaymentInterfaceFactory $payments,
        private readonly PaymentExtensionFactory $extensions,
        private readonly QuoteIdToMaskedQuoteIdInterface $mask,
        private readonly PaymentInformationManagementInterface $customer,
        private readonly GuestPaymentInformationManagementInterface $guest,
        private readonly AgreementsValidatorInterface $agreements,
        private readonly HostedMethods $hosted,
        private readonly OrderFields $questions,
        private readonly PaymentProcessingRateLimiterInterface $limiter,
        private readonly Review $review,
        private readonly DateConfirmation $confirmation,
        private readonly OrderRecovery $recovery
    ) {
    }

    public function options(Quote $quote, ?array $available = null): array
    {
        $options = [];
        $requiresAnswers = null;
        $store = (int)$quote->getStoreId();
        $pickup = !$quote->isVirtual() && $quote->getShippingAddress()->getShippingMethod() === 'instore_pickup';
        $allowed = $pickup ? $this->config->allowedPickupPayments($store) : $this->config->allowedPayments($store);
        foreach ($available ?? $this->methods->getList($quote->getId()) as $method) {
            $code = $method->getCode();
            if (!in_array($code, $allowed, true) || (($code === 'free') !== ((float)$quote->getGrandTotal() == 0.0))) {
                continue;
            }
            $hosted = !$this->config->isDirect($code);
            if ($hosted && !$this->hosted->eligible($quote, $code)) {
                continue;
            }
            if ($hosted && $this->hosted->interactive($code) && !$quote->getStore()->isCurrentlySecure()) {
                continue;
            }
            // A pre-order redirect cannot carry answers into Magento's order submission observer.
            $beforeOrder = $hosted && $this->hosted->beforeOrder($code);
            if ($beforeOrder) {
                $requiresAnswers ??= in_array(true, array_column($this->questions->fields($quote), 'required'), true);
                if ($requiresAnswers) {
                    continue;
                }
            }
            $instructions = (string)$method->getConfigData('instructions');
            if ($code === 'checkmo') {
                $payee = trim((string)$method->getConfigData('payable_to'));
                $address = trim((string)$method->getConfigData('mailing_address'));
                $instructions = implode("\n", array_filter([
                    $payee ? __('Make payable to %1', $payee) : '', $address,
                ]));
            }
            $provider = $this->config->provider($code);
            $details = $provider?->describe($quote);
            if ($provider && $details === null) {
                continue;
            }
            $options[$code] = [
                'hosted' => $hosted,
                'before_order' => $beforeOrder,
                'title' => (string)$method->getTitle(),
                'instructions' => $details['instructions'] ?? $instructions,
            ];
            if ($details !== null) {
                $options[$code]['reference'] = true;
                $options[$code]['reference_required'] = $details['reference_required'];
                $options[$code]['revision'] = $details['revision'];
            }
        }
        return $options;
    }

    /** Only the first selection may use the methods returned by the current shipping save. */
    public function select(Quote $quote, string $choice, ?array $available = null): array
    {
        $options = $this->options($quote, $available);
        if (!$options) {
            throw new LocalizedException(__('Use standard checkout to see the available payment options for this order.'));
        }
        $previous = (string)$quote->getPayment()->getMethod();
        $default = isset($options[$choice]) || isset($options[$previous]) ? '' : $this->config->defaultPayment();
        $code = MethodChoice::resolve($options, $choice, $previous, $default);
        if ($previous !== $code) {
            // Recalculate payment-dependent discounts before the shopper confirms the amount.
            if ($previous !== '' && !$this->config->isDirect($previous)) {
                $this->discard($quote, $previous);
            }
            // Never carry the previous method's PO into a different payment.
            $quote->getPayment()->setPoNumber(null);
            $quote->getPayment()->setMethod($code);
            $address = $quote->isVirtual() ? $quote->getBillingAddress() : $quote->getShippingAddress();
            $address->setPaymentMethod($code);
            $quote->setTotalsCollectedFlag(false)->collectTotals();
            $this->carts->save($quote);
            $quote = $this->carts->getActive($quote->getId());
            $options = $this->options($quote);
        }
        if (!isset($options[$code]) || $quote->getHasError() || !$quote->validateMinimumAmount()) {
            throw new LocalizedException(__('Check your cart and choose an available payment method.'));
        }
        return [$quote, $options];
    }

    /** Fetch fresh Magento eligibility without preparing every other gateway for display. */
    private function selectedOption(Quote $quote, string $code): ?array
    {
        foreach ($this->methods->getList($quote->getId()) as $method) {
            if ($method->getCode() === $code) {
                return $this->options($quote, [$method])[$code] ?? null;
            }
        }
        return null;
    }

    public function place(Quote $quote, array $accepted, string $poNumber, array $extras): ?array
    {
        $code = (string)$quote->getPayment()->getMethod();
        $option = $this->selectedOption($quote, $code);
        if (!$option) {
            throw new LocalizedException(__('This payment method is no longer available.'));
        }
        $ids = array_map('intval', array_filter($accepted, static fn ($value) =>
            is_string($value) && ctype_digit($value)));
        if (!$this->agreements->isValid($ids)) {
            throw new LocalizedException(__('Accept the required terms to place your order.'));
        }
        $next = null;
        $data = [];
        $answers = '';
        $date = null;
        if (!$option['before_order']) {
            $fields = $this->questions->fields($quote);
            $values = $extras['answers'] ?? [];
            $answers = $this->questions->answers($fields, $extras['questions_version'] ?? '', $values);
            $date = $this->confirmation->selection($fields, $values);
        }
        $revision = $extras['questions_version'] ?? '';
        unset($extras['answers'], $extras['questions_version']);
        if ($option['hosted']) {
            if ($option['before_order']) {
                // A pre-order handoff does not pass through Magento's placement service.
                $this->limiter->limit();
                $route = $this->hosted->route($code);
                $next = $route !== null
                    ? ['route' => $route, 'params' => []]
                    : $this->hosted->prepare($quote, $code);
                $this->review->clear();
                $this->confirmation->rememberCart($quote);
                return $next;
            }
            $provider = $this->hosted->interactive($code);
            if ($provider) {
                $this->limiter->limit();
                try {
                    $settings = $provider->start($quote, $code);
                    if (!is_array($settings['public'] ?? null) || !is_array($settings['private'] ?? null)) {
                        throw new LocalizedException(__('Invalid payment settings.'));
                    }
                    $this->review->pause($quote, [
                        'code' => $code, 'ids' => $ids, 'details' => $answers, 'revision' => $revision,
                        'requested_date' => $date,
                        'public' => $settings['public'], 'private' => $settings['private'],
                        'verification' => $this->config->googleType(GoogleCaptcha::ORDER, (int)$quote->getStoreId()),
                    ]);
                } catch (\Throwable) {
                    throw new LocalizedException(__('We could not start this payment. Try another method.'));
                }
                return ['route' => 'checkout/kramkit/approve', 'params' => []];
            }
            $next = $this->hosted->prepare($quote, $code);
            $data = $next['additional_data'] ?? $this->hosted->orderData($quote, $code);
            unset($next['additional_data']);
            // Keep only the location revalidated by Pickup, never optional direct-order inputs.
            $extras = ['pickup_location' => $extras['pickup_location'] ?? null];
        }
        $extras['order_details'] = $answers;
        $this->submit($quote, $code, $ids, $data, $extras, $poNumber, $date);
        return $next;
    }

    public function cancelApproval(Quote $quote, array $terms, string $nonce): void
    {
        $approval = $this->review->claim($quote, $terms, $nonce);
        if ($this->discard($quote, $approval['code'])) {
            $this->carts->save($quote);
        }
    }

    private function discard(Quote $quote, string $code): bool
    {
        $adapter = $this->hosted->interactive($code);
        return $adapter instanceof PaymentCleanupInterface && $adapter->discard($quote, $code);
    }

    public function complete(Quote $quote, array $terms, string $nonce, array $input): ?array
    {
        $approval = $this->review->claim($quote, $terms, $nonce);
        $code = $approval['code'];
        $provider = $this->hosted->interactive($code);
        if (!$provider || $quote->getPayment()->getMethod() !== $code || !$this->selectedOption($quote, $code)
            || !$this->agreements->isValid($approval['ids'])
            || $approval['verification'] !== $this->config->googleType(GoogleCaptcha::ORDER, (int)$quote->getStoreId())
            || $approval['revision'] !== $this->questions->signature($this->questions->fields($quote))) {
            throw new LocalizedException(__('Review your payment and order details again.'));
        }
        $data = $provider->additionalData($quote, $code, $approval['private'], $input);
        if (!$data) {
            throw new LocalizedException(__('Payment approval is missing.'));
        }
        $next = $this->hosted->afterApproval($quote, $code);
        $this->review->check($quote, $terms, $this->review->token());
        $this->submit(
            $quote,
            $code,
            $approval['ids'],
            $data,
            ['order_details' => $approval['details']],
            '',
            $approval['requested_date'] ?? null
        );
        return $next;
    }

    private function submit(
        Quote $quote,
        string $code,
        array $ids,
        array $data,
        array $extras,
        string $poNumber,
        ?array $date
    ): void {
        $payment = $this->payments->create();
        if ($data) {
            $payment->setAdditionalData($data);
        }
        if ($code === 'purchaseorder') {
            $number = trim($poNumber);
            if ($number === '' || mb_strlen($number) > 32 || preg_match('/[\x00-\x1f\x7f<>]/', $number)) {
                throw new LocalizedException(__('Enter a valid purchase order number of up to 32 characters.'));
            }
            $payment->setPoNumber($number);
        } elseif ($provider = $this->config->provider($code)) {
            $payment->setPoNumber($provider->reference($quote, $poNumber));
        }
        $payment->setMethod($code);
        $payment->setExtensionAttributes($this->extensions->create()->setAgreementIds($ids));
        $id = (int)$quote->getId();
        $this->review->begin($quote, $extras, $payment->getPoNumber());
        try {
            if ($quote->getCustomerId()) {
                $orderId = $this->customer->savePaymentInformationAndPlaceOrder($id, $payment);
            } else {
                $orderId = $this->guest->savePaymentInformationAndPlaceOrder(
                    $this->mask->execute($id),
                    $quote->getBillingAddress()->getEmail(),
                    $payment
                );
            }
        } catch (PaymentProcessingRateLimitExceededException $error) {
            $this->review->rejectedByLimiter($quote);
            throw $error;
        } catch (\Exception $error) {
            $orderId = $this->recovery->confirmed($quote, $code, $error);
            if (!$orderId) {
                throw $error;
            }
        } finally {
            $this->review->finish();
        }
        $this->confirmation->remember($quote, (int)$orderId, $date, $extras['pickup_location'] ?? null);
    }
}
