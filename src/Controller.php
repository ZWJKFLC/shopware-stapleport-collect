<?php declare(strict_types=1);

namespace Stapleport\Shopware;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['storefront'], '_noStore' => true])]
final class Controller
{
    public function __construct(private readonly Payments $payments)
    {
    }

    #[Route(path: '/stapleport/notify', name: 'frontend.stapleport.notify', methods: ['GET'])]
    public function notify(Request $request): Response
    {
        try {
            Gateway::check($request->isSecure());
            $query = (string) $request->server->get('QUERY_STRING');
            $this->payments->notify(Endpoint::incoming($query, false), $query);

            return $this->reply('success');
        } catch (\Throwable) {
            return $this->reply('fail', 400);
        }
    }

    #[Route(path: '/stapleport/checkout', name: 'frontend.stapleport.checkout', methods: ['POST'])]
    public function checkout(Request $request): Response
    {
        try {
            Gateway::check($request->isSecure() && $request->headers->get('X-Collect-Checkout') === '1');
            $body = $request->getContent();
            $payable = $this->payments->payable(Endpoint::incoming($body, true), $body);
            return $this->reply($payable ? 'payable' : 'blocked');
        } catch (\Throwable) {
            return $this->reply('unavailable', 503);
        }
    }

    #[Route(path: '/stapleport/return', name: 'frontend.stapleport.return', methods: ['GET'])]
    public function back(): Response
    {
        return $this->reply('Check your order status in the store. Only confirmed live payments update your order. Test payments never settle orders.');
    }

    private function reply(string $body, int $status = 200): Response
    {
        return new Response($body, $status, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
