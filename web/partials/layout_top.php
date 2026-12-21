<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/middleware/rbac.php';
require_once __DIR__ . '/../../php/helpers/response.php';
require_once __DIR__ . '/../../php/services/NavigationService.php';

$authUser = requireAuth();
$activeNav = $activeNav ?? 'dashboard';
$pageTitle = $pageTitle ?? 'Dashboard';
$flashes = consume_flashes();
$homeLink = is_admin() ? app_url('web/admin/dashboard.php') : app_url('web/mobilizer/dashboard.php');
$dynamicPages = NavigationService::getAccessiblePages($authUser);
$sidebarSections = NavigationService::getGroupedSidebarSections($dynamicPages, is_admin());

$navMap = [
    'dashboard'        => ['PG012'],
    'masters'          => ['PG011'],
    'batches'          => ['PG003'],
    'student_import'   => ['PG015'],
    'biometric_verify' => ['PG005', 'PG004'],
    'students'         => ['PG004'],
    'examination'      => ['PG006'],
    'result_import'    => ['PG007'],
    'results'          => ['PG008'],
    'payments'         => ['PG009'],
    'reports'          => ['PG010'],
];
$activePgIds = $navMap[$activeNav] ?? [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> — NIELIT Kolkata Exam Portal</title>
    <link rel="icon" type="image/png" href="<?= e(app_url('images/nielit_bgremove_fav.png')) ?>">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?= e(app_url('fonts/fontawesome.css')) ?>">
    <link rel="stylesheet" href="<?= e(app_url('fonts/light.css')) ?>">
    <link rel="stylesheet" href="<?= e(app_url('fonts/sharp-light.css')) ?>">
    <link rel="stylesheet" href="<?= e(app_url('fonts/solid.css')) ?>">
    <link rel="stylesheet" href="<?= e(app_url('css/theme.css')) ?>">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark navbar-nielit sticky-top px-3">
    <a class="navbar-brand fw-semibold d-flex align-items-center gap-2" href="<?= e($homeLink) ?>">
        <img src="<?= e(app_url('images/nielit_bgremove_fav.png')) ?>" alt="NIELIT" style="height:28px;width:auto;background:#fff;border-radius:4px;padding:1px 4px;">
        <span class="badge badge-role">NIELIT KOLKATA</span>
        <span class="fs-6">Student Exam Portal</span>
    </a>
    <div class="ms-auto d-flex align-items-center gap-3 text-white">
        <a href="<?= e(app_url('index.php')) ?>" class="btn btn-sm btn-outline-light d-none d-md-inline-flex align-items-center gap-1">
            <i class="fa-light fa-house"></i> Public Home
        </a>
        <div class="text-end d-none d-sm-block">
            <div class="small fw-semibold"><?= e($authUser['name']) ?></div>
            <div class="small opacity-75">
                <?= e($authUser['role']) ?>
                <?php if ($authUser['role'] === 'MOBILIZER'): ?>
                    · Code <?= e($authUser['mobcode']) ?> (<?= e($authUser['orgname']) ?>)
                <?php else: ?>
                    · Admin Code <?= e($authUser['admin_code'] ?? '01') ?>
                <?php endif; ?>
            </div>
        </div>
        <form method="post" action="<?= e(app_url('index.php?action=logout')) ?>" class="m-0">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-sm btn-outline-light">
                <i class="fa-light fa-right-from-bracket me-1"></i> Logout
            </button>
        </form>
    </div>
</nav>

<div class="container-fluid">
    <div class="row">
        <aside class="col-lg-2 col-md-3 px-0 sidebar-nielit">
            <div class="py-3">
                <div class="px-3 text-uppercase text-muted fw-bold" style="font-size:0.7rem;letter-spacing:.08em">
                    <?= is_admin() ? 'NIELIT Admin (All Privileges)' : 'Mobilizer Portal' ?>
                </div>
                <nav class="nav flex-column mt-2">
                    <a class="nav-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>" href="<?= e($homeLink) ?>">
                        <i class="fa-light fa-gauge-high me-2"></i>Dashboard
                    </a>
                    <?php if (is_admin()): ?>
                        <?php foreach ($sidebarSections as $sec): ?>
                            <?php
                            $collapseId = 'sideGrp_' . preg_replace('/[^A-Za-z0-9_]/', '_', $sec['key']);
                            ?>
                            <button class="nav-link d-flex justify-content-between align-items-center text-start w-100 border-0 bg-transparent mt-1 fw-semibold text-dark"
                                    type="button" data-bs-toggle="collapse" data-bs-target="#<?= e($collapseId) ?>"
                                    aria-expanded="true" aria-controls="<?= e($collapseId) ?>">
                                <span class="small text-uppercase" style="font-size:0.72rem;letter-spacing:.05em;"><?= e($sec['label']) ?></span>
                                <i class="fa-light fa-chevron-down small"></i>
                            </button>
                            <div class="collapse show" id="<?= e($collapseId) ?>">
                                <?php foreach ($sec['items'] as $dp): ?>
                                    <?php $isActive = in_array($dp['pgid'], $activePgIds, true); ?>
                                    <a class="nav-link ps-4 <?= $isActive ? 'active' : '' ?>"
                                       href="<?= e($dp['resolved_url']) ?>"
                                       <?= !empty($dp['is_external']) ? 'target="_blank" rel="noopener noreferrer"' : '' ?>>
                                        <i class="<?= e($dp['icon_class']) ?> me-2" style="width:16px;text-align:center;"></i><?= e($dp['page_name']) ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?php foreach ($sidebarSections[0]['items'] ?? [] as $dp): ?>
                            <?php $isActive = in_array($dp['pgid'], $activePgIds, true); ?>
                            <a class="nav-link <?= $isActive ? 'active' : '' ?>"
                               href="<?= e($dp['resolved_url']) ?>"
                               <?= !empty($dp['is_external']) ? 'target="_blank" rel="noopener noreferrer"' : '' ?>>
                                <i class="<?= e($dp['icon_class']) ?> me-2" style="width:16px;text-align:center;"></i><?= e($dp['page_name']) ?>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </nav>
            </div>
        </aside>
        <main class="col-lg-10 col-md-9 p-4">
            <?php foreach ($flashes as $fl): ?>
                <div class="alert alert-<?= e($fl['type']) ?> alert-dismissible fade show" role="alert">
                    <?= e($fl['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endforeach; ?>
