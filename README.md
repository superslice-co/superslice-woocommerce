<p align="center">
  <a href="https://superslice.co"><img src=".github/banner.png" alt="Superslice for WooCommerce" width="100%"></a>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-7.4%2B-121314" alt="PHP 7.4+">
  <img src="https://img.shields.io/badge/WordPress-6.4%2B-121314" alt="WordPress 6.4+">
  <img src="https://img.shields.io/badge/licence-GPLv2%2B-97d9c2" alt="GPLv2 or later">
</p>

<p align="center">
  <a href="https://docs.superslice.co/woocommerce">Guide</a> ·
  <a href="https://app.superslice.co">Console</a> ·
  <a href="https://status.superslice.co">Status</a>
</p>

# Superslice for WooCommerce

A WordPress plugin that puts an instant 3D print quote box on a WooCommerce store. A shopper uploads an STL or 3MF file, picks a material and colour, and gets a price and print time from a real slicer run with the shop's printers, materials and prices. The quote goes into the cart at that price and checks out like any other product.

## Install

Download `superslice.zip` from the [latest release](https://github.com/superslice-co/superslice-woocommerce/releases/latest), then in WordPress go to **Plugins → Add New → Upload Plugin**. Open **Superslice** in the admin menu and click **Connect to Superslice**.

The [WooCommerce guide](https://docs.superslice.co/woocommerce) covers setup, prices, the quote box and troubleshooting.

## Development

`plugin/` is the plugin as shipped: plain PHP and JavaScript, no build step. `dev/compose.yaml` runs a local WordPress and WooCommerce shop at http://localhost:8888 with the plugin mounted.

```sh
docker compose -f dev/compose.yaml up -d
docker compose -f dev/compose.yaml run --rm setup   # first run: installs WordPress and WooCommerce
```

The dev shop talks to a local Superslice API on port 8097. Set `SUPERSLICE_DEV_API` to use another.

## Releases

Bump `Version` and `SUPERSLICE_VERSION` in `plugin/superslice.php`, `Stable tag` and the changelog in `plugin/readme.txt`, then push a `v*` tag. The release workflow checks the versions match and attaches `superslice.zip` to a GitHub release, then publishes the version to WordPress.org with the `SVN_PASSWORD` secret. The icons on the plugin's page are in `.wordpress-org/`.

## Licence

GPLv2 or later.
