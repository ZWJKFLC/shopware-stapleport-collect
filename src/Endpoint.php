<?php declare(strict_types=1);

namespace Stapleport\Shopware;

final class Endpoint
{
    public static function gateway(): Gateway
    {
        $env = static fn (string $key): string => (string) ($_SERVER[$key] ?? $_ENV[$key] ?? getenv($key));
        $store = $env('STAPLEPORT_STORE');
        Gateway::check(!parse_url($store, PHP_URL_PATH));

        return new Gateway(
            $env('STAPLEPORT_NETWORK'),
            $env('STAPLEPORT_PID'),
            $env('STAPLEPORT_KEY'),
            $env('STAPLEPORT_ORIGIN'),
            $store.'/stapleport/notify',
            $store.'/stapleport/return',
            self::request(...),
        );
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
