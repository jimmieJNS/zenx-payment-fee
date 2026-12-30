<?php
if (!defined('IS_ADMIN_FLAG') && !is_file('includes/application_top.php')) { die('Illegal Access'); }
/**
 * zenX Payment Fee — admin rules manager.
 * Dashboard / Payment Rules / Settings / Test Calculator / Help.
 * Original code.
 */
require 'includes/application_top.php';
require_once dirname(__DIR__) . '/catalog/includes/classes/ZenxPaymentFeeManager.php';

function zpf_e($v): string { return ZenxPaymentFeeManager::e($v); }
$token = $_SESSION['securityToken'] ?? '';
$action = (string)($_GET['action'] ?? '');

function zpf_redirect(string $tab = ''): void
{
    zen_redirect(zen_href_link(FILENAME_ZENX_PAYMENT_FEE,
        $tab !== '' ? 'tab=' . $tab : ''));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST['securityToken']) || !isset($_SESSION['securityToken'])
        || $_POST['securityToken'] !== $_SESSION['securityToken']) {
        $messageStack->add_session('Security token mismatch', 'error');
        zpf_redirect();
    }
    if ($action === 'save_rules') {
        $codes = [];
        $fees = [];
        $enabled = array_map('strval', (array)($_POST['rule_on'] ?? []));
        foreach ((array)($_POST['rule_code'] ?? []) as $i => $code) {
            $code = trim((string)$code);
            if ($code === '' || !in_array($code, $enabled, true)) {
                continue;
            }
            $fee = trim((string)(($_POST['rule_fee'] ?? [])[$i] ?? ''));
            if ($fee === '' || !preg_match('/^-?\d+(\.\d+)?%?$/', $fee)) {
                $messageStack->add_session(
                    'Rule for "' . $code . '" skipped: fee must be a number, '
                    . 'optionally ending in % (e.g. 3.25% or 5).', 'error');
                continue;
            }
            if (!in_array($code, $codes, true)) {
                $codes[] = $code;
                $fees[] = $fee;
            }
        }
        $customCode = trim((string)($_POST['custom_code'] ?? ''));
        $customFee = trim((string)($_POST['custom_fee'] ?? ''));
        if ($customCode !== '' && $customFee !== ''
            && preg_match('/^-?\d+(\.\d+)?%?$/', $customFee)
            && !in_array($customCode, $codes, true)) {
            $codes[] = $customCode;
            $fees[] = $customFee;
        }
        ZenxPaymentFeeManager::saveSettings([
            'PAYMENT_MODULES' => implode(',', $codes),
            'FEE' => implode(',', $fees),
        ]);
        $db->Execute("TRUNCATE TABLE " . TABLE_DB_CACHE);
        $messageStack->add_session('Payment fee rules saved ('
            . count($codes) . ' rule' . (count($codes) === 1 ? '' : 's') . ').', 'success');
        zpf_redirect('rules');
    }
    if ($action === 'save_settings') {
        $destination = (string)($_POST['destination'] ?? 'both');
        if (!in_array($destination, ['national', 'international', 'both'], true)) {
            $destination = 'both';
        }
        $basis = (string)($_POST['basis'] ?? 'subtotal_shipping');
        if (!in_array($basis, ['subtotal_shipping', 'subtotal'], true)) {
            $basis = 'subtotal_shipping';
        }
        $rounding = (string)($_POST['rounding'] ?? 'none');
        if (!in_array($rounding, ['none', 'cents'], true)) {
            $rounding = 'none';
        }
        ZenxPaymentFeeManager::saveSettings([
            'STATUS' => !empty($_POST['status']) ? 'true' : 'false',
            'FEE_ALLOW' => !empty($_POST['fee_allow']) ? 'true' : 'false',
            'DISPLAY_TITLE' => trim((string)($_POST['display_title'] ?? 'Online Service Fee')),
            'SORT_ORDER' => (string)(int)($_POST['sort_order'] ?? 500),
            'DESTINATION' => $destination,
            'MIN' => (string)max(0.0, (float)($_POST['min'] ?? 0)),
            'TAX_CLASS' => (string)(int)($_POST['tax_class'] ?? 0),
            'BASIS' => $basis,
            'DEDUCT_DISCOUNTS' => !empty($_POST['deduct_discounts']) ? 'true' : 'false',
            'MAX_FEE' => (string)max(0.0, (float)($_POST['max_fee'] ?? 0)),
            'ROUNDING' => $rounding,
        ]);
        $db->Execute("TRUNCATE TABLE " . TABLE_DB_CACHE);
        $messageStack->add_session('Payment fee settings saved.', 'success');
        zpf_redirect('settings');
    }
}

