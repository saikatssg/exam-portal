<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/middleware/rbac.php';
require_once __DIR__ . '/../../php/helpers/response.php';

require_page_access('PG010');
redirect(is_admin() ? app_url('web/admin/reports.php') : app_url('web/mobilizer/reports.php'));
