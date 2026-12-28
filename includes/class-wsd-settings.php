<?php
defined( 'ABSPATH' ) || exit;

final class WSD_Settings {
	/** Example tariffs and packing limits, editable in WooCommerce. */
	public static function fields(): array {
		return array(
			'standard_rate' => array( 'Standard pallet (£)', 45, 'Price for each ordinary, kit or dedicated pallet using standard delivery.' ),
			'next_rate' => array( 'Next-day pallet (£)', 60, 'Price for each pallet using next-day delivery. The cutoff determines the actual delivery date.' ),
			'small_rate' => array( 'Small parcel (£)', 8, 'Price for each parcel weighing up to the small parcel weight limit.' ),
			'medium_rate' => array( 'Medium parcel (£)', 14, 'Price for each parcel above the small limit and up to the medium limit.' ),
			'long_rate' => array( 'Extra-long shipment (£)', 35, 'Price for each group of one extra-long product, using its maximum-per-shipment quantity. Different products are grouped separately.' ),
			'haulage_percent' => array( 'Haulage surcharge (%)', 0, 'Percentage added to all delivery charges, including timed and Saturday additions. Enter 10 for 10%. £100 delivery becomes £110.' ),
			'product_percent' => array( 'Product surcharge (%)', 0, 'Percentage added to product totals after discounts and before VAT. Excludes delivery. Enter 3 for 3%. Zero disables it.' ),
			'by10_rate' => array( 'By 10am additional charge (£)', 20, 'Charged once per order, then included in the haulage calculation.' ),
			'by10_enabled' => array( 'Offer delivery by 10am', 'yes', 'Offers a timed option for standard and next-day pallet deliveries.', 'checkbox' ),
			'by12_rate' => array( 'By 12pm additional charge (£)', 12, 'Charged once per order, then included in the haulage calculation.' ),
			'by12_enabled' => array( 'Offer delivery by 12pm', 'yes', 'Offers a timed option for standard and next-day pallet deliveries.', 'checkbox' ),
			'saturday_rate' => array( 'Saturday additional charge (£)', 30, 'Added once per order to standard pallet delivery, then included in haulage. Available only when the whole shipment uses pallets.' ),
			'saturday_enabled' => array( 'Offer Saturday delivery', 'yes', 'Offers the next eligible Saturday, allowing a working day for transit after dispatch.', 'checkbox' ),
			'kit_capacity' => array( 'Kits per pallet', 4, 'Bundle products share kit pallets. Selected bundled extras are included and do not create separate shipments.' ),
			'kit_weight' => array( 'Fallback complete kit weight (kg)', 120, 'Used when a bundle has neither usable child shipping lines nor a recorded weight.' ),
			'max_kits' => array( 'Maximum kits per online order', 40, 'Orders above this quantity require an office quote.' ),
			'pallet_weight' => array( 'Ordinary pallet capacity (kg)', 600, 'Used for standard pallet products with no maximum quantity. A product maximum quantity replaces this capacity calculation.' ),
			'share_weight' => array( 'Additional sharing allowance (kg per pallet)', 60, 'Combined Small and Medium items that can share each ordinary or kit pallet. Combined weight must also fit within the sharing weight ceiling.' ),
			'share_ceiling' => array( 'Sharing weight ceiling (kg)', 600, 'Small and Medium additions cannot bring an eligible pallet above this recorded weight. Dedicated and extra-long shipments never accept additions.' ),
			'medium_share_count' => array( 'Medium items sharing each pallet', 3, 'Maximum Medium units on each eligible pallet. The sharing weight allowance also applies. Remaining units use parcel delivery.' ),
			'small_weight' => array( 'Small parcel limit (kg)', 12, 'A separately packed parcel up to this weight costs the Small parcel price.' ),
			'medium_weight' => array( 'Medium parcel limit (kg)', 24, 'Largest permitted parcel. Individual items cannot be split; heavier parcel-class items require a quote.' ),
			'standard_days' => array( 'Standard delivery lead time (working days)', 2, 'Earliest standard date is this many working days after eligible dispatch. Customers can choose a later weekday.' ),
			'date_horizon' => array( 'Delivery date booking window (days)', 45, 'Customers can choose a standard delivery date up to this many calendar days ahead.' ),
			'cutoff' => array( 'Dispatch cutoff (London time)', '15:00', '24-hour time. At or after this time dispatch moves to the next working day. Weekends and England/Wales bank holidays are excluded.', 'time' ),
			'excluded_prefixes' => array( 'Postcodes requiring a quote', '', 'Comma-separated postcode prefixes outside the delivery area. Other countries also require a quote.', 'text' ),
		);
	}

