<?php declare(strict_types=1);

namespace Stapleport\Shopware;

use Doctrine\DBAL\Connection;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;

final readonly class Payments
{
    public function __construct(private Connection $db, private OrderTransactionStateHandler $states)
    {
    }

    public function start(Gateway $gateway, string $id, string $ip): string
    {
        $order = $this->order($gateway, $id, checkout: true);
        $row = $this->row($id);
        $today = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        if (!$row) {
            $quote = $order['currency'] === 'USD'
                ? ['amount' => $order['total'], 'rate' => '1', 'rate_date' => null]
                : $gateway->quote($order['total'], $today);
            $this->db->insert('stapleport_collect', $order + [
                'money' => $quote['amount'], 'rate' => $quote['rate'], 'rate_date' => $quote['rate_date'],
            ]);
            $row = $this->row($id);
        }
        $this->match($row, $order);
        $expected = $row['trade'];
        if ($row['currency'] === 'EUR') {
            Gateway::check($row['rate_date'] && $row['rate_date'] <= $today->format('Y-m-d')
                && Quote::usd($row['total'], $row['rate']) === $row['money']);
            if ($row['rate_date'] < $today->modify('-4 days')->format('Y-m-d')) {
                $existing = $gateway->lookup($id, $expected, $row['money']);
                if ($existing === null) {
                    $row = $this->refreshQuote($gateway, $id, $row, $today);
                } else {
                    Gateway::check($existing['status'] === 0 && $existing['collect_status'] === 'pending');
                    $expected = $existing['trade_no'];
                }
            }
        }
        $result = $gateway->create($id, $row['money'], $ip);
        $trade = $result['trade_no'];
        Gateway::check($expected === null || $trade === $expected);
        $status = $gateway->query($id, $trade, $row['money']);
        Gateway::check($status['status'] === 0 && $status['collect_status'] === 'pending');
        $this->db->transactional(function () use ($gateway, $id, $trade, $row): void {
            $current = $this->row($id, true);
            $this->match($current, $this->order($gateway, $id, true, true));
            Gateway::check($current['money'] === $row['money'] && $current['rate'] === $row['rate'] && $current['rate_date'] === $row['rate_date']);
            Gateway::check($current['trade'] === null || $current['trade'] === $trade);
            $this->db->update('stapleport_collect', ['trade' => $trade], ['reference' => $id]);
        });

        return $result['payurl'];
    }

    private function refreshQuote(Gateway $gateway, string $id, array $row, \DateTimeImmutable $today): array
    {
        $quote = $gateway->quote($row['total'], $today);
        return $this->db->transactional(function () use ($gateway, $id, $row, $quote): array {
            Gateway::check($row['trade'] === null && $this->row($id, true) === $row);
            $this->match($row, $this->order($gateway, $id, true, true));
            $this->db->update('stapleport_collect', [
                'money' => $quote['amount'], 'rate' => $quote['rate'], 'rate_date' => $quote['rate_date'],
            ], ['reference' => $id]);
            return $this->row($id, true);
        });
    }

    public function payable(Gateway $gateway, string $body): bool
    {
        $fields = $gateway->checkout($body);
        $id = $fields['out_trade_no'];
        return $this->db->transactional(function () use ($gateway, $fields, $id): bool {
            $row = $this->row($id, true);
            Gateway::check($row && $row['trade'] !== null && $row['scope'] === $this->scope($gateway));
            try {
                Gateway::check($fields['trade_no'] === $row['trade'] && $fields['money'] === $row['money']);
                $this->match($row, $this->order($gateway, $id, true, true));
                return true;
            } catch (\UnexpectedValueException) {
                return false;
            }
        });
    }

    public function notify(Gateway $gateway, string $query): void
    {
        $fields = $gateway->notification($query);
        $id = $fields['out_trade_no'];
        $row = $this->row($id);
        Gateway::check($row && $fields['trade_no'] === $row['trade'] && $fields['money'] === $row['money']
            && $row['scope'] === $this->scope($gateway));
        if ((int) $row['settled'] === 1) {
            return;
        }
        $gateway->confirm($id, $row['trade'], $row['money']);
        $this->db->transactional(function () use ($id, $gateway, $row): void {
            $current = $this->row($id, true);
            if ((int) $current['settled'] === 1) {
                return;
            }
            Gateway::check($current === $row);
            $this->match($current, $this->order($gateway, $id, true));
            $this->db->update('stapleport_collect', ['settled' => 1], ['reference' => $id]);
            $this->states->paid($id, Context::createDefaultContext());
        });
    }

    private function scope(Gateway $gateway): string
    {
        return hash('sha256', implode('|', [$gateway->network, $gateway->origin, $gateway->pid]));
    }

    public function originalNetwork(string $transactionId): ?string
    {
        $row = $this->row($transactionId);
        if ($row) {
            foreach ([false, true] as $previous) {
                try {
                    $gateway = Endpoint::gateway($previous);
                    if ($this->scope($gateway) === $row['scope']) {
                        return $gateway->network;
                    }
                } catch (\UnexpectedValueException) {
                }
            }
        }
        return null;
    }

    private function row(string $id, bool $lock = false): array|false
    {
        return $this->db->fetchAssociative(
            'SELECT * FROM stapleport_collect WHERE reference = ?'.($lock ? ' FOR UPDATE' : ''),
            [$id]
        );
    }

    private function match(array $row, array $order): void
    {
        Gateway::check((int) $row['settled'] === 0);
        foreach ($order as $field => $value) {
            Gateway::check($row[$field] === $value);
        }
    }

    private function order(Gateway $gateway, string $id, bool $lock = false, bool $checkout = false): array
    {
        $sql = <<<'SQL'
            SELECT LOWER(HEX(o.id)) AS order_id, o.amount_total, c.iso_code,
                   JSON_UNQUOTE(JSON_EXTRACT(t.amount, '$.totalPrice')) AS amount
            FROM order_transaction t
            JOIN `order` o ON o.id=t.order_id AND o.version_id=t.version_id
            JOIN currency c ON c.id=o.currency_id
            JOIN payment_method pm ON pm.id=t.payment_method_id
            JOIN state_machine_state os ON os.id=o.state_id
            JOIN state_machine_state ts ON ts.id=t.state_id
            WHERE t.id=UNHEX(?) AND t.version_id=UNHEX(?) AND t.payment_method_id=UNHEX(?)
              AND t.order_version_id=o.version_id AND o.primary_order_transaction_id=t.id
              AND os.technical_name='open' AND ts.technical_name IN ('open','in_progress')
              AND NOT EXISTS (
                SELECT 1 FROM order_transaction other
                WHERE other.order_id=o.id AND other.version_id=o.version_id AND other.id<>t.id
              )
            SQL;
        if ($checkout) {
            $sql .= <<<'SQL'
                 AND pm.active=1 AND EXISTS (
                    SELECT 1 FROM sales_channel_payment_method sm
                    JOIN sales_channel sc ON sc.id=sm.sales_channel_id
                    WHERE sm.sales_channel_id=o.sales_channel_id AND sm.payment_method_id=pm.id AND sc.active=1
                 )
                SQL;
        }
        $order = $this->db->fetchAssociative($sql.($lock ? ' FOR UPDATE' : ''), [$id, Defaults::LIVE_VERSION, StapleportCollect::method()]);
        Gateway::check($order && in_array($order['iso_code'], ['USD', 'EUR'], true));
        $total = Gateway::amount((string) $order['amount_total']);
        Gateway::check($total === Gateway::amount((string) $order['amount']));

        return [
            'reference' => $id, 'order_id' => $order['order_id'], 'scope' => $this->scope($gateway),
            'currency' => $order['iso_code'], 'total' => $total,
        ];
    }
}
