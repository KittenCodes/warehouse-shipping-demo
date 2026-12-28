<?php
defined( 'ABSPATH' ) || exit;

class WSD_Shipping_Method extends WC_Shipping_Method {
	public function __construct( $instance_id = 0 ) {
		$this->id = 'wsd_pallet_shipping';
		$this->instance_id = absint( $instance_id );
		$this->method_title = 'Warehouse shipping demo';
		$this->method_description = 'Configure rates and limits under WooCommerce → Warehouse shipping demo.';
		$this->supports = array( 'shipping-zones', 'instance-settings' );
		$this->instance_form_fields = array(
			'enabled' => array( 'title' => 'Enabled', 'type' => 'checkbox', 'label' => 'Enable Warehouse shipping demo', 'default' => 'yes' ),
		);
		$this->init_instance_settings();
		$this->enabled = $this->get_instance_option( 'enabled', 'yes' );
		$this->tax_status = 'taxable';
		add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
	}
	/** Convert the packing totals into native WooCommerce rates and order-item metadata. */
	public function calculate_shipping( $package = array() ): void {
		if ( 'yes' !== $this->enabled ) { return; }
		$s = WSD_Settings::get();
		if ( ! WSD_Shipping_Calculator::destination_supported( $package['destination'] ?? array(), $s ) ) { return; }
		foreach ( WSD_Shipping_Calculator::delivery_options( $package, $s ) as $key => $option ) {
			$date = WSD_Delivery::date( $option['service'], $s );
			$names = array( 'standard' => 'Standard delivery', 'next' => 'Next-day service', 'saturday' => 'Saturday delivery' );
			$label = $names[$option['service']] . ': ' . $date->format( 'D j M Y' );
			if ( 'next' === $option['service'] && ( $option['summary']['small_parcels'] || $option['summary']['medium_parcels'] || $option['summary']['long_shipments'] ) ) {
				$label .= ' (pallets only; separate parcels/freight use standard delivery)';
			}
			if ( 'anytime' !== $option['timing'] ) { $label .= ' by ' . ( 'by10' === $option['timing'] ? '10am' : '12pm' ); }
			$this->add_rate( array(
				'id' => $this->get_rate_id() . ':' . $key,
				'label' => $label, 'cost' => $option['cost'], 'calc_tax' => 'per_order',
				'meta_data' => array(
					'Delivery date' => $date->format( 'Y-m-d' ),
					'Packing breakdown' => implode( ' | ', $option['summary']['lines'] ),
					'Base delivery ex VAT' => wc_format_decimal( $option['base'], 2 ),
					'Haulage surcharge' => $s['haulage_percent'] . '%',
				),
			) );
		}
	}
}
