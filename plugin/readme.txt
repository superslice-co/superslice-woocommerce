=== Superslice ===
Contributors: superslice
Tags: 3d printing, quote, woocommerce, slicer, stl
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Instant 3D print quotes on your WooCommerce store. Shoppers upload a 3D file and see a price and print time.

== Description ==

Superslice puts a quote box on your shop. A shopper uploads an STL or 3MF file, picks a material and colour, and gets a price and print time in under a minute. The price comes from slicing the file in a real slicer with your printers and materials, then applying your own prices. The shopper adds the quote to the cart and checks out like any other product.

* Bambu Studio, PrusaSlicer, Creality Print, ElegooSlicer and OrcaSlicer.
* Your printers, nozzle sizes, materials and colours.
* Prices per gram, per hour, per order or as a margin, with different amounts per printer, nozzle, material or colour.
* Upload your own slicer profiles so quotes match how you print.
* Put the quote box on its own page, on product pages, or anywhere with a block or the `[superslice_quote_box]` shortcode.

You need a Superslice account. There are free and paid plans (https://superslice.co/pricing); the free plan includes quotes every month, and you can make an account while connecting the plugin.

== External services ==

This plugin needs Superslice (https://superslice.co) to work. Superslice slices the shopper's 3D file and prices it with your settings. The plugin talks to the Superslice API at api.superslice.co.

What is sent, and when:

* When you click Connect: your browser goes to the Superslice console at app.superslice.co with your site address and site title, you sign in, and it comes back to your WordPress admin. The plugin then sends your site address and a one-time code to the API, and gets a key for your shop.
* When you disconnect, uninstall the plugin, or connect to another Superslice organisation: a request telling Superslice to forget the old connection.
* When a page with the quote box is shown (cached for a few minutes): requests for your prices, slicer profiles and the printers and materials Superslice supports. Nothing about the visitor is sent.
* When a shopper or you ask for a quote: the uploaded 3D file and its file name, the print choices (material, colour, printer, nozzle size, build plate, quality, infill, supports and size) and your site address. While the file is being sliced, the plugin checks with Superslice every few seconds until the price is ready.
* When you change your setup: your prices, and any slicer profiles you upload.
* When you open the Superslice pages in WordPress: requests for your plan, usage, quotes and the printers and materials Superslice supports.

Nothing about the shopper themselves is sent: no name, email address or IP address.

The service is provided by Superslice. Terms of Use: https://superslice.co/terms. Privacy Policy: https://superslice.co/privacy.

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate Superslice.
3. Open Superslice in the WordPress menu and choose Connect to Superslice.
4. Answer the four setup questions: slicer, printers, materials and prices.
5. Add the quote box to your shop.

== Frequently Asked Questions ==

= Which files can shoppers upload? =

STL and 3MF files.

= Can a shopper change the price? =

No. The cart price always comes from the quote Superslice worked out, never from the shopper's browser.

= What happens to uploaded files? =

The file a shopper orders is kept in your uploads folder so you can download it from the order. It is rebuilt from the model's shapes before it is saved, so a 3MF keeps its objects and where they sit, but not its print settings, colours or thumbnails. Superslice keeps its copy as its Privacy Policy describes.

= Does the hourly visitor limit work behind a proxy? =

Yes for Cloudflare: the visitor's address is read from CF-Connecting-IP when the request comes from a Cloudflare address. For another proxy or CDN, return the visitor's address from the `superslice_visitor_ip` filter.

== Changelog ==

= 1.0.8 =
* Shoppers' STL files are rewritten from their triangles before the shop keeps them, so nothing else in the file is saved.
* Stricter checks on 3MF uploads: no data around the zip, no comments, plain part names, and each part must be the kind of file its name says.
* Files from quotes that couldn't be priced are deleted straight away.
* The Add to cart button works on cached pages: it asks for its security token once the price is in.
* Connecting to Superslice is protected against requests from other sites.
* Needs WordPress 6.5 or later.

= 1.0.7 =
* 3MF uploads may only hold the parts slicers write (models, settings and thumbnails); any other file inside turns the upload away.

= 1.0.6 =
* When a slicer is turned off for your Superslice organisation, setup and test quotes say which one and where to turn it back on, instead of a general error.

= 1.0.5 =
* Tighter security checks on the admin pages, the product setting and order file downloads.
* The readme names every Superslice address the plugin talks to, and when.

= 1.0.4 =
* Shoppers' 3D files are checked before the shop keeps them: only real STL and 3MF files without code get in, and they are saved under names a server can't run.
* Adding a quote to the cart is protected against requests from other sites.
* The printer step no longer loses printers far down a long list.

= 1.0.3 =
* OrcaSlicer: pick it in setup and upload its profile bundles.
* Profile uploads over 1 MB are stopped with a clear message, as Superslice takes nothing bigger.

= 1.0.2 =
* The plugin's web address points to its setup guide.

= 1.0.1 =
* WordPress loads translations itself; the plugin no longer does it by hand.

= 1.0.0 =
* First release.
