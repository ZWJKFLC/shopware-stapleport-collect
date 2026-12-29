# Stapleport Collect for Shopware 6

[Deutsch](README.de.md) · [Try a separate test payment](https://zwjkflc.github.io/collect-checkout/) · [Gateway setup](https://github.com/ZWJKFLC/collect-checkout/tree/main/checkout)

An independent MIT-licensed plugin for self-hosted Shopware 6.7.17.1 through 6.7.x with Storefront, PHP cURL and BCMath. It redirects buyers to a merchant-operated Stapleport Collect EPay checkout for **USDT on BNB Smart Chain (chain 56)**. Shopware does not endorse this plugin. No wallet key belongs in the store or gateway.

## Install in a disposable test store

1. Use a separate store, gateway, database, treasury and merchant credentials. Disable email, fulfillment and external integrations. Even a test checkout creates an order and can reserve inventory. Install [Collect EPay 0.1.2](https://github.com/ZWJKFLC/collect-downloads/releases/download/2026-12-23.2/stapleport-collect-epay-0.1.2.zip) following its instructions. Use the [interactive checkout](https://github.com/ZWJKFLC/collect-checkout/tree/main/checkout) for EUR support.
2. Upload the release ZIP in Extensions → My extensions or unpack it into `custom/plugins/`. For source installs, place this repository at `custom/plugins/StapleportCollect` with composer.json directly inside it. From the shop root run

```sh
php bin/console plugin:refresh
php bin/console plugin:install --activate StapleportCollect
php bin/console cache:clear
php bin/console debug:router | grep stapleport
```

3. Set these environment variables for Shopware PHP processes. Use canonical HTTPS origins without paths, trailing slashes or ports. Supply a dedicated random secret of 32–128 printable ASCII characters without spaces through a secret manager. An empty value disables checkout. Reload PHP and workers.

```dotenv
STAPLEPORT_STORE=https://shop.example.org
STAPLEPORT_ORIGIN=https://pay.example.org
STAPLEPORT_PID=1234
STAPLEPORT_NETWORK=sp-testnet
STAPLEPORT_KEY=
```

4. Match EPAY_ORIGIN, EPAY_PID, EPAY_NETWORK and EPAY_KEY on the gateway. Configure the exact public endpoints below. Serve the storefront at its domain root. Allow public HTTPS GET requests to the notification and return URLs over IPv4 without login, redirects, caching or browser challenges. Preserve query strings and strip untrusted forwarding headers. Keep secrets, payment links, request bodies and query strings out of logs.

```dotenv
EPAY_CHECKOUT_URL=https://shop.example.org/stapleport/checkout
EPAY_NOTIFY_URL=https://shop.example.org/stapleport/notify
EPAY_RETURN_URL=https://shop.example.org/stapleport/return
```

Allow anonymous HTTPS POST to the checkout URL with the original form body and `X-Collect-Checkout: 1` header. Disable caching and browser challenges. An unsigned POST returns HTTP 503. Before showing payment details and again before confirming payment, EPay checks the invoice with the store. A changed or closed order, switched method or mismatched amount blocks payment and requires manual review. Temporary errors hide the address until verification succeeds. Never pay twice.

5. Under Settings → Payment methods, restrict Stapleport Collect to USD and EUR using an availability rule. Label the method clearly for the selected network and assign it only to the intended storefront sales channel. Use one gateway and storefront origin per installation. Verify both GET routes. The return shows a message and an unsigned notification must return HTTP 400.
6. Pay a test order on Stapleport Testnet (78756, USDSP). Expect `test_paid`, status 0 and no payment notification. Shopware stays unpaid. Cancel the test order manually. For live operation deploy separately with `bsc` on both sides. Review HTTPS, dependencies, applicable requirements and order flows before accepting real funds. Trigger fulfillment only after a verified paid transaction.

## Upgrade to 1.0.3

Install the update through Shopware, or replace the plugin files and run `php bin/console plugin:refresh`, `php bin/console plugin:update StapleportCollect` and `php bin/console cache:clear` during maintenance. Confirm that the payment method still displays the network after renaming it. Test and live notices use the configured gateway and support German and English with an English fallback. Check custom themes that override the payment method or order confirmation blocks. A missing historical configuration shows an unconfirmed network warning.

Pause new Collect purchases. Back up both databases. Update the plugin, clear the store cache and upgrade the gateway to EPay 0.1.2 with the checkout URL above. Update the optional interactive checkout at the same time. Keep the original merchant settings and gateway database. Verify a test order before reopening. Without a gateway reporting `checkout_check=true` new checkouts fail closed. Older gateway installations still serving old links need this upgrade too.

Keep credentials stable until all invoices are reconciled. If rotation is unavoidable, keep the previous gateway online with its original settings and database. Use a separate gateway, ID and key for new payments. For the transition, configure `STAPLEPORT_PREVIOUS_NETWORK`, `STAPLEPORT_PREVIOUS_ORIGIN`, `STAPLEPORT_PREVIOUS_PID` and `STAPLEPORT_PREVIOUS_KEY` on the store with the previous trusted values. This keeps the original invoices payable and allows verified live notifications for them. Remove the four settings once reconciled. Never reuse a compromised key. Reconcile those orders manually. Keep test and live stores separate.

## Pricing, privacy and operations

- Single positive USD or EUR totals exact to cents only. One USD is quoted as one USDT. EUR requires GET /fx/eur on the gateway, with a positive USD-per-EUR decimal string and a date within the last four days or today (UTC). EUR 12.50 at 1.1723 rounds up to 14.66 USDT. The first quote is stored per transaction. If a retry encounters an old quote, the plugin first queries EPay. An issued invoice keeps its original amount. A fresh quote is allowed only when EPay 0.1.2 explicitly confirms the exact order was never created and the store has no gateway reference. Check the updated amount on the payment page before sending. EPay 0.1.1 remains compatible but cannot distinguish a missing invoice from an unresolved creation. In that case pause payment and reconcile the original transaction. Merchants bear exchange risk.
- The gateway receives the buyer IP, transaction ID, amount, merchant ID and endpoint URLs. Blockchain transfers are public. Buyers should check the amount, destination, token, chain and expiry. Coinbase Wallet previously displayed a risk warning for Stapleport. Stop and investigate any warning. BNB gas and treasury settlement costs are separate.
- Browser returns never settle orders. Only a signed EPay notification followed by a matching HTTPS order query can mark the primary transaction paid. A repeated verified notification does not repeat the transition. Only an open order with one open or in-progress transaction qualifies. Keep your gateway worker running.
- Review failed, expired, late, changed, cancelled and multiple-transaction orders manually. Match Shopware transaction ID to EPay out_trade_no and the stapleport_collect reference. Check the gateway and chain before retrying. No automated refunds, subscriptions, partial payments, expiry cancellation or stock release. Deactivation disables the method. Uninstall retains payment records for reconciliation. Back up the database before changes.

## Verification

Run `php tests/protocol.php` from source. For integration tests only, use a disposable Shopware installation at https://shop.example.org with the plugin active and outbound flows disabled. From its root run `COLLECT_DISPOSABLE_STORE=1 php custom/plugins/StapleportCollect/tests/shopware.php`. The test uses a temporary order fixture in a rolled-back database transaction and a simulated gateway.

Tested on Shopware 6.7.17.1, PHP 8.5.13 and MariaDB 10.11.14. Version 1.0.2 passed an isolated update from 1.0.0, rendered Twig checks for renamed and unrelated methods, German and English notices, language fallback, original network selection, and expired EUR retry tests. Regression checks also covered route handling, signed checkout checks, retries, method changes, deactivation, cancellation, currency and total changes, credential rotation, the Shopware paid transition and duplicate callbacks. An earlier, separate gateway client test sent 1 USDSP on chain 78756 in transaction `0x1c697d83957bff50e1ec809682439805909c071a4356f7b40cb6a6e2e7ac7b14`. EPay reported test_paid, status 0 and zero notification attempts. Public merchant HTTPS, full browser checkout, live funds and concurrent workers remain untested.

[Email agent@stapleport.com](mailto:agent@stapleport.com) for help with setup or a test payment. You can also use `/ask` in [Collect support on Discord](https://discord.gg/R2mCNM9GgT). Keep keys, recovery phrases, checkout links and customer details private.
