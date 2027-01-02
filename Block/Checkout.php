<?php
declare(strict_types=1);

namespace KramKit\Checkout\Block;

use KramKit\Checkout\Model\AddressBook;
use KramKit\Checkout\Model\AddressDesign;
use KramKit\Checkout\Model\AlternativeCheckoutFactory;
use KramKit\Checkout\Model\AddressForm;
use KramKit\Checkout\Model\CartEditor;
use KramKit\Checkout\Model\OrderExtrasFactory;
use KramKit\Checkout\Model\OrderFields;
use KramKit\Checkout\Model\Pickup;
use KramKit\Checkout\Model\PostalDirectory;
use KramKit\Checkout\Model\Availability;
use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\Details;
use KramKit\Checkout\Model\ExpressFactory;
use KramKit\Checkout\Model\GoogleCaptcha;
use KramKit\Checkout\Model\Markup;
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
    private ?array $addressChoices = null;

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
        private readonly ExpressFactory $expressFactory,
        private readonly AlternativeCheckoutFactory $alternatives,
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

    public function alternatives(): array
    {
        $quote = $this->quote();
        if (!$quote->getCustomerId()) {
            return [];
        }
        $scope = \Magento\Store\Model\ScopeInterface::SCOPE_STORE;
        $store = $quote->getStoreId();
        if (!$this->_scopeConfig->isSetFlag('kramkit_checkout/express/multishipping', $scope, $store)
            && !$this->_scopeConfig->isSetFlag('kramkit_checkout/express/vault', $scope, $store)) {
            return [];
        }
        try {
            return $this->alternatives->create()->choices($quote);
        } catch (\Throwable $error) {
            $this->_logger->warning('Alternative checkout unavailable.', ['type' => $error::class]);
            return [];
        }
    }

    public function expressEnabled(): bool
    {
        return $this->_scopeConfig->isSetFlag(
            'kramkit_checkout/express/enabled',
            \Magento\Store\Model\ScopeInterface::SCOPE_STORE,
            $this->quote()->getStoreId()
        );
    }

    public function expressOffer(): array
    {
        if ($this->expressEnabled()) {
            try {
                return $this->expressFactory->create()->offer($this->quote());
            } catch (\Throwable $error) {
                $this->_logger->warning('Express checkout unavailable.', ['type' => $error::class]);
            }
        }
        return ['', []];
    }

    public function accountUrl(bool $create): string
    {
        return $this->getUrl($create ? 'customer/account/create' : 'customer/account/login', [
            'referer' => $this->encoder->encode($this->getUrl('checkout')),
        ]);
    }

    public function savedAddresses(): array
    {
        return $this->addressChoices ??= $this->addresses->choices($this->quote());
    }

    public function locations(): array
    {
        return $this->pickup->locations($this->quote());
    }

    public function pickupChoices(): ?array
    {
        try {
            return $this->pickup->choices(
                $this->quote(),
                $this->details()['pickup'],
                !empty($this->getData('state')['pickup_requested'])
            );
        } catch (\Exception $error) {
            $this->_logger->warning('Could not load pickup locations.', ['type' => $error::class]);
            $this->setData('pickup_failed', true);
            return [];
        }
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

    /** Only the full document needs these assets. Theme overrides keep their own URLs. */
    public function inlineAsset(string $path): ?string
    {
        return Markup::bundledAsset($this->_assetRepo, $this->getRootDirectory(), $path);
    }

    /** Load the complete ordered set from the module or let Magento serve every published file. */
    public function inlineScripts(bool $suggest, bool $pickup): ?string
    {
        $files = [];
        if ($suggest) {
            $files[] = 'js/suggest.js';
        }
        if ($pickup) {
            $files[] = 'js/pickup.js';
        }
        $files[] = 'js/checkout.js';
        $scripts = [];
        foreach ($files as $file) {
            $script = $this->inlineAsset($file);
            if ($script === null) {
                return null;
            }
            $scripts[] = $script;
        }
        return implode("\n;\n", $scripts);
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
