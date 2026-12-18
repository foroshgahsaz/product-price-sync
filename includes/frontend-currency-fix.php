<?php

/**
 * Replace hardcoded «تومان» in encoded theme output with the plugin currency label.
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

        if (get_option('pps_theme_currency_fix', '1') !== '1') {
            return;
        }

        add_filter('gettext', array($this, 'filter_gettext'), 20, 3);
        add_filter('gettext_with_context', array($this, 'filter_gettext_with_context'), 20, 4);
        add_action('template_redirect', array($this, 'maybe_start_output_buffer'), 0);
        add_action('wp_enqueue_scripts', array($this, 'enqueue_dom_fallback'));
    }

  /**
     * Whether currency replacement should run on this request.
     */
    public function should_apply_fix()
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

    public function maybe_start_output_buffer()
    {
        if (! $this->should_apply_fix()) {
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

    public function filter_gettext($translation, $text, $domain)
    {
        if (! $this->should_apply_fix()) {
            return $translation;
        }

        return self::replace_toman_in_text($translation);
    }

    public function filter_gettext_with_context($translation, $text, $context, $domain)
    {
        if (! $this->should_apply_fix()) {
            return $translation;
        }

        return self::replace_toman_in_text($translation);
    }

    /**
     * @param string $text
     * @return string
     */
    public static function replace_toman_in_text($text)
    {
        $rial = PPS_CURRENCY_LABEL;

        return str_replace(self::$toman_needles, $rial, $text);
    }

    public function enqueue_dom_fallback()
    {
        if (! $this->should_apply_fix()) {
            return;
        }

        wp_register_script('pps-currency-fix', false, array(), '1.2.2', true);
        wp_enqueue_script('pps-currency-fix');

        $label_json = wp_json_encode(PPS_CURRENCY_LABEL, JSON_UNESCAPED_UNICODE);
        $script = <<<JS
(function () {
    var label = {$label_json};
    var needles = ['تومان', 'تـومان', ' Toman', 'Toman'];

    function replaceInText(value) {
        if (!value || (value.indexOf('تومان') === -1 && value.indexOf('Toman') === -1)) {
            return value;
        }
        var out = value;
        for (var i = 0; i < needles.length; i++) {
            out = out.split(needles[i]).join(label);
        }
        return out;
    }

    function walk(root) {
        if (!root) {
            return;
        }
        var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, null);
        var node;
        while ((node = walker.nextNode())) {
            var next = replaceInText(node.nodeValue);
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