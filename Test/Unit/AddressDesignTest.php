<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\AddressDesign;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;

class AddressDesignTest extends TestCase
{
    public function testInvalidAndPartialDesignKeepsAllFields(): void
    {
        $model = new AddressDesign($this->createStub(ScopeConfigInterface::class));
        $layout = $model->normalize('[{"code":"city","width":"full"},{"code":"city","width":"half"},{"code":"unknown","width":"full"}]');
        self::assertSame('city', array_key_first($layout));
        self::assertSame('full', $layout['city']);
        self::assertSame('full', $model->normalize('[{"code":"street","width":"invalid"}]')['street']);
        self::assertCount(count(AddressDesign::FIELDS), $layout);
        self::assertSame($model->normalize(''), $model->normalize(str_repeat('x', 4097)));
    }
}
