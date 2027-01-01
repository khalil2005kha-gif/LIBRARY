<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';

logoutUserSession();

header('Location: index.php');
exit;
