<?php
/**
 * Plugin Name: MNS Installments Gateway
 * Description: Adds a credit-card "Installments" payment option (accept-online-2) that charges through an existing gateway (default: payriff). Replaces all WooCommerce core-file edits so changes survive updates.
 * Version:     1.0.0
 * Author:      MNS
 * Requires PHP: 7.2
 *
 * WHY THIS EXISTS
 * ---------------
 * Previously the installment option was created by (a) hand-editing WooCommerce
 * core files and (b) cloning a gateway in functions.php. Core edits are wiped on
 * every WooCommerce update. This plugin does it the update-proof way: a real
 * WooCommerce payment gateway, registered through hooks. Nothing here touches
 * core files, so updates can never revert it.
 *
 * All behaviour is configurable at:  WooCommerce → Settings → Payments → Installments (Credit Cards)
 */

if (!defined('ABSPATH')) {
    exit; // No direct access.
}

/* -------------------------------------------------------------------------
 * 1) Register the gateway with WooCommerce
 * ---------------------------------------------------------------------- */
add_filter('woocommerce_payment_gateways', 'mns_register_installments_gateway');
function mns_register_installments_gateway($gateways) {
    $gateways[] = 'MNS_Installments_Gateway';
    return $gateways;
}

/* Load the class only after WooCommerce's base gateway class exists. */
add_action('plugins_loaded', 'mns_installments_init', 11);
function mns_installments_init() {

    if (!class_exists('WC_Payment_Gateway')) {
        return; // WooCommerce not active.
    }

    class MNS_Installments_Gateway extends WC_Payment_Gateway {

        /** @var string Gateway id this installment option pays THROUGH (the real card processor). */
        public $underlying_id;

        /** @var int Product category id for which installments are hidden. */
        public $hide_category_id;

        public function __construct() {
            // IMPORTANT: this id matches your icon filter, README core edits and checkout fields.
            $this->id                 = 'accept-online-2';
            $this->method_title       = __('Installments (Credit Cards)', 'mns');
            $this->method_description = __('Shows a credit-card installment option. Payment is processed through another gateway (e.g. payriff).', 'mns');
            $this->has_fields         = true; // we render bank / tenure / CNIC fields

            // Settings fields (admin UI).
            $this->init_form_fields();
            $this->init_settings();

            // Pull values from settings.
            $this->title            = $this->get_option('title', 'Installment (Credit Cards)');
            $this->description      = $this->get_option('description', '');
            $this->enabled          = $this->get_option('enabled', 'no');
            $this->underlying_id    = $this->get_option('underlying_id', 'payriff');
            $this->hide_category_id = (int) $this->get_option('hide_category_id', 1268);

            // Save admin settings.
            add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
        }

        /* ---------------- Admin settings ---------------- */
        public function init_form_fields() {
            $this->form_fields = array(
                'enabled' => array(
                    'title'   => __('Enable/Disable', 'mns'),
                    'type'    => 'checkbox',
                    'label'   => __('Enable Installments (Credit Cards)', 'mns'),
                    'default' => 'no',
                ),
                'title' => array(
                    'title'       => __('Title', 'mns'),
                    'type'        => 'text',
                    'description' => __('Shown to the customer at checkout.', 'mns'),
                    'default'     => 'Installment (Credit Cards)',
                    'desc_tip'    => true,
                ),
                'description' => array(
                    'title'       => __('Description', 'mns'),
                    'type'        => 'textarea',
                    'default'     => '',
                    'desc_tip'    => true,
                ),
                'underlying_id' => array(
                    'title'       => __('Process payment through gateway ID', 'mns'),
                    'type'        => 'text',
                    'description' => __('The real gateway that charges the card (default: payriff).', 'mns'),
                    'default'     => 'payriff',
                    'desc_tip'    => true,
                ),
                'hide_category_id' => array(
                    'title'       => __('Hide for product category ID', 'mns'),
                    'type'        => 'number',
                    'description' => __('If the cart contains a product in this category, installments are hidden. Set 0 to disable.', 'mns'),
                    'default'     => 1268,
                    'desc_tip'    => true,
                ),
            );
        }

        /* ---------------- Availability ---------------- */
        public function is_available() {

            if ('yes' !== $this->enabled) {
                return false;
            }

            // Only available if the underlying real gateway is enabled.
            $underlying = $this->get_underlying_gateway();
            if (!$underlying || 'yes' !== $underlying->enabled) {
                return false;
            }

            // Hide when cart contains the excluded category.
            if ($this->hide_category_id > 0 && $this->cart_has_hidden_category()) {
                return false;
            }

            return true;
        }

        /** Return the underlying gateway object, without triggering availability recursion. */
        private function get_underlying_gateway() {
            $gateways = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
            return isset($gateways[$this->underlying_id]) ? $gateways[$this->underlying_id] : null;
        }

        /** True if any cart item belongs to the excluded category. */
        private function cart_has_hidden_category() {
            if (!function_exists('WC') || !WC()->cart) {
                return false;
            }
            foreach (WC()->cart->get_cart() as $item) {
                $product_id = !empty($item['product_id']) ? $item['product_id'] : 0;
                if ($product_id && has_term($this->hide_category_id, 'product_cat', $product_id)) {
                    return true;
                }
            }
            return false;
        }

        /* ---------------- Checkout fields ---------------- */
        public function payment_fields() {

            if ($this->description) {
                echo wpautop(wptexturize($this->description));
            }
            ?>
            <div class="mns-installment-fields">
                <select class="form-control" style="margin:10px 0;" name="installment-bank" required>
                    <option value="">Select Bank</option>
                    <option value="Bank Alfalah">Bank Alfalah</option>
                    <option value="Faysal Bank">Faysal Bank</option>
                </select>
                <p>*Valid for credit card users only.</p>

                <select class="form-control" style="margin:10px 0;" name="installment-tenure" required>
                    <option value="">Select Tenure</option>
                    <option value="3 Months">3 Months</option>
                    <option value="6 Months">6 Months</option>
                    <option value="9 Months">9 Months</option>
                    <option value="12 Months">12 Months</option>
                </select>

                <p>Bank Processing Fee: 3 Months: 5.5% + FED | 6 Months: 8% + FED | 9 Months: 10% + FED | 12 Months: 12% + FED</p>
                <p style="color:red;">These charges will be shown one time in your credit card's monthly statement.</p>

                <div class="select-input">
                    <label>Enter CNIC (Required by Bank)</label>
                    <input autocomplete="off" type="text" name="installment-cnic">
                </div>
            </div>
            <?php
        }

        /* ---------------- Validation ---------------- */
        public function validate_fields() {

            $bank   = isset($_POST['installment-bank'])   ? wc_clean(wp_unslash($_POST['installment-bank']))   : '';
            $tenure = isset($_POST['installment-tenure']) ? wc_clean(wp_unslash($_POST['installment-tenure'])) : '';
            $cnic   = isset($_POST['installment-cnic'])   ? wc_clean(wp_unslash($_POST['installment-cnic']))   : '';

            $valid = true;

            if (!in_array($bank, array('Bank Alfalah', 'Faysal Bank'), true)) {
                wc_add_notice(__('Installment Bank Missing.', 'mns'), 'error');
                $valid = false;
            }

            if (!in_array($tenure, array('3 Months', '6 Months', '9 Months', '12 Months'), true)) {
                wc_add_notice(__('Installment Tenure Missing.', 'mns'), 'error');
                $valid = false;
            }

            // Fixed precedence bug from the original: require CNIC when Bank Alfalah is chosen.
            if ($bank === 'Bank Alfalah' && empty($cnic)) {
                wc_add_notice(__('Installment CNIC Missing.', 'mns'), 'error');
                $valid = false;
            }

            return $valid;
        }

        /* ---------------- Process payment (delegate to real gateway) ---------------- */
        public function process_payment($order_id) {

            $order = wc_get_order($order_id);

            // Save installment details on the order.
            if (!empty($_POST['installment-bank'])) {
                $order->update_meta_data('installment_bank', wc_clean(wp_unslash($_POST['installment-bank'])));
            }
            if (!empty($_POST['installment-tenure'])) {
                $order->update_meta_data('installment_tenure', wc_clean(wp_unslash($_POST['installment-tenure'])));
            }
            if (!empty($_POST['installment-cnic'])) {
                $order->update_meta_data('installment_cnic', wc_clean(wp_unslash($_POST['installment-cnic'])));
            }
            $order->update_meta_data('_is_installment', 'yes');
            $order->add_order_note(sprintf(
                __('Installment order — Bank: %1$s, Tenure: %2$s', 'mns'),
                $order->get_meta('installment_bank'),
                $order->get_meta('installment_tenure')
            ));
            $order->save();

            // Hand off to the real card gateway to actually charge / redirect.
            $underlying = $this->get_underlying_gateway();
            if (!$underlying || !is_callable(array($underlying, 'process_payment'))) {
                wc_add_notice(__('Installment payment is temporarily unavailable. Please choose another method.', 'mns'), 'error');
                return array('result' => 'failure');
            }

            return $underlying->process_payment($order_id);
        }
    }
}

