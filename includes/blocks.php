<?php
defined('ABSPATH') || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

final class Stapleport_Collect_Blocks extends AbstractPaymentMethodType {
    protected $name = 'stapleport_collect';
    private $gateway;

    public function initialize() {
        $this->gateway = WC()->payment_gateways()->payment_gateways()[$this->name] ?? null;
    }

    public function is_active() {
        return $this->gateway && $this->gateway->is_available();
    }

    public function get_payment_method_script_handles() {
        wp_register_script(
            'stapleport-collect-blocks',
            plugins_url('assets/blocks.js', STAPLEPORT_COLLECT_FILE),
            ['wc-blocks-registry', 'wc-settings', 'wp-element'],
            STAPLEPORT_COLLECT_VERSION,
            true
        );
        return ['stapleport-collect-blocks'];
    }

    public function get_payment_method_data() {
        return [
            'title' => $this->gateway->title,
            'description' => $this->gateway->description,
            'supports' => $this->gateway->supports,
        ];
    }
}
