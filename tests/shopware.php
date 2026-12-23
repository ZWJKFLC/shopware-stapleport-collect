<?php declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Plugin\KernelPluginLoader\DbalKernelPluginLoader;
use Shopware\Core\Kernel;
use Stapleport\Shopware\Controller;
use Stapleport\Shopware\Gateway;
use Stapleport\Shopware\StapleportCollect;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;

if (getenv('COLLECT_DISPOSABLE_STORE') !== '1' || PHP_SAPI !== 'cli') {
    exit(1);
}
$loader = require getcwd().'/vendor/autoload.php';
(new Dotenv())->bootEnv(getcwd().'/.env');
$kernel = KernelFactory::create(
    environment: 'prod', debug: false, classLoader: $loader,
    pluginLoader: new DbalKernelPluginLoader($loader, null, Kernel::getConnection()),
);
$kernel->boot();
$container = $kernel->getContainer();
$db = $container->get(Connection::class);
$controller = $container->get(Controller::class);
$payments = (new ReflectionProperty($controller, 'payments'))->getValue($controller);
$store = 'https://shop.example.org';
foreach (['return' => 200, 'notify' => 400] as $path => $expected) {
    $response = $kernel->handle(Request::create($store.'/stapleport/'.$path));
    Gateway::check($response->getStatusCode() === $expected);
}

