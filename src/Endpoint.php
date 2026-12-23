<?php declare(strict_types=1);

namespace Stapleport\Shopware;

final class Endpoint
{
    public static function gateway(bool $previous = false): Gateway
    {
        $env = static fn (string $key): string => (string) ($_SERVER[$key] ?? $_ENV[$key] ?? getenv($key));
        $store = $env('STAPLEPORT_STORE');
        Gateway::check(!parse_url($store, PHP_URL_PATH));
        $prefix = $previous ? 'STAPLEPORT_PREVIOUS_' : 'STAPLEPORT_';

        return new Gateway(
            $env($prefix.'NETWORK'),
            $env($prefix.'PID'),
            $env($prefix.'KEY'),
            $env($prefix.'ORIGIN'),
            $store.'/stapleport/notify',
            $store.'/stapleport/return',
            self::request(...),
        );
    }

    public static function incoming(string $message, bool $checkout): Gateway
    {
        foreach ([false, true] as $previous) {
            try {
                $gateway = self::gateway($previous);
                $checkout ? $gateway->checkout($message) : $gateway->notification($message);
                return $gateway;
            } catch (\UnexpectedValueException) {
            }
        }
        throw new \UnexpectedValueException('Collect validation failed.');
    }

    public static function request(string $url, ?array $fields = null): array
    {
        $request = curl_init($url);
        curl_setopt_array($request, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => $fields ? 20 : 5,
        ]);
        if ($fields) {
            curl_setopt($request, CURLOPT_POSTFIELDS, http_build_query($fields));
        }
        $body = curl_exec($request);
        Gateway::check(curl_getinfo($request, CURLINFO_HTTP_CODE) === 200 && is_string($body));

        return json_decode($body, true, 16, JSON_THROW_ON_ERROR);
    }
}
