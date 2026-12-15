<?php

/**
 * Plugin Name: Product Price Sync
 * Description: افزونه همگام‌سازی قیمت محصولات با API خارجی
 * Version: 1.2.0
 * Author: محمد سیفی
 */

if (! defined('ABSPATH')) {
    exit;
}

define('PPS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('PPS_PLUGIN_PATH', plugin_dir_path(__FILE__));

require_once PPS_PLUGIN_PATH . 'includes/admin/metabox.php';
require_once PPS_PLUGIN_PATH . 'includes/admin/settings.php';
require_once PPS_PLUGIN_PATH . 'includes/ajax-handler.php';
require_once PPS_PLUGIN_PATH . 'includes/shortcode.php';
require_once PPS_PLUGIN_PATH . 'includes/cron.php';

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
    }

    public function add_settings_link($links)
    {
        $settings_link = '<a href="' . admin_url('options-general.php?page=pps-settings') . '">تنظیمات</a>';
        array_unshift($links, $settings_link);
        return $links;
    }
}

new Product_Price_Sync();
