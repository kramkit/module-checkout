<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

use KramKit\Checkout\Api\ApprovalContinuationInterface;
use KramKit\Checkout\Api\CartEligibilityInterface;
use KramKit\Checkout\Api\InteractivePaymentInterface;
use KramKit\Checkout\Api\OrderPaymentDataInterface;
use KramKit\Checkout\Api\PaymentContinuationInterface;
use KramKit\Checkout\Api\PaymentSetupInterface;
use KramKit\Checkout\Api\PreOrderHandoffInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;

/** Registry of trusted Magento controllers and order-dependent payment handoffs. */
class HostedMethods
{
    /** @var array<string, PaymentContinuationInterface|InteractivePaymentInterface> */
    private array $providers = [];
    private array $guidanceByMethod = [];
    private ?array $labels = null;

    public function __construct(
        private readonly array $routes = [],
        private readonly array $continuations = [],
        private readonly array $guidancePaths = []
    ) {
    }

    private function isRoute(mixed $route): bool
    {
        return is_string($route) && preg_match('~^[a-z][a-z0-9_]*/[a-z][a-z0-9_]*/[a-z][a-z0-9_]*$~iD', $route);
    }

    public function route(string $code): ?string
    {
        $route = $this->routes[$code]['route'] ?? null;
        return $this->isRoute($route) ? $route : null;
    }

    public function labels(): array
    {
        if ($this->labels !== null) {
            return $this->labels;
        }
        $result = [];
        foreach ($this->routes as $code => $data) {
            if (is_string($code) && preg_match('/^[a-z][a-z0-9_]*$/iD', $code)
                && $this->route($code) && is_string($data['label'] ?? null) && trim($data['label']) !== '') {
                $result[$code] = $data['label'];
            }
        }
        foreach ($this->continuations as $key => $provider) {
            if (!$provider instanceof PaymentContinuationInterface && !$provider instanceof InteractivePaymentInterface) {
                continue;
            }
            try {
                $labels = $provider->labels();
            } catch (\Exception | \TypeError) {
                // A missing provider configuration must not block other payment methods.
                continue;
            }
            foreach ($labels as $code => $label) {
                if (is_string($code) && preg_match('/^[a-z][a-z0-9_]*$/iD', $code)
                    && !isset($result[$code]) && is_string($label) && trim($label) !== '') {
                    $result[$code] = $label;
                    $this->providers[$code] = $provider;
                    if (isset($this->guidancePaths[$key])) {
                        $this->guidanceByMethod[$code] = $this->guidancePaths[$key];
                    }
                }
            }
        }
        return $this->labels = $result;
    }

    public function guidancePath(string $code): ?string
    {
        $this->labels();
        return $this->guidanceByMethod[$code] ?? null;
    }

    public function available(string $code, int $store): bool
    {
        try {
            return isset($this->labels()[$code])
                && ($this->route($code) || $this->providers[$code]->available($code, $store));
        } catch (\Exception | \TypeError) {
            return false;
        }
    }

    public function eligible(Quote $quote, string $code): bool
    {
        if (!$this->available($code, (int)$quote->getStoreId())) {
            return false;
        }
        $provider = $this->providers[$code] ?? null;
        try {
            return !($provider instanceof CartEligibilityInterface) || $provider->supports($quote, $code);
        } catch (\Exception | \TypeError) {
            return false;
        }
    }

    public function setupIssue(string $code, int $storeId): ?string
    {
        $this->labels();
        $provider = $this->providers[$code] ?? null;
        try {
            return $provider instanceof PaymentSetupInterface ? $provider->setupIssue($code, $storeId) : null;
        } catch (\Exception | \TypeError) {
            return null;
        }
    }

    public function interactive(string $code): ?InteractivePaymentInterface
    {
        $this->labels();
        $provider = $this->providers[$code] ?? null;
        return $provider instanceof InteractivePaymentInterface ? $provider : null;
    }

    public function flow(string $code): string
    {
        return $this->interactive($code) ? 'approval' : ($this->beforeOrder($code) ? 'before' : 'after');
    }

    public function orderData(Quote $quote, string $code): array
    {
        $this->labels();
        $provider = $this->providers[$code] ?? null;
        return $provider instanceof OrderPaymentDataInterface ? $provider->orderData($quote, $code) : [];
    }

    public function beforeOrder(string $code): bool
    {
        return $this->route($code) !== null
            || (isset($this->labels()[$code]) && ($this->providers[$code] ?? null) instanceof PreOrderHandoffInterface);
    }

    public function prepare(Quote $quote, string $code): array
    {
        if (!$this->eligible($quote, $code) || !(($this->providers[$code] ?? null) instanceof PaymentContinuationInterface)) {
            throw new LocalizedException(__('Choose an available payment method.'));
        }
        return $this->validate($this->providers[$code]->prepare($quote, $code), $code);
    }

    public function afterApproval(Quote $quote, string $code): ?array
    {
        $provider = $this->interactive($code);
        if (!$provider instanceof ApprovalContinuationInterface) {
            return null;
        }
        $next = $this->validate($provider->continuation($quote, $code), $code);
        return ['route' => $next['route'], 'params' => $next['params']];
    }

    private function validate(array $next, string $code): array
    {
        if (!$this->isRoute($next['route'] ?? null) || !is_array($next['params'] ?? null)) {
            throw new LocalizedException(__('Unable to start the payment. Choose another method.'));
        }
        foreach ($next['params'] as $name => $value) {
            // Reserve URL builder flags and forbid path separators, query strings and fragments.
            if (!is_string($name) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $name)
                || !is_string($value) || !preg_match('/^[a-zA-Z0-9_-]{1,512}$/D', $value)) {
                throw new LocalizedException(__('The payment reference is invalid. Try another method.'));
            }
        }
        $result = ['route' => $next['route'], 'params' => $next['params']];
        if (array_key_exists('additional_data', $next)) {
            $data = $next['additional_data'];
            if ($this->beforeOrder($code) || !is_array($data) || count($data) > 8) {
                throw new LocalizedException(__('Invalid payment reference data.'));
            }
            foreach ($data as $key => $value) {
                if (!is_string($key) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/D', $key)
                    || !is_string($value) || !preg_match('/^[a-zA-Z0-9_-]{1,512}$/D', $value)) {
                    throw new LocalizedException(__('Invalid payment reference data.'));
                }
            }
            $result['additional_data'] = $data;
        }
        return $result;
    }
}
