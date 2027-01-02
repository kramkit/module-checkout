<?php
declare(strict_types=1);

namespace KramKit\Checkout\Console\Command;

use DateTimeImmutable;
use KramKit\Checkout\Model\DeliveryCalendar;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\StoreManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Dates extends Command
{
    public function __construct(
        private readonly StoreManagerInterface $stores,
        private readonly TimezoneInterface $timezone,
        private readonly DeliveryCalendar $calendar
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:checkout:dates')
            ->setDescription('Preview the built-in preferred dates for a shipping method')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Store view code')
            ->addOption('method', null, InputOption::VALUE_REQUIRED, 'Exact Magento shipping method code')
            ->addOption('at', null, InputOption::VALUE_REQUIRED, 'Store-local time as YYYY-MM-DD HH:MM (default now)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $code = trim((string)$input->getOption('store'));
        $method = trim((string)$input->getOption('method'));
        if ($code === '' || !preg_match('/^[a-zA-Z0-9_.-]+$/D', $method)) {
            $output->writeln('<error>Provide --store and an exact --method code.</error>');
            return self::INVALID;
        }
        try {
            $store = $this->stores->getStore($code);
        } catch (NoSuchEntityException) {
            $output->writeln('<error>Store view not found.</error>');
            return self::INVALID;
        }
        $id = (int)$store->getId();
        if (!$id) {
            $output->writeln('<error>Select a storefront store view.</error>');
            return self::INVALID;
        }
        $now = DateTimeImmutable::createFromInterface($this->timezone->scopeDate($id, null, true));
        $at = $input->getOption('at');
        if ($at !== null) {
            $now = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $at, $now->getTimezone());
            if (!$now || $now->format('Y-m-d H:i') !== $at || $now->format('Y') === '0000') {
                $output->writeln('<error>Use an existing store-local date and time as YYYY-MM-DD HH:MM.</error>');
                return self::INVALID;
            }
        }
        $dates = $this->calendar->schedule($id, $method, $now);
        $output->writeln(sprintf(
            'Built-in calendar for %s / %s at %s',
            $store->getCode(),
            $method,
            $now->format('Y-m-d H:i e')
        ), OutputInterface::OUTPUT_RAW);
        if (!$dates) {
            $output->writeln('No preferred dates. Check the matching rule, weekdays and unavailable dates.');
            return self::FAILURE;
        }
        foreach ($dates as $date) {
            $output->writeln($date->format('Y-m-d D'));
        }
        $output->writeln('Requests only. Carrier availability and separate booking extensions are outside this preview.');
        return self::SUCCESS;
    }
}
