<?php
declare(strict_types=1);

require_once __DIR__ . '/../php/auth/middleware.php';
require_once __DIR__ . '/../php/helpers/response.php';

$user = requireAuth();
redirect(roleHomeUrl($user));