/* -------------------------------------------------------------------------
 * 2) Custom gateway icon (kept from your functions.php — now lives in the plugin)
 * ---------------------------------------------------------------------- */
add_filter('woocommerce_gateway_icon', 'mns_custom_payment_gateway_icons', 10, 2);
function mns_custom_payment_gateway_icons($icon, $gateway_id) {
    if ($gateway_id === 'payriff') {
        $icon = '<img src="https://mns.com.pk/wp-content/uploads/2026/06/abhi.png" alt="Visa Mastercard">';
    }
    if ($gateway_id === 'accept-online-2') {
        $icon = '<img src="https://mns.com.pk/wp-content/uploads/2026/06/abhi.png" alt="Installments">';
    }
    return $icon;
}

/* -------------------------------------------------------------------------
 * 3) Show installment details in the WP admin order screen
 * ---------------------------------------------------------------------- */
add_action('woocommerce_admin_order_data_after_billing_address', 'mns_show_installment_meta_in_admin', 10, 1);
function mns_show_installment_meta_in_admin($order) {
    if ('yes' !== $order->get_meta('_is_installment')) {
        return;
    }
    echo '<div class="mns-installment-admin" style="margin-top:10px;">';
    echo '<h4>' . esc_html__('Installment Details', 'mns') . '</h4>';
    echo '<p><strong>' . esc_html__('Bank:', 'mns') . '</strong> ' . esc_html($order->get_meta('installment_bank')) . '</p>';
    echo '<p><strong>' . esc_html__('Tenure:', 'mns') . '</strong> ' . esc_html($order->get_meta('installment_tenure')) . '</p>';
    $cnic = $order->get_meta('installment_cnic');
    if ($cnic) {
        echo '<p><strong>' . esc_html__('CNIC:', 'mns') . '</strong> ' . esc_html($cnic) . '</p>';
    }
    echo '</div>';
}
