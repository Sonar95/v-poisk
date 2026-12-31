<?php
// Compatibility route. The authenticated handler checks ownership and report type.
$_POST['action'] = 'hide';
require __DIR__ . '/user_change_status.php';
