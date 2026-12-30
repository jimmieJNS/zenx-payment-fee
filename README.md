# zenX Payment Fee

Payment-method fee / discount order-total module for Zen Cart 2.0.0 through 2.2.3,
with a tabbed rules manager (Dashboard / Payment Rules / Settings /
Test Calculator / Help) under Modules > Order Total > Online Service Fee (Open Payment Fee Manager).

Clean-room redesign of the legacy `ot_paymentmodulefee` module. On
install it imports the legacy settings and swaps
`ot_zenx_payment_fee.php` into the legacy module's place in the
installed order-total list, so checkout keeps charging exactly the
same fees. Settings are mirrored back to the legacy
`MODULE_ORDER_TOTAL_PAYMENTMODULEFEE_*` keys because other modules
(one-page checkout fee preview, quote fee) still read them.

## Features

- Per-payment-module fee: percentage (`3.25%`) or flat (`5`);
  negative = discount
- Percentage on subtotal + shipping, less group-pricing and coupon
  discounts (legacy maths; basis and deduction are settings)
- National / international / both destination gate
- Optional "only charge under this subtotal" gate
- Optional tax class on the fee
- Configurable customer-facing line title (default "Online Service Fee")
- Optional per-order cap and cent rounding (both off by default)
- Test calculator; recent fee totals on the dashboard

## Install

Upload the `ZenxPaymentFee` folder to `zc_plugins/` and install from
Admin > Modules > Plugin Manager. The order-total module installs and
activates itself, inheriting any legacy payment-fee setup.

## Uninstall

Uninstall from Plugin Manager. The new settings are removed and the
module leaves the installed list; legacy keys are retained so the old
module can be reinstalled manually if ever needed.

License: GPL v2.0.

## Compatibility and changelog

- **v1.0.3 (2026-12-23):** Zen Cart **2.0.0 through 2.2.3**, PHP 8.0 or later (Zen Cart 2.2.x itself requires PHP 8.2+). Installer verified against the Zen Cart 2.0.0/2.0.1 plugin API. No settings, data or feature changes.


## v1.0.4 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
