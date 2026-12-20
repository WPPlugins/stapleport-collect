<?php
defined('ABSPATH') || exit;

final class WC_Gateway_Stapleport_Collect extends WC_Payment_Gateway {
    public function __construct() {
        $this->id = 'stapleport_collect';
        $this->has_fields = false;
        $this->supports = ['products'];
        $this->method_title = __('Stapleport Collect', 'stapleport-collect');
        $this->method_description = __('Accept USDT on BNB Smart Chain (BSC, chain 56) only. No plugin subscription. Network and protocol fees may apply. Automatic sweeping depends on gas costs and eligibility. Refunds require manual review and transfer. Keep WooCommerce scheduled actions running. The public API currently allows up to 60 new fixed-price BSC USDT orders per hour per server IP. Shared hosting can share this limit.', 'stapleport-collect')
            . ' ' . self::privacy();
        $this->init_form_fields();
        $this->init_settings();
        $this->enabled = $this->get_option('enabled', 'no');
        $this->title = __('USDT on BNB Smart Chain (BEP20)', 'stapleport-collect');
        $this->description = __('Place the order to get a unique address and deadline. Send the exact amount on BSC only. Network fees may apply. Stapleport and BNB Chain RPC process payment data. Transfers are public and refunds are manual.', 'stapleport-collect');
        if (get_woocommerce_currency() === 'USD') {
            $this->description .= ' ' . __('This store prices 1 USD as 1 USDT without a live exchange rate.', 'stapleport-collect');
        }
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
    }

    public static function privacy(): string {
        return __('For USDT orders, our server sends the public treasury address, network, token, amount, a random channel and payment references to api.stapleport.com for invoice creation and verification. It queries bsc-dataseed.bnbchain.org with public addresses, channel, path and block identifiers to verify on-chain receipts. Providers can see the server IP. The plugin stores payment references with the order. Blockchain transactions are public. These requests exclude customer names, billing addresses and email.', 'stapleport-collect');
    }

    public function init_form_fields() {
        $this->form_fields = [
            'enabled' => [
                'title' => __('Enable payments', 'stapleport-collect'),
                'type' => 'checkbox',
                'label' => __('Enable live BSC USDT payments and the external API and RPC checks described above.', 'stapleport-collect'),
                'default' => 'no',
            ],
            'treasury' => [
                'title' => __('Public treasury address', 'stapleport-collect'),
                'type' => 'text',
                'description' => __('Verify your BSC payout address independently. Never enter a private key or seed phrase. Changes apply to new invoices only.', 'stapleport-collect'),
                'default' => '',
            ],
            'usd_parity' => [
                'title' => __('USD pricing', 'stapleport-collect'),
                'type' => 'checkbox',
                'label' => __('For USD orders I explicitly accept 1 USD = 1 USDT, including the risk of price divergence.', 'stapleport-collect'),
                'description' => __('USDT orders need no conversion. All other currencies are unavailable.', 'stapleport-collect'),
                'default' => 'no',
            ],
        ];
    }

    public function validate_treasury_field($key, $value) {
        $value = trim((string) $value);
        if (!Stapleport_Collect_Protocol::valid_treasury($value)) {
            $this->add_error(__('Enter a valid public BSC payout address. Checkout is unavailable without one.', 'stapleport-collect'));
            return '';
        }
        return $value;
    }

    public function accepts(string $currency): bool {
        return $this->enabled === 'yes'
            && ($currency === 'USDT' || ($currency === 'USD' && $this->get_option('usd_parity') === 'yes'))
            && Stapleport_Collect_Protocol::valid_treasury((string) $this->get_option('treasury'));
    }

    public function is_available() {
        return $this->accepts(get_woocommerce_currency()) && parent::is_available();
    }

    public function process_payment($order_id) {
        try {
            $order = Stapleport_Collect_Orders::start((int) $order_id, $this);
            if (WC()->cart) {
                WC()->cart->empty_cart();
            }
            return ['result' => 'success', 'redirect' => $this->get_return_url($order)];
        } catch (Throwable $error) {
            wc_add_notice(__('We could not confirm the USDT payment request. Check your order before retrying. If you already sent funds, contact the store and do not pay again.', 'stapleport-collect'), 'error');
            return ['result' => 'failure'];
        }
    }
}
