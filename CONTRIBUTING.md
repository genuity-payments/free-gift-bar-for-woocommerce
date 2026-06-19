# Contributing

Thanks for your interest in improving Free Gift Bar! This is a free, community-oriented
plugin and contributions are genuinely welcome — bug fixes, features, translations, and
docs alike.

## Ways to help

- **Report a bug** — open an [issue](https://github.com/genuity-payments/free-gift-bar-for-woocommerce/issues)
  with steps to reproduce, your WordPress + WooCommerce versions, and what you expected.
- **Suggest a feature** — open an issue describing the use case. Small, focused additions
  that keep the plugin lightweight are the easiest to merge.
- **Submit a pull request** — see below.
- **Translate** — the `languages/free-gift-bar-for-woocommerce.pot` template is ready for new locales.

## Pull requests

1. Fork the repo and create a branch from `main`.
2. Keep changes focused — one logical change per PR.
3. Follow [WordPress PHP coding standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/)
   and match the style of the surrounding code.
4. Escape/sanitise all input and output; never trust request data.
5. Don't add tracking, external HTTP calls, bundled libraries, or "pro" upsell nags — keeping
   this plugin clean and dependency-free is a core goal.
6. Describe what your change does and why in the PR.

## Development notes

- Plugin entry point: `free-gift-bar-for-woocommerce.php`
- Logic lives in `includes/` (`class-admin.php`, `class-bar.php`, `class-cart.php`)
- Front-end assets in `assets/`
- The gift cart line intentionally reuses WooCommerce's core cart-item filters so the gift
  can be a real existing product/variation rather than a separate zero-priced SKU. Please
  keep that approach when touching `class-cart.php`.

## License

By contributing, you agree your contributions are licensed under the [GPLv2 or later](LICENSE).
