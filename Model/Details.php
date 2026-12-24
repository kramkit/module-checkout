<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\Directory\Helper\Data as Directory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Validator\EmailAddress;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\AddressFactory;

class Details
{
    public function __construct(
        private readonly AddressForm $form,
        private readonly AddressFactory $addresses,
        private readonly EmailAddress $emailValidator,
        private readonly Directory $directory,
        private readonly AddressBook $book,
        private readonly Pickup $pickup
    ) {
    }

    /** Keep partially filled fields on a country change, validation error or coupon update. */
    public function read(Quote $quote, array $post = []): array
    {
        $billing = $quote->getBillingAddress();
        $storedPickup = $this->pickup->selected($quote);
        $main = $quote->isVirtual() || $storedPickup !== '' ? $billing : $quote->getShippingAddress();
        $editing = isset($post['address']) && is_array($post['address']);
        $pickup = $editing ? (is_string($post['pickup'] ?? null) ? $post['pickup'] : '') : $storedPickup;
        $separate = !$quote->isVirtual() && $pickup === '' && ($editing
            ? ($post['separate'] ?? '') === '1'
            : ($billing->getFirstname() && !$main->getSameAsBilling() && $main->getFirstname()));
        $requests = $this->book->requests($quote);
        $signedIn = $this->book->customerId($quote) > 0;
        $savedMain = $storedPickup !== '' || $quote->isVirtual() ? $requests['billing'] : $requests['address'];
        $email = $post['email'] ?? $billing->getEmail() ?? $quote->getCustomerEmail();
        return [
            'pickup' => $pickup,
            'email' => $quote->getCustomerId() ? (string)$quote->getCustomerEmail() : (is_string($email) ? trim($email) : ''),
            'address' => $this->values($main, $editing ? $post['address'] : null),
            'separate' => $separate,
            'billing' => $this->values($billing, is_array($post['billing'] ?? null) ? $post['billing'] : null),
            'save_address' => $signedIn && ($editing ? ($post['save_address'] ?? '') === '1' : $savedMain),
            'save_billing' => $signedIn && (isset($post['billing'])
                ? ($post['save_billing'] ?? '') === '1' : $requests['billing']),
        ];
    }

    public function validate(array $details, bool $virtual, Quote $quote): array
    {
        $email = $details['email'];
        if (strlen($email) > 254 || !$this->emailValidator->isValid($email)) {
            throw new LocalizedException(__('Enter a valid email address.'));
        }
        $pickup = !$virtual && $details['pickup'] !== '';
        $main = $this->form->normalize($details['address']);
        $billing = !$pickup && $details['separate'] ? $this->form->normalize($details['billing']) : $main;
        $customerId = $this->book->customerId($quote);
        $saveMain = $customerId && !empty($details['save_address']) && !$this->book->isDuplicate($quote, $main);
        $saveBilling = !$pickup && $details['separate']
            ? ($customerId && !empty($details['save_billing']) && !$this->book->isDuplicate($quote, $billing))
            : $saveMain;
        if (!$pickup && !$virtual && $details['separate'] && $saveMain && $saveBilling && $main === $billing) {
            $saveBilling = false;
        }
        $this->book->remember($quote, !$virtual && !$pickup && (bool)$saveMain, (bool)$saveBilling);
        $billTo = $this->addresses->create()->addData($billing)->setEmail($email)
            ->setCustomerId($customerId ?: null)->setSaveInAddressBook(0);
        $shipTo = $virtual ? null : $this->addresses->create()->addData($main)->setEmail($email)
            ->setSameAsBilling((int)(!$pickup && !$details['separate']))
            ->setCustomerId($customerId ?: null)->setSaveInAddressBook(0);
        return [$billTo, $shipTo];
    }

    /** Never issue a review when a saved address has replaced the shopper's edits. */
    public function verifySaved(Quote $quote, array $expected): void
    {
        $actual = $this->read($quote);
        if ($expected['email'] !== $actual['email'] || $expected['separate'] !== $actual['separate']) {
            throw new LocalizedException(__('Check your email and billing details before continuing.'));
        }
        $groups = $expected['separate'] ? ['address', 'billing'] : ['address'];
        foreach ($groups as $group) {
            $input = $this->form->normalize($expected[$group]);
            $saved = $this->form->normalize($actual[$group]);
            $input['street'] = array_values(array_filter($input['street'], 'strlen'));
            $saved['street'] = array_values(array_filter($saved['street'], 'strlen'));
            if ($input !== $saved || $expected['pickup'] !== $actual['pickup']) {
                throw new LocalizedException(__('We could not confirm the address. Check the details or use standard checkout.'));
            }
        }
    }

    private function values(Address $address, ?array $posted): array
    {
        $result = [];
        foreach (array_merge(array_keys($this->form->fields()), ['region_id']) as $field) {
            $value = $posted === null ? $address->getData($field) : ($posted[$field] ?? null);
            if ($field === 'street') {
                $lines = $posted === null ? $address->getStreet() : (is_array($value) ? $value : []);
                $result[$field] = array_map(static fn ($line) => is_string($line) ? $line : '', array_values($lines));
            } else {
                $result[$field] = is_scalar($value) ? (string)$value : '';
            }
        }
        if (!$result['country_id'] && $posted === null) {
            $result['country_id'] = (string)$this->directory->getDefaultCountry();
        }
        return $result;
    }
}
