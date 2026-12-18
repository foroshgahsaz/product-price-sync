<?php
class PPS_Shortcode {
    
    public function __construct() {
        add_shortcode( 'product_price', array( $this, 'render_product_price' ) );
    }
    
    public function render_product_price( $atts ) {
        $atts = shortcode_atts( array(
            'id' => get_the_ID(),
        ), $atts );
        
        $product_id = intval( $atts['id'] );
        $price = get_post_meta( $product_id, '_pps_current_price', true );
        
        if ( empty( $price ) ) {
            return '<span class="pps-price not-available">قیمت موجود نیست</span>';
        }
        
        $formatted_price = pps_format_price_with_unit( $price, 'frontend' );
        $last_updated = get_post_meta( $product_id, '_pps_last_updated', true );
        
        $output = '<div class="pps-price-display">';
        $output .= '<span class="price">' . $formatted_price . '</span>';
        if ( $last_updated ) {
            $output .= '<span class="last-updated">(آخرین بروزرسانی: ' . $last_updated . ')</span>';
        }
        $output .= '</div>';
        
        return $output;
    }
}