<?php
/**
 * zenX Payment Fee — settings, rules and fee calculation.
 *
 * Clean-room replacement for the legacy ot_paymentmodulefee order-total
 * module. Default behaviour matches the legacy module exactly:
 * per-payment-module fee (percentage or flat, negative = discount),
 * percentage taken on subtotal + shipping, less group-pricing discount
 * and coupon amount; national / international / both destination gate;
 * optional "only under this subtotal" gate; optional tax class.
 *
 * Settings live in MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_* configuration
 * keys and are mirrored back to the legacy
 * MODULE_ORDER_TOTAL_PAYMENTMODULEFEE_* keys on every save, because
 * other modules (one-page checkout fee preview, quote fee) still read
 * the legacy keys.
 *
 * @license GNU Public License V2.0
 */
declare(strict_types=1);
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }


class ZenxPaymentFeeManager
{
    public const VERSION = '1.0.3';
    public const PREFIX = 'MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_';
    public const LEGACY_PREFIX = 'MODULE_ORDER_TOTAL_PAYMENTMODULEFEE_';

    /** New key suffix => legacy key suffix (mirrored on save). */
    public const MIRROR = [
        'STATUS' => 'STATUS',
        'SORT_ORDER' => 'SORT_ORDER',
        'FEE_ALLOW' => 'FEE_ALLOW',
        'PAYMENT_MODULES' => 'PAYMENT_MODULES',
        'FEE' => 'FEE',
        'MIN' => 'MIN',
        'DESTINATION' => 'DESTINATION',
        'TAX_CLASS' => 'TAX_CLASS',
    ];

    public static function e($v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }

    private static function cfg(string $suffix, string $default = ''): string
    {
        $key = self::PREFIX . $suffix;
        if (defined($key)) {
            return (string)constant($key);
        }
        $legacy = self::LEGACY_PREFIX . (self::MIRROR[$suffix] ?? $suffix);
        if (defined($legacy)) {
            return (string)constant($legacy);
        }
        return $default;
    }

    /** Current settings as a plain array (constants, legacy fallback). */
    public static function settings(): array
    {
        return [
            'status' => self::cfg('STATUS', 'true'),
            'sort_order' => self::cfg('SORT_ORDER', '500'),
            'fee_allow' => self::cfg('FEE_ALLOW', 'false'),
            'payment_modules' => self::cfg('PAYMENT_MODULES', ''),
            'fee' => self::cfg('FEE', ''),
            'min' => self::cfg('MIN', '0'),
            'destination' => self::cfg('DESTINATION', 'both'),
            'tax_class' => self::cfg('TAX_CLASS', '0'),
            'display_title' => self::cfg('DISPLAY_TITLE', 'Online Service Fee'),
            'basis' => self::cfg('BASIS', 'subtotal_shipping'),
            'deduct_discounts' => self::cfg('DEDUCT_DISCOUNTS', 'true'),
            'max_fee' => self::cfg('MAX_FEE', '0'),
            'rounding' => self::cfg('ROUNDING', 'none'),
        ];
    }

    /**
     * Aligned payment-module => fee-string rules from settings.
     * Blank codes are dropped; a code with no matching fee gets ''.
     */
    public static function rules(?array $settings = null): array
    {
        $s = $settings ?? self::settings();
        $codes = array_map('trim', explode(',', (string)$s['payment_modules']));
        $fees = array_map('trim', explode(',', (string)$s['fee']));
        $rules = [];
        foreach ($codes as $i => $code) {
            if ($code === '') {
                continue;
            }
            $rules[$code] = $fees[$i] ?? '';
        }
        return $rules;
    }

    /** Installed payment module codes (no .php), in installed order. */
    public static function installedPaymentModules(): array
    {
        if (!defined('MODULE_PAYMENT_INSTALLED')) {
            return [];
        }
        $out = [];
        foreach (explode(';', (string)MODULE_PAYMENT_INSTALLED) as $code) {
            $code = trim(preg_replace('/\.php$/i', '', trim($code)));
            if ($code !== '') {
                $out[] = $code;
            }
        }
        return $out;
    }

