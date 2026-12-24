<?php
declare(strict_types=1);

namespace KramKit\Checkout\Api;

use Magento\Quote\Model\Quote;

/** @api Supply server-owned, fee-free order questions for the active cart and delivery method. */
interface OrderFieldProviderInterface
{
    /** @return array<string,array{label:string,required:bool,options:array<string,string>}> */
    public function fields(Quote $quote): array;
}
