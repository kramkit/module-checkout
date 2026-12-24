<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use Magento\Customer\Api\AccountManagementInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Validator\EmailAddress;
use Magento\Newsletter\Model\SubscriptionManagerInterface;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\ScopeInterface;

class OrderExtras
{
    public function __construct(
        private readonly Config $config,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly SubscriptionManagerInterface $subscriptions,
        private readonly AccountManagementInterface $accounts,
        private readonly EmailAddress $emailValidator
    ) {
    }

    public function canSubscribe(Quote $quote): bool
    {
        $store = (int)$quote->getStoreId();
        return $this->config->showNewsletter($store)
            && $this->scopeConfig->isSetFlag('newsletter/general/active', ScopeInterface::SCOPE_STORE, $store)
            && ((int)$quote->getCustomerId() > 0 && !$quote->getCustomerIsGuest()
                || $this->scopeConfig->isSetFlag(
                    'newsletter/subscription/allow_guest_subscribe',
                    ScopeInterface::SCOPE_STORE,
                    $store
                ));
    }

    public function read(Quote $quote, array $post): array
    {
        $comment = $post['comment'] ?? '';
        $comment = is_string($comment) ? trim(strip_tags($comment)) : '';
        $comment = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $comment) ?? '';
        return [
            'comment' => $this->config->showComment((int)$quote->getStoreId()) ? mb_substr($comment, 0, 5000) : '',
            'subscribe' => $this->canSubscribe($quote)
                && in_array($post['subscribe'] ?? null, [true, 1, '1'], true),
        ];
    }

    public function applyAtSubmit(Quote $quote, array $extras): void
    {
        $details = (string)($extras['order_details'] ?? '');
        if (!$this->config->showComment((int)$quote->getStoreId()) && $details === '') {
            return;
        }
        $clean = $this->read($quote, ['comment' => $extras['comment'] ?? '']);
        $quote->setCustomerNote(trim($details . "\n" . $clean['comment']));
        $quote->setCustomerNoteNotify(false);
    }

    public function afterOrder(Quote $quote, array $extras): void
    {
        if (($extras['subscribe'] ?? false) !== true) {
            return;
        }
        try {
            if (!$this->canSubscribe($quote)) {
                return;
            }
            $store = (int)$quote->getStoreId();
            $customerId = (int)$quote->getCustomerId();
            if ($customerId > 0 && !$quote->getCustomerIsGuest()) {
                $this->subscriptions->subscribeCustomer($customerId, $store);
                return;
            }
            $email = (string)$quote->getCustomerEmail();
            if ($this->emailValidator->isValid($email)
                && $this->accounts->isEmailAvailable($email, (int)$quote->getStore()->getWebsiteId())) {
                $this->subscriptions->subscribe($email, $store);
            }
        } catch (\Throwable $exception) {
            // Subscription is optional and must not change a successful order response.
        }
    }
}
