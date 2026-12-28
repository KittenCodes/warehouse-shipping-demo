<?php
defined( 'ABSPATH' ) || exit;

final class WSD_Plugin {
	public static function init(): void {
		WSD_Working_Days::init();
		add_filter( 'woocommerce_cart_shipping_method_full_label', array( __CLASS__, 'shipping_label' ), 10, 2 );
		add_filter( 'woocommerce_shipping_methods', static function ( $methods ) { $methods['wsd_pallet_shipping'] = 'WSD_Shipping_Method'; return $methods; } );
		add_action( 'admin_menu', array( 'WSD_Settings', 'menu' ) );
		add_action( 'admin_init', array( 'WSD_Settings', 'register' ) );
		add_filter( 'option_page_capability_wsd_demo_shipping', static fn() => 'manage_woocommerce' );
		add_action( 'admin_init', array( __CLASS__, 'classes' ) );
		add_action( 'woocommerce_product_options_shipping', array( __CLASS__, 'product_field' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'product_assets' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product' ) );
		add_action( 'woocommerce_variation_options_dimensions', array( __CLASS__, 'variation_field' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'save_variation' ), 10, 2 );
		add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'surcharge' ) );
		add_action( 'woocommerce_checkout_update_order_review', array( 'WSD_Delivery', 'capture_date' ) );
		add_filter( 'woocommerce_cart_shipping_packages', array( 'WSD_Delivery', 'package_context' ) );
		add_action( 'woocommerce_review_order_before_payment', array( 'WSD_Delivery', 'field' ) );
		add_action( 'woocommerce_checkout_process', array( 'WSD_Delivery', 'validate' ) );
		add_action( 'wp_enqueue_scripts', array( 'WSD_Delivery', 'assets' ) );
		add_action( 'wc_ajax_wsd_clock', array( 'WSD_Delivery', 'clock' ) );
	}
	public static function shipping_label( $label, $method ): string {
		if ( 'wsd_pallet_shipping' !== $method->get_method_id() ) { return $label; }
		return preg_replace( '/^([^:]+): /', '$1:<br>', $label, 1 );
	}
	/** Register only the demo's own classes; leave existing shipping classes alone. */
	public static function classes(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || 1 === (int) get_option( 'wsd_demo_classes_created' ) ) { return; }
		foreach ( array( 'wsd-small-shareable' => 'Demo: small shareable parcel', 'wsd-medium-shareable' => 'Demo: medium shareable parcel', 'wsd-standard-pallet' => 'Demo: standard pallet', 'wsd-dedicated-pallet' => 'Demo: dedicated pallet', 'wsd-long-freight' => 'Demo: long freight', 'wsd-small-crossover' => 'Demo: small parcel or pallet', 'wsd-medium-crossover' => 'Demo: medium parcel or pallet' ) as $slug => $name ) {
			$term = term_exists( $slug, 'product_shipping_class' );
			if ( ! $term ) {
				$result = wp_insert_term( $name, 'product_shipping_class', array( 'slug' => $slug ) );
				if ( is_wp_error( $result ) ) { return; }
			}
		}
		update_option( 'wsd_demo_classes_created', 1 );
	}
	/** Per-product limits are optional; blank values inherit the weight-based defaults. */
	public static function product_field(): void {
		woocommerce_wp_text_input( array( 'id' => '_wsd_max_per_pallet', 'wrapper_class' => 'wsd-shipping-maximum', 'label' => 'Maximum items per pallet', 'type' => 'number', 'custom_attributes' => array( 'min' => 1, 'step' => 1 ), 'description' => 'Enter how many of this product can safely fit on one pallet. Leave blank to calculate this using the product weight.' ) );
		woocommerce_wp_text_input( array( 'id' => '_wsd_parcel_maximum', 'wrapper_class' => 'wsd-parcel-maximum', 'label' => 'Maximum parcel quantity', 'type' => 'number', 'custom_attributes' => array( 'min' => 1, 'step' => 1 ), 'description' => 'An order above this quantity moves to pallet delivery. Leave blank to use the parcel weight limit.' ) );
	}
	public static function product_assets(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->post_type || 'post' !== $screen->base ) { return; }
		$classes = array();
		foreach ( array( 'wsd-standard-pallet', 'wsd-long-freight', 'wsd-small-crossover', 'wsd-medium-crossover' ) as $slug ) {
			$term = get_term_by( 'slug', $slug, 'product_shipping_class' );
			if ( $term ) { $classes[$slug] = (string) $term->term_id; }
		}
		wp_enqueue_script( 'wsd-product-shipping', plugins_url( 'assets/product-shipping.js', WSD_SHIPPING_FILE ), array( 'jquery' ), '1.0.0', true );
		wp_localize_script( 'wsd-product-shipping', 'wsdProductShipping', $classes );
	}
	public static function save_product( WC_Product $product ): void {
		foreach ( array( '_wsd_max_per_pallet', '_wsd_parcel_maximum' ) as $key ) {
			if ( isset( $_POST[$key] ) ) {
				$value = wp_unslash( $_POST[$key] );
				$product->update_meta_data( $key, '' === $value ? '' : max( 1, absint( $value ) ) );
			}
		}
	}
	public static function variation_field( $loop, $data, $variation ): void {
		woocommerce_wp_text_input( array( 'id' => 'wsd_max_' . $loop, 'wrapper_class' => 'wsd-shipping-maximum', 'name' => 'wsd_variation_max[' . $loop . ']', 'value' => get_post_meta( $variation->ID, '_wsd_max_per_pallet', true ), 'label' => 'Maximum items per pallet', 'type' => 'number', 'custom_attributes' => array( 'min' => 1, 'step' => 1 ), 'description' => 'Enter how many of this variation can safely fit on one pallet. Leave blank to use the main product’s setting.' ) );
		woocommerce_wp_text_input( array( 'id' => 'wsd_parcel_max_' . $loop, 'wrapper_class' => 'wsd-parcel-maximum', 'name' => 'wsd_variation_parcel_max[' . $loop . ']', 'value' => get_post_meta( $variation->ID, '_wsd_parcel_maximum', true ), 'label' => 'Maximum parcel quantity', 'type' => 'number', 'custom_attributes' => array( 'min' => 1, 'step' => 1 ), 'description' => 'Leave blank to inherit the main product’s setting.' ) );
	}
	public static function save_variation( $id, $loop ): void {
		$p = wc_get_product( $id );
		if ( ! $p ) { return; }
		foreach ( array( '_wsd_max_per_pallet' => 'wsd_variation_max', '_wsd_parcel_maximum' => 'wsd_variation_parcel_max' ) as $key => $field ) {
			if ( isset( $_POST[$field][$loop] ) ) {
				$value = wp_unslash( $_POST[$field][$loop] );
				$p->update_meta_data( $key, '' === $value ? '' : max( 1, absint( $value ) ) );
			}
		}
		$p->save();
	}
	public static function surcharge( WC_Cart $cart ): void {
		if ( is_admin() && ! wp_doing_ajax() ) { return; }
		$s = WSD_Settings::get();
		if ( $s['product_percent'] > 0 && WSD_Delivery::has_demo_rates() ) { $cart->add_fee( 'Product surcharge', $cart->get_cart_contents_total() * $s['product_percent'] / 100, true ); }
	}
}
