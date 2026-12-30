<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
$define = [
    'MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_TITLE' => 'Online Service Fee',
    'MODULE_ORDER_TOTAL_ZENX_PAYMENT_FEE_DESCRIPTION' => 'Payment-method fee or discount (percentage or flat). Manage the rules from Modules &gt; Order Total &gt; Online Service Fee (Open Payment Fee Manager).',
];
return $define;