$settings = ZenxPaymentFeeManager::settings();
$rules = ZenxPaymentFeeManager::rules($settings);
$installed = ZenxPaymentFeeManager::installedPaymentModules();
$allCodes = array_values(array_unique(array_merge($installed, array_keys($rules))));
$stats = ZenxPaymentFeeManager::recentFeeStats(30);
$enabled = $settings['status'] === 'true' && $settings['fee_allow'] === 'true';

$taxClasses = [0 => 'None'];
$tc = $db->Execute("SELECT tax_class_id, tax_class_title FROM " . TABLE_TAX_CLASS
    . " ORDER BY tax_class_title");
while (!$tc->EOF) {
    $taxClasses[(int)$tc->fields['tax_class_id']] = (string)$tc->fields['tax_class_title'];
    $tc->MoveNext();
}

$test = null;
$testIn = [
    'payment' => (string)($_REQUEST['test_payment'] ?? ($allCodes[0] ?? '')),
    'subtotal' => (float)($_REQUEST['test_subtotal'] ?? 100),
    'shipping_cost' => (float)($_REQUEST['test_shipping'] ?? 0),
    'group_discount' => (float)($_REQUEST['test_group'] ?? 0),
    'coupon_amount' => (float)($_REQUEST['test_coupon'] ?? 0),
    'delivery_country_id' => (($_REQUEST['test_destination'] ?? 'national') === 'international')
        ? ((int)STORE_COUNTRY + 100000) : (int)STORE_COUNTRY,
    'store_country_id' => (int)STORE_COUNTRY,
];
if (isset($_REQUEST['test_payment'])) {
    $test = ZenxPaymentFeeManager::calculate($testIn, $settings);
}
$defaultTab = (string)($_GET['tab'] ?? ($test !== null ? 'test' : 'dashboard'));
if (!in_array($defaultTab, ['dashboard', 'rules', 'settings', 'test', 'help'], true)) {
    $defaultTab = 'dashboard';
}
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<meta charset="<?php echo CHARSET; ?>">
<title><?php echo TITLE; ?></title>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.zpf{--zx-card:#fff;--zx-text:#1c2b3a;--zx-muted:#5b6b7b;--zx-border:#cfdbe6;--zx-head:#eef4fa;--zx-accent:#1769c2;--zx-input:#fff}
.zpf form{display:block!important}
.zpf h1{margin-bottom:8px}
.zpf-badges{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 12px}
.zpf-badge{display:inline-block;padding:3px 11px;border-radius:999px;font-weight:700;font-size:12px;border:1px solid var(--zx-border);background:var(--zx-head);color:var(--zx-text);text-decoration:none}
.zpf-badge.on{background:#e9f9ef;color:#147a39;border-color:#1a9e4b}
.zpf-badge.off{background:#eef2f6;color:#43586b}
.zpf-badge.warn{background:#fff4e5;color:#92400e;border-color:#d97706}
.zpf-card{background:var(--zx-card);color:var(--zx-text);border:1px solid var(--zx-border);border-radius:10px;padding:14px 16px;margin:0 0 14px}
.zpf-card p{color:var(--zx-text)}
.zpf-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin:0 0 14px}
.zpf-stat{background:var(--zx-card);color:var(--zx-text);border:1px solid var(--zx-border);border-radius:10px;padding:12px}
.zpf-stat b{display:block;font-size:20px}
.zpf-stat span{color:var(--zx-muted);font-size:12px;font-weight:700;text-transform:uppercase}
.zpf-toolbar{position:sticky;top:0;z-index:30;background:var(--zx-card);border:1px solid var(--zx-border);border-radius:10px;padding:10px 12px;margin:0 0 14px;box-shadow:0 2px 8px rgba(0,0,0,.08)}
.zpf-tabs{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 10px}
.zpf-tab{appearance:none;border:1px solid var(--zx-accent);background:var(--zx-card);color:var(--zx-accent);border-radius:999px;padding:7px 15px;font-weight:700;cursor:pointer}
.zpf-tab:hover{background:var(--zx-head)}
.zpf-tab.active{background:var(--zx-accent);color:#fff}
.zpf-tools{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.zpf-tools input[type=search]{flex:1 1 220px;max-width:420px;padding:7px 10px;border:1px solid var(--zx-border);border-radius:8px;background:var(--zx-input);color:var(--zx-text)}
.zpf-unsaved{display:none;font-weight:700;color:#92400e}
.zpf-unsaved.show{display:inline}
.zpf-pane{display:none}
.zpf-pane.active{display:block}
.zpf.show-all .zpf-pane{display:block}
.zpf h2.zpf-sec{font-size:17px;margin:0 0 4px;padding:8px 12px;background:var(--zx-head);color:var(--zx-text);border:1px solid var(--zx-border);border-radius:8px}
.zpf-sec-help{color:var(--zx-muted);margin:8px 2px 12px}
.zpf-row{display:grid;grid-template-columns:290px 1fr;gap:8px 18px;padding:10px 2px;border-bottom:1px solid var(--zx-border);align-items:start}
.zpf-row:last-child{border-bottom:0}
.zpf-label{font-weight:700;color:var(--zx-text)}
.zpf-help{display:block;font-weight:400;color:var(--zx-muted);font-size:12px;margin-top:3px;line-height:1.45}
.zpf-field input[type=text],.zpf-field input[type=number],.zpf-field select{max-width:420px;width:100%;padding:7px 9px;border:1px solid var(--zx-border);border-radius:8px;background:var(--zx-input);color:var(--zx-text);box-sizing:border-box}
.zpf-field label{font-weight:400;color:var(--zx-text)}
.zpf table{width:100%;border-collapse:collapse}
.zpf th,.zpf td{text-align:left;padding:8px;border-bottom:1px solid var(--zx-border);vertical-align:top;color:var(--zx-text)}
.zpf td input[type=text]{width:120px;padding:6px 8px;border:1px solid var(--zx-border);border-radius:8px;background:var(--zx-input);color:var(--zx-text)}
.zpf .zpf-off{opacity:.55}
.zpf-result{font-size:16px}
@media(max-width:760px){.zpf-row{grid-template-columns:1fr}.zpf table{display:block;overflow-x:auto}}
@media (prefers-color-scheme:dark){
.zpf{--zx-card:#232b35;--zx-text:#e8eef5;--zx-muted:#a9b8c7;--zx-border:#3d4c5e;--zx-head:#2b3644;--zx-accent:#5b9bd9;--zx-input:#1b222c}
.zpf-badge.on{background:#14301f;color:#7ee2a3;border-color:#1a9e4b}
.zpf-badge.off{background:#2b3644;color:#c3d2e0}
.zpf-badge.warn{background:#3a2a12;color:#f5c177;border-color:#d97706}
.zpf-tab.active{background:#2f6fb3;color:#fff}
.zpf-unsaved{color:#f5c177}
}
html[data-theme="dark"] .zpf,body.dark .zpf,body.zenx-dark .zpf{--zx-card:#232b35;--zx-text:#e8eef5;--zx-muted:#a9b8c7;--zx-border:#3d4c5e;--zx-head:#2b3644;--zx-accent:#5b9bd9;--zx-input:#1b222c}
html[data-theme="dark"] .zpf .zpf-badge.on,body.dark .zpf .zpf-badge.on,body.zenx-dark .zpf .zpf-badge.on{background:#14301f;color:#7ee2a3}
html[data-theme="dark"] .zpf .zpf-badge.off,body.dark .zpf .zpf-badge.off,body.zenx-dark .zpf .zpf-badge.off{background:#2b3644;color:#c3d2e0}
html[data-theme="dark"] .zpf .zpf-badge.warn,body.dark .zpf .zpf-badge.warn,body.zenx-dark .zpf .zpf-badge.warn{background:#3a2a12;color:#f5c177}
html[data-theme="dark"] .zpf .zpf-tab.active,body.dark .zpf .zpf-tab.active,body.zenx-dark .zpf .zpf-tab.active{background:#2f6fb3;color:#fff}
html[data-theme="dark"] .zpf .zpf-unsaved,body.dark .zpf .zpf-unsaved,body.zenx-dark .zpf .zpf-unsaved{color:#f5c177}
</style>
<noscript><style>.zpf-pane{display:block}</style></noscript>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid zpf" id="zpfWrap" data-default-tab="<?php echo zpf_e($defaultTab); ?>">
<h1>zenX Payment Fee <span class="zpf-badge">v<?php echo ZenxPaymentFeeManager::VERSION; ?></span></h1>
<div class="zpf-badges">
<span class="zpf-badge <?php echo $enabled ? 'on' : 'off'; ?>">Fees <?php echo $enabled ? 'ON' : 'off'; ?></span>
<span class="zpf-badge"><?php echo count($rules); ?> rule<?php echo count($rules) === 1 ? '' : 's'; ?></span>
<span class="zpf-badge">Destination: <?php echo zpf_e($settings['destination']); ?></span>
<span class="zpf-badge">Line title: <?php echo zpf_e($settings['display_title']); ?></span>
<a class="zpf-badge" href="<?php echo zen_href_link(FILENAME_MODULES, 'set=ordertotal&module=ot_zenx_payment_fee'); ?>">&larr; Order Total modules</a>
</div>

<div class="zpf-toolbar">
<nav class="zpf-tabs" role="tablist" aria-label="Payment Fee sections">
<button type="button" class="zpf-tab" role="tab" data-zpf-tab="dashboard">Dashboard</button>
<button type="button" class="zpf-tab" role="tab" data-zpf-tab="rules">Payment Rules</button>
<button type="button" class="zpf-tab" role="tab" data-zpf-tab="settings">Settings</button>
<button type="button" class="zpf-tab" role="tab" data-zpf-tab="test">Test Calculator</button>
<button type="button" class="zpf-tab" role="tab" data-zpf-tab="help">Help</button>
</nav>
<div class="zpf-tools">
<input type="search" id="zpfSearch" placeholder="Search rules and settings…" aria-label="Search rules and settings">
<button type="button" class="btn btn-default" id="zpfExpand">Expand all</button>
<button type="button" class="btn btn-default" id="zpfCollapse" style="display:none">Collapse to tabs</button>
<span class="zpf-unsaved" id="zpfUnsaved">Unsaved changes</span>
</div>
</div>

<section class="zpf-pane" id="dashboard" role="tabpanel">
<div class="zpf-stats">
<div class="zpf-stat"><span>Fees</span><b><?php echo $enabled ? 'On' : 'Off'; ?></b></div>
<div class="zpf-stat"><span>Rules</span><b><?php echo count($rules); ?></b></div>
<div class="zpf-stat"><span>Fee lines, 30 days</span><b><?php echo (int)$stats['count']; ?></b></div>
<div class="zpf-stat"><span>Fees charged, 30 days</span><b>$<?php echo number_format((float)$stats['total'], 2); ?></b></div>
<div class="zpf-stat"><span>Sort order</span><b><?php echo zpf_e($settings['sort_order']); ?></b></div>
</div>
<div class="zpf-card zpf-searchable">
<h2 class="zpf-sec">Current rules</h2>
<?php if (empty($rules)) { ?>
<p>No payment-method fee rules yet. Add them on the Payment Rules tab.</p>
<?php } else { ?>
<table><tr><th>Payment method</th><th>Fee</th><th>Installed</th></tr>
<?php foreach ($rules as $code => $fee) { ?>
<tr class="zpf-searchable"><td><strong><?php echo zpf_e($code); ?></strong></td>
<td><?php echo zpf_e($fee); ?></td>
<td><?php echo in_array($code, $installed, true)
    ? '<span class="zpf-badge on">Yes</span>'
    : '<span class="zpf-badge warn">Not installed</span>'; ?></td></tr>
<?php } ?>
</table>
<?php } ?>
<p>A percentage fee is taken on
<?php echo $settings['basis'] === 'subtotal' ? 'the subtotal' : 'subtotal + shipping'; ?><?php
echo $settings['deduct_discounts'] === 'true'
    ? ', less group-pricing and coupon discounts' : ''; ?>.
Settings saved here are mirrored to the legacy payment-fee keys that
one-page checkout and quote previews read.</p>
</div>
</section>

<section class="zpf-pane zpf-card" id="rules" role="tabpanel">
<h2 class="zpf-sec">Payment Rules</h2>
<p class="zpf-sec-help">Tick a payment method and give it a fee: a percentage
(<strong>3.25%</strong>) or a flat amount (<strong>5</strong>). A negative fee
(<strong>-3%</strong>) gives a discount instead. Unticked methods charge no fee.</p>
<form method="post" id="zpfRulesForm"
  action="<?php echo zen_href_link(FILENAME_ZENX_PAYMENT_FEE, 'action=save_rules'); ?>">
<input type="hidden" name="securityToken" value="<?php echo zpf_e($token); ?>">
<table><tr><th>On</th><th>Payment method</th><th>Fee</th><th>Status</th></tr>
<?php foreach ($allCodes as $code) {
    $on = array_key_exists($code, $rules); ?>
<tr class="zpf-searchable<?php echo $on ? '' : ' zpf-off'; ?>">
<td><input type="checkbox" name="rule_on[]" value="<?php echo zpf_e($code); ?>"
  <?php echo $on ? 'checked' : ''; ?> aria-label="Charge fee for <?php echo zpf_e($code); ?>"></td>
<td><strong><?php echo zpf_e($code); ?></strong>
<input type="hidden" name="rule_code[]" value="<?php echo zpf_e($code); ?>"></td>
<td><input type="text" name="rule_fee[]" value="<?php echo zpf_e($rules[$code] ?? ''); ?>"
  placeholder="3.25%" aria-label="Fee for <?php echo zpf_e($code); ?>"></td>
<td><?php echo in_array($code, $installed, true)
    ? '<span class="zpf-badge on">Installed</span>'
    : '<span class="zpf-badge warn">Not installed</span>'; ?></td>
</tr>
<?php } ?>
<tr class="zpf-searchable">
<td></td>
<td><input type="text" name="custom_code" placeholder="custom_code" aria-label="Custom payment module code"></td>
<td><input type="text" name="custom_fee" placeholder="3.25%" aria-label="Custom fee"></td>
<td><span class="zpf-badge off">Add custom</span></td>
</tr>
</table>
<p style="margin-top:12px"><button type="submit" class="btn btn-primary">Save Rules</button></p>
</form>
</section>

<section class="zpf-pane zpf-card" id="settings" role="tabpanel">
<h2 class="zpf-sec">Settings</h2>
<p class="zpf-sec-help">Module switches and how the fee is figured. Defaults
match the legacy payment module fee exactly.</p>
<form method="post" id="zpfSettingsForm"
  action="<?php echo zen_href_link(FILENAME_ZENX_PAYMENT_FEE, 'action=save_settings'); ?>">
<input type="hidden" name="securityToken" value="<?php echo zpf_e($token); ?>">
<div class="zpf-row zpf-searchable">
<div class="zpf-label">Enable module<span class="zpf-help">Master switch for the order-total line.</span></div>
<div class="zpf-field"><label><input type="checkbox" name="status" value="1"
  <?php echo $settings['status'] === 'true' ? 'checked' : ''; ?>> Enabled</label></div>
</div>
<div class="zpf-row zpf-searchable">
<div class="zpf-label">Allow payment fee<span class="zpf-help">Second switch, kept from the legacy module. Both must be on to charge.</span></div>
<div class="zpf-field"><label><input type="checkbox" name="fee_allow" value="1"
  <?php echo $settings['fee_allow'] === 'true' ? 'checked' : ''; ?>> Allow fees</label></div>
</div>
<div class="zpf-row zpf-searchable">
<div class="zpf-label">Checkout line title<span class="zpf-help">What the customer reads on the totals line.</span></div>
<div class="zpf-field"><input type="text" name="display_title"
  value="<?php echo zpf_e($settings['display_title']); ?>"></div>
</div>
<div class="zpf-row zpf-searchable">
<div class="zpf-label">Sort order<span class="zpf-help">Where the fee line sits among the order totals. Lowest first.</span></div>
<div class="zpf-field"><input type="number" name="sort_order"
  value="<?php echo zpf_e($settings['sort_order']); ?>"></div>
</div>
<div class="zpf-row zpf-searchable">
<div class="zpf-label">Destination<span class="zpf-help">Apply the fee for national, international, or both deliveries.</span></div>
<div class="zpf-field"><select name="destination">
<?php foreach (['national', 'international', 'both'] as $d) { ?>
<option value="<?php echo $d; ?>" <?php echo $settings['destination'] === $d ? 'selected' : ''; ?>><?php echo ucfirst($d); ?></option>
<?php } ?>
</select></div>
</div>
<div class="zpf-row zpf-searchable">
<div class="zpf-label">Only charge under subtotal<span class="zpf-help">Fee applies only when the subtotal is under this amount. 0 = always charge.</span></div>
<div class="zpf-field"><input type="number" step="0.01" min="0" name="min"
  value="<?php echo zpf_e($settings['min']); ?>"></div>
</div>
<div class="zpf-row zpf-searchable">
<div class="zpf-label">Tax class<span class="zpf-help">Tax applied on top of the fee.</span></div>
<div class="zpf-field"><select name="tax_class">
<?php foreach ($taxClasses as $id => $title) { ?>
<option value="<?php echo (int)$id; ?>" <?php echo (int)$settings['tax_class'] === $id ? 'selected' : ''; ?>><?php echo zpf_e($title); ?></option>
<?php } ?>
</select></div>
</div>
<div class="zpf-row zpf-searchable">
<div class="zpf-label">Percentage basis<span class="zpf-help">What a percentage fee is taken on.</span></div>
<div class="zpf-field"><select name="basis">
<option value="subtotal_shipping" <?php echo $settings['basis'] === 'subtotal_shipping' ? 'selected' : ''; ?>>Subtotal + shipping</option>
<option value="subtotal" <?php echo $settings['basis'] === 'subtotal' ? 'selected' : ''; ?>>Subtotal only</option>
</select></div>
</div>
<div class="zpf-row zpf-searchable">
<div class="zpf-label">Deduct discounts<span class="zpf-help">Subtract group-pricing and coupon discounts from the percentage base.</span></div>
<div class="zpf-field"><label><input type="checkbox" name="deduct_discounts" value="1"
  <?php echo $settings['deduct_discounts'] === 'true' ? 'checked' : ''; ?>> Deduct group / coupon</label></div>
</div>
<div class="zpf-row zpf-searchable">
<div class="zpf-label">Maximum fee per order<span class="zpf-help">Cap a positive fee. 0 = no cap.</span></div>
<div class="zpf-field"><input type="number" step="0.01" min="0" name="max_fee"
  value="<?php echo zpf_e($settings['max_fee']); ?>"></div>
</div>
<div class="zpf-row zpf-searchable">
<div class="zpf-label">Rounding<span class="zpf-help">Round the fee to cents, or leave unrounded.</span></div>
<div class="zpf-field"><select name="rounding">
<option value="none" <?php echo $settings['rounding'] === 'none' ? 'selected' : ''; ?>>None (legacy)</option>
<option value="cents" <?php echo $settings['rounding'] === 'cents' ? 'selected' : ''; ?>>Round to cents</option>
</select></div>
</div>
<p style="margin-top:12px"><button type="submit" class="btn btn-primary">Save Settings</button></p>
</form>
</section>

<section class="zpf-pane zpf-card" id="test" role="tabpanel">
<h2 class="zpf-sec">Test Calculator</h2>
<p class="zpf-sec-help">Figure a fee with the current rules and settings.
Nothing is saved or charged.</p>
<form method="get" action="<?php echo zen_href_link(FILENAME_ZENX_PAYMENT_FEE); ?>">
<div class="zpf-row zpf-searchable">
<div class="zpf-label">Payment method</div>
<div class="zpf-field"><select name="test_payment">
<?php foreach ($allCodes as $code) { ?>
<option value="<?php echo zpf_e($code); ?>" <?php echo $testIn['payment'] === $code ? 'selected' : ''; ?>><?php echo zpf_e($code); ?></option>
<?php } ?>
</select></div>
</div>
<div class="zpf-row zpf-searchable">
<div class="zpf-label">Subtotal</div>
<div class="zpf-field"><input type="number" step="0.01" name="test_subtotal"
  value="<?php echo zpf_e($testIn['subtotal']); ?>"></div>
</div>
<div class="zpf-row zpf-searchable">
<div class="zpf-label">Shipping cost</div>
<div class="zpf-field"><input type="number" step="0.01" name="test_shipping"
  value="<?php echo zpf_e($testIn['shipping_cost']); ?>"></div>
</div>
<div class="zpf-row zpf-searchable">
<div class="zpf-label">Group discount</div>
<div class="zpf-field"><input type="number" step="0.01" name="test_group"
  value="<?php echo zpf_e($testIn['group_discount']); ?>"></div>
</div>
<div class="zpf-row zpf-searchable">
<div class="zpf-label">Coupon amount</div>
<div class="zpf-field"><input type="number" step="0.01" name="test_coupon"
  value="<?php echo zpf_e($testIn['coupon_amount']); ?>"></div>
</div>
<div class="zpf-row zpf-searchable">
<div class="zpf-label">Delivery destination</div>
<div class="zpf-field"><select name="test_destination">
<option value="national" <?php echo (($_REQUEST['test_destination'] ?? 'national') === 'national') ? 'selected' : ''; ?>>National</option>
<option value="international" <?php echo (($_REQUEST['test_destination'] ?? '') === 'international') ? 'selected' : ''; ?>>International</option>
</select></div>
</div>
<p style="margin-top:12px"><button type="submit" class="btn btn-primary">Calculate</button></p>
</form>
<?php if ($test !== null) { ?>
<div class="zpf-card zpf-result" style="margin-top:12px">
<?php if ($test['applies']) { ?>
Fee: <strong>$<?php echo number_format((float)$test['fee'], 2); ?></strong>
(<?php echo zpf_e($test['fee_string']); ?><?php
echo str_ends_with((string)$test['fee_string'], '%')
    ? ' of $' . number_format((float)$test['base'], 2) : ' flat'; ?>)
<?php } else { ?>
No fee — <?php echo zpf_e($test['reason']); ?>
<?php } ?>
</div>
<?php } ?>
</section>

<section class="zpf-pane zpf-card" id="help" role="tabpanel">
<h2 class="zpf-sec">Help</h2>
<p class="zpf-sec-help">How the payment fee works.</p>
<div class="zpf-searchable">
<p><strong>Rules.</strong> Each payment method can carry its own fee: a
percentage like 3.25% or a flat amount like 5. A negative fee gives a
discount for that payment method instead.</p>
<p><strong>Percentage base.</strong> By default a percentage is taken on
subtotal + shipping, less any group-pricing discount and coupon amount —
the same maths as the legacy payment module fee. Both can be changed on
the Settings tab.</p>
<p><strong>Gates.</strong> The fee only applies for the chosen destination
(national / international / both), and optionally only when the subtotal
is under a set amount.</p>
<p><strong>Tax.</strong> If a tax class is chosen, tax is added on the fee
and included in the order tax.</p>
<p><strong>Legacy keys.</strong> Settings are mirrored to the old
payment-fee configuration keys, because one-page checkout and quote fee
previews still read them. Edit fees here, not in the old module.</p>
</div>
</section>
</div>
<script>
(function(){
var wrap=document.getElementById('zpfWrap');
var tabs=Array.prototype.slice.call(wrap.querySelectorAll('[data-zpf-tab]'));
var panes=Array.prototype.slice.call(wrap.querySelectorAll('.zpf-pane'));
function show(id){
  tabs.forEach(function(t){t.classList.toggle('active',t.getAttribute('data-zpf-tab')===id);});
  panes.forEach(function(p){p.classList.toggle('active',p.id===id);});
}
tabs.forEach(function(t){
  t.addEventListener('click',function(){
    wrap.classList.remove('show-all');
    document.getElementById('zpfExpand').style.display='';
    document.getElementById('zpfCollapse').style.display='none';
    show(t.getAttribute('data-zpf-tab'));
  });
});
show(wrap.getAttribute('data-default-tab')||'dashboard');
document.getElementById('zpfExpand').addEventListener('click',function(){
  wrap.classList.add('show-all');
  this.style.display='none';
  document.getElementById('zpfCollapse').style.display='';
});
document.getElementById('zpfCollapse').addEventListener('click',function(){
  wrap.classList.remove('show-all');
  this.style.display='none';
  document.getElementById('zpfExpand').style.display='';
});
var search=document.getElementById('zpfSearch');
search.addEventListener('input',function(){
  var q=this.value.trim().toLowerCase();
  wrap.querySelectorAll('.zpf-searchable').forEach(function(el){
    el.style.display=(!q||el.textContent.toLowerCase().indexOf(q)>-1)?'':'none';
  });
  if(q){wrap.classList.add('show-all');}
});
var unsaved=document.getElementById('zpfUnsaved');
wrap.querySelectorAll('form').forEach(function(f){
  f.addEventListener('input',function(){unsaved.classList.add('show');});
  f.addEventListener('submit',function(){unsaved.classList.remove('show');});
});
})();
</script>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
