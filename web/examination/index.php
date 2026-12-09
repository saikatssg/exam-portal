<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/middleware/rbac.php';
require_once __DIR__ . '/../../php/helpers/response.php';

require_page_access('PG006');
redirect(is_admin() ? app_url('web/admin/exam_admit.php') : app_url('web/mobilizer/results.php'));
