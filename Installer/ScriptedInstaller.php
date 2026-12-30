<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

/**
 * zenX Payment Fee installer (v1.0.3).
 * Registers the Modules > Order Total > Online Service Fee (Open Payment Fee Manager) manager page (this is an
 * order-total module: no separate menu entry of its own — the page is
 * registered display_on_menu='N' and reached from Modules > Order Total
 * > Online Service Fee via its Open Payment Fee Manager button) and — when the
 * legacy ot_paymentmodulefee module is present — imports its settings
 * and swaps ot_zenx_payment_fee.php into its place in the installed
 * order-total list so checkout keeps charging exactly the same fees.
 * Legacy configuration keys are retained and kept mirrored, because
 * one-page checkout and quote fee previews still read them.
 * Uninstall deregisters the page and removes the new order-total
 * settings; legacy keys remain for a manual restore.
 */
class ScriptedInstaller extends ScriptedInstallBase
{
    private function registerAdminPage(): void
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        // v1.0.2: no separate Modules menu entry; hidden page reached
        // from the Order Total edit screen. Migrate any older Tools
        // registration, carrying
        // its profile assignments over to the new page key.
        $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages_to_profiles (profile_id, page_key)"
            . " SELECT profile_id, 'modulesZenxPaymentFee' FROM " . $p . "admin_pages_to_profiles"
            . " WHERE page_key = 'toolsZenxPaymentFee'");
        if (function_exists('zen_register_admin_page') && function_exists('zen_page_key_exists')) {
            if (!zen_page_key_exists('modulesZenxPaymentFee')) {
                zen_register_admin_page('modulesZenxPaymentFee', 'BOX_ZENX_PAYMENT_FEE',
                    'FILENAME_ZENX_PAYMENT_FEE', '', 'modules', 'N', 28);
            }
        } else {
            $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages"
                . " (page_key, language_key, main_page, page_params, menu_key, display_on_menu, sort_order)"
                . " VALUES ('modulesZenxPaymentFee','BOX_ZENX_PAYMENT_FEE','FILENAME_ZENX_PAYMENT_FEE','','modules','N',28)");
        }
        // Ensure placement even if the row already existed elsewhere.
        $db->Execute("UPDATE " . $p . "admin_pages SET menu_key = 'modules', display_on_menu = 'N', sort_order = 28"
            . " WHERE page_key = 'modulesZenxPaymentFee'");
        if (function_exists('zen_deregister_admin_pages')) {
            zen_deregister_admin_pages(['toolsZenxPaymentFee']);
        } else {
            $db->Execute("DELETE FROM " . $p . "admin_pages WHERE page_key = 'toolsZenxPaymentFee'");
        }
        $db->Execute("DELETE FROM " . $p . "admin_pages_to_profiles WHERE page_key = 'toolsZenxPaymentFee'");
        $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages_to_profiles (profile_id, page_key) VALUES (1, 'modulesZenxPaymentFee')");
        $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages_to_profiles (profile_id, page_key) VALUES (2, 'modulesZenxPaymentFee')");
    }

    /** Import legacy settings (first install) + swap installed list. */
    private function migrateLegacy(): void
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        $config = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION : $p . 'configuration';

        $exists = $db->Execute("SELECT configuration_key FROM " . $config
            . " WHERE configuration_key = 'MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_STATUS'");
        if ($exists->EOF) {
            require_once dirname(__DIR__)
                . '/catalog/includes/modules/order_total/ot_zenx_payment_fee.php';
            $module = new ot_zenx_payment_fee();
            $module->install();
        }

        $row = $db->Execute("SELECT configuration_value FROM " . $config
            . " WHERE configuration_key = 'MODULE_ORDER_TOTAL_INSTALLED'");
        if (!$row->EOF) {
            $installed = array_values(array_filter(array_map('trim',
                explode(';', (string)$row->fields['configuration_value']))));
            if (!in_array('ot_zenx_payment_fee.php', $installed, true)) {
                $pos = array_search('ot_paymentmodulefee.php', $installed, true);
                if ($pos !== false) {
                    $installed[$pos] = 'ot_zenx_payment_fee.php';
                } else {
                    $totalPos = array_search('ot_total.php', $installed, true);
                    if ($totalPos === false) {
                        $installed[] = 'ot_zenx_payment_fee.php';
                    } else {
                        array_splice($installed, $totalPos, 0, ['ot_zenx_payment_fee.php']);
                    }
                }
                $db->Execute("UPDATE " . $config
                    . " SET configuration_value = '" . zen_db_input(implode(';', $installed)) . "'"
                    . " WHERE configuration_key = 'MODULE_ORDER_TOTAL_INSTALLED'");
            } elseif (in_array('ot_paymentmodulefee.php', $installed, true)) {
                $installed = array_values(array_diff($installed, ['ot_paymentmodulefee.php']));
                $db->Execute("UPDATE " . $config
                    . " SET configuration_value = '" . zen_db_input(implode(';', $installed)) . "'"
                    . " WHERE configuration_key = 'MODULE_ORDER_TOTAL_INSTALLED'");
            }
        }
    }

    protected function executeInstall()
    {
        $this->registerAdminPage();
        $this->migrateLegacy();
        parent::executeInstall();
    }
    protected function executeUpgrade($oldVersion = null)
    {
        $this->registerAdminPage();
        $this->migrateLegacy();
        parent::executeUpgrade($oldVersion);
    }
    protected function executeUninstall()
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        if (function_exists('zen_deregister_admin_pages')) {
            zen_deregister_admin_pages(['modulesZenxPaymentFee', 'toolsZenxPaymentFee']);
        } else {
            $db->Execute("DELETE FROM " . $p . "admin_pages WHERE page_key IN ('modulesZenxPaymentFee','toolsZenxPaymentFee')");
        }
        $db->Execute("DELETE FROM " . $p . "admin_pages_to_profiles WHERE page_key IN ('modulesZenxPaymentFee','toolsZenxPaymentFee')");
        $config = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION : $p . 'configuration';
        $db->Execute("DELETE FROM " . $config
            . " WHERE configuration_key LIKE 'MODULE\\\\_ORDER\\\\_TOTAL\\\\_ZENX\\\\_PAYMENT\\\\_FEE\\\\_%'");
        $row = $db->Execute("SELECT configuration_value FROM " . $config
            . " WHERE configuration_key = 'MODULE_ORDER_TOTAL_INSTALLED'");
        if (!$row->EOF) {
            $installed = array_values(array_diff(
                array_filter(array_map('trim', explode(';', (string)$row->fields['configuration_value']))),
                ['ot_zenx_payment_fee.php']
            ));
            $db->Execute("UPDATE " . $config
                . " SET configuration_value = '" . zen_db_input(implode(';', $installed)) . "'"
                . " WHERE configuration_key = 'MODULE_ORDER_TOTAL_INSTALLED'");
        }
        parent::executeUninstall();
    }
}
