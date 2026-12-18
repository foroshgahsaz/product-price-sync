<?php
class PPS_Settings
{

    public function __construct()
    {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
    }

    public function add_admin_menu()
    {
        add_options_page(
            'تنظیمات همگام‌سازی قیمت',
            'همگام‌سازی قیمت',
            'manage_options',
            'pps-settings',
            array($this, 'render_settings_page')
        );
    }

    public function register_settings()
    {
        register_setting('pps_settings_group', 'pps_auto_update_interval');
        register_setting('pps_settings_group', 'pps_api_url');
        register_setting('pps_settings_group', 'pps_api_token');
        register_setting('pps_settings_group', 'pps_post_types');
        register_setting('pps_settings_group', 'pps_theme_currency_fix', array(
            'sanitize_callback' => array($this, 'sanitize_checkbox'),
        ));
        register_setting('pps_settings_group', 'pps_theme_fix_scope', array(
            'sanitize_callback' => array($this, 'sanitize_theme_fix_scope'),
        ));
        register_setting('pps_settings_group', 'pps_price_display_mode', array(
            'sanitize_callback' => array($this, 'sanitize_price_display_mode'),
        ));
        register_setting('pps_settings_group', 'pps_chart_unit_label', array(
            'sanitize_callback' => array($this, 'sanitize_checkbox'),
        ));

        add_settings_section(
            'pps_api_section',
            'تنظیمات API',
            array($this, 'render_api_section'),
            'pps-settings'
        );

        add_settings_field(
            'pps_api_url',
            'آدرس پایه API',
            array($this, 'render_api_url_field'),
            'pps-settings',
            'pps_api_section'
        );

        add_settings_field(
            'pps_api_token',
            '🔑 توکن API',
            array($this, 'render_api_token_field'),
            'pps-settings',
            'pps_api_section'
        );

        add_settings_field(
            'pps_post_types',
            '📋 انواع محتوا',
            array($this, 'render_post_types_field'),
            'pps-settings',
            'pps_api_section'
        );

        add_settings_field(
            'pps_auto_update_interval',
            'بازه بروزرسانی خودکار',
            array($this, 'render_auto_update_field'),
            'pps-settings',
            'pps_api_section'
        );

        add_settings_section(
            'pps_theme_section',
            'قالب کدشده (نمایش ریال)',
            array($this, 'render_theme_section'),
            'pps-settings'
        );

        add_settings_field(
            'pps_price_display_mode',
            'نمایش قیمت در سایت',
            array($this, 'render_price_display_mode_field'),
            'pps-settings',
            'pps_theme_section'
        );

        add_settings_field(
            'pps_theme_currency_fix',
            'جایگزینی «تومان» در خروجی قالب',
            array($this, 'render_theme_currency_fix_field'),
            'pps-settings',
            'pps_theme_section'
        );

        add_settings_field(
            'pps_theme_fix_scope',
            'محدوده اعمال',
            array($this, 'render_theme_fix_scope_field'),
            'pps-settings',
            'pps_theme_section'
        );
    }

