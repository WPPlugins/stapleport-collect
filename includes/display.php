<?php
defined('ABSPATH') || exit;

final class Stapleport_Collect_Display {
    private static array $shown = [];

    private static function authorized(WC_Order $order): bool {
        $owner = (int) $order->get_customer_id();
        if ($owner > 0) {
            return get_current_user_id() === $owner;
        }
        $key = isset($_GET['key']) && is_string($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : '';
        return $key !== '' && hash_equals($order->get_order_key(), $key);
    }

    public static function customer($value): void {
        $order = wc_get_order($value instanceof WC_Order ? $value->get_id() : $value);
        if (!$order instanceof WC_Order || $order->get_payment_method() !== 'stapleport_collect'
            || isset(self::$shown[$order->get_id()]) || !self::authorized($order)
            || !$order->has_status('on-hold') || $order->is_paid() || $order->get_date_paid()
            || $order->get_transaction_id() || $order->get_total_refunded() != 0) {
            return;
        }
        self::$shown[$order->get_id()] = true;
        $invoice = $order->get_meta('_stapleport_invoice');
        $intent = $order->get_meta('_stapleport_intent');
        if (!is_array($invoice) || !is_array($intent) || !Stapleport_Collect_Orders::matches($order, $intent, $invoice)
            || $order->get_meta('_stapleport_state') !== 'pending' || $invoice['expires'] <= time()) {
            echo '<p>' . esc_html__('The USDT payment window is closed or under review. Do not send funds. Contact the store if you have paid.', 'stapleport-collect') . '</p>';
            return;
        }
        wp_enqueue_script('stapleport-collect-qr', plugins_url('assets/qr.js', STAPLEPORT_COLLECT_FILE), [], STAPLEPORT_COLLECT_VERSION, true);
        wp_enqueue_script('stapleport-collect-deadline', plugins_url('assets/deadline.js', STAPLEPORT_COLLECT_FILE), [], STAPLEPORT_COLLECT_VERSION, true);
        echo '<section class="woocommerce-order-details"><h2>' . esc_html__('Awaiting BSC USDT payment', 'stapleport-collect') . '</h2>';
        echo '<p>' . esc_html__('Send only BEP20 USDT on BNB Smart Chain (56). Allow time for confirmation. Deduct no fees from the amount due.', 'stapleport-collect') . '</p>';
        echo '<p><strong>' . esc_html($invoice['amount']) . ' USDT</strong> &middot; ' . esc_html__('Deadline', 'stapleport-collect') . ' '
            . esc_html(gmdate('Y-m-d H:i:s', $invoice['expires'])) . ' UTC</p>';
        echo '<div data-stapleport-deadline="' . esc_attr((string) $invoice['expires']) . '">';
        echo '<p><code style="overflow-wrap:anywhere">' . esc_html($invoice['wallet']) . '</code></p>';
        echo '<div data-stapleport-qr="' . esc_attr($invoice['wallet']) . '"></div>';
        echo '<p>' . esc_html__('The QR code contains only the address. Check the entire address, network, token and amount in your wallet before sending.', 'stapleport-collect') . '</p></div>';
        echo '<p hidden>' . esc_html__('The payment window has closed. Contact the store before taking any further action.', 'stapleport-collect') . '</p>';
        echo '<p>' . esc_html__('Already sent funds? Do not pay again. Refresh this page to check your order after confirmation. Contact the store about any short, excess or late payment.', 'stapleport-collect') . '</p></section>';
    }

    public static function admin($order): void {
        if (!$order instanceof WC_Order || $order->get_payment_method() !== 'stapleport_collect'
            || !current_user_can('edit_shop_order', $order->get_id())) {
            return;
        }
        $invoice = $order->get_meta('_stapleport_invoice');
        if (!is_array($invoice)) {
            return;
        }
        echo '<div class="form-field form-field-wide"><strong>Stapleport Collect · BSC USDT</strong>';
        $details = [
            __('Payment check', 'stapleport-collect') => $order->get_meta('_stapleport_state'),
            __('Collect reference', 'stapleport-collect') => $invoice['id'],
            __('Amount due', 'stapleport-collect') => $invoice['amount'] . ' USDT',
            __('Payment address', 'stapleport-collect') => $invoice['wallet'],
            __('Payout address', 'stapleport-collect') => $invoice['treasury'],
            __('Deadline', 'stapleport-collect') => gmdate('Y-m-d H:i:s', $invoice['expires']) . ' UTC',
        ];
        foreach ($details as $label => $value) {
            echo '<p>' . esc_html($label) . '<br><code style="overflow-wrap:anywhere">' . esc_html($value) . '</code></p>';
        }
        echo '<p>' . esc_html__('Verify treasury settlement separately. Check partial or late receipts manually before changing order status. Refunds are not automated.', 'stapleport-collect') . '</p></div>';
    }
}
