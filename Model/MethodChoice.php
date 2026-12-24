<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

/** Reconcile the shopper's choices against the new list for this cart and address. */
class MethodChoice
{
    public static function resolve(array $available, string $requested, string $previous, string $default = ''): string
    {
        foreach ([$requested, $previous, $default] as $code) {
            if ($code !== '' && isset($available[$code])) {
                return $code;
            }
        }
        return (string)array_key_first($available);
    }
}
