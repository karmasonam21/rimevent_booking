<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

require_login();

if ((string) current_user_role() !== 'guard') {
    header('Location: home.php');
    exit;
}

header('Location: guard-home.php');
exit;
