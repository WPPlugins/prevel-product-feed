=== Prevel Product Feed for WooCommerce ===
Contributors: prevel
Tags: product feed, google merchant center, facebook catalog, tiktok catalog, pinterest catalog
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Product feeds for Google, Meta, TikTok, Pinterest and Microsoft (Bing) that never take your store down and never publish a broken file.

== Description ==

Prevel Product Feed builds the feed in small batches in the background and publishes a file only when it is complete:

* **Built in small batches in the background.** 100 products at a time through Action Scheduler, the same queue WooCommerce uses. Your shop stays fast while the feed is built.
* **The last good feed stays online.** Every run writes to a temporary file and swaps it in only when it is complete. If a run fails, every channel keeps reading the previous file and you get one email, not one per attempt.
* **A health report you can act on.** See how many products were left out and why (no image, no price, hidden, excluded category), and which items would perform better with a brand, a GTIN or a description.
* **Five feeds, one pass.** Google Merchant Center, Meta (Facebook and Instagram), TikTok, Pinterest and Microsoft Merchant Center (Bing) feeds are built from the same product read. Each feed follows its channel's rules: TikTok gets `sku_id` and JPG/PNG images, Pinterest and Microsoft get their own availability values.

= What goes into the feed =

* Simple products and every enabled variation of variable products, grouped with `item_group_id`.
* Title, description (HTML and shortcodes removed), link, main image and up to 10 additional images.
* Price and sale price with the shop currency, following your tax display setting; sale dates when set.
* Availability (in stock, out of stock, backorder), condition, brand, GTIN (the WooCommerce "GTIN, UPC, EAN or ISBN" field), category path, colour and size of variations, shipping weight.
* Brand comes from WooCommerce Brands, a product attribute you choose, or one store-wide brand.

= Settings =

* Each of the five feeds on or off (Google and Meta on by default).
* Update every hour, 12 hours or day.
* Leave out out-of-stock products or keep them marked "out of stock".
* Exclude categories.
* Product condition, brand, colour and size attributes.
* Email the site administrator when an update fails.

= Built for the way stores really run =

* HPOS (custom order tables) and the checkout block are declared compatible.
* Works with any theme; the feed does not depend on the shop page.
* The feed address contains a random folder name, so it cannot be guessed, and the folder cannot be listed.
* A Status tab shows whether the store can build the feed and gives you a system report to paste into a support request. Nothing is sent anywhere automatically.
* Admin screens translated into 21 languages: German, French, Spanish (Spain and Mexico), Italian, Dutch, Polish, Portuguese (Brazil and Portugal), Russian, Turkish, Japanese, Chinese (Simplified), Vietnamese, Indonesian, Persian, Arabic, Swedish, Danish, Czech and Hungarian.

Prevel Product Feed is not affiliated with, endorsed by or sponsored by Google, Meta, TikTok, Pinterest or Microsoft. Google Merchant Center is a trademark of Google LLC. Facebook and Instagram are trademarks of Meta Platforms, Inc. TikTok is a trademark of ByteDance Ltd. Pinterest is a trademark of Pinterest, Inc. Microsoft and Bing are trademarks of Microsoft Corporation.

== Installation ==

1. Install and activate the plugin. WooCommerce 9.8 or newer must be active.
2. Open **Product Feed** in the admin menu and click **Generate now**.
3. Copy the Google feed URL. In Google Merchant Center add a product source, choose "Add products from a file" and paste the URL with a daily fetch.
4. Copy the Meta feed URL. In Meta Commerce Manager open your catalog, choose Data sources, Data feed, Scheduled feed, and paste the URL.
5. For TikTok, Pinterest or Microsoft Merchant Center, switch the feed on in Settings, generate again and add its URL to the catalog as a scheduled data feed.

The feed then updates itself on the schedule you chose.

== Frequently Asked Questions ==

= How large a catalog can it handle? =

The feed is built 100 products per step in the background, so the size of the catalog changes how long a run takes, not whether it finishes. Developers can change the step size with the `prpf_batch_size` filter.

= What happens if an update fails? =

The previous feed stays online unchanged. The Feed tab shows the reason and, if you keep the email option on, the site administrator receives one email.

= Why is a product missing from the feed? =

The Feed health table on the Feed tab lists every reason a product was left out with a count and what to do about it.

= Does it support WPML or Polylang? =

The feed lists the products in the site's default language, whichever language you have selected in the admin, and products that have no language yet. This is tested with Polylang. With WPML the plugin switches to the default language through WPML's own functions; it has not been tested on a WPML store yet. Separate feeds per language and per currency are planned for the premium version.

= Can I change the item data? =

Yes. The `prpf_google_item`, `prpf_meta_item`, `prpf_tiktok_item`, `prpf_pinterest_item` and `prpf_bing_item` filters receive every item before it is written.

= Does the plugin send data anywhere? =

No. The plugin writes the feed files to your own uploads folder. A channel only fetches them if you add the URL to your account there.

== Privacy ==

The plugin does not collect, store or send personal data. The feed files contain product data only. The plugin connects to no external service.

== Screenshots ==

1. Feed tab: the five feed URLs (Google, Meta, TikTok, Pinterest and Microsoft), item counts and the health report.
2. Settings tab: one switch per channel, the update schedule and the product data fields.
3. Status tab with the compatibility checks and the system report.

== Changelog ==

= 1.0.4 =
* The Support link in the plugin header opens the WordPress.org support forum.
* Tested with WooCommerce 11.4.

= 1.0.3 =
* Plugin description rewritten to describe only what this plugin does. No change in behaviour.

= 1.0.2 =
* Multilingual stores: the feed lists only the products in the site's default language, whichever language the admin screen is set to. Products without a language are kept. Tested with Polylang.

= 1.0.1 =
* The Support link in the plugin header opens getprevel.com/support/.
* New screenshots of the five channels.

= 1.0.0 =
* First public release.
* Google Merchant Center, Meta catalog, TikTok catalog, Pinterest catalog and Microsoft Merchant Center (Bing) feeds, built in one pass in small background batches. Google and Meta are on by default; switch the others on in Settings.
* The last good feed stays online while an update runs or if it fails, so shopping channels never read a half-written file.
* Health report: which products were left out, why, and what to do. Failure email to the site administrator.
* Each channel gets its own stock values and limits (for example, backorders are written as "preorder" for Pinterest and Microsoft).
* Saving settings shows "Settings saved."; an expired page says so and links back instead of failing silently.
* Admin screens in 21 languages.

= 0.1.0 to 0.2.1 =
* Pre-release versions, not published.
