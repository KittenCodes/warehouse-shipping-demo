# Warehouse Shipping Demo

A WooCommerce plugin demonstrating rule-based shipping for a mixed warehouse order. The tariffs, limits and test products are fictional. This is a portfolio demonstration, not a production-ready shipping extension.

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

Requires PHP 8.0+, WordPress and WooCommerce. Use the classic cart and checkout; block checkout is not supported. Product Bundles is optional.

1. Place the repository in `wp-content/plugins/warehouse-shipping-demo` and activate it.
2. Review the example tariffs and capacities under **WooCommerce → Warehouse shipping demo**.
3. In a GB shipping zone, add **Warehouse shipping demo** as the only shipping method for testing.
4. Assign one of the shipping classes prefixed `Demo:` to each physical product and enter its weight. The standard-pallet and long-freight classes accept a per-product quantity limit. The parcel-or-pallet classes accept a separate parcel quantity limit. Variations inherit blank limits from their parent.

For example, create a 30 kg board with the standard pallet class. Twenty units fit a 600 kg demonstration pallet; the twenty-first opens another pallet. A 3 kg fastener in the small parcel-or-pallet class with a maximum parcel quantity of three travels by parcel until the fourth unit. Add both products to one cart to compare the packing breakdown attached to each rate.

The sample settings use GBP, the Europe/London timezone and GB addresses. Do not enable these example rates or optional surcharges on a live shop.

## Tests

Run `php tests/run.php` for the packing, rate and calendar tests. The harness uses lightweight WordPress and WooCommerce doubles, so it does not require a WordPress installation. It does not substitute for checkout integration testing on a real shop.
