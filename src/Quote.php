<?php

namespace Stapleport\Shopware;

use DateTimeImmutable;
use DateTimeZone;

final class Quote
{
    public static function convert(string $amount, array $fx, DateTimeImmutable $today): array
    {
        Gateway::check(($fx['currency'] ?? null) === 'EUR' && is_string($fx['usd'] ?? null)
            && is_string($fx['date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fx['date']));
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $fx['date'], new DateTimeZone('UTC'));
        Gateway::check($date && $date->format('Y-m-d') === $fx['date']
            && $date <= $today && $date >= $today->modify('-4 days'));

        return [
            'amount' => self::usd($amount, $fx['usd']),
            'rate' => $fx['usd'],
            'rate_date' => $fx['date'],
        ];
    }

    public static function usd(string $amount, string $rate): string
    {
        Gateway::check((bool) preg_match('/^(0|[1-9][0-9]{0,3})(?:\.[0-9]{1,12})?$/D', $rate));
        $value = bcmul(Gateway::amount($amount), $rate, 14);
        $cents = bcadd($value, '0', 2);

        return Gateway::amount(bccomp($value, $cents, 14) > 0 ? bcadd($cents, '0.01', 2) : $cents);
    }
}
