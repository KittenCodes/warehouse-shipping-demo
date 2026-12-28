# Warehouse Shipping Demo

I wrote the original WooCommerce plugin for a client who needed to calculate delivery charges for mixed parcel and pallet orders. This is a demonstration copy of that plugin, with the client's product details, shipping rates, packing limits and other business-specific information replaced with fictional examples so I can share it publicly.

## Packing and rates

- First-fit decreasing packing for weight-based pallets and parcels.
- Dedicated pallets, extra-long freight and quantity limits for individual products or variations.
- Products that move from parcel delivery to pallet delivery once a quantity or weight threshold is reached.
- WooCommerce Product Bundles support, including optional components and kit-level packing.
- Shared space on eligible pallets, with separate parcels for anything that cannot fit.
- Delivery date calculations using the dispatch cutoff, working days and the cached England and Wales bank holiday feed.
- Standard, next-day, timed and Saturday services, with editable tariffs, surcharges and postcode exclusions.

The calculator is separate from the WooCommerce shipping-method adapter. Packing totals and delivery dates are passed to WooCommerce with each rate.

## Try it on a test store

Requires PHP 8.0+, WordPress and WooCommerce with the classic cart and checkout. Product Bundles is optional.

1. Download the ZIP from GitHub using **Code → Download ZIP**. In WordPress, go to **Plugins → Add New Plugin → Upload Plugin**, upload the ZIP and activate the plugin.
2. Review the example tariffs and capacities under **WooCommerce → Warehouse shipping demo**.
3. In a GB shipping zone, add **Warehouse shipping demo** as the only shipping method for testing.
4. Assign one of the shipping classes prefixed `Demo:` to each physical product and enter its weight. The standard-pallet and long-freight classes accept a per-product quantity limit. The parcel-or-pallet classes accept a separate parcel quantity limit. Variations inherit blank limits from their parent.

For example, create a 30 kg board with the standard pallet class. Twenty units fit a 600 kg demonstration pallet; the twenty-first opens another pallet. A 3 kg fastener in the small parcel-or-pallet class with a maximum parcel quantity of three travels by parcel until the fourth unit. Add both products to one cart to compare the packing breakdown attached to each rate.

The sample settings use GBP, the Europe/London timezone and GB addresses.

## Tests

Run `php tests/run.php` from the plugin directory. The standalone PHP tests cover packing, rate and calendar calculations using lightweight WordPress and WooCommerce test doubles.
