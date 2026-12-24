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
            ->addOption('check', null, InputOption::VALUE_NONE, 'Return a failure code if checkout setup is incomplete');
        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $code = $input->getOption('store');
        if (!$code) {
            $output->writeln('<error>Provide a store view code with --store.</error>');
            return 1;
        }
        try {
            $store = $this->stores->getStore($code);
        } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
            $output->writeln('<error>Store view not found.</error>');
            return 1;
        }
        $id = (int)$store->getId();
        if (!$id) {
            $output->writeln('<error>Select a storefront store view.</error>');
            return 1;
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
        $yesNo = static fn(bool $value): string => $value ? 'Yes' : 'No';
        $output->writeln('Store: ' . $store->getCode());
        $output->writeln('KramKit Checkout enabled: ' . $yesNo($enabled));
        $output->writeln('One-page checkout enabled: ' . $yesNo($onepage));
        $output->writeln('Guest checkout enabled: ' . $yesNo($guest));
        $output->writeln('Configured and active paid methods: ' . ($paid ? implode(', ', $paid) : 'None'));
        $output->writeln('Configured and active free method: ' . $yesNo(in_array('free', $active, true)));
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
        $paymentIssue = false;
        if ($input->getOption('payments')) {
            $output->writeln('Method | Selection | Order flow | Local configuration');
            foreach ($this->checkout->paymentReadiness($id) as $method => $row) {
                $output->writeln(implode(' | ', [
                    $method, $row['selected'] ? 'selected' : 'unselected', $row['flow'], $row['status'],
                ]));
                if ($row['selected'] && $row['flow'] !== 'direct' && $row['status'] !== 'ready') {
                    $paymentIssue = true;
                    if (isset($row['issue'])) {
                        $output->writeln('  ' . $row['issue'], OutputInterface::OUTPUT_RAW);
                    }
                }
            }
            $output->writeln('Approval opens a dedicated payment step before Magento places the order.');
            $output->writeln('Before and after refer to the handoff relative to Magento order creation.');
            $output->writeln('Check disabled methods, missing modules and provider setup under Payment Methods.');
        }
        $output->writeln('Cart eligibility, payment availability, and customer restrictions are evaluated at checkout.');
        return $input->getOption('check') && (!$enabled || !$onepage || !$active || $orderIssue || $paymentIssue) ? 1 : 0;
    }
}
