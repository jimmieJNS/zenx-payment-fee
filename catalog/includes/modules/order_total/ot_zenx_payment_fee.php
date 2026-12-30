<?php
/**
 * zenX Payment Fee — order total module.
 *
 * Charges (or discounts, with a negative fee) by payment method:
 * a percentage of subtotal + shipping less group/coupon discounts,
 * or a flat amount. Clean-room replacement for the legacy
 * ot_paymentmodulefee module; the installer imports its settings and
 * swaps this module into its place in the installed list, so checkout
 * keeps charging exactly the same fees. Manage rules from
 * Modules > Order Total > Online Service Fee (Open Payment Fee Manager).
 *
 * @license GNU Public License V2.0
 */
declare(strict_types=1);
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }


class ot_zenx_payment_fee extends base
{
    public string $code = 'ot_zenx_payment_fee';
    public string $title;
    public string $description;
    public int|null $sort_order;
    public bool $enabled = false;
    public array $output = [];
    protected $_check;

    public function __construct()
    {
        $displayTitle = defined('MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_DISPLAY_TITLE')
            ? trim((string)MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_DISPLAY_TITLE) : '';
        // Customer-facing line: no zenX branding on the order.
        $this->title = $displayTitle !== '' ? $displayTitle
            : (defined('MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_TITLE')
                ? MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_TITLE : 'Online Service Fee');
        $this->description = defined('MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_DESCRIPTION')
            ? MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_DESCRIPTION
            : 'Payment-method fee or discount (percentage or flat). '
                . 'Manage the rules from Modules &gt; Order Total &gt; Online Service Fee (Open Payment Fee Manager).';
        if (defined('IS_ADMIN_FLAG') && IS_ADMIN_FLAG === true) {
            $this->description .= '<br><br><a href="index.php?cmd=zenx_payment_fee"'
                . ' class="btn btn-primary" role="button">Open Payment Fee Manager</a>';
        }
        $sort = defined('MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_SORT_ORDER')
            ? MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_SORT_ORDER : null;
        $this->sort_order = ($sort === null || $sort === '') ? null : (int)$sort;
        $this->enabled = $this->sort_order !== null
            && defined('MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_STATUS')
            && MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_STATUS === 'true';
    }

    public function process(): void
    {
        global $order, $currencies, $ot_group_pricing;
        if (!$this->enabled || !isset($order)) {
            return;
        }
        if (!class_exists('ZenxPaymentFeeManager')) {
            $manager = dirname(__DIR__, 2) . '/classes/ZenxPaymentFeeManager.php';
            if (is_file($manager)) {
                require_once $manager;
            }
        }
        if (!class_exists('ZenxPaymentFeeManager')) {
            return;
        }
        $groupDiscount = 0.0;
        if (isset($ot_group_pricing->output[0]['value'])) {
            $groupDiscount = (float)$ot_group_pricing->output[0]['value'];
        }
        $result = ZenxPaymentFeeManager::calculate([
            'payment' => (string)($_SESSION['payment'] ?? ''),
            'subtotal' => (float)($order->info['subtotal'] ?? 0),
            'shipping_cost' => (float)($order->info['shipping_cost'] ?? 0),
            'group_discount' => $groupDiscount,
            'coupon_amount' => (float)($order->info['coupon_amount'] ?? 0),
            'delivery_country_id' => (int)($order->delivery['country_id']
                ?? $order->delivery['country']['id'] ?? 0),
            'store_country_id' => defined('STORE_COUNTRY') ? (int)STORE_COUNTRY : 0,
        ]);
        if (!$result['applies']) {
            return;
        }
        $fee = (float)$result['fee'];

        $taxClassId = defined('MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_TAX_CLASS')
            ? (int)MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_TAX_CLASS : 0;
        $taxAddress = zen_get_tax_locations();
        $taxRate = zen_get_tax_rate(
            $taxClassId,
            $taxAddress['country_id'] ?? null,
            $taxAddress['zone_id'] ?? null
        );
        $taxAmount = zen_calculate_tax($fee, $taxRate);
        if ($taxAmount != 0) {
            $taxDescription = zen_get_tax_description(
                $taxClassId,
                $taxAddress['country_id'] ?? null,
                $taxAddress['zone_id'] ?? null
            );
            $order->info['tax'] = ($order->info['tax'] ?? 0) + $taxAmount;
            $unknown = defined('TEXT_UNKNOWN_TAX_RATE') ? TEXT_UNKNOWN_TAX_RATE : null;
            if ((string)$taxDescription !== '' && $taxDescription !== $unknown) {
                $order->info['tax_groups'][$taxDescription] =
                    ($order->info['tax_groups'][$taxDescription] ?? 0) + $taxAmount;
            }
        }
        $order->info['total'] = ($order->info['total'] ?? 0) + $fee + $taxAmount;

        $display = (defined('DISPLAY_PRICE_WITH_TAX')
            && DISPLAY_PRICE_WITH_TAX === 'true') ? $fee + $taxAmount : $fee;
        $this->output[] = [
            'title' => $this->title . ':',
            'text' => $currencies->format(
                $display, true,
                $order->info['currency'] ?? DEFAULT_CURRENCY,
                $order->info['currency_value'] ?? 1.0
            ),
            'value' => $display,
        ];
    }

    public function check(): int
    {
        global $db;
        if (!isset($this->_check)) {
            $result = $db->Execute(
                "SELECT configuration_value FROM " . TABLE_CONFIGURATION
                . " WHERE configuration_key = 'MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_STATUS'"
            );
            $this->_check = $result->RecordCount();
        }
        return (int)$this->_check;
    }

