<?php
declare(strict_types=1);
define( 'ABSPATH', __DIR__ );
define( 'HOUR_IN_SECONDS', 3600 );
function wc_get_weight( float $w, string $unit ): float { return $w; }
function wc_get_product( int $id ) { return $GLOBALS['products'][$id] ?? null; }
function get_option( $key, $default = false ) { return $GLOBALS['options'][$key] ?? $default; }
function get_transient( $key ) { return false; }
function set_transient( ...$args ) {}
function sanitize_text_field( $value ) { return strip_tags( (string) $value ); }
function wp_json_encode( $value ) { return json_encode( $value ); }
function WC() { return $GLOBALS['woo']; }
function absint( $value ) { return abs( (int) $value ); }
function add_action( ...$args ) {}
function wc_format_decimal( $value, $decimals ) { return number_format( (float) $value, $decimals, '.', '' ); }
// Minimal WooCommerce and WordPress doubles keep the packing tests independent of a shop.
class WC_Shipping_Zones {
	public static function get_zone_matching_package( $package ) {
		return new class( $package ) {
			public function __construct( public array $package ) {}
			public function get_shipping_methods( $enabled ) { return empty( $this->package['no_demo'] ) ? array( (object) array( 'id' => 'wsd_pallet_shipping' ) ) : array(); }
		};
	}
}
class WC_Shipping_Method {
	public $id, $instance_id, $method_title, $method_description, $supports, $instance_form_fields, $enabled, $tax_status;
	public array $rates = array();
	public function init_instance_settings() {}
	public function get_instance_option($key,$default) { return $default; }
	public function get_rate_id() { return $this->id . ':' . $this->instance_id; }
	public function add_rate($rate) { $this->rates[$rate['id']]=$rate; }
}
class WC_Product {
	public function __construct( public int $id, public float $weight, public string $class = 'wsd-standard-pallet', public int $max = 0, public bool $bundle = false, public int $parent = 0, public int $parcel_max = 0 ) { $GLOBALS['products'][$id] = $this; }
	public function is_type( string $type ): bool { return $this->bundle && 'bundle' === $type; }
	public function needs_shipping(): bool { return true; }
	public function get_weight(): string { return $this->weight > 0 ? (string) $this->weight : ''; }
	public function get_meta( $key, $single = true ): string { $value = '_wsd_parcel_maximum' === $key ? $this->parcel_max : $this->max; return $value > 0 ? (string) $value : ''; }
	public function get_parent_id(): int { return $this->parent; }
	public function get_id(): int { return $this->id; }
	public function get_shipping_class(): string { return $this->class; }
	public function get_name(): string { return 'Product ' . $this->id; }
}
require dirname(__DIR__) . '/includes/class-wsd-settings.php';
require dirname(__DIR__) . '/includes/class-wsd-shipping-calculator.php';
require dirname(__DIR__) . '/includes/class-wsd-working-days.php';
require dirname(__DIR__) . '/includes/class-wsd-delivery.php';
require dirname(__DIR__) . '/includes/class-wsd-shipping-method.php';
require dirname(__DIR__) . '/includes/class-wsd-plugin.php';
$count = 0;
function check( $expected, $actual, string $message ): void {
	$GLOBALS['count']++;
	if ( is_float($expected) ? abs($expected - $actual) > 0.00001 : $expected !== $actual ) { throw new RuntimeException($message . ': expected ' . var_export($expected,true) . ', got ' . var_export($actual,true)); }
}
function line( WC_Product $p, int $q = 1, array $extra = array() ): array { return array_merge(array('data'=>$p, 'quantity'=>$q), $extra); }
function summary( array $lines, array $settings = array() ): array { return WSD_Shipping_Calculator::package_summary(array('contents'=>$lines), array_merge(WSD_Settings::defaults(),$settings)); }
$s = WSD_Settings::defaults();

