
<?php
class PPS_Cron
{
    public function __construct()
    {
        add_action('init', array($this, 'schedule_events'));
        add_action('pps_auto_update_prices', array($this, 'auto_update_prices'));

        // فقط کاربران واردشده با دسترسی مدیریت
        add_action('wp_ajax_pps_bulk_update_prices', array($this, 'bulk_update_prices'));
    }

    public function schedule_events()
    {
        $interval = get_option('pps_auto_update_interval', 'twice_daily');

        // اعتبارسنجی بازه زمانی
        $schedules = wp_get_schedules();

        if (!isset($schedules[$interval])) {
            $interval = 'twice_daily';
        }

        $current_schedule = wp_get_schedule('pps_auto_update_prices');

        // اگر زمان‌بندی وجود ندارد یا تغییر کرده است
        if (!$current_schedule || $current_schedule !== $interval) {

            wp_clear_scheduled_hook('pps_auto_update_prices');

            wp_schedule_event(
                time(),
                $interval,
                'pps_auto_update_prices'
            );
        }
    }

    public function auto_update_prices()
    {
        $post_types = get_option('pps_post_types', array('product'));

        if (!is_array($post_types) || empty($post_types)) {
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

        $results = array(
            'success' => 0,
            'failed'  => 0,
            'total'   => count($products)
        );

        foreach ($products as $product_id) {

            $update_result = $this->update_single_product_price($product_id);

            if ($update_result) {
                $results['success']++;
            } else {
                $results['failed']++;
            }

            // حفظ فاصله بین درخواست‌های API
            sleep(1);
        }

        error_log('PPS Auto Update: ' . print_r($results, true));

        return $results;
    }

    public function bulk_update_prices()
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('شما مجوز انجام این عمل را ندارید.');
        }

        // بررسی nonce در صورت ارسال توسط درخواست AJAX
        if (isset($_POST['nonce'])) {
            if (!check_ajax_referer('pps_bulk_update_prices', 'nonce', false)) {
                wp_send_json_error('درخواست نامعتبر است.');
            }
        }

        $results = $this->auto_update_prices();

        wp_send_json_success(array(
            'message' => sprintf(
                'بروزرسانی دسته‌جمعی انجام شد. موفق: %d، ناموفق: %d از کل %d محصول.',
                $results['success'],
                $results['failed'],
                $results['total']
            ),
            'results' => $results
        ));
    }

    /**
     * تبدیل ارقام فارسی و عربی به انگلیسی
     */
    private function normalize_price($price)
    {
        $persian_digits = array(
            '۰', '۱', '۲', '۳', '۴',
            '۵', '۶', '۷', '۸', '۹'
        );

        $arabic_digits = array(
            '٠', '١', '٢', '٣', '٤',
            '٥', '٦', '٧', '٨', '٩'
        );

        $english_digits = array(
            '0', '1', '2', '3', '4',
            '5', '6', '7', '8', '9'
        );

        $price = str_replace($persian_digits, $english_digits, (string) $price);
        $price = str_replace($arabic_digits, $english_digits, $price);

        // حذف جداکننده هزارگان و فاصله‌ها
        $price = str_replace(
            array(',', '٬', '،', ' '),
            '',
            $price
        );

        // تبدیل جداکننده اعشاری عربی
        $price = str_replace('٫', '.', $price);

        return floatval($price);
    }

    private function update_single_product_price($product_id)
    {
        $product_code = get_post_meta($product_id, '_pps_product_code', true);

        if (empty($product_code)) {
            return false;
        }

        // دریافت تنظیمات
        $api_base = get_option(
            'pps_api_url',
            'https://ahan-price-api.spaindoh.workers.dev/'
        );

        $api_token = get_option('pps_api_token', '');

        // تشخیص محصولات رایگان
        $is_free_product = (
            strpos($product_code, 'bast-darbast_') === 0
        );

        if ($is_free_product) {

            $api_url = $api_base . '?id=' . urlencode($product_code);

        } else {

            if (empty($api_token)) {
                error_log(
                    'PPS Error for product ' . $product_id .
                    ': توکن API تنظیم نشده است'
                );

                return false;
            }

            $api_url = $api_base .
                '?auth=' . urlencode($api_token) .
                '&id=' . urlencode($product_code);
        }

        // درخواست به API
        $response = wp_remote_get($api_url, array(
            'timeout'     => 30,
            'redirection' => 5,
        ));

        if (is_wp_error($response)) {

            error_log(
                'PPS Error for product ' . $product_id .
                ': ' . $response->get_error_message()
            );

            return false;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        $data = json_decode($body, true);

        // بررسی پاسخ API و JSON
        if (
            $response_code !== 200 ||
            json_last_error() !== JSON_ERROR_NONE ||
            !is_array($data) ||
            !isset($data['data']) ||
            !is_array($data['data'])
        ) {

            error_log(
                'PPS API Error for product ' . $product_id .
                ': ' . $body
            );

            return false;
        }

        // پیدا کردن محصول در پاسخ API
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

        if (
            !$found_product ||
            !isset($found_product['قیمت'])
        ) {

            error_log(
                'PPS Error for product ' . $product_id .
                ': محصول در پاسخ API یافت نشد'
            );

            return false;
        }

        // تبدیل قیمت
        $price_string = $found_product['قیمت'];

        $price = $this->normalize_price($price_string);

        if ($price <= 0) {

            error_log(
                'PPS Error for product ' . $product_id .
                ': قیمت نامعتبر ' . $price_string
            );

            return false;
        }

        // ثبت زمان بروزرسانی
        $current_time = current_time('Y-m-d H:i:s');
        $current_timestamp = current_time('timestamp');

        // ذخیره قیمت فعلی
        update_post_meta(
            $product_id,
            '_pps_current_price',
            $price
        );

        update_post_meta(
            $product_id,
            '_pps_last_updated',
            $current_time
        );

        // دریافت تاریخچه قیمت
        $price_history = get_post_meta(
            $product_id,
            'product_price_list',
            true
        );

        if (!is_array($price_history)) {
            $price_history = array();
        }

        // افزودن قیمت جدید به تاریخچه
        $price_history[] = array(
            'price' => $price,
            'date'  => $current_timestamp
        );

        update_post_meta(
            $product_id,
            'product_price_list',
            $price_history
        );

        return true;
    }

    public static function deactivation()
    {
        wp_clear_scheduled_hook('pps_auto_update_prices');
    }
}