	public static function defaults(): array {
		return array_map( static fn( $field ) => $field[1], self::fields() );
	}

	public static function get(): array {
		return array_merge( self::defaults(), (array) get_option( 'wsd_demo_settings', array() ) );
	}

	/** Normalise values before saving; capacities must stay positive. */
	public static function sanitise( $input ): array {
		$output = array();
		foreach ( self::fields() as $key => $field ) {
			$type = $field[3] ?? 'number';
			$value = $input[$key] ?? $field[1];
			if ( 'checkbox' === $type ) {
				$output[$key] = isset( $input[$key] ) && 'yes' === $input[$key] ? 'yes' : 'no';
			} elseif ( 'time' === $type ) {
				$output[$key] = preg_match( '/^([01][0-9]|2[0-3]):[0-5][0-9]$/', (string) $value ) ? $value : '15:00';
			} elseif ( 'text' === $type ) {
				$output[$key] = sanitize_text_field( $value );
			} else {
				$output[$key] = max( 0, (float) $value );
			}
		}
		foreach ( array( 'kit_capacity', 'max_kits', 'standard_days', 'date_horizon' ) as $key ) {
			$output[$key] = max( 1, (int) $output[$key] );
		}
		foreach ( array( 'kit_weight', 'pallet_weight', 'share_ceiling', 'small_weight', 'medium_weight' ) as $key ) {
			$output[$key] = max( 0.01, $output[$key] );
		}
		$output['medium_weight'] = max( $output['small_weight'], $output['medium_weight'] );
		$output['date_horizon'] = max( $output['date_horizon'], $output['standard_days'] * 2 + 14 );
		return $output;
	}

	public static function register(): void {
		register_setting( 'wsd_demo_shipping', 'wsd_demo_settings', array( 'sanitize_callback' => array( __CLASS__, 'sanitise' ) ) );
	}

	public static function menu(): void {
		add_submenu_page( 'woocommerce', 'Warehouse shipping demo', 'Warehouse shipping demo', 'manage_woocommerce', 'wsd-shipping', array( __CLASS__, 'screen' ) );
	}

	public static function screen(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { return; }
		$settings = self::get();
		echo '<div class="wrap"><h1>Warehouse shipping demo</h1>';
		echo '<form method="post" action="options.php">';
		settings_fields( 'wsd_demo_shipping' );
		echo '<table class="form-table">';
		foreach ( self::fields() as $key => $field ) {
			$type = $field[3] ?? 'number';
			echo '<tr><th><label for="wsd-' . esc_attr( $key ) . '">' . esc_html( $field[0] ) . '</label></th><td>';
			printf( '<input id="wsd-%1$s" name="wsd_demo_settings[%1$s]" type="%2$s" value="%3$s" %4$s %5$s>',
				esc_attr( $key ), esc_attr( $type ), esc_attr( 'checkbox' === $type ? 'yes' : $settings[$key] ),
				'checkbox' === $type ? checked( $settings[$key], 'yes', false ) : '',
				'number' === $type ? 'min="0" step="0.01"' : '' );
			echo '<p class="description">' . esc_html( $field[2] ) . '</p></td></tr>';
		}
		echo '</table>';
		submit_button();
		echo '</form></div>';
	}
}
