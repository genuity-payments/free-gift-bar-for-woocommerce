# Gift Ladder for WooCommerce

A free, open-source WooCommerce plugin that shows shoppers a live cart **progress bar** which
automatically unlocks **free gifts** as their order total climbs through one or more spending
tiers — encouraging larger orders and a higher average order value.

**No pro version. No upsells. No tracking. No external libraries.** Just a genuinely useful
plugin, free forever, that you're welcome to fork and make your own.

> Built by [Vancouver Built](https://vancouverbuilt.onrender.com) — part of a small library
> of free WordPress & WooCommerce plugins. [See it live in a demo store →](https://vancouverbuilt.wpenginepowered.com/)

![Multi-tier progress bar in action](.github/screenshots/multi-tier.png)

## Features

- Set **one or more spending tiers**, each with its own threshold and gift
- Choose **cumulative** (keep every unlocked gift) or **highest-only** stacking
- Pick the gift from your **existing products and variations** — no special "gift" SKUs
- Customisable **progress** and **success** bar colors
- Show the bar across the storefront, or place it anywhere with the `[fgbfw_gift_bar]` shortcode
- Gift is **auto-added** at the threshold and **auto-removed** if the cart drops below it
- Gift price forced to **zero** and **excluded** from the threshold calculation
- **HPOS compatible**; works with WordPress 6.0+ and WooCommerce 6.0+

![Reward tiers, stacking and colors in the admin](.github/screenshots/admin-tiers.png)

## Installation

**From a release (recommended)**

1. Download the latest `gift-ladder-for-woocommerce.zip` from the
   [Releases page](https://github.com/genuity-payments/gift-ladder-for-woocommerce/releases/latest).
2. In WordPress admin: **Plugins → Add New → Upload Plugin**, choose the `.zip`, **Install Now**, then **Activate**.
3. Go to **WooCommerce → Gift Ladder**, set a threshold, and pick a gift product.

**From source**

Clone into your plugins directory and activate:

```bash
git clone https://github.com/genuity-payments/gift-ladder-for-woocommerce.git \
  wp-content/plugins/gift-ladder-for-woocommerce
```

## Usage

Configure tiers under **WooCommerce → Gift Ladder**. The bar renders automatically across the
storefront; to place it manually, use the shortcode:

```
[fgbfw_gift_bar]
```

## Contributing

Issues and pull requests are very welcome — this plugin is meant to be a community resource.
See [CONTRIBUTING.md](CONTRIBUTING.md) to get started.

## License

[GPLv2 or later](LICENSE). Fork it, modify it, redistribute it — that's the point.
