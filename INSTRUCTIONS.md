# zenX Payment Fee — Instructions

## Where things live

- **Modules > Order Total > Online Service Fee (Open Payment Fee Manager)** — Dashboard, Payment Rules, Settings,
  Test Calculator, Help.
- **Modules > Order Total > Online Service Fee** — the same settings
  in the standard order-total edit screen.

## Setting fees

On **Payment Rules**, tick each payment method that should carry a
fee and enter the fee: a percentage with a percent sign (`3.25%`) or
a flat amount (`5` for $5.00). A negative fee (`-3%`, `-5`) gives a
discount for that payment method. Unticked methods charge nothing.
Payment methods that are not installed are flagged but their rules
are kept.

## How a percentage fee is figured

By default: (subtotal + shipping − group-pricing discount − coupon
amount) × percentage. This matches the legacy payment module fee.
On **Settings** you can change the basis to subtotal only, stop
deducting discounts, cap the fee per order, or round to cents.

## Gates

- **Destination** — national, international, or both deliveries.
- **Only charge under subtotal** — when set above 0, the fee applies
  only to orders whose subtotal is under that amount.
- **Enable module** and **Allow payment fee** must both be on.

## Tax and title

Choose a tax class to add tax on the fee. The checkout line title is
what the customer reads (default "Online Service Fee").

## Test calculator

Figures a fee from the current rules without saving or charging
anything, and explains why no fee applies when a gate blocks it.

## Legacy module

Installing imports the legacy `ot_paymentmodulefee` settings and
replaces it in the installed order-total list. Settings saved here
are mirrored to the legacy configuration keys so checkout/quote fee
previews that read them stay correct. Do not edit the old module's
settings directly.

## Compatibility and changelog

- **v1.0.3 (2026-12-23):** Zen Cart **2.0.0 through 2.2.3**, PHP 8.0 or later (Zen Cart 2.2.x itself requires PHP 8.2+). Installer verified against the Zen Cart 2.0.0/2.0.1 plugin API. No settings, data or feature changes.


## v1.0.4 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