    public function keys(): array
    {
        return [
            'MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_STATUS',
            'MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_SORT_ORDER',
            'MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_FEE_ALLOW',
            'MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_PAYMENT_MODULES',
            'MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_FEE',
            'MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_MIN',
            'MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_DESTINATION',
            'MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_TAX_CLASS',
            'MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_DISPLAY_TITLE',
            'MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_BASIS',
            'MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_DEDUCT_DISCOUNTS',
            'MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_MAX_FEE',
            'MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_ROUNDING',
        ];
    }

    public function install(): void
    {
        global $db;
        // Inherit the legacy ot_paymentmodulefee setup when it exists.
        $legacy = [];
        $result = $db->Execute(
            "SELECT configuration_key, configuration_value FROM " . TABLE_CONFIGURATION
            . " WHERE configuration_key LIKE 'MODULE\\_ORDER\\_TOTAL\\_PAYMENTMODULEFEE\\_%'"
        );
        while (!$result->EOF) {
            $legacy[$result->fields['configuration_key']] = $result->fields['configuration_value'];
            $result->MoveNext();
        }
        $get = static fn(string $suffix, string $default): string =>
            (string)($legacy['MODULE_ORDER_TOTAL_PAYMENTMODULEFEE_' . $suffix] ?? $default);
        $bool = "zen_cfg_select_option(array('true', 'false'), ";
        $rows = [
            ['Enable Payment Fee', 'STATUS', $get('STATUS', 'true') === 'true' ? 'true' : 'false',
             'Charge a fee (or give a discount) by payment method? Rules are managed from Modules &gt; Order Total &gt; Online Service Fee (Open Payment Fee Manager).<br><a href="index.php?cmd=zenx_payment_fee" class="btn btn-primary" role="button" style="margin-top:6px">Open Payment Fee Manager</a>', 1, $bool, null],
            ['Sort Order', 'SORT_ORDER', $get('SORT_ORDER', '500'),
             'Sort order of display. Lowest is displayed first.', 2, null, null],
            ['Allow Payment Fee', 'FEE_ALLOW', $get('FEE_ALLOW', 'false'),
             'Do you want to allow payment-method fees?', 3, $bool, null],
            ['Payment Modules', 'PAYMENT_MODULES', $get('PAYMENT_MODULES', ''),
             'Payment module codes that carry a fee, separated by commas (no spaces). Managed on the Payment Rules tab.', 4, null, null],
            ['Fee', 'FEE', $get('FEE', ''),
             'Fee for each payment module above, in the same order: a percentage with % (e.g. 3.25%) or a flat amount (e.g. 5). Negative gives a discount.', 5, null, null],
            ['Only Charge Under Subtotal', 'MIN', $get('MIN', '0'),
             'Only charge the fee on orders with a subtotal under this amount. 0 = always charge.', 6, null, null],
            ['Destination', 'DESTINATION', $get('DESTINATION', 'both'),
             'Apply the fee for orders delivered nationally, internationally, or both.', 7,
             "zen_cfg_select_option(array('national', 'international', 'both'), ", null],
            ['Tax Class', 'TAX_CLASS', $get('TAX_CLASS', '0'),
             'Use the following tax class on the payment fee.', 8,
             'zen_cfg_pull_down_tax_classes(', 'zen_get_tax_class_title'],
            ['Checkout Line Title', 'DISPLAY_TITLE', 'Online Service Fee',
             'Title shown to the customer on the checkout / order totals line.', 9, null, null],
            ['Percentage Basis', 'BASIS', 'subtotal_shipping',
             'What a percentage fee is taken on.', 10,
             "zen_cfg_select_option(array('subtotal_shipping', 'subtotal'), ", null],
            ['Deduct Group / Coupon Discounts', 'DEDUCT_DISCOUNTS', 'true',
             'Subtract group-pricing and coupon discounts from the percentage base (legacy behaviour).', 11, $bool, null],
            ['Maximum Fee Per Order', 'MAX_FEE', '0',
             'Cap a positive fee per order. 0 = no cap.', 12, null, null],
            ['Rounding', 'ROUNDING', 'none',
             'Round the fee to cents, or leave unrounded (legacy behaviour).', 13,
             "zen_cfg_select_option(array('none', 'cents'), ", null],
        ];
        foreach ($rows as [$title, $suffix, $value, $desc, $order, $setFn, $useFn]) {
            $db->Execute(
                "INSERT INTO " . TABLE_CONFIGURATION
                . " (configuration_title, configuration_key, configuration_value,"
                . " configuration_description, configuration_group_id, sort_order,"
                . " use_function, set_function, date_added) VALUES ('"
                . zen_db_input($title) . "', 'MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_"
                . $suffix . "', '" . zen_db_input($value)
                . "', '" . zen_db_input($desc) . "', '6', '" . (int)$order . "', "
                . ($useFn ? "'" . $useFn . "'" : 'NULL') . ", "
                . ($setFn ? "'" . zen_db_input($setFn) . "'" : 'NULL') . ", now())"
            );
        }
    }

    public function remove(): void
    {
        global $db;
        // Legacy keys are retained so the old module can be restored.
        $db->Execute(
            "DELETE FROM " . TABLE_CONFIGURATION
            . " WHERE configuration_key LIKE 'MODULE\\_ORDER\\_TOTAL\\_ZENX\\_PAYMENT\\_FEE\\_%'"
        );
    }
}
