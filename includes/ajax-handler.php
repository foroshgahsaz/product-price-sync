<?php
class PPS_Ajax_Handler
{

    public function __construct()
    {
        add_action('wp_ajax_pps_update_product_price', array($this, 'update_product_price'));
    }

    public function update_product_price()
    {
        if (! isset($_POST['nonce']) || ! wp_verify_nonce($_POST['nonce'], 'pps_update_price_' . $_POST['product_id'])) {
            wp_send_json_error('خطای امنیتی.');
        }

        $product_id = intval($_POST['product_id']);

        $last_updated = get_post_meta($product_id, '_pps_last_updated', true);
        if ($last_updated) {
            $last_updated_time = strtotime($last_updated);
            $current_time = current_time('timestamp');
            $time_diff = ($current_time - $last_updated_time) / 60; // تفاوت به دقیقه

            if ($time_diff < 30) {
                wp_send_json_error('کمتر از ۳۰ دقیقه از آخرین بروزرسانی گذشته است. لطفاً کمی صبر کنید.');
            }
        }

        $product_code = get_post_meta($product_id, '_pps_product_code', true);
        if (empty($product_code)) {
            wp_send_json_error('کد محصول تنظیم نشده است.');
        }

        $api_base = get_option('pps_api_url', 'https://ahan-price-api.spaindoh.workers.dev/');
        $api_token = get_option('pps_api_token', '');

        $is_free_product = (strpos($product_code, 'bast-darbast_') === 0);

        if ($is_free_product) {
            $api_url = $api_base . '?id=' . urlencode($product_code);
        } else {
            if (empty($api_token)) {
                wp_send_json_error('توکن API تنظیم نشده است. لطفاً از بخش تنظیمات، توکن را وارد کنید.');
            }
            $api_url = $api_base . '?auth=' . urlencode($api_token) . '&id=' . urlencode($product_code);
        }

        $response = wp_remote_get($api_url, array(
            'timeout' => 30,
            'redirection' => 5,
            'httpversion' => '1.0',
            'blocking' => true
        ));

        if (is_wp_error($response)) {
            wp_send_json_error('خطا در ارتباط با API: ' . $response->get_error_message());
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($response_code !== 200) {
            wp_send_json_error('خطا از سمت API. کد وضعیت: ' . $response_code);
        }

        if (! $data || ! isset($data['data']) || ! is_array($data['data'])) {
            wp_send_json_error('پاسخ نامعتبر از API. داده دریافتی: ' . $body);
        }

        $found_product = null;
        foreach ($data['data'] as $product) {
            if (isset($product['id']) && strpos($product['id'], $product_code) === 0) {
                $found_product = $product;
                break;
            }
        }

        if (! $found_product || ! isset($found_product['قیمت'])) {
            wp_send_json_error('محصول با کد ' . $product_code . ' در پاسخ API یافت نشد.');
        }
        $price_string = $found_product['قیمت'];
        $price = floatval(str_replace(',', '', $price_string));

        if ($price <= 0) {
            wp_send_json_error('قیمت دریافتی نامعتبر است: ' . $price_string);
        }

        $current_time = current_time('Y-m-d H:i:s');
        $current_timestamp = current_time('timestamp');

        update_post_meta($product_id, '_pps_current_price', $price);
        update_post_meta($product_id, '_pps_last_updated', $current_time);

        $price_history = get_post_meta($product_id, 'product_price_list', true);
        if (! is_array($price_history)) {
            $price_history = array();
        }

        $price_history[] = array(
            'price' => $price,
            'date' => $current_timestamp
        );

        update_post_meta($product_id, 'product_price_list', $price_history);

        if (isset($found_product['نام'])) {
            update_post_meta($product_id, '_pps_product_name', $found_product['نام']);
        }
        if (isset($found_product['تاریخ آخرین قیمت'])) {
            update_post_meta($product_id, '_pps_api_last_updated', $found_product['تاریخ آخرین قیمت']);
        }

        wp_send_json_success(array(
            'price' => $price,
            'formatted_price' => number_format($price),
            'last_updated' => $current_time,
            'product_name' => isset($found_product['نام']) ? $found_product['نام'] : '',
            'api_last_updated' => isset($found_product['تاریخ آخرین قیمت']) ? $found_product['تاریخ آخرین قیمت'] : '',
            'history_count' => count($price_history)
        ));
    }
}
