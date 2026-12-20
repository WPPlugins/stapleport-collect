<?php
defined('ABSPATH') || exit;

final class Stapleport_Collect_Orders {
    private const HOOK = 'stapleport_collect_check';
    private const GROUP = 'stapleport-collect';
    private static array $locks = [];

    private static function locked(int $id, callable $work) {
        global $wpdb;
        $key = 'stapleport:' . get_current_blog_id() . ':' . $id;
        if ($id <= 0 || isset(self::$locks[$key]) || '1' !== (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $key))) {
            throw new RuntimeException();
        }
        self::$locks[$key] = true;
        try {
            return $work(wc_get_order($id));
        } finally {
            unset(self::$locks[$key]);
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key));
        }
    }

    private static function schedule(int $id, int $delay): void {
        $args = [$id];
        if (function_exists('as_schedule_single_action')) {
            $pending = as_get_scheduled_actions([
                'hook' => self::HOOK, 'args' => $args, 'group' => self::GROUP,
                'status' => 'pending', 'per_page' => 1,
            ], 'ids');
            if ($pending || as_schedule_single_action(time() + $delay, self::HOOK, $args, self::GROUP)) {
                return;
            }
        }
        if (!wp_next_scheduled(self::HOOK, $args) && !wp_schedule_single_event(time() + $delay, self::HOOK, $args)) {
            throw new RuntimeException();
        }
    }

    private static function eligible($order): bool {
        return $order instanceof WC_Order && $order->get_payment_method() === 'stapleport_collect'
            && !$order->is_paid() && !$order->get_transaction_id() && !$order->get_date_paid()
            && $order->get_total_refunded() == 0 && $order->has_status(['pending', 'on-hold']);
    }

    public static function matches(WC_Order $order, array $intent, array $invoice): bool {
        return isset($intent['order_id'], $intent['channel'], $intent['treasury'], $intent['amount'], $intent['currency'],
            $invoice['channel'], $invoice['treasury'], $invoice['amount'], $invoice['wallet'],
            $invoice['id'], $invoice['expires'], $invoice['baseline'], $invoice['path'])
            && $intent['order_id'] === $order->get_id()
            && $intent['channel'] === $invoice['channel']
            && strtolower($intent['treasury']) === strtolower($invoice['treasury'])
            && $intent['currency'] === $order->get_currency()
            && $intent['amount'] === (string) $order->get_total('edit')
            && $invoice['amount'] === $intent['amount']
            && preg_match('/^0x[0-9a-fA-F]{40}$/D', $invoice['wallet']);
    }

    private static function hold(WC_Order $order, string $state): void {
        if ($order->get_meta('_stapleport_state') === $state) {
            return;
        }
        $order->update_meta_data('_stapleport_state', $state);
        $order->save();
        $order->add_order_note($state === 'expired'
            ? __('USDT payment window expired. Check for late transfers before releasing stock. No automatic refund.', 'stapleport-collect')
            : __('USDT payment requires manual review. Verify the original amount, address, confirmations and timing before delivery or refund.', 'stapleport-collect'));
    }

    public static function start(int $id, WC_Gateway_Stapleport_Collect $gateway): WC_Order {
        return self::locked($id, static function ($order) use ($id, $gateway) {
            if (!self::eligible($order) || !$gateway->accepts($order->get_currency())
                || !in_array($order->get_meta('_stapleport_state'), ['', 'pending'], true)) {
                throw new RuntimeException();
            }
            $amount = (string) $order->get_total('edit');
            if (!preg_match('/^\d+(?:\.\d{1,18})?$/D', $amount) || !preg_match('/[1-9]/', $amount)) {
                throw new RuntimeException();
            }
            $intent = $order->get_meta('_stapleport_intent');
            $invoice = $order->get_meta('_stapleport_invoice');
            if (!$intent && !$invoice && $order->has_status('pending')) {
                $intent = [
                    'order_id' => $id, 'channel' => bin2hex(random_bytes(16)), 'treasury' => $gateway->get_option('treasury'),
                    'currency' => $order->get_currency(), 'amount' => $amount,
                ];
                $order->update_meta_data('_stapleport_intent', $intent);
                $order->save();
                $order = wc_get_order($id);
                if (!self::eligible($order) || $order->get_meta('_stapleport_intent') !== $intent) {
                    throw new RuntimeException();
                }
            }
            if (!is_array($intent) || ($intent['order_id'] ?? null) !== $id
                || $intent['amount'] !== $amount || $intent['currency'] !== $order->get_currency()) {
                self::hold($order, 'review');
                throw new RuntimeException();
            }
            if (!$invoice && $order->has_status('pending')) {
                $invoice = Stapleport_Collect_Protocol::create($intent['treasury'], $intent['channel'], $amount);
                $order = wc_get_order($id);
                if (!self::eligible($order) || $order->get_meta('_stapleport_intent') !== $intent) {
                    throw new RuntimeException();
                }
            }
            if (!is_array($invoice) || !self::matches($order, $intent, $invoice) || $invoice['expires'] <= time()) {
                self::hold($order, 'review');
                throw new RuntimeException();
            }
            self::schedule($id, 60);
            $order->update_meta_data('_stapleport_invoice', $invoice);
            $order->update_meta_data('_stapleport_state', 'pending');
            if (method_exists($order, 'set_payment_mode')) {
                $order->set_payment_mode('live');
            }
            $order->set_status('on-hold', __('Awaiting confirmed BSC USDT payment.', 'stapleport-collect'));
            $order->save();
            $order = wc_get_order($id);
            if (!$order->has_status('on-hold') || $order->get_meta('_stapleport_invoice') !== $invoice) {
                throw new RuntimeException();
            }
            return $order;
        });
    }

    public static function check(int $id): void {
        try {
            self::locked($id, static function ($order) use ($id) {
                if (!self::eligible($order) || !$order->has_status('on-hold')) {
                    return;
                }
                $state = $order->get_meta('_stapleport_state');
                if (!in_array($state, ['pending', 'expired'], true)) {
                    return;
                }
                $invoice = $order->get_meta('_stapleport_invoice');
                $intent = $order->get_meta('_stapleport_intent');
                if (!is_array($invoice) || !is_array($intent) || !self::matches($order, $intent, $invoice)) {
                    self::hold($order, 'review');
                    return;
                }
                if (time() > $invoice['expires'] + DAY_IN_SECONDS) {
                    self::hold($order, 'review');
                    return;
                }
                try {
                    $result = Stapleport_Collect_Protocol::check($invoice);
                } catch (Throwable $error) {
                    self::schedule($id, time() >= $invoice['expires'] ? 3600 : 60);
                    return;
                }
                $order = wc_get_order($id);
                if (!self::eligible($order) || !$order->has_status('on-hold') || $order->get_meta('_stapleport_state') !== $state) {
                    return;
                }
                if ($order->get_meta('_stapleport_invoice') !== $invoice || $order->get_meta('_stapleport_intent') !== $intent
                    || !self::matches($order, $intent, $invoice)) {
                    self::hold($order, 'review');
                    return;
                }
                $expired = $state === 'expired' || time() >= $invoice['expires'];
                if ($result === 'paid' && !$expired) {
                    if (!$order->payment_complete('stapleport-' . $invoice['id']) || !$order->is_paid()) {
                        self::hold($order, 'review');
                        return;
                    }
                    $order->update_meta_data('_stapleport_state', 'paid');
                    $order->save();
                } elseif ($result === 'pending' && !$expired) {
                    self::schedule($id, 60);
                } elseif ($result === 'expired' || ($expired && $result === 'pending')) {
                    self::hold($order, 'expired');
                    self::schedule($id, 3600);
                } else {
                    self::hold($order, 'review');
                }
            });
        } catch (Throwable $error) {
            self::schedule($id, 60);
        }
    }
}
