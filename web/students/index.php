<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/middleware/rbac.php';
require_once __DIR__ . '/../../php/helpers/response.php';

require_page_access('PG004');
redirect(is_admin() ? app_url('web/admin/biometric_verify.php') : app_url('web/mobilizer/students.php'));
