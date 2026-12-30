<?php
return [
    'pluginVersion' => 'v1.0.4',
    'pluginName' => 'zenX Payment Fee',
    'pluginDescription' => 'Payment-method fee / discount order-total module with a tabbed rules manager: per-payment-module percentage or flat fees (negative = discount), national/international/both destination gate, only-under-subtotal gate, tax class, configurable checkout line title, percentage basis, discount deduction, per-order cap and rounding, plus a test calculator. Imports the legacy ot_paymentmodulefee settings and swaps into its place at checkout, mirroring settings back to the legacy keys other modules read. Encapsulated, no core edits.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v200', 'v201', 'v210', 'v221', 'v222', 'v223'],
    'changelog' => 'v1.0.4 2026-12-30: direct-access guards on plugin PHP files (typing a plugin file URL now shows Illegal Access instead of a server error). v1.0.3 2026-12-23: Zen Cart 2.0.0-2.2.3 compatibility (PHP 8.0 or later; Zen Cart 2.2.x itself requires PHP 8.2+). Installer verified against the 2.0.x plugin API (executeUpgrade signature matches the 2.0.x parent class where applicable). No settings, data or feature changes. v1.0.2 2026-12-22: manager no longer a separate Modules menu entry; hidden page (display_on_menu N) reached from Modules > Order Total > Online Service Fee > Open Payment Fee Manager. v1.0.1 2026-12-22: manager page moved from Tools to Modules (order-total module, beside Order Total); profile assignments carried over. v1.0.0 2026-12-22: initial release, clean-room redesign of the legacy ot_paymentmodulefee order-total module with tabbed admin (Dashboard / Payment Rules / Settings / Test Calculator / Help).',
    'github_repo' => '',
    'pluginGroups' => [],
    'removesOldVersions' => true,
];