    /**
     * Pure fee calculation (unit-testable).
     *
     * $in: payment, subtotal, shipping_cost, group_discount,
     *      coupon_amount, delivery_country_id, store_country_id
     * $s:  settings array (defaults to current settings)
     *
     * Returns [applies, fee, base, fee_string, reason].
     * Legacy parity: percentage base is subtotal + shipping, less the
     * group-pricing discount and coupon amount; the MIN gate charges
     * only when the subtotal is under MIN (0 = always charge).
     */
    public static function calculate(array $in, ?array $s = null): array
    {
        $s = $s ?? self::settings();
        $no = static fn(string $reason, string $feeString = ''): array => [
            'applies' => false, 'fee' => 0.0, 'base' => 0.0,
            'fee_string' => $feeString, 'reason' => $reason,
        ];
        if (($s['status'] ?? 'true') !== 'true') {
            return $no('Module is disabled.');
        }
        if (($s['fee_allow'] ?? 'false') !== 'true') {
            return $no('Payment fees are not allowed (Allow Payment Fee is off).');
        }
        $payment = trim((string)($in['payment'] ?? ''));
        if ($payment === '') {
            return $no('No payment method selected yet.');
        }
        $rules = self::rules($s);
        if (!array_key_exists($payment, $rules)) {
            return $no('No fee rule for payment method "' . $payment . '".');
        }
        $feeString = trim((string)$rules[$payment]);
        if ($feeString === '') {
            return $no('Fee rule for "' . $payment . '" is blank.', $feeString);
        }
        $deliveryCountry = (int)($in['delivery_country_id'] ?? 0);
        $storeCountry = (int)($in['store_country_id']
            ?? (defined('STORE_COUNTRY') ? STORE_COUNTRY : 0));
        switch ((string)($s['destination'] ?? 'both')) {
            case 'national':
                if ($deliveryCountry !== $storeCountry) {
                    return $no('Destination is international; fee is national only.', $feeString);
                }
                break;
            case 'international':
                if ($deliveryCountry === $storeCountry) {
                    return $no('Destination is national; fee is international only.', $feeString);
                }
                break;
            case 'both':
                break;
            default:
                return $no('Unknown destination setting.', $feeString);
        }
        $subtotal = (float)($in['subtotal'] ?? 0);
        $min = (float)($s['min'] ?? 0);
        if ($min > 0 && $subtotal >= $min) {
            return $no('Subtotal is at or over the ' . $min
                . ' gate; fee only applies under it.', $feeString);
        }
        $shipping = (float)($in['shipping_cost'] ?? 0);
        $basis = (string)($s['basis'] ?? 'subtotal_shipping');
        $base = $basis === 'subtotal' ? $subtotal : $subtotal + $shipping;
        if (($s['deduct_discounts'] ?? 'true') === 'true') {
            $base -= (float)($in['group_discount'] ?? 0);
            $base -= (float)($in['coupon_amount'] ?? 0);
        }
        if (str_ends_with($feeString, '%')) {
            $fee = $base * ((float)substr($feeString, 0, -1) / 100);
        } else {
            $fee = (float)$feeString;
            $base = 0.0;
        }
        $maxFee = (float)($s['max_fee'] ?? 0);
        if ($maxFee > 0 && $fee > $maxFee) {
            $fee = $maxFee;
        }
        if (($s['rounding'] ?? 'none') === 'cents') {
            $fee = round($fee, 2);
        }
        return [
            'applies' => true, 'fee' => $fee, 'base' => $base,
            'fee_string' => $feeString, 'reason' => 'Fee applies.',
        ];
    }

    /**
     * Save settings to the new keys and mirror the shared ones back to
     * the legacy keys (only where the legacy row still exists).
     * $values: suffix => value for new keys.
     */
    public static function saveSettings(array $values): void
    {
        global $db;
        $config = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION : 'configuration';
        foreach ($values as $suffix => $value) {
            $key = self::PREFIX . $suffix;
            $db->Execute("UPDATE " . $config
                . " SET configuration_value = '" . zen_db_input((string)$value) . "'"
                . " WHERE configuration_key = '" . $key . "'");
            if (isset(self::MIRROR[$suffix])) {
                $legacyKey = self::LEGACY_PREFIX . self::MIRROR[$suffix];
                $db->Execute("UPDATE " . $config
                    . " SET configuration_value = '" . zen_db_input((string)$value) . "'"
                    . " WHERE configuration_key = '" . $legacyKey . "'");
            }
        }
        if (function_exists('zen_db_cache_flush')) {
            // no-op safeguard; db_cache is truncated by callers if needed
        }
    }

    /** Recent fee totals from orders_total (both new and legacy class). */
    public static function recentFeeStats(int $days = 30): array
    {
        global $db;
        $out = ['count' => 0, 'total' => 0.0, 'days' => $days];
        if (!isset($db)) {
            return $out;
        }
        $days = max(1, $days);
        $r = $db->Execute(
            "SELECT COUNT(*) AS c, COALESCE(SUM(ot.value),0) AS s"
            . " FROM " . TABLE_ORDERS_TOTAL . " ot"
            . " JOIN " . TABLE_ORDERS . " o ON o.orders_id = ot.orders_id"
            . " WHERE ot.class IN ('ot_zenx_payment_fee','ot_paymentmodulefee')"
            . " AND o.date_purchased >= DATE_SUB(NOW(), INTERVAL " . $days . " DAY)"
        );
        if (!$r->EOF) {
            $out['count'] = (int)$r->fields['c'];
            $out['total'] = (float)$r->fields['s'];
        }
        return $out;
    }
}
