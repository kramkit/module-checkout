<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\Checkout\Model\Session;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;

/** A single-use review belongs to one session, cart, set of terms and exact price. */
class Review
{
    private const KEY = 'kramkit_checkout_review';
    private array $extras = [];
    private ?array $inFlight = null;
    private ?string $checkedToken = null;
    private ?string $pending = null;

    /** @var array|null */
    private ?array $directReview = null;

    public function __construct(
        private readonly Session $session,
        private readonly ?DirectMethods $direct = null
    ) {
    }

    /** Bind the handoff to the rendered quote, separately from the order confirmation token. */
    public function offerExpress(Quote $quote, array $methods): string
    {
        if ($this->pendingApproval($quote)) {
            return '';
        }
        $token = bin2hex(random_bytes(24));
        $this->session->setData('kramkit_checkout_express', [
            'token' => $token,
            'cart' => $this->fingerprint($quote),
            'methods' => $methods,
            'expires' => time() + 900,
        ]);
        return $token;
    }

    public function claimExpress(Quote $quote, string $method, string $token): bool
    {
        $offer = $this->session->getData('kramkit_checkout_express');
        if (!is_array($offer) || !hash_equals($offer['token'], $token)) {
            return false;
        }
        $this->session->unsetData('kramkit_checkout_express');
        if ($offer['expires'] <= time() || !in_array($method, $offer['methods'], true)
            || $offer['cart'] !== $this->fingerprint($quote) || $this->pendingApproval($quote)) {
            return false;
        }
        // Invalidate a preceding regular review only when the customer switches to a wallet.
        $this->clear();
        return true;
    }

    private function pendingApproval(Quote $quote): bool
    {
        $review = $this->session->getData(self::KEY);
        return isset($review['approval']) && ($review['expires'] ?? 0) > time()
            && ($review['cart'] ?? null) === $this->fingerprint($quote);
    }

    public function issue(Quote $quote, array $terms, array $rates = [], array $methods = []): string
    {
        $token = bin2hex(random_bytes(24));
        $this->session->unsetData('kramkit_checkout_express');
        $this->session->setData(self::KEY, [
            'token' => $token,
            'expires' => time() + 900,
            'rates' => $rates,
            'cart' => $this->fingerprint($quote),
            'terms' => $this->digest($terms),
            'policy' => $this->paymentRevision($quote, $methods),
        ]);
        return $token;
    }

    public function check(Quote $quote, array $terms, string $token): void
    {
        $this->checkedToken = null;
        $review = $this->session->getData(self::KEY);
        if (!is_array($review) || ($review['expires'] ?? 0) <= time() || !is_string($review['token'] ?? null)
            || $token === '' || !hash_equals($review['token'], $token)
            || $review['cart'] !== $this->fingerprint($quote)
            || ($review['policy'] ?? null) !== $this->paymentRevision($quote)
            || $review['terms'] !== $this->digest($terms)) {
            throw new LocalizedException(__('Your order details changed. Review them again before placing your order.'));
        }
        $this->checkedToken = $token;
    }

    /** Rotate the original token without extending the reviewed price or terms. */
    public function pause(Quote $quote, array $approval): void
    {
        $review = $this->session->getData(self::KEY);
        if (!is_array($review) || isset($review['approval']) || $review['expires'] <= time()
            || $review['cart'] !== $this->fingerprint($quote)) {
            throw new LocalizedException(__('Review the order again before starting payment.'));
        }
        $review['token'] = bin2hex(random_bytes(24));
        $review['approval'] = ['nonce' => bin2hex(random_bytes(24))] + $approval;
        $this->session->setData(self::KEY, $review);
    }

    public function approval(Quote $quote, array $terms): array
    {
        $review = $this->session->getData(self::KEY);
        if (!isset($review['approval'])) {
            throw new LocalizedException(__('Return to checkout to start a new payment.'));
        }
        $this->check($quote, $terms, $review['token']);
        return $review['approval'];
    }

    /** Consume the approval before calling the provider, even if the provider refuses the attempt. */
    public function claim(Quote $quote, array $terms, string $nonce): array
    {
        $approval = $this->approval($quote, $terms);
        if (!hash_equals($approval['nonce'], $nonce)) {
            throw new LocalizedException(__('This payment step is no longer available.'));
        }
        $review = $this->session->getData(self::KEY);
        unset($review['approval']);
        $this->session->setData(self::KEY, $review);
        return $approval;
    }

    public function clear(): void
    {
        $this->checkedToken = null;
        $this->session->unsetData(self::KEY);
    }

    public function token(): string
    {
        $review = $this->session->getData(self::KEY);
        return isset($review['approval']) ? '' : ($review['token'] ?? '');
    }

    public function rates(): array
    {
        return $this->session->getData(self::KEY)['rates'] ?? [];
    }

    /** Compare the newly estimated shipment with the review already checked by the update controller. */
    public function matchesCart(Quote $quote): bool
    {
        $review = $this->session->getData(self::KEY);
        return is_array($review) && !isset($review['approval']) && ($review['expires'] ?? 0) > time()
            && ($review['cart'] ?? null) === $this->fingerprint($quote);
    }

