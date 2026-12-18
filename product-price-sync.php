<?php

/**
 * Plugin Name: Product Price Sync
 * Description: افزونه همگام‌سازی قیمت محصولات با API خارجی
 * Version: 1.3.0
 * Author: محمد سیفی
 */

if (! defined('ABSPATH')) {
    exit;
}

define('PPS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('PPS_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('PPS_CURRENCY_LABEL', 'ریال');
define('PPS_TOMAN_LABEL', 'تومان');

/**
 * Stored amount (API/meta) → amount shown on the public site.
 */
function pps_get_price_display_mode()
{
    $mode = get_option('pps_price_display_mode', 'toman_from_rial');

    return in_array($mode, array('toman_from_rial', 'rial_as_stored'), true) ? $mode : 'toman_from_rial';
}

function pps_get_display_divisor()
{
    return pps_get_price_display_mode() === 'toman_from_rial' ? 10 : 1;
}

function pps_frontend_uses_toman_display()
{
    return pps_get_price_display_mode() === 'toman_from_rial';
}

/**
 * @param int|float|string $stored_amount Value from API / _pps_current_price meta.
 * @return float|null
 */
function pps_amount_for_display($stored_amount)
{
    if ($stored_amount === '' || $stored_amount === null || ! is_numeric($stored_amount)) {
        return null;
    }

    $stored = (float) $stored_amount;
    if ($stored <= 0) {
        return null;
    }

  $divisor = pps_get_display_divisor();

    return floor($stored / $divisor);
}

/**
 * Format a numeric amount with thousand separators and the plugin currency label.
 *
 * @param int|float|string $amount Stored price unless $context is "frontend".
 * @param string           $context "admin" (default) or "frontend".
 * @return string Empty string when amount is not numeric.
 */
function pps_format_price_with_unit($amount, $context = 'admin')
{
    if ($amount === '' || $amount === null || ! is_numeric($amount)) {
        return '';
    }

    if ($context === 'frontend') {
        $display = pps_amount_for_display($amount);
        if ($display === null) {
            return '';
        }
        $label = pps_frontend_uses_toman_display() ? PPS_TOMAN_LABEL : PPS_CURRENCY_LABEL;

        return number_format($display) . ' ' . $label;
    }

    return number_format((float) $amount) . ' ' . PPS_CURRENCY_LABEL;
}

/**
 * Whether meta/HTML price transforms should run (not wp-admin screens).
 */
function pps_is_public_price_context()
{
    if (is_admin() && ! wp_doing_ajax()) {
        return false;
    }

    return true;
}

/**
 * Raw _pps_current_price from DB (bypasses display filters).
 *
 * @param int $post_id
 * @return string|null
 */
function pps_get_stored_price_raw($post_id)
{
    global $wpdb;

    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return null;
    }

    $value = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_pps_current_price' LIMIT 1",
            $post_id
        )
    );

    return ($value === null || $value === '') ? null : $value;
}

/**
 * Raw product_price_list meta (price history for charts).
 *
 * @param int $post_id
 * @return array<int, array<string, mixed>>
 */
function pps_get_stored_price_history_raw($post_id)
{
    global $wpdb;

    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return array();
    }

    $value = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = 'product_price_list' LIMIT 1",
            $post_id
        )
    );

    if ($value === null || $value === '') {
        return array();
    }

    $history = maybe_unserialize($value);

    return is_array($history) ? $history : array();
}

/**
 * Unique stored (API) price amounts used on a product page, including history.
 *
 * @param int $post_id
 * @return float[]
 */
function pps_collect_stored_prices_for_post($post_id)
{
    $unique = array();

    $current = pps_get_stored_price_raw($post_id);
    if ($current !== null && is_numeric($current) && (float) $current > 0) {
        $unique[(string) (float) $current] = (float) $current;
    }

    foreach (pps_get_stored_price_history_raw($post_id) as $item) {
        if (! is_array($item) || ! isset($item['price']) || ! is_numeric($item['price'])) {
            continue;
        }
        $price = (float) $item['price'];
        if ($price > 0) {
            $unique[(string) $price] = $price;
        }
    }

    return array_values($unique);
}

function pps_chart_unit_label_enabled()
{
    return get_option('pps_chart_unit_label', '1') === '1';
}

function pps_get_chart_axis_unit_label()
{
    return pps_frontend_uses_toman_display() ? PPS_TOMAN_LABEL : PPS_CURRENCY_LABEL;
}

require_once PPS_PLUGIN_PATH . 'includes/admin/metabox.php';
require_once PPS_PLUGIN_PATH . 'includes/admin/settings.php';
require_once PPS_PLUGIN_PATH . 'includes/ajax-handler.php';
require_once PPS_PLUGIN_PATH . 'includes/shortcode.php';
require_once PPS_PLUGIN_PATH . 'includes/update-history.php';
require_once PPS_PLUGIN_PATH . 'includes/cron.php';
require_once PPS_PLUGIN_PATH . 'includes/frontend-currency-fix.php';

// بارگذاری افزونه
class Product_Price_Sync
{

    public function __construct()
    {
        add_action('init', array($this, 'init'));
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), array($this, 'add_settings_link'));
    }

    public function init()
    {
        if (is_admin()) {
            new PPS_Metabox();
            new PPS_Settings();
        }

        new PPS_Ajax_Handler();
        new PPS_Shortcode();
        new PPS_Cron();
        new PPS_Frontend_Currency_Fix();
    }

    public function add_settings_link($links)
    {
        $settings_link = '<a href="' . admin_url('options-general.php?page=pps-settings') . '">تنظیمات</a>';
        array_unshift($links, $settings_link);
        return $links;
    }
}

new Product_Price_Sync();