// Fictional products; the crossover thresholds are metadata, not product IDs.
$fastener = new WC_Product( 101, 3, 'wsd-small-crossover', 30, false, 0, 3 );
$toolbox = new WC_Product( 102, 8, 'wsd-medium-crossover', 35, false, 0, 2 );
$boxed = new WC_Product( 103, 12, 'wsd-medium-crossover', 50, false, 0, 1 );
foreach ( array( array( $fastener, 3, 30, 'small_parcels' ), array( $toolbox, 2, 35, 'medium_parcels' ), array( $boxed, 1, 50, 'medium_parcels' ) ) as [$product, $parcel_max, $pallet_max, $parcel] ) {
	check( 1, summary( array( line( $product, $parcel_max ) ) )[$parcel], 'at parcel threshold' );
	check( 0, summary( array( line( $product, $parcel_max ) ) )['pallets'], 'no pallet at parcel threshold' );
	check( 1, summary( array( line( $product, $parcel_max + 1 ) ) )['pallets'], 'switch to pallet' );
	check( 1, summary( array( line( $product, $pallet_max ) ) )['pallets'], 'at pallet quantity limit' );
	check( 2, summary( array( line( $product, $pallet_max + 1 ) ) )['pallets'], 'above pallet quantity limit' );
}
check( 1, summary( array( line( $fastener, 2 ), line( $fastener, 2 ) ) )['pallets'], 'split lines reach crossover together' );
$mixed = summary( array( line( $fastener, 3 ), line( $toolbox, 2 ) ) );
check( 0, $mixed['pallets'], 'small orders use parcels' );
check( 1, $mixed['small_parcels'], 'fastener parcel' );
check( 1, $mixed['medium_parcels'], 'toolbox parcel' );
$mixed = summary( array( line( $boxed, 2 ), line( $fastener ), line( $toolbox, 2 ) ) );
check( 1, $mixed['pallets'], 'crossover items share an eligible pallet' );
check( 0, $mixed['small_parcels'] + $mixed['medium_parcels'], 'no unnecessary parcels' );
check( 1, summary( array( line( $boxed, 50 ), line( $fastener ) ) )['small_parcels'], 'full pallet leaves separate parcel' );
check( 2, summary( array( line( $boxed, 50 ), line( $fastener, 4 ) ) )['pallets'], 'weight capacity' );
check( 2, summary( array( line( $boxed, 2 ), line( $fastener, 31 ) ) )['pallets'], 'product quantity limit' );
$automatic = new WC_Product( 104, 4, 'wsd-small-crossover' );
check( 1, summary( array( line( $automatic, 3 ) ) )['small_parcels'], 'derive parcel threshold from weight' );
check( 1, summary( array( line( $automatic, 4 ) ) )['pallets'], 'derive crossover threshold' );
$oversized = new WC_Product( 105, 700, 'wsd-medium-crossover' );
check( 1, count( summary( array( line( $oversized ) ) )['errors'] ), 'overweight crossover item' );

// Pallet, bundle and loose-parcel packing.
$board = new WC_Product( 110, 30 );
check( 1, summary( array( line( $board, 20 ) ) )['pallets'], 'full pallet' );
check( 2, summary( array( line( $board, 21 ) ) )['pallets'], 'weight overflow' );
$limited = new WC_Product( 111, 10, 'wsd-standard-pallet', 5 );
check( 2, summary( array( line( $limited, 6 ) ) )['pallets'], 'quantity safety limit' );
$override = new WC_Product( 112, 400, 'wsd-standard-pallet', 2 );
check( 1, summary( array( line( $override, 2 ) ) )['pallets'], 'explicit quantity replaces weight estimate' );
$small = new WC_Product( 113, 6, 'wsd-small-shareable' );
$medium = new WC_Product( 114, 10, 'wsd-medium-shareable' );
$bundle = new WC_Product( 115, 120, '', 0, true );
check( 1, summary( array( line( $bundle, 4 ) ) )['pallets'], 'four kits' );
check( 2, summary( array( line( $bundle, 5 ) ) )['pallets'], 'fifth kit' );
check( 1, count( summary( array( line( $bundle, 41 ) ) )['errors'] ), 'kit order limit' );
check( 10, summary( array( line( $bundle, 4 ), line( $small, 10 ) ) )['shared_small'], 'sharing allowance' );
check( 1, summary( array( line( $bundle, 4 ), line( $small, 11 ) ) )['small_parcels'], 'overflow becomes a parcel' );
check( 0, summary( array( line( $board, 20 ), line( $small ) ) )['shared_small'], 'full pallet cannot share' );
check( 3, summary( array( line( $bundle, 4 ), line( $medium, 4 ) ) )['shared_medium'], 'medium item limit' );
check( 1, summary( array( line( $bundle, 4 ), line( $medium, 4 ) ) )['small_parcels'], 'surplus parcel by weight' );
check( 6, summary( array( line( $bundle, 8 ), line( $medium, 6 ) ) )['shared_medium'], 'sharing per pallet' );
check( 1, summary( array( line( $small, 2 ) ) )['small_parcels'], '12kg small parcel' );
check( 1, summary( array( line( $small, 3 ) ) )['medium_parcels'], '18kg medium parcel' );
check( 1, summary( array( line( $medium, 3 ) ) )['medium_parcels'], 'two items share a parcel' );
check( 1, summary( array( line( $medium, 3 ) ) )['small_parcels'], 'remaining item in smaller parcel' );
$big = new WC_Product( 116, 26, 'wsd-medium-shareable' );
check( 1, count( summary( array( line( $big ) ) )['errors'] ), 'indivisible overweight item' );
$dedicated = new WC_Product( 117, 100, 'wsd-dedicated-pallet', 5 );
check( 2, summary( array( line( $dedicated, 2 ) ) )['pallets'], 'dedicated per unit' );
check( 0, summary( array( line( $dedicated ), line( $small ) ) )['shared_small'], 'dedicated cannot share' );
$long = new WC_Product( 118, 18, 'wsd-long-freight', 2 );
$long2 = new WC_Product( 119, 18, 'wsd-long-freight', 2 );
check( 2, summary( array( line( $long, 3 ) ) )['long_shipments'], 'long shipment quantity' );
check( 2, summary( array( line( $long ), line( $long2 ) ) )['long_shipments'], 'long products group separately' );
check( 1, count( summary( array( line( new WC_Product( 120, 0 ) ) ) )['errors'] ), 'missing weight' );
check( 1, count( summary( array( line( new WC_Product( 121, 2, '' ) ) ) )['errors'] ), 'unassigned class' );
$children = array(
	'kit' => line( $bundle, 4, array( 'bundled_items' => array( 'board', 'toolbox' ) ) ),
	'board' => line( $board, 8, array( 'bundled_by' => 'kit' ) ),
	'toolbox' => line( $toolbox, 4, array( 'bundled_by' => 'kit' ) ),
	'optional' => line( new WC_Product( 122, 4 ), 4, array( 'bundled_by' => 'kit' ) ),
);
check( 1, summary( $children )['pallets'], 'bundle children counted once' );
check( 0, summary( $children )['medium_parcels'], 'optional bundle child not shipped twice' );
check( 1, count( summary( array( 'board' => $children['board'] ) )['errors'] ), 'orphan child rejected' );
$zero_bundle = new WC_Product( 123, 0, '', 0, true );
check( 1, summary( array( line( $zero_bundle ) ) )['pallets'], 'fallback kit weight' );
$parent = new WC_Product( 124, 4, 'wsd-small-crossover', 7, false, 0, 2 );
$variation = new WC_Product( 125, 4, 'wsd-small-crossover', 0, false, 124 );
check( 7, WSD_Shipping_Calculator::maximum( $variation ), 'variation inherits pallet maximum' );
check( 2, WSD_Shipping_Calculator::parcel_maximum( $variation ), 'variation inherits parcel maximum' );

