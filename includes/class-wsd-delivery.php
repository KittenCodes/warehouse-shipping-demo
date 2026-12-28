<?php
defined( 'ABSPATH' ) || exit;

final class WSD_Delivery {
	public static function now(): DateTimeImmutable { return new DateTimeImmutable( 'now', new DateTimeZone( 'Europe/London' ) ); }
	public static function earliest( array $s, ?DateTimeImmutable $now = null ): DateTimeImmutable {
		$date = WSD_Working_Days::dispatch_date( $now ?? self::now(), $s['cutoff'] );
		for ( $i = 0; $i < (int) $s['standard_days']; $i++ ) { $date = WSD_Working_Days::next_working_day( $date ); }
		return $date;
	}
	public static function valid_standard_date( string $value, array $s ): bool {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, new DateTimeZone( 'Europe/London' ) );
		return $date && $date->format( 'Y-m-d' ) === $value && WSD_Working_Days::is_working_day( $date ) && $date >= self::earliest( $s ) && $date <= self::now()->setTime( 0, 0 )->modify( '+' . (int) $s['date_horizon'] . ' days' );
	}
	public static function date( string $service, array $s ): DateTimeImmutable {
		$now = self::now();
		if ( 'next' === $service ) { return WSD_Working_Days::next_day_delivery_date( $now, $s['cutoff'] ); }
		if ( 'saturday' === $service ) {
			$earliest = WSD_Working_Days::next_day_delivery_date( $now, $s['cutoff'] );
			while ( 6 !== (int) $earliest->format( 'N' ) || in_array( $earliest->format( 'Y-m-d' ), WSD_Working_Days::bank_holidays(), true ) ) { $earliest = $earliest->modify( '+1 day' ); }
			return $earliest;
		}
		$chosen = WC()->session ? (string) WC()->session->get( 'wsd_delivery_date', '' ) : '';
		return self::valid_standard_date( $chosen, $s ) ? new DateTimeImmutable( $chosen, new DateTimeZone( 'Europe/London' ) ) : self::earliest( $s );
	}
	public static function capture_date( string $posted ): void {
		parse_str( $posted, $data );
		$value = sanitize_text_field( $data['wsd_delivery_date'] ?? '' );
		if ( WC()->session ) { WC()->session->set( 'wsd_delivery_date', $value ); }
		// Shipping hashes include the chosen date and current dispatch day via package data.
	}
	/** Include rate inputs in WooCommerce's package hash so cached rates expire on a change. */
	public static function package_context( array $packages ): array {
		foreach ( $packages as &$package ) {
			if ( ! self::uses_demo_zone( $package ) ) { continue; }
			// WooCommerce can omit a virtually shipped bundle parent from its package.
			foreach ( $package['contents'] as $item ) {
				$parent_key = $item['bundled_by'] ?? '';
				if ( $parent_key && ! isset( $package['contents'][$parent_key] ) && WC()->cart ) {
					$cart = WC()->cart->get_cart();
					if ( isset( $cart[$parent_key] ) ) { $package['contents'][$parent_key] = $cart[$parent_key]; }
				}
			}
			if ( WC()->cart ) {
				foreach ( WC()->cart->get_cart() as $key => $item ) {
					$parent_key = $item['bundled_by'] ?? '';
					if ( $parent_key && isset( $package['contents'][$parent_key] ) ) { $package['contents'][$key] = $item; }
				}
			}
			$package['wsd_date'] = WC()->session ? WC()->session->get( 'wsd_delivery_date', '' ) : '';
			$package['wsd_dispatch'] = WSD_Working_Days::dispatch_date( self::now(), WSD_Settings::get()['cutoff'] )->format( 'Y-m-d' );
			$package['wsd_settings'] = md5( wp_json_encode( WSD_Settings::get() ) );
			foreach ( $package['contents'] as &$item ) {
				$p = $item['data'];
				$item['wsd_shipping_data'] = array( $p->get_shipping_class(), $p->get_weight(), WSD_Shipping_Calculator::maximum( $p ), WSD_Shipping_Calculator::parcel_maximum( $p ) );
			}
			unset( $item );
		}
		unset( $package );
		return $packages;
	}
	/** Restore bundle lines only in zones where the demo is enabled. */
	private static function uses_demo_zone( array $package ): bool {
		$zone = WC_Shipping_Zones::get_zone_matching_package( $package );
		foreach ( $zone->get_shipping_methods( true ) as $method ) {
			if ( 'wsd_pallet_shipping' === $method->id ) { return true; }
		}
		return false;
	}
	public static function has_demo_rates(): bool {
		if ( ! WC()->cart ) { return false; }
		foreach ( WC()->cart->get_shipping_packages() as $package ) {
			if ( self::uses_demo_zone( $package ) ) { return true; }
		}
		return false;
	}
	public static function field(): void {
		if ( ! self::has_demo_rates() ) { return; }
		$s = WSD_Settings::get();
		$chosen = WC()->session ? WC()->session->get( 'wsd_delivery_date', '' ) : '';
		echo '<p class="form-row form-row-wide"><label for="wsd-delivery-date">Preferred standard delivery date</label>';
		printf( '<input type="date" id="wsd-delivery-date" name="wsd_delivery_date" min="%s" max="%s" value="%s">', esc_attr( self::earliest( $s )->format( 'Y-m-d' ) ), esc_attr( self::now()->modify( '+' . (int) $s['date_horizon'] . ' days' )->format( 'Y-m-d' ) ), esc_attr( $chosen ) );
		echo '<small>Optional. Weekdays only, excluding bank holidays. Applies to standard delivery; next-day and Saturday dates are shown beside the shipping option.</small></p>';
	}
	public static function validate(): void {
		$value = sanitize_text_field( wp_unslash( $_POST['wsd_delivery_date'] ?? '' ) );
		$chosen = WC()->session ? WC()->session->get( 'chosen_shipping_methods', array() ) : array();
		$standard = false;
		foreach ( $chosen as $rate ) { if ( str_starts_with( $rate, 'wsd_pallet_shipping:' ) && str_contains( $rate, ':standard_' ) ) { $standard = true; } }
		if ( $standard && '' !== $value && ! self::valid_standard_date( $value, WSD_Settings::get() ) ) { wc_add_notice( 'Please choose an available weekday for standard delivery.', 'error' ); }
		if ( WC()->session ) { WC()->session->set( 'wsd_delivery_date', $value ); }
	}
	public static function assets(): void {
		if ( is_admin() || ( ! is_cart() && ! is_checkout() ) ) { return; }
		wp_enqueue_script( 'wsd-shipping', plugins_url( 'assets/shipping.js', WSD_SHIPPING_FILE ), array( 'jquery', 'wc-cart-fragments' ), '1.0.0', true );
		wp_localize_script( 'wsd-shipping', 'wsdShipping', array( 'url' => WC_AJAX::get_endpoint( 'wsd_clock' ) ) );
	}
	public static function clock(): void {
		$s = WSD_Settings::get();
		$now = self::now();
		$deferred = WSD_Working_Days::dispatch_is_deferred( $now, $s['cutoff'] );
		$cutoff = new DateTimeImmutable( $now->format( 'Y-m-d' ) . ' ' . $s['cutoff'], $now->getTimezone() );
		wp_send_json( array(
			'active' => WC()->cart && ! WC()->cart->is_empty() && self::has_demo_rates(),
			'remaining' => $deferred ? 0 : max( 0, $cutoff->getTimestamp() - $now->getTimestamp() ),
			'message' => 'The next-day cutoff has passed or dispatch is closed. Earliest next-day service delivery: ' . WSD_Working_Days::next_day_delivery_date( $now, $s['cutoff'] )->format( 'D j M Y' ) . '.',
		) );
	}
}
