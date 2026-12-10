# Changelog

All notable changes to this plugin. Format based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), versions follow [Semantic Versioning](https://semver.org/).

## [1.5.0] - 2026-12-10

### Added
- Invoices, credit notes and cancellation invoices you create for an order from Gute Verpackung are sent automatically, as your shop stores them (PDF, ZUGFeRD or XRechnung). They go out through the same outbox as shipment notices, so a short outage at Gute Verpackung loses nothing.
- New setting "Send invoices and credit notes to Gute Verpackung" (on by default). Switch it off if you prefer to send invoices by email.
- Calls to Gute Verpackung identify themselves as `GvSupplierConnector/1.5.0 Shopware/<version>`, so Gute Verpackung can tell when an update is due.

## [1.4.0] - 2026-12-08

### Changed
- **Requires Shopware 6.7.13 or newer** (previously 6.7.0). The product group is now read through `AbstractProductStreamBuilder::enrichCriteria()`, which replaces the API deprecated in 6.7 and only exists from 6.7.13. Update Shopware first, then the plugin.
- Code base refactored to the conventions of Shopware 6.7: service and route configuration in PHP instead of the XML format deprecated in 6.7, domain exceptions with error codes, enums for configuration values, readonly classes and smaller, focused services.
- Added static analysis (PHPStan) and the Shopware coding standard (PHP-CS-Fixer); more unit tests, including tests that pin the wire format of the Gute Verpackung API.
- Otherwise no functional change: configuration, database tables, scheduled tasks, the console command and the data exchanged with Gute Verpackung stay the same.

### Fixed
- Tracking numbers are always sent as text. Previously, purely numeric numbers with up to 19 digits went out as JSON numbers.

## [1.3.1] - 2026-11-13

### Fixed
- The sync loads only the price tiers of the selected rule. Shops with many rule prices (e.g. per delivery zone) previously loaded all of them; peak memory in the worker dropped from 464 MB to 112 MB.

## [1.3.0] - 2026-09-24

### Added
- New setting "Send product images" (off by default): each sync also sends the image addresses of every product, cover first, with alt text and a checksum, so Gute Verpackung reloads an image only when it changed.

## [1.2.0] - 2026-09-24

### Added
- The maximum quantity per order can come from the Shopware field, a custom field or a property; a number in free text such as "max. 500 pcs" is enough.

### Fixed
- The customer selection in the configuration showed empty entries; customers are now listed by email address.

## [1.1.0] - 2026-09-24

### Added
- The stock is sent together with the maximum quantity per order, so Gute Verpackung applies the supplier's limit in its own shop.

## [1.0.1] - 2026-09-23

### Fixed
- Works in shops that decorate the sales channel context service (e.g. Shopware Commercial B2B); before, every connector action failed there.

## [1.0.0] - 2026-09-23

### Added
- Prices and stock of a dynamic product group are sent to Gute Verpackung hourly and on demand, under the article number Gute Verpackung knows (product number, EAN, manufacturer number or a custom field), net, from the default price or the tiers of a rule, minus an optional discount.
- Dropshipping orders are fetched every minute and placed through the cart for the Gute Verpackung customer account, with the end customer's delivery address. An order is never created twice; an unknown, inactive or unavailable article rejects the whole order with the reason.
- Shipments with tracking codes are reported back automatically, also after an outage on the Gute Verpackung side.
- The key is only sent over https (plain http only to localhost or a host name without a dot for test setups).
