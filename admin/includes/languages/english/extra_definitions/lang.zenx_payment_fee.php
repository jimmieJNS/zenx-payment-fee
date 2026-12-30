<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
$define = [
    'BOX_ZENX_PAYMENT_FEE' => 'zenX Payment Fee',
];
return $define;