function options( array $lines, array $extra = array() ): array {
	return WSD_Shipping_Calculator::delivery_options( array( 'contents' => $lines ), array_merge( WSD_Settings::defaults(), $extra ) );
}
check( 45.0, options( array( line( $bundle, 4 ) ) )['standard_anytime']['cost'], 'standard price' );
check( 60.0, options( array( line( $bundle, 4 ) ) )['next_anytime']['cost'], 'next price' );
check( 8.0, options( array( line( $small ) ) )['standard_anytime']['cost'], 'small price' );
check( 14.0, options( array( line( $medium, 2 ) ) )['standard_anytime']['cost'], 'medium price' );
check( 70.0, options( array( line( $long, 3 ) ) )['standard_anytime']['cost'], 'long price' );
check( 75.0, options( array( line( $bundle, 4 ) ) )['saturday_anytime']['cost'], 'Saturday addition once' );
check( 120.0, options( array( line( $bundle, 8 ) ) )['saturday_anytime']['cost'], 'Saturday once for two pallets' );
check( false, isset( options( array( line( $bundle ), line( $small, 30 ) ) )['saturday_anytime'] ), 'mixed parcel order no Saturday' );
check( false, isset( options( array( line( $small ) ) )['next_anytime'] ), 'no express promise on parcels' );
check( true, isset( options( array( line( $bundle ) ) )['standard_by10'] ), 'timed service enabled' );
check( 65.0, options( array( line( $bundle ) ) )['standard_by10']['cost'], 'by10 charge' );
check( 57.0, options( array( line( $bundle ) ) )['standard_by12']['cost'], 'by12 charge' );
check( false, isset( options( array( line( $bundle ) ), array( 'by10_enabled' => 'no' ) )['standard_by10'] ), 'timed service disabled' );
$timed = options( array( line( $bundle, 8 ) ), array( 'haulage_percent' => 10 ) );
check( 121.0, $timed['standard_by10']['cost'], 'timed charge once then surcharge' );
check( 8.08, options( array( line( $small ) ), array( 'haulage_percent' => 1 ) )['standard_anytime']['cost'], 'one percent uplift' );
check( false, WSD_Shipping_Calculator::destination_supported( array( 'country' => 'GB', 'postcode' => 'DEMO-1' ), array_merge( $s, array( 'excluded_prefixes' => 'DEMO' ) ) ), 'configured excluded prefix' );
check( true, WSD_Shipping_Calculator::destination_supported( array( 'country' => 'GB', 'postcode' => 'TEST-1' ), $s ), 'default accepts GB' );
check( false, WSD_Shipping_Calculator::destination_supported( array( 'country' => 'FR' ), $s ), 'other country rejected' );

