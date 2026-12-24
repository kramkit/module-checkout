<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Session;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;

class AddressBook
{
    public function __construct(
        private readonly Session $session,
        private readonly CustomerRepositoryInterface $customers,
        private readonly AddressForm $form,
        private readonly CheckoutSession $checkoutSession,
        private readonly AddressRepositoryInterface $addresses
    ) {
    }

    public function customerId(Quote $quote): int
    {
        $id = (int)$this->session->getCustomerId();
        return $this->session->isLoggedIn() && $id && $id === (int)$quote->getCustomerId() ? $id : 0;
    }

    public function choices(Quote $quote): array
    {
        $result = [];
        foreach ($this->eligible($quote) as $address) {
            $parts = array_filter([
                trim($address->getFirstname() . ' ' . $address->getLastname()),
                implode(' ', $address->getStreet()), $address->getCity(), $address->getCountryId(),
            ], static fn ($value) => $value !== null && $value !== '');
            $result[(int)$address->getId()] = implode(', ', $parts);
        }
        return $result;
    }

    public function apply(Quote $quote, array $post, string $group): array
    {
        if (!in_array($group, ['address', 'billing'], true)) {
            throw new LocalizedException(__('Invalid address selection.'));
        }
        $id = $post['saved_' . $group] ?? '';
        if ($id === '') {
            $post[$group] = [];
            $post['save_' . $group] = '0';
            return $post;
        }
        if (!is_scalar($id) || !ctype_digit((string)$id) || (int)$id < 1) {
            throw new LocalizedException(__('Please select a valid saved address.'));
        }
        foreach ($this->eligible($quote) as $address) {
            if ((int)$address->getId() === (int)$id) {
                $post[$group] = $this->values($address);
                $post['save_' . $group] = '0';
                return $post;
            }
        }
        throw new LocalizedException(__('Please select a valid saved address.'));
    }

    public function isDuplicate(Quote $quote, array $values): bool
    {
        foreach ($this->eligible($quote) as $address) {
            $existing = $this->values($address);
            foreach ($this->form->fields() as $code => $_) {
                if ($code === 'region' && !empty($values['region_id']) && !empty($existing['region_id'])) {
                    if ((string)$values['region_id'] !== (string)$existing['region_id']) {
                        continue 2;
                    }
                    continue;
                }
                $left = $values[$code] ?? ($code === 'street' ? [] : '');
                $right = $existing[$code] ?? ($code === 'street' ? [] : '');
                if ($code === 'street') {
                    $left = array_values(array_filter(array_map('trim', $left), 'strlen'));
                    $right = array_values(array_filter(array_map('trim', $right), 'strlen'));
                } else {
                    $left = trim((string)$left);
                    $right = trim((string)$right);
                }
                if ($left !== $right) {
                    continue 2;
                }
            }
            return true;
        }
        return false;
    }

    public function requests(Quote $quote): array
    {
        $id = $this->customerId($quote);
        $saved = $this->checkoutSession->getData('kramkit_address_requests');
        if (!$id || !is_array($saved) || (int)($saved['quote'] ?? 0) !== (int)$quote->getId()
            || (int)($saved['customer'] ?? 0) !== $id || !$quote->getId()) {
            return ['address' => false, 'billing' => false];
        }
        return ['address' => !empty($saved['address']), 'billing' => !empty($saved['billing'])];
    }

    public function remember(Quote $quote, bool $address, bool $billing): void
    {
        $id = $this->customerId($quote);
        if (!$id || !$quote->getId()) {
            $this->checkoutSession->unsetData('kramkit_address_requests');
            return;
        }
        $this->checkoutSession->setData('kramkit_address_requests', [
            'quote' => (int)$quote->getId(), 'customer' => $id,
            'address' => $address, 'billing' => $billing,
        ]);
    }

    /** Call only after the order has been placed successfully. */
    public function saveRequested(Quote $quote): void
    {
        $requests = $this->requests($quote);
        $customerId = $this->customerId($quote);
        if (!$customerId) {
            return;
        }
        $items = [];
        $shipping = $quote->isVirtual() ? null : $quote->getShippingAddress();
        $extension = $shipping ? $shipping->getExtensionAttributes() : null;
        $isPickup = $extension && method_exists($extension, 'getPickupLocationCode')
            && $extension->getPickupLocationCode();
        if ($shipping && !$isPickup && $requests['address']) {
            $items[] = $shipping;
        }
        if ($requests['billing']) {
            $items[] = $quote->getBillingAddress();
        }
        $savedValues = [];
        foreach ($items as $item) {
            $candidate = $item->exportCustomerAddress();
            $values = $this->values($candidate);
            if ($this->isDuplicate($quote, $values) || in_array($values, $savedValues, true)) {
                continue;
            }
            $candidate->setId(null);
            $candidate->setCustomerId($customerId);
            $this->addresses->save($candidate);
            $savedValues[] = $values;
        }
        $this->checkoutSession->unsetData('kramkit_address_requests');
    }

    private function eligible(Quote $quote): array
    {
        $id = $this->customerId($quote);
        if (!$id) {
            return [];
        }
        $countries = $this->form->countries();
        return array_values(array_filter(
            $this->customers->getById($id)->getAddresses() ?: [],
            static fn ($address) => (int)$address->getCustomerId() === $id && isset($countries[$address->getCountryId()])
        ));
    }

    private function values($address): array
    {
        $result = [];
        foreach (array_keys($this->form->fields()) as $code) {
            $method = 'get' . str_replace(' ', '', ucwords(str_replace('_', ' ', $code)));
            $result[$code] = $code === 'region'
                ? (string)$address->getRegion()?->getRegion()
                : ($address->$method() ?? ($code === 'street' ? [] : ''));
        }
        $result['region_id'] = (string)($address->getRegionId() ?: '');
        return $result;
    }
}
