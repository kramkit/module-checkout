<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

class DefaultPayment implements OptionSourceInterface
{
    public function __construct(private readonly Payments $payments)
    {
    }

    public function toOptionArray(): array
    {
        return array_merge([['value' => '', 'label' => __('Automatic')]], $this->payments->toOptionArray());
    }
}
