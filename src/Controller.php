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
            $this->payments->notify(Endpoint::gateway(), (string) $request->server->get('QUERY_STRING'));

            return $this->reply('success');
        } catch (\Throwable) {
            return $this->reply('fail', 400);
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
