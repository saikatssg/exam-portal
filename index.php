<?php
declare(strict_types=1);

require_once __DIR__ . '/php/auth/middleware.php';
require_once __DIR__ . '/php/helpers/response.php';
require_once __DIR__ . '/php/services/NavigationService.php';

startSecureSession();

$action = $_GET['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    if ($action === 'logout') {
        logoutUser();
        startSecureSession();
        flash('info', 'You have been signed out safely.');
        redirect(app_url('index.php'));
    }

    if ($action === 'login') {
        $username = (string) ($_POST['username'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $res = attemptLogin($username, $password);

        if ($res['ok']) {
            flash('success', 'Welcome back, ' . $res['user']['name'] . '.');
            redirect(roleHomeUrl($res['user']));
        }

        flash('danger', $res['error']);
        redirect(app_url('index.php?login=1'));
    }
}

$existingUser = currentUser();
$navTree = NavigationService::getLandingNavbarTree($existingUser);
$flashes = consume_flashes();
$autoOpenLogin = isset($_GET['login']) || array_filter(
    $flashes,
    static fn(array $fl) => in_array($fl['type'], ['danger', 'warning'], true)
) !== [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NIELIT Kolkata — Student Exam &amp; Payment Portal</title>
    <link rel="icon" type="image/png" href="<?= e(app_url('images/nielit_bgremove_fav.png')) ?>">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="<?= e(app_url('css/theme.css')) ?>">
</head>
<body class="bg-white">

<!-- Institutional Top Banner -->
<header class="inst-topbar py-1">
    <div class="container">
        <img src="<?= e(app_url('images/nielitkolkata-title.png')) ?>"
             alt="National Institute of Electronics &amp; Information Technology, Kolkata — Ministry of Electronics and Information Technology, Government of India"
             class="inst-title-img mx-auto">
    </div>
</header>

<!-- Dynamic Role-Based Primary Navigation -->
<nav class="navbar navbar-expand-lg navbar-dark inst-nav sticky-top">
    <div class="container">
        <a class="navbar-brand fw-bold fs-6 me-3" href="<?= e(app_url('index.php')) ?>">NIELIT Kolkata</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainLandingNav" aria-controls="mainLandingNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainLandingNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 gap-lg-1">
                <?php foreach ($navTree as $node): ?>
                    <?php if (($node['type'] ?? 'link') === 'dropdown'): ?>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" id="<?= e($node['id']) ?>" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="<?= e($node['icon']) ?> me-1"></i><?= e($node['label']) ?>
                            </a>
                            <ul class="dropdown-menu" aria-labelledby="<?= e($node['id']) ?>">
                                <?php foreach ($node['items'] as $sub): ?>
                                    <li>
                                        <a class="dropdown-item d-flex align-items-center gap-2"
                                           href="<?= e($sub['resolved_url']) ?>"
                                           <?= !empty($sub['is_external']) ? 'target="_blank" rel="noopener noreferrer"' : '' ?>>
                                            <i class="<?= e($sub['icon_class']) ?> text-primary" style="width:16px;text-align:center;"></i>
                                            <span><?= e($sub['page_name']) ?></span>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </li>
                    <?php else: ?>
                        <?php $item = $node['page']; ?>
                        <li class="nav-item">
                            <a class="nav-link <?= $item['pgid'] === 'PG001' ? 'active' : '' ?>"
                               href="<?= e($item['resolved_url']) ?>"
                               <?= !empty($item['is_external']) ? 'target="_blank" rel="noopener noreferrer"' : '' ?>>
                                <i class="<?= e($item['icon_class']) ?> me-1"></i><?= e($item['page_name']) ?>
                            </a>
                        </li>
                    <?php endif; ?>
                <?php endforeach; ?>
            </ul>

            <div class="d-flex align-items-center gap-2 ms-lg-3 flex-shrink-0">
                <?php if ($existingUser === null): ?>
                    <button type="button" class="btn btn-sm btn-outline-light px-3 fw-semibold text-nowrap" data-bs-toggle="modal" data-bs-target="#loginModal">
                        <i class="fa-solid fa-right-to-bracket me-1"></i> Login
                    </button>
                <?php else: ?>
                    <a href="<?= e(roleHomeUrl($existingUser)) ?>" class="btn btn-sm btn-light text-primary fw-semibold text-nowrap">
                        <i class="fa-solid fa-gauge-high me-1"></i><?= e($existingUser['role']) ?> Dashboard
                    </a>
                    <form method="post" action="<?= e(app_url('index.php?action=logout')) ?>" class="m-0">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-sm btn-outline-light text-nowrap">
                            <i class="fa-solid fa-right-from-bracket me-1"></i> Logout
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<?php if ($flashes !== []): ?>
<div class="container mt-3">
    <?php foreach ($flashes as $fl): ?>
        <div class="alert alert-<?= e($fl['type']) ?> alert-dismissible fade show py-2 small mb-2" role="alert">
            <?= e($fl['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Hero Section (Video Background from media/video.mp4) -->
<section class="hero-banner" style="background-image: url('<?= e(app_url('images/hero-banner.jpg')) ?>');">
    <video class="hero-video" autoplay muted loop playsinline preload="metadata" poster="<?= e(app_url('images/hero-banner.jpg')) ?>">
        <source src="<?= e(app_url('media/video.mp4')) ?>" type="video/mp4">
    </video>
    <div class="hero-content">
        <h1 class="fw-normal mb-2" style="font-size:clamp(1.65rem, 3vw, 2.35rem);">
            Examination &amp; Certification Scheme <em class="fs-5 opacity-90">implemented by</em>
        </h1>
        <div class="fw-semibold mb-3" style="font-size:clamp(1.55rem, 2.8vw, 2.15rem);letter-spacing:0.04em;">
            NIELIT <span style="color:#FFC107;">KOLKATA</span>
        </div>
        <p class="mb-4 opacity-90 mx-auto" style="max-width:650px;font-size:0.95rem;">
            NIELIT, Kolkata (formerly DOEACC Society Kolkata Centre since 14.12.2002 and prior to that Regional Computer Centre, Calcutta)
        </p>
        <div class="d-flex flex-wrap justify-content-center gap-2">
            <?php if ($existingUser === null): ?>
                <button type="button" class="btn btn-warning fw-semibold px-4" data-bs-toggle="modal" data-bs-target="#loginModal">
                    <i class="fa-solid fa-right-to-bracket me-1"></i> Portal Login
                </button>
            <?php else: ?>
                <a href="<?= e(roleHomeUrl($existingUser)) ?>" class="btn btn-warning fw-semibold px-4">
                    <i class="fa-solid fa-arrow-right me-1"></i> Open <?= e($existingUser['role']) ?> Workspace
                </a>
            <?php endif; ?>
            <a href="#services" class="btn btn-outline-light px-4">Explore Modules</a>
        </div>
    </div>
</section>

<!-- About Us Split Section -->
<section id="about" class="border-bottom">
    <div class="container-fluid px-0">
        <div class="row g-0 align-items-stretch">
            <div class="col-lg-6 d-flex flex-column justify-content-center p-4 p-lg-5 bg-white">
                <h2 class="text-center fw-normal mb-4" style="font-size:2.2rem;color:#1A2440;">About Us</h2>
                <p class="text-secondary fs-6 lh-lg mb-3">
                    NIELIT, Kolkata (formerly DOEACC Society Kolkata Centre since 14.12.2002 and prior to that Regional Computer Centre, Calcutta) is an autonomous scientific society under the Ministry of Electronics and Information Technology (MeitY), Government of India.
                </p>
                <p class="text-secondary mb-0">
                    This West Bengal District Operations Exam Portal coordinates batch creation, candidate registration and Aadhaar verification, examination tracking, result processing, and monthly NIELIT HQ / Mobilizer payment voucher settlements across authorized partner mobilizers.
                </p>
            </div>
            <div class="col-lg-6">
                <img src="<?= e(app_url('images/header.jpg')) ?>" alt="NIELIT Kolkata Campus" class="about-split-img">
            </div>
        </div>
    </div>
</section>

<!-- Portal Services / Core Workflow Section -->
<section id="services" class="py-5" style="background-color:#F0F4F9;">
    <div class="container">
        <div class="text-center mb-4">
            <h3 class="fw-bold" style="color:#0F2340;">Portal Operations &amp; Modules</h3>
            <p class="text-muted small mb-0">Dynamic role-based access: Admin (NIELIT Kolkata) retains full privilege across all modules; Mobilizers are scoped by <code>mobcode</code> and <code>pageaccess</code>.</p>
        </div>
        <div class="row g-3">
            <?php
            $serviceCards = [
                [
                    'pgid' => 'PG003',
                    'icon' => 'fa-layer-group text-primary',
                    'title' => 'M1 · Batch Codes',
                    'desc' => 'Auto-generates canonical batch codes (<code>batchcode_master</code>) per mobilizer, district, course, and month.',
                    'url' => 'web/batches/index.php',
                    'btn' => 'Open Batches',
                ],
                [
                    'pgid' => 'PG004',
                    'icon' => 'fa-user-check text-info',
                    'title' => 'M2 · Student Info &amp; Verification',
                    'desc' => '15-column Excel registration import with AES-256-CBC Aadhaar encryption and verification status.',
                    'url' => 'web/students/index.php',
                    'btn' => 'Open Student Info',
                ],
                [
                    'pgid' => 'PG008',
                    'icon' => 'fa-square-poll-vertical text-success',
                    'title' => 'M3–M4 · Exam &amp; Results',
                    'desc' => 'EID admission for verified students, reappear tracking, result import, and pass/fail analytics.',
                    'url' => 'web/results/index.php',
                    'btn' => 'Open Results',
                ],
                [
                    'pgid' => 'PG009',
                    'icon' => 'fa-file-invoice-dollar text-danger',
                    'title' => 'M5–M6 · Payments &amp; Reports',
                    'desc' => 'Atomic NIELIT HQ (₹52.50/hr) and Mobilizer (₹20/hr − Exam Deductions) PDF vouchers &amp; FY reports.',
                    'url' => 'web/payments/index.php',
                    'btn' => 'Open Payments',
                ],
            ];
            foreach ($serviceCards as $sc):
                $canOpen = $existingUser !== null && NavigationService::hasAccess($sc['pgid'], $existingUser);
            ?>
            <div class="col-md-6 col-lg-3">
                <div class="card card-nielit h-100 bg-white">
                    <div class="card-body d-flex flex-column">
                        <div class="fs-4 mb-2"><i class="fa-solid <?= e($sc['icon']) ?>"></i></div>
                        <h6 class="fw-bold"><?= $sc['title'] ?></h6>
                        <p class="small text-muted mb-3 flex-grow-1"><?= $sc['desc'] ?></p>
                        <?php if ($existingUser === null): ?>
                            <button type="button" class="btn btn-sm btn-outline-primary align-self-start" data-bs-toggle="modal" data-bs-target="#loginModal">
                                Login to Access
                            </button>
                        <?php elseif ($canOpen): ?>
                            <a href="<?= e(app_url($sc['url'])) ?>" class="btn btn-sm btn-outline-primary align-self-start"><?= e($sc['btn']) ?></a>
                        <?php else: ?>
                            <span class="badge bg-secondary align-self-start">Admin Privilege</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Institutional Footer -->
<footer class="py-4 text-white" style="background-color:#0F2340;border-top:3px solid #0A7EA4;">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2 small">
        <div>
            <strong>NIELIT Kolkata</strong> · Jadavpur University Campus, Kolkata – 700032 · West Bengal District Operations
        </div>
        <div class="opacity-75">
            PDO Prepared Statements · CSRF &amp; AES-256 Protected · Dynamic <code>pageaccess</code> RBAC
        </div>
    </div>
</footer>

<!-- Login Modal -->
<div class="modal fade" id="loginModal" tabindex="-1" aria-labelledby="loginModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg overflow-hidden rounded-4">
            <div class="modal-header text-white border-0 d-flex align-items-center gap-3" style="background-color:#0F2340;border-bottom:4px solid #0A7EA4 !important;">
                <img src="<?= e(app_url('images/nielit_logo.png')) ?>" alt="NIELIT" style="height:36px;width:auto;background:#fff;border-radius:6px;padding:2px 6px;">
                <div>
                    <span class="badge badge-role mb-1">NIELIT KOLKATA</span>
                    <h5 class="modal-title fw-bold" id="loginModalLabel">Portal Sign In</h5>
                </div>
                <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <?php foreach ($flashes as $fl): ?>
                    <div class="alert alert-<?= e($fl['type']) ?> py-2 small"><?= e($fl['message']) ?></div>
                <?php endforeach; ?>
                <form method="post" action="<?= e(app_url('index.php?action=login')) ?>" autocomplete="off">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label for="username" class="form-label fw-semibold small">Username</label>
                        <input type="text" class="form-control" id="username" name="username" required autofocus placeholder="GS123 / pratyusha / amal / biswarup">
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label fw-semibold small">Password</label>
                        <input type="password" class="form-control" id="password" name="password" required placeholder="Enter password">
                    </div>
                    <button type="submit" class="btn btn-navy w-100 py-2 fw-semibold">Sign In</button>
                </form>
            </div>
            <div class="modal-footer bg-light justify-content-center py-2 small text-muted">
                Admin (<code>01</code>) gets full access · Mobilizer (<code>02</code>) scoped by <code>mobcode</code> &amp; <code>pageaccess</code>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if ($autoOpenLogin && $existingUser === null): ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const el = document.getElementById('loginModal');
    if (el) new bootstrap.Modal(el).show();
});
</script>
<?php endif; ?>
</body>
</html>
