<?php

/**
 * Frontend price display for encoded themes (÷10 toman + optional label fix).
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
        }

        add_action('template_redirect', array($this, 'maybe_start_output_buffer'), 0);
        add_action('wp_enqueue_scripts', array($this, 'enqueue_dom_fallback'));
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
            return true;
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

        if (pps_frontend_uses_toman_display()) {
            $html = $this->replace_stored_prices_in_html($html);
        } elseif (get_option('pps_theme_currency_fix', '1') === '1') {
            $html = self::replace_toman_in_text($html);
        }

        return $html;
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

    /**
     * Replace formatted stored amounts with display amounts (singular + loops on archives).
     *
     * @param string $html
     * @return string
     */
    public function replace_stored_prices_in_html($html)
    {
        if (is_singular()) {
            $post_id = get_queried_object_id();
            $stored = pps_get_stored_price_raw($post_id);
            if ($stored !== null && is_numeric($stored) && (float) $stored > 0) {
                $html = self::apply_price_string_replacements($html, (float) $stored);
            }

            return $html;
        }

        $post_types = get_option('pps_post_types', array('product'));
        if (! is_array($post_types) || empty($post_types)) {
            return $html;
        }

        if (! is_post_type_archive($post_types)) {
            return $html;
        }

        global $wp_query;
        if (empty($wp_query->posts)) {
            return $html;
        }

        foreach ($wp_query->posts as $post) {
            $stored = pps_get_stored_price_raw($post->ID);
            if ($stored !== null && is_numeric($stored) && (float) $stored > 0) {
                $html = self::apply_price_string_replacements($html, (float) $stored);
            }
        }

        return $html;
    }

    /**
     * @param string $html
     * @param float  $stored
     * @return string
     */
    public static function apply_price_string_replacements($html, $stored)
    {
        $pairs = self::build_price_replacement_pairs($stored);
        if (empty($pairs)) {
            return $html;
        }

        return str_replace(array_keys($pairs), array_values($pairs), $html);
    }

    /**
     * @param float $stored
     * @return array<string, string>
     */
    public static function build_price_replacement_pairs($stored)
    {
        $display = pps_amount_for_display($stored);
        if ($display === null) {
            return array();
        }

        $stored_int = (int) floor((float) $stored);
        $display_int = (int) $display;

        $candidates = array(
            array($stored_int, $display_int),
            array((float) $stored, $display),
        );

        $pairs = array();

        foreach ($candidates as $item) {
            list($from, $to) = $item;
            $pairs[number_format((float) $from)] = number_format((float) $to);
            $pairs[self::to_persian_digits(number_format((float) $from))] = self::to_persian_digits(number_format((float) $to));
            if (is_int($from) || $from === $stored_int) {
                $pairs[(string) (int) $from] = (string) (int) $to;
                $pairs[self::to_persian_digits((string) (int) $from)] = self::to_persian_digits((string) (int) $to);
            }
        }

        return $pairs;
    }

    public static function to_persian_digits($value)
    {
        $english = array('0', '1', '2', '3', '4', '5', '6', '7', '8', '9');
        $persian = array('۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹');

        return str_replace($english, $persian, (string) $value);
    }

    public static function replace_toman_in_text($text)
    {
        return str_replace(self::$toman_needles, PPS_CURRENCY_LABEL, $text);
    }

    public function enqueue_dom_fallback()
    {
        if (! $this->should_apply_on_this_request()) {
            return;
        }

        if (! pps_frontend_uses_toman_display() && get_option('pps_theme_currency_fix', '1') !== '1') {
            return;
        }

        wp_register_script('pps-currency-fix', false, array(), '1.2.3', true);
        wp_enqueue_script('pps-currency-fix');

        $pairs = array();
        if (is_singular()) {
            $stored = pps_get_stored_price_raw(get_queried_object_id());
            if ($stored !== null && is_numeric($stored) && (float) $stored > 0) {
                $pairs = self::build_price_replacement_pairs((float) $stored);
            }
        }

        $pairs_json = wp_json_encode($pairs, JSON_UNESCAPED_UNICODE);
        $replace_toman = (! pps_frontend_uses_toman_display() && get_option('pps_theme_currency_fix', '1') === '1');
        $rial_json = wp_json_encode(PPS_CURRENCY_LABEL, JSON_UNESCAPED_UNICODE);

        $script = <<<JS
(function () {
    var pairs = {$pairs_json};
    var replaceToman = {$replace_toman};
    var rialLabel = {$rial_json};
    var needles = ['تومان', 'تـومان', ' Toman', 'Toman'];

    function applyPairs(text) {
        var out = text;
        for (var from in pairs) {
            if (Object.prototype.hasOwnProperty.call(pairs, from) && out.indexOf(from) !== -1) {
                out = out.split(from).join(pairs[from]);
            }
        }
        return out;
    }

    function applyTomanLabel(text) {
        if (!replaceToman) {
            return text;
        }
        var out = text;
        for (var i = 0; i < needles.length; i++) {
            if (out.indexOf(needles[i]) !== -1) {
                out = out.split(needles[i]).join(rialLabel);
            }
        }
        return out;
    }

    function fixText(value) {
        if (!value) {
            return value;
        }
        var out = applyPairs(value);
        out = applyTomanLabel(out);
        return out;
    }

    function walk(root) {
        if (!root) {
            return;
        }
        var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, null);
        var node;
        while ((node = walker.nextNode())) {
            var next = fixText(node.nodeValue);
            if (next !== node.nodeValue) {
                node.nodeValue = next;
            }
        }
    }

    function run() {
        walk(document.body);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', run);
    } else {
        run();
    }

    if (typeof MutationObserver !== 'undefined' && document.body) {
        var scheduled = false;
        var observer = new MutationObserver(function () {
            if (scheduled) {
                return;
            }
            scheduled = true;
            requestAnimationFrame(function () {
                scheduled = false;
                walk(document.body);
            });
        });
        observer.observe(document.body, { childList: true, subtree: true, characterData: true });
    }
})();
JS;

        wp_add_inline_script('pps-currency-fix', $script);
    }
}