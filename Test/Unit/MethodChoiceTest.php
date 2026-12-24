<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\MethodChoice;
use PHPUnit\Framework\TestCase;

class MethodChoiceTest extends TestCase
{
    public function testAnEligibleNewChoiceOverridesThePreviousSelection(): void
    {
        $methods = ['banktransfer' => [], 'purchaseorder' => [], 'checkmo' => []];
        self::assertSame('purchaseorder', MethodChoice::resolve($methods, 'purchaseorder', 'banktransfer', 'checkmo'));
    }

    public function testAnAddressEditKeepsAvailableSelections(): void
    {
        $rates = ['standard' => [], 'express' => []];
        self::assertSame('express', MethodChoice::resolve($rates, '', 'express'));
        self::assertSame('express', MethodChoice::resolve($rates, 'removed', 'express', 'standard'));
    }

    public function testUnavailableChoicesFallBackInStoreOrder(): void
    {
        $methods = ['banktransfer' => [], 'checkmo' => []];
        self::assertSame('checkmo', MethodChoice::resolve($methods, '', 'purchaseorder', 'checkmo'));
        self::assertSame('banktransfer', MethodChoice::resolve($methods, '', 'purchaseorder', 'removed'));
        self::assertSame('', MethodChoice::resolve([], 'removed', 'removed', 'removed'));
    }
}
