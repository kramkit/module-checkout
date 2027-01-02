<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\DeliveryCalendar;
use KramKit\Checkout\Model\OrderFields;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OrderFieldsTest extends TestCase
{
    private OrderFields $model;

    protected function setUp(): void
    {
        $this->model = new OrderFields(
            $this->createStub(ScopeConfigInterface::class),
            $this->createStub(DeliveryCalendar::class)
        );
    }

    public function testExpressCannotBypassRequiredQuestionsForAnUnselectedCarrier(): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn(
            'floor|Floor|optional||carrier_first',
            'floor|Floor|required||carrier_second'
        );
        $fields = new OrderFields($config, $this->createStub(DeliveryCalendar::class));
        self::assertFalse($fields->requiresReview(1));
        self::assertTrue($fields->requiresReview(1));
    }

    public function testQuestionsFilterShippingMethodsAndPreserveUnicode(): void
    {
        $input = "entrance|Entrance|required|North,South|ground\nlocation|Floor|optional";
        $fields = $this->model->questions($input, 'ground');
        self::assertSame(['location'], array_keys($this->model->questions($input, 'virtual')));
        self::assertSame("Entrance — North\nFloor — Première", $this->model->answers(
            $fields,
            $this->model->signature($fields),
            ['entrance' => 'North', 'location' => 'Première', 'extra' => 'ignored']
        ));
    }

    public function testOptionChangesInvalidateASelection(): void
    {
        $fields = $this->model->questions('gate|Gate|required|East,West', 'ground');
        $version = $this->model->signature($fields);
        $fields['gate']['label'] = 'Exit';
        $this->expectException(LocalizedException::class);
        $this->model->answers($fields, $version, ['gate' => 'East']);
    }

    #[DataProvider('badValues')]
    public function testUnknownOrUnsafeAnswersAreRejected(mixed $value): void
    {
        $fields = $this->model->questions('gate|Gate|required|East,West', 'ground');
        $this->expectException(LocalizedException::class);
        $this->model->answers($fields, $this->model->signature($fields), ['gate' => $value]);
    }

    public static function badValues(): array
    {
        return [['North'], [''], [['East']], ["East\nWest"], ['<p>East</p>']];
    }

    public function testDuplicateQuestionIdsAreRejectedAtSetup(): void
    {
        $this->expectException(LocalizedException::class);
        $this->model->questions("door|Door|required\ndoor|Door|optional", '*');
    }
}
