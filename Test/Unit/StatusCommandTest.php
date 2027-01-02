<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Console\Command\Status;
use KramKit\Checkout\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class StatusCommandTest extends TestCase
{
    private function command(bool $enabled = true): CommandTester
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(8);
        $store->method('getCode')->willReturn('retail');
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturnCallback(static fn ($path, $type, $id) => $id === 8);
        $checkout = $this->createStub(Config::class);
        $checkout->method('isEnabled')->willReturn($enabled);
        $checkout->method('activePayments')->willReturn(['checkmo']);
        $checkout->method('paymentReadiness')->willReturn([
            'checkmo' => ['selected' => true, 'status' => 'ready', 'flow' => 'direct'],
            'free' => ['selected' => true, 'status' => 'disabled', 'flow' => 'direct'],
            'other' => ['selected' => false, 'status' => 'setup', 'flow' => 'after'],
            'wallet' => ['selected' => true, 'status' => 'setup', 'flow' => 'before', 'issue' => 'Private diagnostic'],
        ]);
        return new CommandTester(new Status($scope, $checkout, $stores));
    }

    public function testBasicCheckReportsOnlyTheRequestedScope(): void
    {
        $command = $this->command();
        self::assertSame(0, $command->execute(['--store' => 'retail', '--json' => true, '--check' => true]));
        $report = json_decode($command->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('retail', $report['store']);
        self::assertTrue($report['ready']);
        self::assertTrue($report['defer_layout']);
        self::assertFalse($report['payments_checked']);
        self::assertArrayNotHasKey('payments', $report);
    }

    public function testPaymentFailureUsesSameExitCodeAndOmitsDiagnostics(): void
    {
        $command = $this->command();
        $options = ['--store' => 'retail', '--payments' => true, '--check' => true];
        self::assertSame(1, $command->execute($options));
        self::assertStringContainsString('Private diagnostic', $command->getDisplay());
        self::assertSame(1, $command->execute($options + ['--json' => true]));
        $report = json_decode($command->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
        self::assertFalse($report['ready']);
        self::assertSame(['payment_configuration'], $report['issues']);
        self::assertSame(['wallet'], $report['failed_methods']);
        self::assertSame('setup', $report['payments']['wallet']['status']);
        self::assertStringNotContainsString('Private diagnostic', $command->getDisplay());
    }

    public function testInformationalModeAndMissingStore(): void
    {
        $command = $this->command(false);
        self::assertSame(0, $command->execute(['--store' => 'retail', '--json' => true]));
        self::assertSame(['checkout_disabled'], json_decode($command->getDisplay(), true)['issues']);
        self::assertSame(1, $command->execute(['--json' => true]));
        self::assertSame(['store_required'], json_decode($command->getDisplay(), true)['issues']);
    }
}
