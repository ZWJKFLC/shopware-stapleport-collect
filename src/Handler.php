<?php declare(strict_types=1);

namespace Stapleport\Shopware;

use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Payment\Cart\PaymentHandler\AbstractPaymentHandler;
use Shopware\Core\Checkout\Payment\Cart\PaymentHandler\PaymentHandlerType;
use Shopware\Core\Checkout\Payment\Cart\PaymentTransactionStruct;
use Shopware\Core\Checkout\Payment\PaymentException;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Struct\Struct;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

final class Handler extends AbstractPaymentHandler
{
    public function __construct(private readonly Payments $payments)
    {
    }

    public function supports(PaymentHandlerType $type, string $paymentMethodId, Context $context): bool
    {
        return false;
    }

    public function validate(Cart $cart, RequestDataBag $dataBag, SalesChannelContext $context): ?Struct
    {
        try {
            Endpoint::gateway();
            Gateway::check(in_array($context->getCurrency()->getIsoCode(), ['USD', 'EUR'], true));
            Gateway::amount((string) $cart->getPrice()->getTotalPrice());
        } catch (\Throwable) {
            throw PaymentException::validatePreparedPaymentInterrupted('Collect requires a configured gateway and a positive USD or EUR total in cents.');
        }

        return null;
    }

    public function pay(Request $request, PaymentTransactionStruct $transaction, Context $context, ?Struct $validateStruct): ?RedirectResponse
    {
        $id = $transaction->getOrderTransactionId();
        try {
            Gateway::check(!$transaction->isRecurring());
            $url = $this->payments->start(Endpoint::gateway(), $id, (string) $request->getClientIp());

            return new RedirectResponse($url, 303);
        } catch (\Throwable) {
            throw PaymentException::asyncProcessInterrupted($id, 'Collect checkout unavailable. Check the order before retrying.');
        }
    }
}
