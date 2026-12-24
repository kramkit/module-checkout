<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Shipping implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'lowest', 'label' => __('Lowest price')],
            ['value' => 'first', 'label' => __('First available')],
        ];
    }
}
