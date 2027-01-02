<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\Checkout\Helper\Data as CheckoutHelper;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Multishipping\Helper\Data as MultishippingHelper;
use Magento\Payment\Model\MethodList;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Vault\Api\Data\PaymentTokenFactoryInterface;
use Magento\Vault\Model\CustomerTokenManagement;
use Magento\Vault\Model\VaultPaymentInterface;

/** Visibility for native checkout handoffs. Native routes own checkout and payment. */
class AlternativeCheckout
{
    private const HIDDEN = ['multishipping' => false, 'vault' => false];

    public function __construct(
        private readonly ScopeConfigInterface $scope,
        private readonly Manager $modules,
        private readonly CustomerSession $customer,
        private readonly StoreManagerInterface $stores,
        private readonly CheckoutHelper $checkout,
        private readonly MethodList $payments,
        private readonly Config $config,
        private readonly OrderFields $questions,
        private readonly Terms $terms,
        private readonly Pickup $pickup,
        private readonly ObjectManagerInterface $optionalServices
    ) {
    }

    /** @return array{multishipping: bool, vault: bool} */
    public function choices(Quote $quote): array
    {
        $storeId = (int)$quote->getStoreId();
        $multishipping = $this->enabled('multishipping', $storeId, 'Magento_Multishipping', MultishippingHelper::class);
        $vault = $this->enabled('vault', $storeId, 'Magento_Vault', CustomerTokenManagement::class);
        if ((!$multishipping && !$vault) || !$this->customer->isLoggedIn()) {
            return self::HIDDEN;
        }

        $customerId = (int)$this->customer->getCustomerId();
        if ($customerId < 1 || $customerId !== (int)$quote->getCustomerId() || !$quote->getId()
            || !$quote->getIsActive() || !$quote->hasItems() || $quote->getHasError() || $quote->getIsMultiShipping()) {
            return self::HIDDEN;
        }

        $store = $this->stores->getStore();
        if ((int)$store->getId() !== $storeId || !$store->isCurrentlySecure() || $this->questions->requiresReview($storeId)) {
            return self::HIDDEN;
        }

        return [
            'multishipping' => $multishipping && $this->canSplitShipping($quote, $storeId),
            'vault' => $vault && $this->canUseSavedCard($quote, $customerId, (int)$store->getWebsiteId()),
        ];
    }

    private function enabled(string $option, int $store, string $module, string $service): bool
    {
        return $store > 0 && $this->scope->isSetFlag(
            'kramkit_checkout/express/' . $option,
            ScopeInterface::SCOPE_STORE,
            $store
        ) && $this->modules->isEnabled($module) && class_exists($service);
    }

    private function canSplitShipping(Quote $quote, int $store): bool
    {
        try {
            if ($quote->isVirtual() || $quote->getShippingAddress()->getShippingMethod() === 'instore_pickup'
                || $this->pickup->selected($quote) !== '' || $this->config->orderProtected($store)
                || $this->terms->active()) {
                return false;
            }
            // Resolve optional Magento services only for enabled modules.
            $helper = $this->optionalServices->get(MultishippingHelper::class);
            return (int)$helper->getQuote()->getId() === (int)$quote->getId()
                && $helper->isMultishippingCheckoutAvailable();
        } catch (\Throwable) {
            return false;
        }
    }

    private function canUseSavedCard(Quote $quote, int $customerId, int $websiteId): bool
    {
        try {
            if ((float)$quote->getGrandTotal() <= 0 || !$this->checkout->canOnepageCheckout()) {
                return false;
            }
            $providers = [];
            foreach ($this->payments->getAvailableMethods($quote) as $method) {
                if ($method instanceof VaultPaymentInterface && ($code = $method->getProviderCode())) {
                    $providers[$code] = true;
                }
            }
            if (!$providers) {
                return false;
            }

            $tokens = $this->optionalServices->get(CustomerTokenManagement::class);
            foreach ($tokens->getCustomerSessionTokens() as $token) {
                $tokenWebsite = $token->getWebsiteId();
                if ((int)$token->getCustomerId() === $customerId && ($tokenWebsite === null || (int)$tokenWebsite === $websiteId)
                    && $token->getType() === PaymentTokenFactoryInterface::TOKEN_TYPE_CREDIT_CARD
                    && isset($providers[$token->getPaymentMethodCode()])) {
                    return true;
                }
            }
        } catch (\Throwable) {
            return false;
        }
        return false;
    }
}
