<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model\Source;

use KramKit\Checkout\Model\Config;
use KramKit\Checkout\Model\HostedMethods;
use Magento\Framework\Data\OptionSourceInterface;

class PickupPayments implements OptionSourceInterface
{
    public function __construct(
        private readonly HostedMethods $hosted,
        private readonly Config $config
    ) {
    }

    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->hosted->labels() as $code => $label) {
            if (!$this->config->isDirect($code) && $this->hosted->flow($code) === 'after') {
                $options[] = ['value' => $code, 'label' => $label];
            }
        }
        return $options;
    }
}
