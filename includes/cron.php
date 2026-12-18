
<?php
class PPS_Cron
{
    public function __construct()
    {
        add_action('init', array($this, 'schedule_events'));
        add_action('pps_auto_update_prices', array($this, 'run_scheduled_auto_update'));

        add_action('wp_ajax_pps_bulk_update_prices', array($this, 'bulk_update_prices'));
    }

    public function schedule_events()
    {
        $interval = get_option('pps_auto_update_interval', 'twice_daily');

        $schedules = wp_get_schedules();

        if (! isset($schedules[ $interval ])) {
            $interval = 'twice_daily';
        }

        $current_schedule = wp_get_schedule('pps_auto_update_prices');

        if (! $current_schedule || $current_schedule !== $interval) {

            wp_clear_scheduled_hook('pps_auto_update_prices');

            wp_schedule_event(
                time(),
                $interval,
                'pps_auto_update_prices'
            );
        }
    }

    public function run_scheduled_auto_update()
    {
        $this->auto_update_prices('cron');
    }

    /**
     * @param string $trigger cron|bulk
     * @return array{success:int, failed:int, total:int, run_id:string|null}
     */
    public function auto_update_prices($trigger = 'cron')
    {
        $started_at = current_time('Y-m-d H:i:s');

        $post_types = get_option('pps_post_types', array('product'));

        if (! is_array($post_types) || empty($post_types)) {
            $post_types = array('product');
        }

        $products = get_posts(array(
            'post_type'      => $post_types,
            'post_status'    => 'any',
            'meta_key'       => '_pps_product_code',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ));

        $items = array();

        foreach ($products as $product_id) {
            $items[] = $this->update_single_product_price($product_id);
            sleep(1);
        }

        $finished_at = current_time('Y-m-d H:i:s');
        $run = PPS_Update_History::record_run($trigger, $started_at, $finished_at, $items);

        $results = array(
            'success' => (int) $run['summary']['success'],
            'failed'  => (int) $run['summary']['failed'],
            'total'   => (int) $run['summary']['total'],
            'run_id'  => $run['id'],
        );

        error_log('PPS Auto Update: ' . print_r($results, true));

        return $results;
    }

    public function bulk_update_prices()
    {
        if (! current_user_can('manage_options')) {
            wp_send_json_error('شما مجوز انجام این عمل را ندارید.');
        }

        if (isset($_POST['nonce'])) {
            if (! check_ajax_referer('pps_bulk_update_prices', 'nonce', false)) {
                wp_send_json_error('درخواست نامعتبر است.');
            }
        }

        $results = $this->auto_update_prices('bulk');

        wp_send_json_success(array(
            'message' => sprintf(
                'بروزرسانی دسته‌جمعی انجام شد. موفق: %d، ناموفق: %d از کل %d محصول.',
                $results['success'],
                $results['failed'],
                $results['total']
            ),
            'results' => $results,
        ));
    }

    private function normalize_price($price)
    {
        $persian_digits = array('۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹');
        $arabic_digits = array('٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩');
        $english_digits = array('0', '1', '2', '3', '4', '5', '6', '7', '8', '9');

        $price = str_replace($persian_digits, $english_digits, (string) $price);
        $price = str_replace($arabic_digits, $english_digits, $price);
        $price = str_replace(array(',', '٬', '،', ' '), '', $price);
        $price = str_replace('٫', '.', $price);

        return floatval($price);
    }

    /**
     * @param int $product_id
     * @return array<string, mixed>
     */
    private function update_single_product_price($product_id)
    {
        $product_id = (int) $product_id;
        $product_code = get_post_meta($product_id, '_pps_product_code', true);
        $price_before = get_post_meta($product_id, '_pps_current_price', true);
        $price_before_numeric = is_numeric($price_before) ? (float) $price_before : null;

        $result = array(
            'product_id'    => $product_id,
            'product_title' => get_the_title($product_id),
            'product_code'  => (string) $product_code,
            'price_before'  => $price_before_numeric,
            'price_after'   => null,
            'http_status'   => null,
            'success'       => false,
            'status'        => 'failed',
            'code'          => '',
            'message'       => '',
        );

        if (empty($product_code)) {
            $result['code'] = 'missing_product_code';
            $result['message'] = 'کد محصول خالی است؛ بروزرسانی انجام نشد و قیمت قبلی حفظ شد.';

            return $result;
        }

        $api_base = get_option('pps_api_url', 'https://ahan-price-api.spaindoh.workers.dev/');
        $api_token = get_option('pps_api_token', '');
        $is_free_product = (strpos($product_code, 'bast-darbast_') === 0);

        if ($is_free_product) {
            $api_url = $api_base . '?id=' . urlencode($product_code);
        } else {
            if (empty($api_token)) {
                $result['code'] = 'missing_api_token';
                $result['message'] = 'توکن API تنظیم نشده است؛ منبع قیمت در دسترس نبود و قیمت قبلی حفظ شد.';

                return $result;
            }

            $api_url = $api_base . '?auth=' . urlencode($api_token) . '&id=' . urlencode($product_code);
        }

        $response = wp_remote_get($api_url, array(
            'timeout'     => 30,
            'redirection' => 5,
        ));

        if (is_wp_error($response)) {
            $result['code'] = 'connection_error';
            $result['message'] = 'خطا در ارتباط با منبع قیمت: ' . $response->get_error_message() . ' — قیمت قبلی حفظ شد.';

            return $result;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $result['http_status'] = (int) $response_code;

        $data = json_decode($body, true);

        if (
            $response_code !== 200 ||
            json_last_error() !== JSON_ERROR_NONE ||
            ! is_array($data) ||
            ! isset($data['data']) ||
            ! is_array($data['data'])
        ) {
            $result['code'] = 'api_invalid_response';
            $result['message'] = 'پاسخ نامعتبر از منبع قیمت (HTTP ' . $response_code . ')؛ قیمت قبلی حفظ شد.';

            return $result;
        }

        $found_product = null;

        foreach ($data['data'] as $product) {
            if (
                isset($product['id']) &&
                strpos((string) $product['id'], (string) $product_code) === 0
            ) {
                $found_product = $product;
                break;
            }
        }

        if (! $found_product || ! isset($found_product['قیمت'])) {
            $result['code'] = 'product_not_in_source';
            $result['message'] = 'محصول با کد «' . $product_code . '» در منبع قیمت یافت نشد؛ بروزرسانی انجام شد ولی قیمت قبلی حفظ ماند.';

            return $result;
        }

        $price_string = $found_product['قیمت'];
        $price = $this->normalize_price($price_string);

        if ($price <= 0) {
            $result['code'] = 'invalid_price';
            $result['message'] = 'قیمت دریافتی از منبع نامعتبر است («' . $price_string . '»)؛ قیمت قبلی حفظ شد.';

            return $result;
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
            'date'  => $current_timestamp,
        );

        update_post_meta($product_id, 'product_price_list', $price_history);

        if (isset($found_product['نام'])) {
            update_post_meta($product_id, '_pps_product_name', $found_product['نام']);
        }

        if (isset($found_product['تاریخ آخرین قیمت'])) {
            update_post_meta($product_id, '_pps_api_last_updated', $found_product['تاریخ آخرین قیمت']);
        }

        $result['success'] = true;
        $result['status'] = 'success';
        $result['code'] = 'updated';
        $result['price_after'] = $price;
        $result['message'] = 'قیمت با موفقیت از منبع دریافت و ذخیره شد.';

        return $result;
    }

    public static function deactivation()
    {
        wp_clear_scheduled_hook('pps_auto_update_prices');
    }
}