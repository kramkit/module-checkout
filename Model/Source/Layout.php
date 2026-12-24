<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Layout implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'adaptive', 'label' => __('Adaptive')],
            ['value' => 'guided', 'label' => __('Guided')],
            ['value' => 'continuous', 'label' => __('Continuous')],
        ];
    }
}
