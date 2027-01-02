<?php
declare(strict_types=1);

namespace KramKit\Checkout\Console\Command;

use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\GoogleCaptcha;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Status extends Command
{
    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly Config $checkout,
        private readonly StoreManagerInterface $stores
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:checkout:status')
            ->setDescription('Show checkout configuration for a store')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Store view code')
            ->addOption('payments', null, InputOption::VALUE_NONE, 'List payment flows and local configuration checks')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Print a machine-readable configuration report')
            ->addOption('check', null, InputOption::VALUE_NONE, 'Return a failure code if checkout setup is incomplete');
        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $json = (bool)$input->getOption('json');
        $code = $input->getOption('store');
        if (!$code) {
            return $this->invalidStore($output, $json, 'store_required', 'Provide a store view code with --store.');
        }
        try {
            $store = $this->stores->getStore($code);
        } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
            return $this->invalidStore($output, $json, 'store_not_found', 'Store view not found.');
        }
        $id = (int)$store->getId();
        if (!$id) {
            return $this->invalidStore($output, $json, 'storefront_required', 'Select a storefront store view.');
        }
        $flag = fn (string $path): bool => $this->config->isSetFlag($path, ScopeInterface::SCOPE_STORE, $id);
        $enabled = $this->checkout->isEnabled($id);
        $onepage = $flag('checkout/options/onepage_checkout_enabled');
        $guest = $flag('checkout/options/guest_checkout');
        $orderProtected = $this->checkout->orderProtected($id);
        $couponProtected = $this->checkout->couponProtected($id);
        $orderIssue = $this->checkout->verificationIssue(GoogleCaptcha::ORDER, $id);
        $active = $this->checkout->activePayments($id);
        $paid = array_values(array_diff($active, ['free']));
        $payments = $input->getOption('payments') ? $this->checkout->paymentReadiness($id) : null;
        $failedMethods = [];
        foreach ($payments ?? [] as $method => $row) {
            if ($row['selected'] && $row['status'] !== 'ready'
                && ($row['flow'] !== 'direct' || $this->checkout->provider($method))) {
                $failedMethods[] = $method;
            }
        }
        $issues = array_keys(array_filter([
            'checkout_disabled' => !$enabled,
            'onepage_disabled' => !$onepage,
            'no_active_payment' => !$active,
            'order_verification' => (bool)$orderIssue,
            'payment_configuration' => (bool)$failedMethods,
        ]));
        $exitCode = $input->getOption('check') && $issues ? 1 : 0;
        $deferLayout = $flag('kramkit_checkout/general/defer_layout');
        if ($json) {
            $report = [
                'store' => $store->getCode(),
                'ready' => !$issues,
                'issues' => $issues,
                'guest_checkout' => $guest,
                'defer_layout' => $deferLayout,
                'active_payments' => $active,
                'payments_checked' => $payments !== null,
                'failed_methods' => $failedMethods,
            ];
            if ($payments !== null) {
                // Include only status codes. Provider diagnostics may contain merchant data.
                $report['payments'] = array_map(static fn (array $row): array => [
                    'flow' => $row['flow'], 'status' => $row['status'], 'selected' => $row['selected'],
                ], $payments);
            }
            $this->writeReport($output, $report);
            return $exitCode;
        }
        $yesNo = static fn(bool $value): string => $value ? 'Yes' : 'No';
        $output->writeln('Store: ' . $store->getCode());
        $output->writeln('KramKit Checkout enabled: ' . $yesNo($enabled));
        $output->writeln('One-page checkout enabled: ' . $yesNo($onepage));
        $output->writeln('Guest checkout enabled: ' . $yesNo($guest));
        $output->writeln('Configured and active paid methods: ' . ($paid ? implode(', ', $paid) : 'None'));
        $output->writeln('Configured and active free method: ' . $yesNo(in_array('free', $active, true)));
        $output->writeln('Defer standard checkout layout: ' . $yesNo($deferLayout));
        $output->writeln('Order CAPTCHA protection: ' . $yesNo($orderProtected));
        $output->writeln('Coupon CAPTCHA protection: ' . $yesNo($couponProtected));
        $output->writeln('Coupon field requested: ' . $yesNo($this->checkout->showCoupon($id)));
        if (!$enabled) {
            $output->writeln('The store uses its regular checkout while KramKit Checkout is off. Enable it in Sales > KramKit Checkout when ready.');
        }
        if (!$onepage) {
            $output->writeln('One-page checkout is disabled. Enable it under Sales > Checkout > Checkout Options to use this checkout.');
        }
        if ($orderProtected) {
            $output->writeln($orderIssue ? 'Orders use regular checkout. ' . $orderIssue : 'Test order verification on the storefront.');
        }
        if (!$active) {
            $output->writeln('No selected payment method is active. Select a supported method in KramKit Checkout and enable it under Payment Methods.');
        } elseif (!$paid) {
            $output->writeln('Only zero-total orders qualify. Select and enable a supported paid method for paid orders.');
        }
        if ($couponProtected && $this->checkout->showCoupon($id)) {
            $issue = $this->checkout->verificationIssue(GoogleCaptcha::COUPON, $id);
            $output->writeln($issue ? 'Apply coupons in the cart. ' . $issue : 'Test coupon verification on the storefront.');
        }
        if (!$guest) {
            $output->writeln('Shoppers must sign in to check out.');
        }
        if ($payments !== null) {
            $output->writeln('Method | Selection | Order flow | Local configuration');
            foreach ($payments as $method => $row) {
                $output->writeln(implode(' | ', [
                    $method, $row['selected'] ? 'selected' : 'unselected', $row['flow'], $row['status'],
                ]));
                if (isset($row['issue']) && in_array($method, $failedMethods, true)) {
                    $output->writeln('  ' . $row['issue'], OutputInterface::OUTPUT_RAW);
                }
            }
            $output->writeln('Approval opens a dedicated payment step before Magento places the order.');
            $output->writeln('Before and after refer to the handoff relative to Magento order creation.');
            $output->writeln('Check disabled methods, missing modules and provider setup under Payment Methods.');
        }
        $output->writeln('Cart eligibility, payment availability, and customer restrictions are evaluated at checkout.');
        return $exitCode;
    }

    private function invalidStore(OutputInterface $output, bool $json, string $code, string $message): int
    {
        if ($json) {
            $this->writeReport($output, ['store' => null, 'ready' => false, 'issues' => [$code]]);
        } else {
            $output->writeln('<error>' . $message . '</error>');
        }
        return 1;
    }

    private function writeReport(OutputInterface $output, array $report): void
    {
        $output->writeln(json_encode($report, JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
    }
}
