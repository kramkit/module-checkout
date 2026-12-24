<?php
declare(strict_types=1);

namespace KramKit\Checkout\Api;

/** @api Store-level guidance for the Admin selector and CLI. Never include merchant or credential values. */
interface PaymentSetupInterface
{
    public function setupIssue(string $code, int $storeId): ?string;
}
