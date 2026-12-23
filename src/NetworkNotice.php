<?php declare(strict_types=1);

namespace Stapleport\Shopware;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class NetworkNotice extends AbstractExtension
{
    public function __construct(private readonly Payments $payments)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('stapleport_network_notice', $this->message(...))];
    }

    public function message(?string $method, string $locale, ?string $transactionId = null): string
    {
        if ($method !== StapleportCollect::method()) {
            return '';
        }
        try {
            $network = $transactionId === null
                ? Endpoint::gateway()->network
                : $this->payments->originalNetwork($transactionId);
        } catch (\Throwable) {
            $network = null;
        }

        $de = strtolower(substr($locale, 0, 2)) === 'de';
        return match ($network) {
            'sp-testnet' => $de
                ? 'NUR TEST – Stapleport Testnet (78756), Test-USDSP. Kein echtes Geld senden. Die Bestellung bleibt unbezahlt.'
                : 'TEST ONLY – Stapleport Testnet (78756), test USDSP. Never send real funds. The order stays unpaid.',
            'bsc' => $de
                ? 'Echte Zahlung – USDT auf der BNB Smart Chain (56).'
                : 'Live payment – USDT on BNB Smart Chain (56).',
            default => $de
                ? 'Netzwerk nicht bestätigt. Bitte nichts senden und den Shop kontaktieren.'
                : 'Network unconfirmed. Do not send funds. Contact the store.',
        };
    }
}
