=== MEG Product Passport for WooCommerce ===
Contributors: megventure
Tags: digital product passport, product information, qr code, materials, woocommerce
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Structured product information with a public passport page, a QR code and printable labels.

== Description ==

The European Union is introducing Digital Product Passports group by group. This plugin helps you present product information in a structured way. **It does not make a product or a shop compliant with the ESPR or with any other law**, it does not register anything in the EU registry and it is not a certified passport service. Which data you must publish, in which format and from when depends on the rules for your product group; check them yourself.

What it does:

* A "Product passport" tab in the product data: model, batch or lot, country of origin, registry identifier (a text field), manufacturer, importer or EU responsible person, materials with shares and recycled shares, substances of concern, care, repair, repairability score, spare parts, warranty, recycling and disposal, take-back link, carbon footprint and environmental statement, certifications, safety information and documents from the media library.
* SKU, GTIN, brand, weight and dimensions are taken from WooCommerce's own fields.
* Defaults per product category (inherited by subcategories) and for the whole shop. An empty field on a product shows the default.
* Variations: model, batch, country, materials, recycled content, composition notes and carbon footprint of their own.
* A public passport page with a permanent address per product (and per variation), printable.
* A QR code for that address, drawn by your own server (SVG, and PNG where PHP's GD extension is present).
* A tab on the product page, or the [megv_product_passport] shortcode. [megv_product_passport id="123"] shows one product.
* Label sheets to print from the product list, in three sizes.
* Extra schema.org properties in the product's structured data (mpn, countryOfOrigin, manufacturer, material, additionalProperty, subjectOf). Nothing is made up: empty fields are left out.
* Passport columns in WooCommerce's product CSV export and import. Documents are not part of the CSV. In an import an empty cell changes nothing and __CLEAR__ empties a value. The materials cell reads "Cotton|80|0;Polyester|20|100". A value that is not valid is skipped and the stored one stays; this applies to the whole materials cell. The last import screen says how many rows with passport values were imported, how many values were skipped and in which rows.

No request is sent to any external service. No tracking or scan counting.

= QR code library =

The QR encoder is part of this plugin (includes/class-qr.php, plain PHP, written for it, GPLv2 or later). It uses no third-party code. QR Code is a registered trademark of DENSO WAVE INCORPORATED.

= Numbers and text =

Number fields take plain numbers from 0 upwards with up to three decimals (comma or dot), without signs, exponents or thousands separators. Complete HTML tags are removed from text; a lone "<", as in "<0.1%", is kept.

= Known limits =

* The passport page is a plain document of its own: it does not use your theme's header, footer or colours.
* Label sheets hold up to 100 selected products at a time. Check the printer scaling (100%) and scan one printed label before printing a batch.
* Not tested on multisite installations or together with multilingual plugins.

= Not included in 1.0.0 =

The new block-based product editor (the fields are in the classic product editor), translations of passport content per language, scan statistics, a JSON endpoint of its own, battery and energy label fields, approval workflows, private (access controlled) documents and connections to registries or passport service providers.

== Before you print QR codes ==

The code contains your site address and the permalink form. It stops working if you change the domain without redirecting it, switch from "pretty" to plain permalinks, deactivate the plugin or delete the product. A duplicated product gets a new address.

== Who can see what ==

A passport is public only when its product is published without a password and "Publish passport" is ticked. While WooCommerce "Coming soon" is on, only shop managers and users who can edit the product see it. Products hidden from the catalogue keep their passport.

Documents are ordinary media files: **anyone who knows a file's address can open it**, also while the passport is not published. Do not attach confidential files.

== Privacy ==

The plugin stores product information only. It stores nothing about visitors and sets no cookies. Manufacturer and importer contact details you enter are published on the passport.

== Frequently Asked Questions ==

= The passport address shows "page not found" =

Save Settings > Permalinks once.

= I use a page cache =

Purge it after changing passport data, as after any product change.

== Changelog ==

= 1.0.0 =
* First release.
