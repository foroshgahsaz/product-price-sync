<?php
class PPS_Metabox
{

    public function __construct()
    {
        add_action('add_meta_boxes', array($this, 'add_meta_box'));
        add_action('save_post', array($this, 'save_meta_box'));
    }

    public function add_meta_box()
    {
        $post_types = get_option('pps_post_types', array('product'));
        if (! is_array($post_types) || empty($post_types)) {
            $post_types = array('product');
        }

        foreach ($post_types as $post_type) {
            add_meta_box(
                'pps_product_meta',
                '💰 اطلاعات قیمت محصول (API)',
                array($this, 'render_meta_box'),
                $post_type,
                'normal',
                'high'
            );
        }
    }

    public function render_meta_box($post)
    {
        $product_code = get_post_meta($post->ID, '_pps_product_code', true);
        $last_updated = get_post_meta($post->ID, '_pps_last_updated', true);
        $current_price = get_post_meta($post->ID, '_pps_current_price', true);
        $price_history = get_post_meta($post->ID, 'product_price_list', true);

        wp_nonce_field('pps_meta_box_nonce', 'pps_meta_box_nonce_field');

?>
        <div class="pps-metabox">
            <div style="background: #f0f8ff; padding: 10px; margin-bottom: 15px; border-right: 4px solid #0073aa;">
                <strong>📝 راهنما:</strong> کد محصول را وارد کنید (مثال: <code>bast-darbast_</code> رایگان، <code>felenj-geludar_</code> نیاز به توکن، <code>gap_</code> نیاز به توکن)
            </div>

            <p>
                <label for="pps_product_code"><strong>🆔 کد محصول:</strong></label>
                <input type="text" id="pps_product_code" name="pps_product_code" value="<?php echo esc_attr($product_code); ?>" style="width: 100%; margin-top: 5px;" placeholder="مثال: bast-darbast_" />
                <em style="color: #666; font-size: 12px;">کد محصول را از لیست کدهای معتبر وارد کنید</em>
            </p>

            <div style="display: flex; gap: 20px;">
                <div style="flex: 1;">
                    <p>
                        <label for="pps_current_price"><strong>💵 قیمت فعلی:</strong></label>
                        <span id="pps_current_price_display" style="font-size: 18px; color: #0073aa; font-weight: bold; display: block; margin-top: 5px;">
                            <?php echo $current_price ? esc_html( pps_format_price_with_unit( $current_price ) ) : '---'; ?>
                        </span>
                    </p>
                </div>

                <div style="flex: 1;">
                    <p>
                        <label for="pps_last_updated"><strong>🕒 آخرین بروزرسانی:</strong></label>
                        <span id="pps_last_updated_display" style="display: block; margin-top: 5px; color: #666;">

                            <?php echo $last_updated ? parsidate('Y-m-d H:i:s', strtotime($last_updated), 'per') : '---'; ?>

                        </span>
                    </p>
                </div>
            </div>

            <?php if (is_array($price_history) && !empty($price_history)) : ?>
                <div style="margin-top: 15px; padding: 10px; background: #f9f9f9; border: 1px solid #ddd;">
                    <strong>📊 تاریخچه قیمت (آخرین 5 مورد):</strong>
                    <ul style="margin: 10px 0; padding-right: 20px; max-height: 150px; overflow-y: auto;">
                        <?php
                        $recent_prices = array_slice(array_reverse($price_history), 0, 5);
                        foreach ($recent_prices as $item) :
                            $price = isset($item['price']) ? number_format($item['price']) : '---';
                            $date = isset($item['date']) ? parsidate('Y-m-d H:i:s', $item['date']) : '---';
                        ?>
                            <li><?php echo esc_html( $price ); ?> <?php echo esc_html( PPS_CURRENCY_LABEL ); ?> - <?php echo esc_html( $date ); ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <small style="color: #888;">تعداد کل سوابق: <?php echo count($price_history); ?></small>
                </div>
            <?php endif; ?>

            <p>
                <button type="button" id="pps_update_price_btn" class="button button-primary">
                    🔄 بروزرسانی قیمت
                </button>
                <span id="pps_loading" style="display: none; margin-right: 10px;">⏳ در حال بروزرسانی...</span>
                <span id="pps_message" style="display: none;"></span>
            </p>

            <?php if ($last_updated) : ?>
                <div style="margin-top: 10px; font-size: 12px; color: #888;">
                    ⏰ بروزرسانی بعدی پس از 30 دقیقه امکان‌پذیر است
                </div>
            <?php endif; ?>
        </div>

        <script>
            jQuery(document).ready(function($) {
                $('#pps_update_price_btn').on('click', function() {
                    var product_id = <?php echo $post->ID; ?>;
                    var product_code = $('#pps_product_code').val();
                    var nonce = '<?php echo wp_create_nonce("pps_update_price_" . $post->ID); ?>';

                    if (!product_code) {
                        alert('لطفاً کد محصول را وارد کنید.');
                        return;
                    }

                    $('#pps_loading').show();
                    $('#pps_message').hide().removeClass('success error');

                    $.ajax({
                        url: '<?php echo admin_url('admin-ajax.php'); ?>',
                        type: 'POST',
                        data: {
                            action: 'pps_update_product_price',
                            product_id: product_id,
                            nonce: nonce
                        },
                        success: function(response) {
                            $('#pps_loading').hide();

                            if (response.success) {
                                $('#pps_current_price_display').text(response.data.formatted_price + ' <?php echo esc_js( PPS_CURRENCY_LABEL ); ?>');
                                $('#pps_last_updated_display').text(response.data.last_updated);

                                $('#pps_message').html('✅ قیمت با موفقیت بروزرسانی شد.').addClass('success').show();

                                setTimeout(function() {
                                    location.reload();
                                }, 2000);
                            } else {
                                $('#pps_message').html('❌ ' + response.data).addClass('error').show();
                            }
                        },
                        error: function() {
                            $('#pps_loading').hide();
                            $('#pps_message').html('❌ خطا در ارتباط با سرور.').addClass('error').show();
                        }
                    });
                });
            });
        </script>

        <style>
            .pps-metabox p {
                margin-bottom: 15px;
            }

            .success {
                color: green;
                font-weight: bold;
            }

            .error {
                color: red;
                font-weight: bold;
            }
        </style>
<?php
    }

    public function save_meta_box($post_id)
    {
        if (! isset($_POST['pps_meta_box_nonce_field']) || ! wp_verify_nonce($_POST['pps_meta_box_nonce_field'], 'pps_meta_box_nonce')) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (! current_user_can('edit_post', $post_id)) {
            return;
        }

        if (isset($_POST['pps_product_code'])) {
            update_post_meta($post_id, '_pps_product_code', sanitize_text_field($_POST['pps_product_code']));
        }
    }
}
