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
    private ?string $pending = null;

    public function __construct(private readonly Session $session)
    {
    }

    public function issue(Quote $quote, array $terms, array $rates = []): string
    {
        $token = bin2hex(random_bytes(24));
        $this->session->setData(self::KEY, [
            'token' => $token,
            'expires' => time() + 900,
            'rates' => $rates,
            'cart' => $this->fingerprint($quote),
            'terms' => $this->digest($terms),
        ]);
        return $token;
    }

    public function check(Quote $quote, array $terms, string $token): void
    {
        $review = $this->session->getData(self::KEY);
        if (!is_array($review) || ($review['expires'] ?? 0) <= time() || !hash_equals($review['token'], $token)
            || $review['cart'] !== $this->fingerprint($quote)
            || $review['terms'] !== $this->digest($terms)) {
            throw new LocalizedException(__('Your order details changed. Review them again before placing your order.'));
        }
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

    public function begin(Quote $quote, array $extras = []): void
    {
        $this->inFlight = $this->session->getData(self::KEY);
        $this->clear();
        $this->extras = $extras;
        $this->pending = $this->fingerprint($quote);
    }

    /** The native limiter rejected the request before Magento attempted placement. */
    public function rejectedByLimiter(Quote $quote): void
    {
        if ($this->inFlight && $this->inFlight['cart'] === $this->fingerprint($quote)) {
            $this->session->setData(self::KEY, $this->inFlight);
        }
    }

    public function finish(): void
    {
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
