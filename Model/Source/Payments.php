<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model\Source;

use KramKit\Checkout\Model\DirectMethods;
use KramKit\Checkout\Model\HostedMethods;
use Magento\Framework\Data\OptionSourceInterface;

class Payments implements OptionSourceInterface
{
    public function __construct(
        private readonly HostedMethods $hosted,
        private readonly ?DirectMethods $direct = null
    ) {
    }

    public function toOptionArray(): array
    {
        $options = [
            ['value' => 'checkmo', 'label' => __('Check / Money Order')],
            ['value' => 'banktransfer', 'label' => __('Bank Transfer Payment')],
            ['value' => 'cashondelivery', 'label' => __('Cash On Delivery Payment')],
            ['value' => 'purchaseorder', 'label' => __('Purchase Order')],
            ['value' => 'free', 'label' => __('No Payment Information Required')],
        ];
        foreach ($this->direct?->codes() ?? [] as $code) {
            $options[] = ['value' => $code, 'label' => $this->direct->get($code)->label()];
        }
        $known = array_column($options, 'value');
        foreach ($this->hosted->labels() as $code => $label) {
            if (!in_array($code, $known, true)) {
                $options[] = ['value' => $code, 'label' => $label];
            }
        }
        return $options;
    }
}
