<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\Checkout\Api\Data\ShippingInformationInterfaceFactory;
use Magento\Checkout\Api\ShippingInformationManagementInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\BillingAddressManagementInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\ShipmentEstimationInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Tax\Helper\Data as Tax;

class Delivery
{
    public function __construct(
        private readonly ShipmentEstimationInterface $estimator,
        private readonly ShippingInformationInterfaceFactory $information,
        private readonly ShippingInformationManagementInterface $shipping,
        private readonly BillingAddressManagementInterface $billing,
        private readonly Tax $tax,
        private readonly CartRepositoryInterface $carts,
        private readonly Pickup $pickup,
        private readonly Config $config
    ) {
    }

    /** Return the refreshed quote and selectable rates, preserving carrier and method as a pair. */
    public function save(Quote $quote, Address $billTo, ?Address $shipTo, string $choice, string $pickup = ''): array
    {
        $id = (int)$quote->getId();
        $quote->setTotalsCollectedFlag(false);
        if (!$quote->getCustomerId()) {
            $quote->setCustomerEmail($billTo->getEmail());
        }
        $rates = [];
        if ($shipTo === null && $pickup !== '') {
            throw new LocalizedException(__('Pickup is not available for this cart.'));
        }
        if ($shipTo === null) {
            $this->billing->assign($id, $billTo);
        } else {
            $previous = (string)$quote->getShippingAddress()->getShippingMethod();
            if ($pickup !== '') {
                $this->pickup->prepare($quote, $shipTo, $pickup);
            } else {
                $this->pickup->clear($shipTo);
            }
            // Estimation merges fields into the quote. An old address ID could then overwrite an edit.
            $quote->getShippingAddress()->setCustomerAddressId(null);
            $shipTo->setCustomerAddressId(null);
            foreach ($this->estimator->estimateByExtendedAddress($id, $shipTo) as $rate) {
                if (!$rate->getAvailable() || $rate->getErrorMessage()
                    || (($rate->getCarrierCode() === 'instore' && $rate->getMethodCode() === 'pickup') !== ($pickup !== ''))
                    || ($rate->getCarrierCode() === 'instore' && $rate->getMethodCode() !== 'pickup')) {
                    continue;
                }
                $code = $rate->getCarrierCode() . '_' . $rate->getMethodCode();
                $rates[$code] = [
                    'carrier' => $rate->getCarrierCode(),
                    'method' => $rate->getMethodCode(),
                    'title' => trim($rate->getCarrierTitle() . ' · ' . $rate->getMethodTitle(), ' ·'),
                    'price' => (float)($this->tax->displayShippingPriceIncludingTax()
                        ? $rate->getPriceInclTax() : $rate->getPriceExclTax()),
                ];
            }
            if (!$rates) {
                throw new LocalizedException(__('No delivery options are available for this address. Check the address or use standard checkout.'));
            }
            if ($this->config->defaultShipping() === 'lowest') {
                uasort($rates, static fn ($a, $b) => $a['price'] <=> $b['price']);
            }
            $selected = $rates[MethodChoice::resolve($rates, $choice, $previous)];
            $info = $this->information->create();
            $info->setShippingAddress($shipTo)->setBillingAddress($billTo)
                ->setShippingCarrierCode($selected['carrier'])->setShippingMethodCode($selected['method']);
            $this->shipping->saveAddressInformation($id, $info);
        }
        return [$this->carts->getActive($id), $rates];
    }
}
