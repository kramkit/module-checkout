<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

class AddressProvider implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'local', 'label' => __('Local postcode directory only')],
            ['value' => 'google', 'label' => __('Google Places')],
            ['value' => 'loqate', 'label' => __('Loqate Address Capture')],
        ];
    }
}
