<?php
defined( 'ABSPATH' ) || exit;

final class WSD_Shipping_Calculator {
	public static function weight( WC_Product $p ): float {
		$weight = $p->get_weight();
		// Product Bundles clears weights on children shipped inside their parent.
		if ( '' === $weight && function_exists( 'WC_PB' ) ) {
			$weight = WC_PB()->product_data->get( $p, 'bundled_weight' );
			if ( ! $weight ) {
				$stored = wc_get_product( $p->get_id() );
				$weight = $stored ? $stored->get_weight() : 0;
			}
		}
		return (float) wc_get_weight( (float) $weight, 'kg' );
	}
	private static function inherited_meta( WC_Product $p, string $key ): string {
		$value = $p->get_meta( $key, true );
		if ( '' === $value && $p->get_parent_id() ) {
			$parent = wc_get_product( $p->get_parent_id() );
			$value = $parent ? $parent->get_meta( $key, true ) : '';
		}
		return (string) $value;
	}
	public static function maximum( WC_Product $p ): int {
		return max( 0, (int) self::inherited_meta( $p, '_wsd_max_per_pallet' ) );
	}
	public static function parcel_maximum( WC_Product $p ): int {
		return max( 0, (int) self::inherited_meta( $p, '_wsd_parcel_maximum' ) );
	}
	private static function pallet( float $weight, array $s ): array {
		return array( 'weight' => $weight, 'space' => max( 0, min( $s['share_weight'], $s['share_ceiling'] - $weight ) ), 'medium' => 0 );
	}
	/**
	 * A product can travel by parcel up to a configured quantity, then by pallet.
	 * Keep the parcel category and per-pallet limit on the product, rather than
	 * binding warehouse rules to database IDs or category names.
	 */
	private static function crossover_rule( WC_Product $p, float $weight, array $settings ): array {
		$class = $p->get_shipping_class();
		$classes = array( 'wsd-small-crossover' => 'small_parcels', 'wsd-medium-crossover' => 'medium_parcels' );
		if ( ! isset( $classes[$class] ) ) { return array(); }
		$parcel = $classes[$class];
		$limit = 'small_parcels' === $parcel ? $settings['small_weight'] : $settings['medium_weight'];
		$parcel_max = self::parcel_maximum( $p ) ?: (int) floor( $limit / $weight );
		$pallet_max = self::maximum( $p ) ?: (int) floor( $settings['pallet_weight'] / $weight );
		return array( min( $parcel_max, (int) floor( $limit / $weight ) ), max( 1, $pallet_max ), $parcel );
	}
	/** Fill eligible pallets before opening new ones for crossover products. */
	private static function pack_crossover( array $groups, array &$pallets, array &$r, array $s ): void {
		$counts = array();
		$capacity = (float) $s['pallet_weight'];
		// Build required pallets first so smaller orders can ride on them.
		uasort( $groups, static fn( $a, $b ) => ( $b['quantity'] > $b['parcel_max'] ) <=> ( $a['quantity'] > $a['parcel_max'] ) ?: $b['weight'] <=> $a['weight'] );
		foreach ( $groups as $id => $group ) {
			$left = $group['quantity'];
			$weight = $group['weight'];
			$requires_pallet = $left > $group['parcel_max'];
			$pack = static function ( $index ) use ( &$left, &$pallets, &$counts, $id, $group, $weight, $capacity, $s ) {
				$room = (int) floor( max( 0, $capacity - $pallets[$index]['weight'] + 0.00001 ) / $weight );
				$units = min( $left, $room, $group['pallet_max'] - ( $counts[$index][$id] ?? 0 ) );
				if ( $units <= 0 ) { return; }
				$counts[$index][$id] = ( $counts[$index][$id] ?? 0 ) + $units;
				$pallets[$index] = self::pallet( $pallets[$index]['weight'] + $units * $weight, $s );
				$left -= $units;
			};
			foreach ( array_keys( $pallets ) as $index ) {
				if ( ! $left ) { break; }
				$pack( $index );
			}
			if ( $requires_pallet ) {
				if ( $left && $weight > $capacity ) {
					$r['errors'][] = 'Item exceeds pallet weight: ' . $group['name'];
					continue;
				}
				while ( $left ) {
					$pallets[] = self::pallet( 0, $s );
					$pack( array_key_last( $pallets ) );
				}
			} elseif ( $left ) {
				// Keep the configured parcel class for each product, including mixed orders.
				$limit = 'small_parcels' === $group['parcel'] ? $s['small_weight'] : $s['medium_weight'];
				$per_parcel = min( $group['parcel_max'], (int) floor( $limit / $weight ) );
				if ( $per_parcel < 1 ) { $r['errors'][] = 'Parcel item exceeds maximum weight: ' . $group['name']; }
				else { $r[$group['parcel']] += (int) ceil( $left / $per_parcel ); }
			}
		}
	}
	/** Turn cart lines into a physical packing list before calculating prices. */
	public static function package_summary( array $package, array $s ): array {
		$r = array( 'pallets' => 0, 'kits' => 0, 'small_parcels' => 0, 'medium_parcels' => 0, 'long_shipments' => 0, 'shared_small' => 0, 'shared_medium' => 0, 'errors' => array(), 'lines' => array() );
		$contents = $package['contents'] ?? array();
		// Bundle children contribute to the parent weight but are not separate consignments.
		$bundles = array();
		foreach ( $contents as $key => $item ) {
			if ( isset( $item['data'] ) && $item['data']->is_type( 'bundle' ) ) { $bundles[$key] = true; }
		}
		$pallets = $kit_weights = $loose = $ordinary = $crossover = array();
		foreach ( $contents as $key => $item ) {
			$p = $item['data'] ?? null;
			$q = (int) ( $item['quantity'] ?? 0 );
			if ( ! $p instanceof WC_Product || $q <= 0 ) { continue; }
			if ( ! empty( $item['bundled_by'] ) ) {
				if ( ! isset( $bundles[$item['bundled_by']] ) ) { $r['errors'][] = 'Bundle split across packages; contact the office.'; }
				continue;
			}
			if ( $p->is_type( 'bundle' ) ) {
				$r['kits'] += $q;
				$weight = 0.0;
				$children = false;
				foreach ( $contents as $child ) {
					if ( ( $child['bundled_by'] ?? null ) === $key && isset( $child['data'] ) ) {
						$children = true;
						$w = self::weight( $child['data'] );
						if ( $w <= 0 ) { $r['errors'][] = 'Missing weight: ' . $child['data']->get_name(); }
						$weight += $w * (int) $child['quantity'];
					}
				}
				$unit = $children && $weight > 0 ? $weight / $q : self::weight( $p );
				if ( $unit <= 0 ) { $unit = (float) $s['kit_weight']; $r['lines'][] = 'Fallback kit weight used for ' . $p->get_name(); }
				for ( $i = 0; $i < $q; $i++ ) { $kit_weights[] = $unit; }
				continue;
			}
			if ( ! $p->needs_shipping() ) { continue; }
			$w = self::weight( $p );
			if ( $w <= 0 ) { $r['errors'][] = 'Missing weight: ' . $p->get_name(); continue; }
			$max = self::maximum( $p );
			$class = $p->get_shipping_class();
			$rule = self::crossover_rule( $p, $w, $s );
			if ( $rule ) {
				list( $parcel_max, $pallet_max, $parcel ) = $rule;
				$id = $p->get_id();
				$crossover[$id] ??= array( 'quantity' => 0, 'weight' => $w, 'parcel_max' => $parcel_max, 'pallet_max' => $pallet_max, 'parcel' => $parcel, 'name' => $p->get_name() );
				$crossover[$id]['quantity'] += $q;
				continue;
			}
			if ( 'wsd-dedicated-pallet' === $class ) {
				$r['pallets'] += $q;
				$r['lines'][] = $p->get_name() . ': ' . $q . ' dedicated pallets';
			} elseif ( 'wsd-long-freight' === $class ) {
				$count = (int) ceil( $q / max( 1, $max ) );
				$r['long_shipments'] += $count;
				$r['lines'][] = $p->get_name() . ': ' . $count . ' extra-long shipments';
			} elseif ( in_array( $class, array( 'wsd-small-shareable', 'wsd-medium-shareable' ), true ) ) {
				if ( $w > $s['medium_weight'] ) { $r['errors'][] = 'Parcel item exceeds maximum weight: ' . $p->get_name(); continue; }
				for ( $i = 0; $i < $q; $i++ ) { $loose[] = array( 'weight' => $w, 'medium' => 'wsd-medium-shareable' === $class ); }
			} elseif ( 'wsd-standard-pallet' === $class ) {
				if ( $max > 0 ) {
					// Explicit quantity replaces weight-based capacity for this product.
					for ( $left = $q; $left > 0; $left -= $max ) { $pallets[] = self::pallet( min( $left, $max ) * $w, $s ); }
				} else {
					if ( $w > $s['pallet_weight'] ) { $r['errors'][] = 'Item exceeds pallet weight: ' . $p->get_name(); continue; }
					for ( $i = 0; $i < $q; $i++ ) { $ordinary[] = $w; }
				}
			} else { $r['errors'][] = 'Assign a Warehouse shipping demo class to ' . $p->get_name(); }
		}
		if ( $r['kits'] > $s['max_kits'] ) { $r['errors'][] = 'Orders above ' . $s['max_kits'] . ' kits require an office quote.'; }
		foreach ( array_chunk( $kit_weights, max( 1, (int) $s['kit_capacity'] ) ) as $weights ) { $pallets[] = self::pallet( array_sum( $weights ), $s ); }
		// Ordinary items are packed together; quantity-limited pallets were built above.
		$loads = self::pack_weights( $ordinary, (float) $s['pallet_weight'] );
		foreach ( $loads as $w ) { $pallets[] = self::pallet( $w, $s ); }
		self::pack_crossover( $crossover, $pallets, $r, $s );
		$r['pallets'] += count( $pallets );
		// Allocate eligible loose items to free pallet space, medium items first.
		usort( $loose, static fn( $a, $b ) => ( $b['medium'] <=> $a['medium'] ) ?: ( $b['weight'] <=> $a['weight'] ) );
		$remaining = array();
		foreach ( $loose as $item ) {
			$shared = false;
			foreach ( $pallets as &$pallet ) {
				if ( $item['weight'] <= $pallet['space'] + 0.00001 && ( ! $item['medium'] || $pallet['medium'] < $s['medium_share_count'] ) ) {
					$pallet['space'] -= $item['weight'];
					if ( $item['medium'] ) { $pallet['medium']++; }
					$r[$item['medium'] ? 'shared_medium' : 'shared_small']++;
					$shared = true;
					break;
				}
			}
			unset( $pallet );
			if ( ! $shared ) { $remaining[] = $item['weight']; }
		}
		foreach ( self::pack_weights( $remaining, (float) $s['medium_weight'] ) as $w ) {
			$r[$w <= $s['small_weight'] + 0.00001 ? 'small_parcels' : 'medium_parcels']++;
		}
		$r['lines'][] = sprintf( '%d pallets; %d small parcels; %d medium parcels; %d extra-long shipments. Shared: %d Small, %d Medium.', $r['pallets'], $r['small_parcels'], $r['medium_parcels'], $r['long_shipments'], $r['shared_small'], $r['shared_medium'] );
		$r['errors'] = array_values( array_unique( $r['errors'] ) );
		return $r;
	}
	/** First-fit decreasing: sort heavy items first, then use the first bin with room. */
	private static function pack_weights( array $weights, float $capacity ): array {
		rsort( $weights );
		$loads = array();
		foreach ( $weights as $w ) {
			$placed = false;
			foreach ( $loads as &$load ) {
				if ( $load + $w <= $capacity + 0.00001 ) { $load += $w; $placed = true; break; }
			}
			unset( $load );
			if ( ! $placed ) { $loads[] = $w; }
		}
		return $loads;
	}
	/** Timed and Saturday surcharges are per order, not per pallet. */
	public static function delivery_options( array $package, array $s ): array {
		$r = self::package_summary( $package, $s );
		if ( $r['errors'] || ! ( $r['pallets'] + $r['small_parcels'] + $r['medium_parcels'] + $r['long_shipments'] ) ) { return array(); }
		$other = $r['small_parcels'] * $s['small_rate'] + $r['medium_parcels'] * $s['medium_rate'] + $r['long_shipments'] * $s['long_rate'];
		$options = array();
		$bases = $r['pallets'] ? array( 'next' => $s['next_rate'], 'standard' => $s['standard_rate'] ) : array( 'standard' => 0 );
		$all_pallet = $r['pallets'] > 0 && 0 === $r['small_parcels'] + $r['medium_parcels'] + $r['long_shipments'];
		if ( $all_pallet && 'yes' === $s['saturday_enabled'] ) { $bases['saturday'] = $s['standard_rate']; }
		foreach ( $bases as $service => $price ) {
			$timings = array( 'anytime' => 0 );
			if ( $all_pallet && 'saturday' !== $service ) {
				foreach ( array( 'by10', 'by12' ) as $timing ) { if ( 'yes' === $s[$timing . '_enabled'] ) { $timings[$timing] = $s[$timing . '_rate']; } }
			}
			foreach ( $timings as $timing => $extra ) {
				$base = $price * $r['pallets'] + $other + $extra + ( 'saturday' === $service ? $s['saturday_rate'] : 0 );
				$options[$service . '_' . $timing] = array( 'service' => $service, 'timing' => $timing, 'base' => $base, 'cost' => round( $base * ( 1 + $s['haulage_percent'] / 100 ), 2 ), 'summary' => $r );
			}
		}
		return $options;
	}
	public static function destination_supported( array $destination, array $s ): bool {
		if ( ! empty( $destination['country'] ) && 'GB' !== strtoupper( $destination['country'] ) ) { return false; }
		$postcode = strtoupper( preg_replace( '/\s+/', '', $destination['postcode'] ?? '' ) );
		foreach ( explode( ',', strtoupper( $s['excluded_prefixes'] ) ) as $prefix ) {
			$prefix = trim( $prefix );
			if ( '' !== $prefix && str_starts_with( $postcode, $prefix ) ) { return false; }
		}
		return true;
	}
}
