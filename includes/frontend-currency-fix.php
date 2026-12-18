<?php

/**
 * Frontend price display for encoded themes (meta filter only — no full-page numeric replace).
 */
class PPS_Frontend_Currency_Fix
{
    private static $toman_needles = array(
        'تومان',
        'تـومان',
        ' Toman',
        'Toman',
    );

    public function __construct()
    {
        if (is_admin()) {
            return;
        }

        if (pps_frontend_uses_toman_display()) {
            add_filter('get_post_metadata', array($this, 'filter_price_post_meta'), 10, 4);
            add_filter('get_post_metadata', array($this, 'filter_price_history_post_meta'), 10, 4);
        }

        add_action('template_redirect', array($this, 'maybe_start_output_buffer'), 0);
        add_action('wp_footer', array($this, 'render_chart_unit_label'), 50);
    }

    public function should_apply_on_this_request()
    {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
            return false;
        }

        if (defined('REST_REQUEST') && REST_REQUEST) {
            return false;
        }

        $scope = get_option('pps_theme_fix_scope', 'configured_post_types');

        if ($scope === 'entire_frontend') {
            return true;
        }

        $post_types = get_option('pps_post_types', array('product'));
        if (! is_array($post_types) || empty($post_types)) {
            $post_types = array('product');
        }

        if (is_singular($post_types)) {
            return true;
        }

        if (is_post_type_archive($post_types)) {
            return true;
        }

        return false;
    }

    public function should_use_output_buffer()
    {
        if (! $this->should_apply_on_this_request()) {
            return false;
        }

        if (pps_frontend_uses_toman_display()) {
            return false;
        }

        return get_option('pps_theme_currency_fix', '1') === '1';
    }

    public function maybe_start_output_buffer()
    {
        if (! $this->should_use_output_buffer()) {
            return;
        }

        ob_start(array($this, 'filter_html_output'));
    }

    public function filter_html_output($html)
    {
        if (! is_string($html) || $html === '') {
            return $html;
        }

        return self::replace_toman_in_text($html);
    }

    public function filter_price_post_meta($check, $object_id, $meta_key, $single)
    {
        if ($meta_key !== '_pps_current_price' || ! pps_is_public_price_context()) {
            return $check;
        }

        if (null !== $check) {
            return $check;
        }

        remove_filter('get_post_metadata', array($this, 'filter_price_post_meta'), 10);

        $raw = get_post_meta($object_id, '_pps_current_price', true);

        add_filter('get_post_metadata', array($this, 'filter_price_post_meta'), 10, 4);

        if (! is_numeric($raw) || (float) $raw <= 0) {
            return $check;
        }

        $display = pps_amount_for_display($raw);

        return array((string) $display);
    }

    public function filter_price_history_post_meta($check, $object_id, $meta_key, $single)
    {
        if ($meta_key !== 'product_price_list' || ! pps_is_public_price_context()) {
            return $check;
        }

        if (null !== $check) {
            return $check;
        }

        remove_filter('get_post_metadata', array($this, 'filter_price_history_post_meta'), 10);

        $raw = get_post_meta($object_id, 'product_price_list', $single);

        add_filter('get_post_metadata', array($this, 'filter_price_history_post_meta'), 10, 4);

        if (! is_array($raw) || empty($raw)) {
            return $check;
        }

        $transformed = array();

        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }

            $row = $item;

            if (isset($item['price']) && is_numeric($item['price'])) {
                $display = pps_amount_for_display($item['price']);
                if ($display !== null) {
                    $row['price'] = (int) $display;
                }
            }

            $transformed[] = $row;
        }

        return array($transformed);
    }

    public static function replace_toman_in_text($text)
    {
        return str_replace(self::$toman_needles, PPS_CURRENCY_LABEL, $text);
    }

    public function render_chart_unit_label()
    {
        if (! $this->should_apply_on_this_request() || ! is_singular()) {
            return;
        }

        if (! pps_chart_unit_label_enabled()) {
            return;
        }

        $unit = pps_get_chart_axis_unit_label();
        ?>
        <style>
            .pps-chart-unit-label {
                display: block;
                text-align: right;
                font-size: 13px;
                font-weight: 600;
                color: #555;
                margin: 0 0 8px 0;
                line-height: 1.4;
            }
        </style>
        <script>
        (function () {
            var unit = <?php echo wp_json_encode($unit, JSON_UNESCAPED_UNICODE); ?>;

            function injectLabel(canvas) {
                if (!canvas || !canvas.parentElement) {
                    return;
                }

                var box = canvas.parentElement;
                if (box.querySelector('.pps-chart-unit-label')) {
                    return;
                }

                var label = document.createElement('div');
                label.className = 'pps-chart-unit-label';
                label.textContent = 'واحد محور عمودی نمودار: ' + unit;
                box.insertBefore(label, canvas);
            }

            function run() {
                document.querySelectorAll('canvas').forEach(function (canvas) {
                    if (canvas.width >= 200 && canvas.height >= 120) {
                        injectLabel(canvas);
                    }
                });
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', run);
            } else {
                run();
            }

            setTimeout(run, 1500);
        })();
        </script>
        <?php
    }
}