$key = bin2hex(random_bytes(32));
$trade = bin2hex(random_bytes(16));
$id = bin2hex(random_bytes(16));
$order = bin2hex(random_bytes(16));
$paid = false;
$post = static function (string $url, array $fields) use (&$paid, $id, $trade): array {
    return [
        'code' => 1, 'status' => (int) $paid, 'collect_status' => $paid ? 'paid' : 'pending',
        'type' => 'usdt', 'currency' => 'USDT', 'money' => '12.50', 'network' => 'bsc',
        'name' => 'Shopware order', 'pid' => 1234, 'out_trade_no' => $id, 'trade_no' => $trade,
        'payurl' => 'https://pay.example.org/pay/'.$trade, 'checkout_check' => true,
    ];
};
$gateway = new Gateway('bsc', '1234', $key, 'https://pay.example.org', $store.'/stapleport/notify', $store.'/stapleport/return', $post);
$callback = "money=12.50&name=Shopware order&out_trade_no=$id&pid=1234&trade_no=$trade&trade_status=TRADE_SUCCESS&type=usdt";
$query = str_replace(' ', '+', $callback).'&sign_type=MD5&sign='.md5($callback.$key);
function rejects(Closure $call): void
{
    try {
        $call();
    } catch (UnexpectedValueException) {
        return;
    }
    throw new RuntimeException('Accepted invalid payment');
}
$db->beginTransaction();
try {
    $version = hex2bin(Shopware\Core\Defaults::LIVE_VERSION);
    $state = static fn ($machine, $name) => $db->fetchOne(
        'SELECT s.id FROM state_machine_state s JOIN state_machine m ON m.id=s.state_machine_id WHERE m.technical_name=? AND s.technical_name=?',
        [$machine.'.state', $name]
    );
    $currency = static fn ($code) => $db->fetchOne('SELECT id FROM currency WHERE iso_code=?', [$code]);
    $date = gmdate('Y-m-d H:i:s');
    $price = static fn ($n) => json_encode(['netPrice' => $n, 'positionPrice' => $n, 'taxStatus' => 'gross', 'totalPrice' => $n, 'unitPrice' => $n, 'quantity' => 1, 'taxRules' => [], 'calculatedTaxes' => []]);
    $method = hex2bin(StapleportCollect::method());
    $channel = $db->fetchOne('SELECT sales_channel_id FROM sales_channel_domain WHERE url=?', [$store]);
    $mapping = ['sales_channel_id' => $channel, 'payment_method_id' => $method];
    $db->delete('sales_channel_payment_method', $mapping);
    $db->insert('sales_channel_payment_method', $mapping);
    $db->insert('`order`', [
        'id' => hex2bin($order), 'version_id' => $version, 'currency_id' => $currency('USD'),
        'language_id' => $db->fetchOne('SELECT id FROM language LIMIT 1'),
        'sales_channel_id' => $channel,
        'currency_factor' => 1, 'order_number' => substr($order, 0, 12),
        'item_rounding' => $db->fetchOne('SELECT item_rounding FROM currency LIMIT 1'), 'total_rounding' => $db->fetchOne('SELECT total_rounding FROM currency LIMIT 1'),
        'billing_address_id' => random_bytes(16), 'billing_address_version_id' => $version,
        'price' => $price(12.5), 'shipping_costs' => $price(0), 'order_date_time' => $date, 'created_at' => $date,
        'primary_order_transaction_id' => hex2bin($id), 'primary_order_transaction_version_id' => $version,
        'state_id' => $state('order', 'open'),
    ]);
    $db->insert('order_transaction', [
        'id' => hex2bin($id), 'version_id' => $version, 'order_id' => hex2bin($order), 'order_version_id' => $version,
        'state_id' => $state('order_transaction', 'open'), 'amount' => $price(12.5), 'created_at' => $date,
        'payment_method_id' => $method,
    ]);
    $start = static fn () => $payments->start($gateway, $id, '127.0.0.1');
    Gateway::check($start() === 'https://pay.example.org/pay/'.$trade && $start() === $start());
    $_SERVER['STAPLEPORT_KEY'] = $key;
    $_SERVER['STAPLEPORT_PID'] = '1234';
    $_SERVER['STAPLEPORT_ORIGIN'] = 'https://pay.example.org';
    $_SERVER['STAPLEPORT_STORE'] = $store;
    $_SERVER['STAPLEPORT_NETWORK'] = 'bsc';
    $twig = $container->get('twig');
    $render = static function (string $id, string $locale) use ($twig): string {
        return $twig->createTemplate("{% sw_include '@Storefront/storefront/component/payment/payment-method.html.twig' %}")->render([
            'app' => ['request' => ['locale' => $locale]],
            'payment' => ['id' => $id, 'media' => null, 'translated' => ['name' => 'Renamed option', 'description' => '']],
            'selectedPaymentMethodId' => $id,
        ]);
    };
    $finish = static function (string $method, string $reference, ?string $previousMethod = null) use ($twig): string {
        $current = ['id' => $reference, 'paymentMethodId' => $method, 'paymentMethod' => ['translated' => ['name' => 'Renamed option']]];
        $previous = ['paymentMethodId' => $previousMethod ?? $method] + $current;
        return $twig->load('@StapleportCollect/storefront/page/checkout/finish/finish-details.html.twig')
            ->renderBlock('page_checkout_finish_order_payment_method', [
                'app' => ['request' => ['locale' => 'de-DE']],
                'page' => ['order' => ['primaryOrderTransaction' => $current, 'transactions' => ['first' => $previous, 'last' => $current]]],
            ]);
    };
    $collect = StapleportCollect::method();
    $renamed = $render($collect, 'en-GB');
    Gateway::check(str_contains($renamed, 'Renamed option') && str_contains($renamed, 'USDT on BNB Smart Chain (56)'));
    Gateway::check(!str_contains($render(bin2hex(random_bytes(16)), 'en-GB'), 'stapleport-network-notice'));
    $_SERVER['STAPLEPORT_NETWORK'] = 'sp-testnet';
    foreach (['de-DE' => 'NUR TEST', 'en-GB' => 'TEST ONLY', 'fr-FR' => 'TEST ONLY'] as $locale => $label) {
        $notice = $render($collect, $locale);
        Gateway::check(str_contains($notice, $label) && str_contains($notice, '78756') && str_contains($notice, 'USDSP'));
    }
    $_SERVER['STAPLEPORT_NETWORK'] = 'invalid';
    Gateway::check(str_contains($render($collect, 'en-GB'), 'Do not send funds'));
    $_SERVER['STAPLEPORT_NETWORK'] = 'bsc';
    $signed = static fn ($fields) => $fields.'&sign_type=MD5&sign='.md5($fields.$key);
    $check = "money=12.50&out_trade_no=$id&pid=1234&trade_no=$trade&trade_status=CHECKOUT&type=usdt";
    $form = $signed($check);
    $verify = static fn () => $payments->payable($gateway, $form);
    $preflight = static function (string $body) use ($store, $kernel): string {
        $request = Request::create($store.'/stapleport/checkout', 'POST', [], [], [], [
            'HTTP_X_COLLECT_CHECKOUT' => '1', 'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
        ], $body);
        return $kernel->handle($request)->getContent();
    };
    Gateway::check($verify() && $preflight($form) === 'payable');
    Gateway::check($preflight($form.'&pid=1234') === 'unavailable');
    Gateway::check($preflight($signed(str_replace('12.50', '12.49', $check))) === 'blocked');
    $db->delete('sales_channel_payment_method', $mapping);
    Gateway::check(!$verify());
    rejects($start);
    $db->insert('sales_channel_payment_method', $mapping);
    $db->update('sales_channel', ['active' => 0], ['id' => $channel]);
    Gateway::check(!$verify());
    $db->update('sales_channel', ['active' => 1], ['id' => $channel]);
    $other = $db->fetchOne('SELECT id FROM payment_method WHERE id<>? LIMIT 1', [$method]);
    $db->update('order_transaction', ['payment_method_id' => $other], ['id' => hex2bin($id)]);
    Gateway::check(!$verify());
    $notify = static fn () => $payments->notify($gateway, $query);
    $paid = true;
    rejects($notify);
    Gateway::check($db->fetchOne('SELECT state_id FROM order_transaction WHERE id=UNHEX(?)', [$id]) === $state('order_transaction', 'open'));
    $paid = false;
    $db->update('order_transaction', ['payment_method_id' => $method], ['id' => hex2bin($id)]);
    $db->update('payment_method', ['active' => 0], ['id' => $method]);
    Gateway::check(!$verify());
    rejects($start);
    $db->update('payment_method', ['active' => 1], ['id' => $method]);
    rejects($notify);
    $paid = true;
    $change = static fn ($fields) => $db->update('`order`', $fields, ['id' => hex2bin($order)]);
    $change(['state_id' => $state('order', 'cancelled')]);
    Gateway::check(!$verify());
    rejects($notify);
    $change(['state_id' => $state('order', 'open'), 'currency_id' => $currency('EUR')]);
    Gateway::check(!$verify());
    rejects($notify);
    $change(['currency_id' => $currency('USD'), 'price' => $price(13)]);
    Gateway::check(!$verify());
    rejects($notify);
    $change(['price' => $price(12.5)]);
    Gateway::check($verify());
    $db->beginTransaction();
    try {
        $change(['currency_id' => $currency('EUR')]);
        $db->update('stapleport_collect', [
            'trade' => null, 'currency' => 'EUR', 'rate' => '1', 'rate_date' => gmdate('Y-m-d', time() - 8 * 86400),
        ], ['reference' => $id]);
        $requests = [];
        $fxCalls = 0;
        $missing = ['_http' => 400, 'code' => -1, 'msg' => 'Order not found', 'pid' => 1234,
            'out_trade_no' => $id, 'collect_status' => 'not_found'];
        $reply = null;
        $money = '12.50';
        $lookup = static function (string $url, array $fields) use ($post, &$requests, &$reply, &$money): array {
            $requests[] = [$url, $fields];
            if ($reply !== null && str_ends_with($url, '/api.php') && !isset($fields['trade_no'])) {
                return $reply;
            }
            return ['money' => $money] + $post($url, $fields);
        };
        $fx = static function (string $url) use (&$fxCalls): array {
            Gateway::check($url === 'https://pay.example.org/fx/eur');
            ++$fxCalls;
            return ['currency' => 'EUR', 'date' => gmdate('Y-m-d'), 'usd' => '1.12'];
        };
        $restore = new Gateway('bsc', '1234', $key, 'https://pay.example.org', $store.'/stapleport/notify', $store.'/stapleport/return', $lookup, $fx);
        $resume = static fn () => $payments->start($restore, $id, '127.0.0.1');
        foreach ([
            ['code' => -1, 'msg' => 'Order not found'], ['collect_status' => 'creating'] + $missing,
            ['_http' => 200] + $missing, ['pid' => 123] + $missing,
            ['out_trade_no' => 'wrong'] + $missing, ['trade_no' => $trade] + $missing,
        ] as $reply) {
            $requests = [];
            rejects($resume);
            Gateway::check($fxCalls === 0 && count($requests) === 1 && str_ends_with($requests[0][0], '/api.php')
                && $requests[0][1]['out_trade_no'] === $id && !isset($requests[0][1]['trade_no']));
        }
        $reply = null;
        rejects($resume);
        $paid = false;
        $db->beginTransaction();
        try {
            Gateway::check($resume() === 'https://pay.example.org/pay/'.$trade && $verify() && $fxCalls === 0);
            Gateway::check($db->fetchOne('SELECT trade FROM stapleport_collect WHERE reference = ?', [$id]) === $trade);
        } finally {
            $db->rollBack();
        }
        $reply = $missing;
        $money = '14.00';
        $requests = [];
        Gateway::check($resume() === 'https://pay.example.org/pay/'.$trade && $fxCalls === 1 && count($requests) === 3);
        Gateway::check($requests[1][1]['money'] === $money && $requests[2][1]['trade_no'] === $trade && !$verify());
        Gateway::check($payments->payable($gateway, $signed(str_replace('12.50', $money, $check))));
    } finally {
        $paid = true;
        $db->rollBack();
    }
    foreach (['KEY', 'PID', 'ORIGIN', 'NETWORK'] as $suffix) {
        $_SERVER['STAPLEPORT_PREVIOUS_'.$suffix] = $_SERVER['STAPLEPORT_'.$suffix];
    }
    $_SERVER['STAPLEPORT_KEY'] = bin2hex(random_bytes(32));
    $_SERVER['STAPLEPORT_PID'] = '9876';
    $_SERVER['STAPLEPORT_ORIGIN'] = 'https://new.example.org';
    $_SERVER['STAPLEPORT_NETWORK'] = 'sp-testnet';
    Gateway::check(str_contains($finish($collect, $id), 'Echte Zahlung'));
    Gateway::check(str_contains($finish($collect, bin2hex(random_bytes(16))), 'Netzwerk nicht bestätigt'));
    Gateway::check(!str_contains($finish(bin2hex($other), $id, $collect), 'stapleport-network-notice'));
    Gateway::check($preflight($form) === 'payable');
    $notify();
    $notify();
    Gateway::check(!$verify());
    Gateway::check($db->fetchOne('SELECT state_id FROM order_transaction WHERE id=UNHEX(?)', [$id]) === $state('order_transaction', 'paid'));
    rejects($start);
    Gateway::check($preflight($form) === 'blocked');
    Gateway::check($kernel->handle(Request::create($store.'/stapleport/notify?'.$query))->getContent() === 'success');
    unset($_SERVER['STAPLEPORT_PREVIOUS_KEY']);
    Gateway::check(str_contains($finish($collect, $id), 'Netzwerk nicht bestätigt'));
    Gateway::check($preflight($form) === 'unavailable');
    Gateway::check($kernel->handle(Request::create($store.'/stapleport/notify?'.$query))->getContent() === 'fail');
    echo "PASS Shopware redirect, retry, preflight, renamed methods, languages, rotation, stale EUR, deactivation, cancellation, currency, total, paid transition and replay\n";
} finally {
    $db->rollBack();
}
