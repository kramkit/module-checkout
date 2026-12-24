<?php
declare(strict_types=1);

namespace KramKit\Checkout\Block;

use KramKit\Checkout\Model\AddressBook;
use KramKit\Checkout\Model\AddressDesign;
use KramKit\Checkout\Model\AddressForm;
use KramKit\Checkout\Model\CartEditor;
use KramKit\Checkout\Model\OrderExtrasFactory;
use KramKit\Checkout\Model\OrderFields;
use KramKit\Checkout\Model\Pickup;
use KramKit\Checkout\Model\PostalDirectory;
use KramKit\Checkout\Model\Availability;
use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\Details;
use KramKit\Checkout\Model\GoogleCaptcha;
use KramKit\Checkout\Model\NativeCaptcha;
use Magento\Catalog\Helper\ImageFactory;
use Magento\Catalog\Helper\Product\ConfigurationPool;
use Magento\Customer\Model\Registration;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Url\EncoderInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\Template;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use Magento\Tax\Helper\Data as Tax;

class Checkout extends Template
{
    private ?array $formDetails = null;

    public function __construct(
        Template\Context $context,
        public readonly Config $config,
        public readonly AddressForm $form,
        public readonly AddressDesign $design,
        public readonly OrderFields $questions,
        public readonly PostalDirectory $postalDirectory,
        public readonly Availability $availability,
        private readonly Details $details,
        private readonly NativeCaptcha $native,
        private readonly GoogleCaptcha $google,
        private readonly AddressBook $addresses,
        private readonly Pickup $pickup,
        private readonly CartEditor $editor,
        private readonly OrderExtrasFactory $extras,
        private readonly FormKey $formKey,
        private readonly EncoderInterface $encoder,
        public readonly Registration $registration,
        private readonly ResolverInterface $locale,
        private readonly PriceCurrencyInterface $currency,
        private readonly ImageFactory $images,
        private readonly ConfigurationPool $options,
        private readonly Tax $tax,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function quote(): Quote
    {
        return $this->getData('quote');
    }

    public function details(): array
    {
        return $this->formDetails ??= $this->getData('state')['details'] ?? $this->details->read($this->quote());
    }

    public function accountUrl(bool $create): string
    {
        return $this->getUrl($create ? 'customer/account/create' : 'customer/account/login', [
            'referer' => $this->encoder->encode($this->getUrl('checkout')),
        ]);
    }

    public function savedAddresses(): array
    {
        return $this->addresses->choices($this->quote());
    }

    public function locations(): array
    {
        return $this->pickup->locations($this->quote());
    }

    public function offersPickup(): bool
    {
        return $this->pickup->enabled($this->quote());
    }

    public function canSubscribe(): bool
    {
        return $this->extras->create()->canSubscribe($this->quote());
    }

    public function part(string $name, array $params = []): string
    {
        $this->assign($params);
        return $this->fetchView($this->getTemplateFile('KramKit_Checkout::' . $name . '.phtml'));
    }

    public function needsVerificationScript(): bool
    {
        return $this->google->widget(GoogleCaptcha::ORDER)
            || ($this->availability->coupon() && $this->google->widget(GoogleCaptcha::COUPON));
    }

    public function challenge(bool $order): string
    {
        $image = $this->native->challenge($order ? NativeCaptcha::PAYMENT : NativeCaptcha::COUPON);
        $widget = $this->google->widget($order ? GoogleCaptcha::ORDER : GoogleCaptcha::COUPON);
        return ($image ? $this->part('captcha', ['captcha' => $image]) : '')
            . ($widget ? $this->part('verification', ['widget' => $widget]) : '');
    }

    public function key(): string
    {
        return $this->formKey->getFormKey();
    }

    public function language(): string
    {
        return str_replace('_', '-', $this->locale->getLocale());
    }

    public function money(float $amount): string
    {
        return $this->currency->format($amount, false);
    }

    public function item(Item $item): array
    {
        $product = $item->getProduct();
        $image = (string)$product->getThumbnail();
        $values = [];
        foreach ($this->options->getByProductType($item->getProductType())->getOptions($item) as $option) {
            $value = $option['value'] ?? '';
            $values[] = $option['label'] . ' · ' . strip_tags(is_array($value) ? implode(', ', $value) : (string)$value);
        }
        return [
            'editable' => $this->config->editCart() && $this->editor->canEdit($this->quote(), $item),
            'image' => $image && $image !== 'no_selection'
                ? $this->images->create()->init($product, 'mini_cart_product_thumbnail')->getUrl() : '',
            'price' => $this->money((float)($this->tax->displayCartPriceInclTax()
                ? $item->getRowTotalInclTax() : $item->getRowTotal())),
            'options' => $values,
        ];
    }

    public function totals(): array
    {
        $rows = [];
        $quote = $this->quote();
        $address = $quote->isVirtual() ? $quote->getBillingAddress() : $quote->getShippingAddress();
        foreach ($address->getTotals() as $code => $total) {
            if ($code === 'grand_total' || !is_numeric($total->getValue())) {
                continue;
            }
            if ($code === 'shipping' && ($quote->isVirtual() || !$quote->getShippingAddress()->getShippingMethod())) {
                continue;
            }
            $label = $code === 'shipping' ? __('Delivery') : (string)$total->getTitle();
            $value = (float)$total->getValue();
            $old = $this->getData('state')['previous'][$code] ?? null;
            $changed = $old !== null && abs($old - $value) >= 0.005;
            $rows[] = [$label, $this->money($value), $changed ? $this->money($old) : ''];
        }
        if (!$quote->isVirtual() && !$quote->getShippingAddress()->getShippingMethod()) {
            $rows[] = [__('Delivery'), __('After address'), ''];
        }
        return $rows;
    }

    public function addressText(array $address): string
    {
        $country = $this->form->countries()[$address['country_id']] ?? '';
        $region = $this->form->regionsFor($address['country_id'])[$address['region_id']] ?? $address['region'];
        return implode(', ', array_filter([
            trim($address['firstname'] . ' ' . $address['lastname']),
            $address['company'] ?? '', ...$address['street'], $address['city'], $region,
            $address['postcode'], $country, $address['telephone'] ?? '',
        ]));
    }
}