    /**
     * Use the revision rendered to this buyer, never a revision supplied by the browser.
     *
     * @param Quote $quote
     * @param array $methods
     * @return string|null
     * @throws LocalizedException
     */
    private function paymentRevision(Quote $quote, array $methods = []): ?string
    {
        $code = (string)$quote->getPayment()->getMethod();
        $provider = $this->direct?->get($code);
        if (!$provider) {
            return null;
        }
        $details = $methods[$code] ?? $provider->describe($quote);
        if (empty($details['revision']) || !is_string($details['revision'])) {
            throw new LocalizedException(__('This payment method is no longer available.'));
        }
        return $details['revision'];
    }

    /**
     * Retain the selected payment and PO only for the lifetime of this placement call.
     *
     * @param Quote $quote
     * @param array $extras
     * @param string|null $reference
     * @return void
     * @throws LocalizedException
     */
    public function begin(Quote $quote, array $extras = [], ?string $reference = null): void
    {
        $review = $this->session->getData(self::KEY);
        // Verification and provider callbacks can change the cart after the controller checked it.
        if ($this->inFlight !== null || $this->checkedToken === null || !is_array($review)
            || isset($review['approval']) || ($review['expires'] ?? 0) <= time()
            || ($review['token'] ?? null) !== $this->checkedToken
            || ($review['cart'] ?? null) !== $this->fingerprint($quote)) {
            throw new LocalizedException(__('Your order details changed. Review them again before placing your order.'));
        }
        $revision = $this->paymentRevision($quote);
        if (($review['policy'] ?? null) !== $revision) {
            throw new LocalizedException(__('The payment terms changed. Review your order again.'));
        }
        $this->directReview = $revision === null ? null : [
            'method' => (string)$quote->getPayment()->getMethod(),
            'quote_id' => (int)$quote->getId(),
            'store_id' => (int)$quote->getStoreId(),
            'customer_id' => (int)$quote->getCustomerId(),
            'base_total' => $quote->getBaseGrandTotal(),
            'total' => $quote->getGrandTotal(),
            'revision' => $revision,
            'reference' => $reference,
        ];
        $this->inFlight = $review;
        $this->clear();
        $this->extras = $extras;
        $this->pending = $review['cart'];
    }

    /** The native limiter rejected the request before Magento attempted placement. */
    public function rejectedByLimiter(Quote $quote): void
    {
        if ($this->inFlight && $this->inFlight['expires'] > time() && !$this->session->getData(self::KEY)
            && $this->inFlight['cart'] === $this->fingerprint($quote)) {
            $this->session->setData(self::KEY, $this->inFlight);
        }
    }

    /**
     * Only server-side payment validators should read this value.
     *
     * @return array{
     *     quote_id: int, method: string, store_id: int, customer_id: int,
     *     base_total: mixed, total: mixed, revision: string, reference: ?string
     * }|null
     */
    public function directReview(): ?array
    {
        return $this->directReview;
    }

    public function finish(): void
    {
        $this->directReview = null;
        $this->inFlight = null;
        $this->pending = null;
        $this->extras = [];
    }

    public function verifyBeforeSubmit(Quote $quote): ?array
    {
        if ($this->pending !== null && $this->pending !== $this->fingerprint($quote)) {
            throw new LocalizedException(__('Your order changed during payment. Review the new total and try again.'));
        }
        return $this->pending !== null ? $this->extras : null;
    }

    private function fingerprint(Quote $quote): string
    {
        $items = [];
        foreach ($quote->getAllItems() as $item) {
            $options = [];
            foreach ($item->getOptionsByCode() as $code => $option) {
                if (!$option->isDeleted()) {
                    $options[$code] = (string)$option->getValue();
                }
            }
            ksort($options);
            $items[(int)$item->getId()] = [
                (string)$item->getSku(), (float)$item->getQty(), (float)$item->getRowTotal(),
                (float)$item->getDiscountAmount(), (float)$item->getTaxAmount(),
                $options,
            ];
        }
        ksort($items);
        $address = $quote->isVirtual() ? $quote->getBillingAddress() : $quote->getShippingAddress();
        $extension = $address->getExtensionAttributes();
        return $this->digest([
            $extension && method_exists($extension, 'getPickupLocationCode') ? (string)$extension->getPickupLocationCode() : '',
            (int)$quote->getId(), (int)$quote->getStoreId(), (int)$quote->getCustomerId(),
            (string)$quote->getBaseCurrencyCode(), (float)$quote->getBaseGrandTotal(),
            (string)$quote->getQuoteCurrencyCode(), (string)$quote->getCouponCode(), $items,
            (string)$quote->getCustomerEmail(),
            (string)$quote->getPayment()->getMethod(), (string)$address->getShippingMethod(),
            (float)$address->getShippingAmount(), (float)$address->getTaxAmount(),
            (float)$address->getDiscountAmount(), (float)$quote->getGrandTotal(),
            $this->address($quote->getBillingAddress()), $this->address($address),
        ]);
    }

    private function digest(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function address(Address $address): array
    {
        $data = [implode("\n", $address->getStreet())];
        foreach (['email', 'firstname', 'lastname', 'prefix', 'middlename', 'suffix', 'company', 'vat_id',
            'city', 'region_id', 'region', 'postcode', 'country_id', 'telephone', 'fax'] as $field) {
            $data[] = (string)$address->getData($field);
        }
        return $data;
    }
}