    public function render_settings_page()
    {
?>
        <div class="wrap">
            <h1>⚙️ تنظیمات همگام‌سازی قیمت محصولات</h1>

            <div style="background: #e8f4fd; padding: 15px; border-right: 4px solid #2196F3; margin: 20px 0;">
                <h3 style="margin-top: 0;">ℹ️ توضیحات مهم</h3>
                <p>✅ برای کدهای محصول که با <code>bast-darbast_</code> شروع می‌شوند، توکن ارسال نمی‌شود (رایگان)</p>
                <p>✅ برای بقیه کدهای محصول، توکن الزامی است</p>
                <p>✅ قالب کدشده: حالت <strong>تومان (÷۱۰)</strong> را انتخاب کنید تا عدد با برچسب تومان هماهنگ شود.</p>
            </div>

            <form method="post" action="options.php">
                <?php
                settings_fields('pps_settings_group');
                do_settings_sections('pps-settings');
                submit_button();
                ?>
            </form>

            <div style="margin-top: 30px; padding: 15px; background: #f5f5f5;">
                <h3>🔄 بروزرسانی دسته‌جمعی قیمت‌ها</h3>
                <p>با کلیک روی دکمه زیر، قیمت تمام محصولاتی که کد محصول دارند بروزرسانی می‌شوند.</p>
                <button type="button" id="pps_bulk_update" class="button button-primary">بروزرسانی دسته‌جمعی</button>
                <span id="pps_bulk_loading" style="display: none; margin-right: 10px;">⏳ در حال بروزرسانی...</span>
                <div id="pps_bulk_results" style="margin-top: 10px;"></div>
            </div>

            <div style="margin-top: 20px; padding: 15px; background: #fff; border: 1px solid #ddd;">
                <h3>📜 تاریخچه بروزرسانی خودکار و دسته‌جمعی</h3>
                <p style="color:#666;">جزئیات هر اجرا (موفق، ناموفق، خطای منبع) برای حداکثر <?php echo (int) PPS_Update_History::MAX_RUNS; ?> اجرای اخیر ذخیره می‌شود.</p>
                <?php $this->render_update_run_history(); ?>
            </div>

            <div style="margin-top: 20px; padding: 15px; background: #fff; border: 1px solid #ddd;">
                <h3>📋 آخرین 10 بروزرسانی قیمت محصولات</h3>
                <?php $this->render_latest_updates(); ?>
            </div>

            <div style="margin-top: 20px; padding: 15px; background: #fff6e5;">
                <h3>📖 راهنمای استفاده</h3>
                <ul>
                    <li>✅ کد محصول را در متاباکس هر محصول وارد کنید</li>
                    <li>✅ کدهای معتبر مانند: <code>bast-darbast_</code> (رایگان), <code>felenj-geludar_</code>, <code>gap_</code></li>
                    <li>✅ از دکمه بروزرسانی برای دریافت قیمت استفاده کنید</li>
                    <li>✅ سیستم هر 30 دقیقه یکبار اجازه بروزرسانی می‌دهد</li>
                    <li>✅ سوابق قیمت در <code>product_price_list</code> ذخیره می‌شود</li>
                </ul>
            </div>
        </div>

        <script>
            jQuery(document).ready(function($) {
                $('#pps_bulk_update').on('click', function() {
                    $('#pps_bulk_loading').show();
                    $('#pps_bulk_results').html('');

                    $.ajax({
                        url: '<?php echo admin_url('admin-ajax.php'); ?>',
                        type: 'POST',
                        data: {
                            action: 'pps_bulk_update_prices',
                            nonce: '<?php echo wp_create_nonce("pps_bulk_update_prices"); ?>'
                        },
                        success: function(response) {
                            $('#pps_bulk_loading').hide();
                            if (response.success) {
                                $('#pps_bulk_results').html('<div class="notice notice-success"><p>' + response.data.message + '</p></div>');
                            } else {
                                $('#pps_bulk_results').html('<div class="notice notice-error"><p>' + response.data + '</p></div>');
                            }
                        },
                        error: function() {
                            $('#pps_bulk_loading').hide();
                            $('#pps_bulk_results').html('<div class="notice notice-error"><p>❌ خطا در ارتباط با سرور.</p></div>');
                        }
                    });
                });
            });
        </script>

        <style>
            .notice-success {
                background: #d4edda;
                border: 1px solid #c3e6cb;
                color: #155724;
                padding: 10px;
                margin-top: 10px;
            }

            .notice-error {
                background: #f8d7da;
                border: 1px solid #f5c6cb;
                color: #721c24;
                padding: 10px;
                margin-top: 10px;
            }

            .pps-run-history details {
                margin-bottom: 12px;
                border: 1px solid #ddd;
                border-radius: 4px;
                background: #fafafa;
            }

            .pps-run-history summary {
                cursor: pointer;
                padding: 10px 12px;
                font-weight: 600;
            }

            .pps-run-history .pps-run-body {
                padding: 0 12px 12px;
            }

            .pps-status-success { color: #1e7e34; font-weight: 600; }
            .pps-status-partial { color: #856404; font-weight: 600; }
            .pps-status-failed { color: #b52b27; font-weight: 600; }
            .pps-item-success { background: #edf7ed; }
            .pps-item-failed { background: #fdeaea; }
        </style>
<?php
    }

    public function render_api_section()
    {
        echo '<p>تنظیمات مربوط به API و توکن دسترسی</p>';
    }

    public function render_api_url_field()
    {
        $api_url = get_option('pps_api_url', 'https://ahan-price-api.spaindoh.workers.dev/');
        echo '<input type="url" name="pps_api_url" value="' . esc_attr($api_url) . '" class="regular-text" />';
        echo '<p class="description">آدرس پایه API را وارد کنید.</p>';
    }

    public function render_api_token_field()
    {
        $api_token = get_option('pps_api_token', '');
        echo '<input type="text" name="pps_api_token" value="' . esc_attr($api_token) . '" class="regular-text" placeholder="توکن API خود را وارد کنید" />';
        echo '<p class="description">⚠️ این توکن برای کدهای محصولی که با <code>bast-darbast_</code> شروع نمی‌شوند الزامی است.</p>';
    }

    public function render_post_types_field()
    {
        $selected_post_types = get_option('pps_post_types', array('product'));
        if (! is_array($selected_post_types)) {
            $selected_post_types = array('product');
        }

        $post_types = get_post_types(array('public' => true), 'objects');

        echo '<div style="max-height: 200px; overflow-y: auto; border: 1px solid #ddd; padding: 10px; background: #fff;">';
        foreach ($post_types as $post_type) {
            $checked = in_array($post_type->name, $selected_post_types) ? 'checked' : '';
            echo '<label style="display: block; margin-bottom: 5px;">';
            echo '<input type="checkbox" name="pps_post_types[]" value="' . esc_attr($post_type->name) . '" ' . $checked . ' /> ';
            echo esc_html($post_type->label) . ' <code>(' . esc_html($post_type->name) . ')</code>';
            echo '</label>';
        }
        echo '</div>';
        echo '<p class="description">انواع محتوایی که می‌خواهید متاباکس قیمت روی آن‌ها نمایش داده شود را انتخاب کنید.</p>';
    }

    public function sanitize_checkbox($value)
    {
        return $value === '1' ? '1' : '0';
    }

    public function sanitize_theme_fix_scope($value)
    {
        $allowed = array('configured_post_types', 'entire_frontend');

        return in_array($value, $allowed, true) ? $value : 'configured_post_types';
    }

    public function sanitize_price_display_mode($value)
    {
        $allowed = array('toman_from_rial', 'rial_as_stored');

        return in_array($value, $allowed, true) ? $value : 'toman_from_rial';
    }

    public function render_theme_section()
    {
        echo '<p>برای قالب کدشده: قیمت ذخیره‌شده (ریال API) را برای نمایش در سایت تبدیل کنید یا فقط برچسب HTML را عوض کنید.</p>';
    }

    public function render_price_display_mode_field()
    {
        $mode = pps_get_price_display_mode();
        $options = array(
            'toman_from_rial' => 'تومان برای قالب — عدد ÷ ۱۰ (مثلاً ۱٬۰۷۲٬۲۷۳ ریال → ۱۰۷٬۲۷۳ تومان)',
            'rial_as_stored'    => 'ریال همان‌طور که در API ذخیره شده',
        );

        echo '<select name="pps_price_display_mode">';
        foreach ($options as $value => $label) {
            echo '<option value="' . esc_attr($value) . '" ' . selected($mode, $value, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
        echo '<p class="description">در حالت اول، «تومان» روی قالب درست می‌ماند؛ فقط عدد برای نمایش کوچک‌تر می‌شود.</p>';
    }

    public function render_theme_currency_fix_field()
    {
        $enabled = get_option('pps_theme_currency_fix', '1');
        echo '<input type="hidden" name="pps_theme_currency_fix" value="0" />';
        echo '<label>';
        echo '<input type="checkbox" name="pps_theme_currency_fix" value="1" ' . checked($enabled, '1', false) . ' /> ';
        echo 'فعال — جایگزینی خودکار در صفحات انتخاب‌شده';
        echo '</label>';
        echo '<p class="description">فقط در حالت «ریال همان‌طور که ذخیره شده» لازم است. در حالت تومان (÷۱۰) غیرفعال بگذارید.</p>';
    }

    public function render_theme_fix_scope_field()
    {
        $scope = get_option('pps_theme_fix_scope', 'configured_post_types');
        $options = array(
            'configured_post_types' => 'فقط آرشیو و صفحه تکی انواع محتوای انتخاب‌شده (پیشنهادی)',
            'entire_frontend'       => 'کل سایت (همه صفحات عمومی)',
        );

        echo '<select name="pps_theme_fix_scope">';
        foreach ($options as $value => $label) {
            echo '<option value="' . esc_attr($value) . '" ' . selected($scope, $value, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
    }

    public function render_auto_update_field()
    {
        $interval = get_option('pps_auto_update_interval', 'twice_daily');
        $options = array(
            'hourly' => 'ساعتی',
            'twice_daily' => 'دو بار در روز',
            'daily' => 'روزانه',
            'weekly' => 'هفتگی'
        );

        echo '<select name="pps_auto_update_interval">';
        foreach ($options as $value => $label) {
            echo '<option value="' . $value . '" ' . selected($interval, $value, false) . '>' . $label . '</option>';
        }
        echo '</select>';
        echo '<p class="description">بازه زمانی بروزرسانی خودکار قیمت‌ها را انتخاب کنید.</p>';
    }

    public function render_update_run_history()
    {
        $runs = PPS_Update_History::get_runs(12);

        if (empty($runs)) {
            echo '<p style="color: #888;">هنوز اجرای خودکار یا دسته‌جمعی ثبت نشده است.</p>';
            return;
        }

        echo '<div class="pps-run-history">';

        foreach ($runs as $run) {
            $status = isset($run['overall_status']) ? $run['overall_status'] : 'partial';
            $status_class = 'pps-status-partial';
            if ($status === 'success') {
                $status_class = 'pps-status-success';
            } elseif ($status === 'failed' || $status === 'empty') {
                $status_class = 'pps-status-failed';
            }

            $started = isset($run['started_at']) ? $run['started_at'] : '---';
            if (function_exists('parsidate')) {
                $ts = strtotime($started);
                if ($ts) {
                    $started = parsidate('Y-m-d H:i:s', $ts, 'per');
                }
            }

            $summary_line = isset($run['overall_message']) ? $run['overall_message'] : '';
            $trigger_label = isset($run['trigger_label']) ? $run['trigger_label'] : '';
            $counts = isset($run['summary']) ? $run['summary'] : array();

            echo '<details>';
            echo '<summary><span class="' . esc_attr($status_class) . '">' . esc_html(strtoupper($status)) . '</span> ';
            echo esc_html($trigger_label) . ' — ' . esc_html($started);
            if (! empty($counts)) {
                echo ' <span style="color:#666;font-weight:normal;">(موفق: ' . intval($counts['success']) . ' / ناموفق: ' . intval($counts['failed']) . ')</span>';
            }
            echo '</summary>';
            echo '<div class="pps-run-body">';
            echo '<p>' . esc_html($summary_line) . '</p>';

            if (! empty($run['items']) && is_array($run['items'])) {
                echo '<table class="widefat striped" style="margin-top:8px;">';
                echo '<thead><tr>';
                echo '<th>محصول</th><th>کد</th><th>وضعیت</th><th>قبل</th><th>بعد</th><th>جزئیات</th>';
                echo '</tr></thead><tbody>';

                foreach ($run['items'] as $item) {
                    $ok = ! empty($item['success']);
                    $row_class = $ok ? 'pps-item-success' : 'pps-item-failed';
                    $title = isset($item['product_title']) ? $item['product_title'] : '---';
                    $pid = isset($item['product_id']) ? (int) $item['product_id'] : 0;
                    $code = isset($item['product_code']) ? $item['product_code'] : '---';
                    $before = isset($item['price_before']) && is_numeric($item['price_before']) ? number_format((float) $item['price_before']) : '---';
                    $after = isset($item['price_after']) && is_numeric($item['price_after']) ? number_format((float) $item['price_after']) : '---';
                    $msg = isset($item['message']) ? $item['message'] : '';
                    $http = isset($item['http_status']) && $item['http_status'] ? 'HTTP ' . (int) $item['http_status'] . ' — ' : '';

                    echo '<tr class="' . esc_attr($row_class) . '">';
                    if ($pid > 0) {
                        echo '<td><a href="' . esc_url(get_edit_post_link($pid)) . '" target="_blank">' . esc_html($title) . '</a></td>';
                    } else {
                        echo '<td>' . esc_html($title) . '</td>';
                    }
                    echo '<td><code>' . esc_html($code) . '</code></td>';
                    echo '<td>' . ($ok ? '✅ موفق' : '❌ ناموفق') . '</td>';
                    echo '<td>' . esc_html($before) . '</td>';
                    echo '<td>' . esc_html($after) . '</td>';
                    echo '<td style="max-width:320px;">' . esc_html($http . $msg) . '</td>';
                    echo '</tr>';
                }

                echo '</tbody></table>';
            }

            echo '</div></details>';
        }

        echo '</div>';
    }

    public function render_latest_updates()
    {
        $post_types = get_option('pps_post_types', array('product'));
        if (! is_array($post_types) || empty($post_types)) {
            $post_types = array('product');
        }

        $products = get_posts(array(
            'post_type' => $post_types,
            'meta_key' => '_pps_last_updated',
            'orderby' => 'meta_value',
            'order' => 'DESC',
            'posts_per_page' => 10,
            'meta_query' => array(
                array(
                    'key' => '_pps_product_code',
                    'compare' => 'EXISTS'
                )
            )
        ));

        if (empty($products)) {
            echo '<p style="color: #888;">هنوز هیچ بروزرسانی انجام نشده است.</p>';
            return;
        }

        echo '<table class="wp-list-table widefat fixed striped" style="margin-top: 10px;">';
        echo '<thead>';
        echo '<tr>';
        echo '<th style="width: 40%;">عنوان محصول</th>';
        echo '<th style="width: 15%;">کد محصول</th>';
        echo '<th style="width: 20%;">قیمت فعلی</th>';
        echo '<th style="width: 25%;">آخرین بروزرسانی</th>';
        echo '</tr>';
        echo '</thead>';
        echo '<tbody>';

        foreach ($products as $product) {
            $product_code = get_post_meta($product->ID, '_pps_product_code', true);
            $current_price = get_post_meta($product->ID, '_pps_current_price', true);
            $last_updated = get_post_meta($product->ID, '_pps_last_updated', true);

            $price_display = $current_price ? pps_format_price_with_unit( $current_price ) : '---';
            $date_display = $last_updated ? parsidate('Y-m-d H:i:s', strtotime($last_updated), 'per') : '---';

            echo '<tr>';
            echo '<td><a href="' . get_edit_post_link($product->ID) . '" target="_blank">' . esc_html($product->post_title) . '</a></td>';
            echo '<td><code>' . esc_html($product_code) . '</code></td>';
            echo '<td style="font-weight: bold; color: #0073aa;">' . $price_display . '</td>';
            echo '<td>' . $date_display . '</td>';
            echo '</tr>';
        }

        echo '</tbody>';
        echo '</table>';
    }
}