// Supply a fixed calendar rather than relying on the date of the test run.
$tz = new DateTimeZone( 'Europe/London' );
$holidays = array( '2030-01-07' );
check( false, WSD_Working_Days::dispatch_is_deferred( new DateTimeImmutable( '2030-01-04 14:59:59', $tz ), '15:00', $holidays ), 'before cutoff' );
check( true, WSD_Working_Days::dispatch_is_deferred( new DateTimeImmutable( '2030-01-04 15:00:00', $tz ), '15:00', $holidays ), 'exact cutoff' );
check( '2030-01-09', WSD_Working_Days::next_day_delivery_date( new DateTimeImmutable( '2030-01-04 15:01', $tz ), '15:00', $holidays )->format( 'Y-m-d' ), 'holiday weekend' );
$GLOBALS['options']['wsd_england_wales_bank_holidays_fallback'] = $holidays;
check( '2030-01-10', WSD_Delivery::earliest( $s, new DateTimeImmutable( '2030-01-04 15:01', $tz ) )->format( 'Y-m-d' ), 'standard lead time after deferred dispatch' );
check( false, WSD_Delivery::valid_standard_date( '2030-02-30', $s ), 'invalid date rejected' );
check( false, WSD_Delivery::valid_standard_date( '2000-01-01', $s ), 'past date rejected' );
$sanitised = WSD_Settings::sanitise( array( 'kit_capacity' => 0, 'cutoff' => '25:00', 'small_weight' => 30, 'medium_weight' => 20, 'haulage_percent' => -5 ) );
check( 1, $sanitised['kit_capacity'], 'positive kit capacity' );
check( '15:00', $sanitised['cutoff'], 'invalid cutoff repaired' );
check( 30.0, $sanitised['medium_weight'], 'parcel limits ordered' );
check( 0, (int) $sanitised['haulage_percent'], 'negative rates blocked' );
$GLOBALS['woo'] = (object) array(
	'session' => new class { public function get( $key, $default = null ) { return $default; } },
	'cart' => new class( $children ) { public function __construct( public array $items ) {} public function get_cart() { return $this->items; } }
);
$packages = array( array( 'contents' => array( 'board' => $children['board'] ) ), array( 'contents' => array( 'board' => $children['board'] ), 'no_demo' => true ) );
$package = WSD_Delivery::package_context( $packages );
check( true, isset( $package[0]['contents']['kit'] ), 'virtual bundle parent restored' );
check( true, isset( $package[0]['contents']['optional'] ), 'optional child restored for weight' );
check( 1, WSD_Shipping_Calculator::package_summary( $package[0], $s )['pallets'], 'restored package counts kit once' );
check( true, isset( $package[0]['wsd_settings'] ), 'settings in shipping cache context' );
check( $packages[1], $package[1], 'unrelated zone left unchanged' );
$method = new WSD_Shipping_Method( 3 );
$method->calculate_shipping( array( 'contents' => array( line( $bundle, 4 ) ), 'destination' => array( 'country' => 'GB', 'postcode' => 'TEST-1' ) ) );
check( 7, count( $method->rates ), 'adapter exposes available services' );
check( array( 'wsd_pallet_shipping:3:next_anytime', 'wsd_pallet_shipping:3:next_by10', 'wsd_pallet_shipping:3:next_by12', 'wsd_pallet_shipping:3:standard_anytime', 'wsd_pallet_shipping:3:standard_by10', 'wsd_pallet_shipping:3:standard_by12', 'wsd_pallet_shipping:3:saturday_anytime' ), array_keys( $method->rates ), 'rate order' );
$rate = $method->rates['wsd_pallet_shipping:3:standard_anytime'];
check( 45.0, $rate['cost'], 'adapter passes cost' );
check( true, str_starts_with( $rate['label'], 'Standard delivery: ' ), 'service and date label' );
check( 'Next-day service:<br>Tue 8 Jan 2030: £60.00', WSD_Plugin::shipping_label( 'Next-day service: Tue 8 Jan 2030: £60.00', new class { public function get_method_id() { return 'wsd_pallet_shipping'; } } ), 'line break after service only' );
check( true, isset( $rate['meta_data']['Packing breakdown'] ), 'order line includes packing breakdown' );
check( true, isset( $rate['meta_data']['Delivery date'] ), 'order line includes date' );
check( 'taxable', $method->tax_status, 'WooCommerce handles shipping VAT' );
$method->rates = array();
$method->calculate_shipping( array( 'contents' => array( line( $bundle ) ), 'destination' => array( 'country' => 'FR' ) ) );
check( 0, count( $method->rates ), 'adapter rejects unsupported address' );
echo "$count shipping assertions passed.\n";
