=== Stapleport Collect ===
Contributors: stapleport
Tags: woocommerce, payments, usdt, bsc, qr code
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept BEP20 USDT on BNB Smart Chain in WooCommerce with a separate QR address for each order and server-side payment checks.

== Description ==

Stapleport Collect is a hosted payment integration. It supports classic checkout, Checkout blocks and high-performance order storage. It is off by default. No plugin subscription, signing key, seed phrase or service account is required. The public API currently allows up to 60 new fixed-price BSC USDT orders per hour per server IP, including other stores sharing that IP.

[Installation and troubleshooting guide](https://collect.stapleport.com/developers/guides/woocommerce/en/)

The buyer sees the amount, BSC network, deadline and address. The QR code contains only the address. The buyer pays from their wallet. Transfers are public. Verify the complete address, amount, asset and network before sending. Sending the wrong token or using a different network can result in loss.

The gateway puts orders on hold. WooCommerce scheduled actions normally check about once a minute while the invoice is open. To mark an order paid, both the managed order API and a finalized contract read must show the exact increase in cumulative receipts before expiry. Confirmation triggers WooCommerce payment completion, which can release digital products. A confirmed receipt does not establish net settlement to the treasury. Review settlement separately.

Eligible transfers may be swept automatically. Network costs, liquidity, contract permissions and protocol fees affect acceptance and net proceeds. Small payments may be rejected or require manual attention. See [managed sweep rules](https://collect.stapleport.com/docs/executor.en.md) and [merchant setup](https://collect.stapleport.com/developers/guides/woocommerce/en/).

== Installation ==

1. Install and activate WooCommerce. Use HTTPS, PHP 8.1 or later, a database supporting MySQL named locks, and functioning scheduled actions.
2. Install and activate Stapleport Collect.
3. Under WooCommerce > Settings > Payments > Stapleport Collect, enter an independently verified public BSC treasury address. Never enter a private key.
4. Use USDT pricing or explicitly accept fixed 1 USD to 1 USDT pricing and price divergence for a USD store. No live exchange rate is used. Other currencies are unsupported.
5. Read the privacy notice, inform customers, check your order fulfillment rules and enable the gateway when ready. This is a live mainnet integration. There is no sandbox switch.
6. Exclude checkout and order pages from shared caching. Monitor Scheduled Actions and the payment details on each order. Resolve active invoices before deactivation.

== External services ==

When a buyer uses the enabled gateway, the store server calls [Stapleport Collect](https://collect.stapleport.com/) at api.stapleport.com for deployment checks and invoice creation. It sends the public treasury address, chain, token, amount and a random channel. Scheduled verification queries use the invoice reference. Stapleport stores payment records and a server IP hash for reconciliation and rate limiting. Holders of a reference may look up payment details. [Payment service privacy notice](https://collect.stapleport.com/developers/guides/woocommerce/en/#privacy).

At checkout and during payment checks the store calls [BNB Chain RPC](https://docs.bnbchain.org/bnb-smart-chain/developers/json_rpc/json-rpc-endpoint/) at bsc-dataseed.bnbchain.org with public addresses, channel, path and block identifiers to verify network, addresses and cumulative receipts. [BNB Chain privacy policy](https://www.bnbchain.org/en/privacy-policy).

Both services see the store server IP. These requests exclude buyer names, billing details, email and cart contents. QR generation is local. The plugin stores payment data with the WooCommerce order. Disabling new payments leaves checks running for existing invoices. Deactivation interrupts checks. Removing the plugin does not remove orders, remote records or blockchain history.

== Frequently Asked Questions ==

= What happens if checks fail or the amount differs? =

The plugin retries service failures. Partial payments during the payment window remain pending. Late, excess or uncertain receipts require manual review. Unpaid expired orders remain on hold. Checks can continue hourly for up to a day after expiry. Check the network, token, invoice, transfer and treasury receipt before releasing stock or delivering goods. If you already paid, contact the store before sending more.

= Can the plugin issue refunds or send money? =

No. Refunds require a separately verified manual transfer. Recording a refund in WooCommerce does not transfer tokens.

== Source code ==

The readable assets/qr.js includes QR Code Generator 2.0.4 by Kazuhiko Arase under MIT, bundled with a local canvas renderer. See LICENSE-QR.txt and [upstream source](https://github.com/kazuhikoarase/qrcode-generator). No remote scripts or build step are required.

== Changelog ==

= 0.1.0 =
* Initial BSC USDT gateway with per-order addresses, local QR generation and independent payment checks.
