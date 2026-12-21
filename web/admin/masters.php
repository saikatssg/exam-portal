<?php
declare(strict_types=1);

require_once __DIR__ . '/../../php/auth/middleware.php';
require_once __DIR__ . '/../../php/services/MasterService.php';
require_once __DIR__ . '/../../php/services/NavigationService.php';

$admin = requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = $_POST['action'] ?? '';
    try {
        if ($act === 'assign_course') {
            MasterService::assignCourse((string) ($_POST['mobcode'] ?? ''), (string) ($_POST['course_code'] ?? ''), $admin['username']);
            flash('success', 'NSQF course authorized for mobilizer.');
        } elseif ($act === 'toggle_course_auth') {
            MasterService::toggleCourseAuth(
                (string) ($_POST['mobcode'] ?? ''),
                (string) ($_POST['course_code'] ?? ''),
                (int) ($_POST['status'] ?? 1),
                $admin['username']
            );
            flash('success', 'Course authorization status updated.');
        } elseif ($act === 'save_page') {
            NavigationService::savePage($_POST, $admin['username']);
            flash('success', 'Navigation page saved.');
        } elseif ($act === 'save_page_access') {
            NavigationService::updatePageAccess((string) ($_POST['pgid'] ?? ''), $_POST['usercodes'] ?? []);
            flash('success', 'Role access permissions updated for ' . (string) ($_POST['pgid'] ?? '') . '.');
        } elseif ($act === 'remove_unenrolled_mobs') {
            $removed = MasterService::removeUnenrolledMobilizers();
            flash('success', "Removed {$removed} unenrolled mobilizer record(s).");
        }
    } catch (Throwable $e) {
        flash('danger', $e->getMessage());
    }
    redirect(app_url('web/admin/masters.php'));
}

$activeNav = 'masters';
$pageTitle = 'Admin · Masters';
require __DIR__ . '/../partials/layout_top.php';

$data = MasterService::getOverview();
$navMgmt = NavigationService::getAdminManagementData();
$unenrolledMobs = MasterService::findUnenrolledMobilizers();
?>

<?php if ($unenrolledMobs !== []): ?>
<div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <strong>Unenrolled mobilizer record(s) found:</strong>
        <?= e(implode(', ', array_map(static fn(array $r) => $r['pro_name'] . ' (' . $r['mobcode'] . ')', $unenrolledMobs))) ?>
    </div>
    <form method="post" class="m-0">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="remove_unenrolled_mobs">
        <button type="submit" class="btn btn-sm btn-danger">Remove Unenrolled Mobilizers</button>
    </form>
</div>
<?php endif; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h3 class="mb-0 fw-bold" style="color:#0F2340">Masters Setup</h3>
        <div class="text-muted small">Mobilizer Course Authorizations (<code>mobilizer_course_master</code>) and <code>exam_portal.sql</code> Reference Tables</div>
    </div>
</div>

<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabCourseAuth" type="button">Mobilizer Courses (<?= count($data['courseAuths']) ?>)</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabMobilizers" type="button">Mobilizers (<?= count($data['mobilizers']) ?>)</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabDistricts" type="button">Districts (<?= count($data['districts']) ?>)</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabCourses" type="button">NSQF Courses (<?= count($data['courses']) ?>)</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabUsers" type="button">Users (userinfo, <?= count($data['portalUsers']) ?>)</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabNavAccess" type="button">Page Access (<?= count($navMgmt['pages']) ?>)</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabStatusMaster" type="button">Status Master (<?= count($navMgmt['statuses']) ?>)</button></li>
</ul>

<div class="tab-content">
    <div class="tab-pane fade show active" id="tabCourseAuth">
        <div class="card card-nielit mb-3">
            <div class="card-header">Authorize NSQF Course for Mobilizer</div>
            <div class="card-body">
                <form method="post" class="row g-3 align-items-end">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="assign_course">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Mobilizer</label>
                        <select name="mobcode" class="form-select form-select-sm" required>
                            <option value="">Select Mobilizer...</option>
                            <?php foreach ($data['mobilizers'] as $m): ?>
                                <option value="<?= e($m['mobcode']) ?>"><?= e($m['mobcode'] . ' — ' . $m['pro_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">NSQF Course</label>
                        <select name="course_code" class="form-select form-select-sm" required>
                            <option value="">Select Course...</option>
                            <?php foreach ($data['courses'] as $cr): ?>
                                <option value="<?= e($cr['course_code']) ?>"><?= e($cr['course_code'] . ' — ' . $cr['course_name'] . ' (' . $cr['duration'] . 'h)') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-teal btn-sm w-100">Authorize</button>
                    </div>
                </form>
            </div>
        </div>

        <?php
        $coursesByMob = [];
        foreach ($data['courseAuths'] as $ca) {
            $coursesByMob[$ca['mobcode']][] = $ca;
        }
        ?>
        <div class="row g-3">
            <?php foreach ($data['mobilizers'] as $m): ?>
                <?php
                $mc = (string) $m['mobcode'];
                $mobCourses = $coursesByMob[$mc] ?? [];
                $authCount = count(array_filter($mobCourses, static fn(array $c): bool => (int) $c['status'] === 1));
                ?>
                <div class="col-lg-4 col-md-6">
                    <div class="card card-nielit h-100">
                        <div class="card-header d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <div class="fw-bold"><?= e($m['pro_name']) ?> <span class="badge bg-info text-dark mono"><?= e($mc) ?></span></div>
                                <div class="small opacity-75"><?= e($m['orgname'] ?? '') ?><?= !empty($m['district_name']) ? ' · ' . e($m['district_name']) : '' ?></div>
                            </div>
                            <span class="badge bg-light text-dark"><?= $authCount ?>/<?= count($mobCourses) ?></span>
                        </div>
                        <div class="card-body d-flex flex-column gap-3">
                            <div>
                                <label class="form-label small fw-semibold text-muted mb-1">Registered Courses</label>
                                <select class="form-select form-select-sm mob-course-select" data-mob="<?= e($mc) ?>">
                                    <option value="">Explore the courses list under <?= e($m['pro_name']) ?></option>
                                    <?php foreach ($mobCourses as $ca): ?>
                                        <option value="<?= e($ca['course_code']) ?>"
                                                data-name="<?= e($ca['course_name']) ?>"
                                                data-domain="<?= e($ca['course_domain']) ?>"
                                                data-duration="<?= e((string) $ca['duration']) ?>"
                                                data-status="<?= (int) $ca['status'] ?>">
                                            <?= e($ca['course_code'] . ' — ' . $ca['course_name'] . ' (' . $ca['duration'] . 'h)' . ((int) $ca['status'] === 1 ? '' : ' [Suspended]')) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="border rounded-3 p-3 bg-light small flex-grow-1" id="courseDetail_<?= e($mc) ?>">
                                <div class="text-muted">
                                    Select a course from the dropdown to inspect details or update authorization for <strong><?= e($m['pro_name']) ?></strong>.
                                </div>
                            </div>

                            <form method="post" class="d-none" id="courseToggleForm_<?= e($mc) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_course_auth">
                                <input type="hidden" name="mobcode" value="<?= e($mc) ?>">
                                <input type="hidden" name="course_code" value="">
                                <input type="hidden" name="status" value="">
                                <button type="submit" class="btn btn-sm w-100"></button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="tab-pane fade" id="tabMobilizers">
        <div class="card card-nielit"><div class="table-responsive"><table class="table table-sm mb-0 table-nielit">
            <thead><tr><th>Mob Code</th><th>Partner Name</th><th>Contact / Org</th><th>Phone / Email</th><th>District / City</th><th>Status</th></tr></thead>
            <tbody><?php foreach ($data['mobilizers'] as $m): ?>
                <tr>
                    <td class="mono fw-semibold"><?= e($m['mobcode']) ?></td>
                    <td><?= e($m['pro_name']) ?></td>
                    <td><?= e($m['orgname'] ?? '-') ?></td>
                    <td class="small"><?= e($m['phone1'] ?? '-') ?> · <?= e($m['email'] ?? '-') ?></td>
                    <td class="small"><?= e($m['district_name'] ?? '-') ?> (<?= e($m['city'] ?? '') ?>)</td>
                    <td><span class="badge bg-<?= (int) $m['is_active'] === 1 ? 'success' : 'secondary' ?>"><?= (int) $m['is_active'] === 1 ? 'ACTIVE' : 'INACTIVE' ?></span></td>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div></div>
    </div>

    <div class="tab-pane fade" id="tabDistricts">
        <div class="card card-nielit"><div class="table-responsive"><table class="table table-sm mb-0 table-nielit">
            <thead><tr><th>Dist Code</th><th>District Name</th><th>Status</th></tr></thead>
            <tbody><?php foreach ($data['districts'] as $d): ?>
                <tr><td class="mono fw-semibold"><?= e($d['dist_code']) ?></td><td><?= e($d['district_name']) ?></td><td><span class="badge bg-<?= (int) $d['status'] === 1 ? 'success' : 'secondary' ?>"><?= (int) $d['status'] === 1 ? 'Active' : 'Inactive' ?></span></td></tr>
            <?php endforeach; ?></tbody>
        </table></div></div>
    </div>

    <div class="tab-pane fade" id="tabCourses">
        <div class="card card-nielit"><div class="table-responsive"><table class="table table-sm mb-0 table-nielit">
            <thead><tr><th>Code</th><th>Domain</th><th>Course Name</th><th>NSQF</th><th>Duration (Hrs)</th></tr></thead>
            <tbody><?php foreach ($data['courses'] as $c): ?>
                <tr><td class="mono fw-semibold"><?= e($c['course_code']) ?></td><td><?= e($c['course_domain']) ?></td><td><?= e($c['course_name']) ?></td><td class="small"><?= e($c['course_type'] ?? '-') ?></td><td class="mono"><?= e((string) $c['duration']) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div></div>
    </div>

    <div class="tab-pane fade" id="tabUsers">
        <div class="card card-nielit"><div class="table-responsive"><table class="table table-sm mb-0 table-nielit">
            <thead><tr><th>Username</th><th>Full Name</th><th>Mob Code</th><th>User Type (<code>user_master</code>)</th><th>Status</th></tr></thead>
            <tbody><?php foreach ($data['portalUsers'] as $pu): ?>
                <tr>
                    <td class="mono fw-semibold"><?= e($pu['username']) ?></td>
                    <td><?= e($pu['name']) ?></td>
                    <td class="mono"><?= e($pu['mobcode']) ?></td>
                    <td><?= e($pu['usertype']) ?> (<?= e($pu['usercode']) ?>)</td>
                    <td><span class="badge bg-<?= (int) $pu['userstatus'] === 1 ? 'success' : 'secondary' ?>"><?= (int) $pu['userstatus'] === 1 ? 'Active' : 'Inactive' ?></span></td>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div></div>
    </div>

    <div class="tab-pane fade" id="tabNavAccess">
        <div class="card card-nielit mb-3">
            <div class="card-header">Add / Update Dynamic Navigation Page (<code>pageurl</code>)</div>
            <div class="card-body">
                <form method="post" class="row g-2 align-items-end">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_page">
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Page ID</label>
                        <input type="text" name="pgid" class="form-control form-control-sm mono" placeholder="PG016" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Page Name</label>
                        <input type="text" name="page_name" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Icon Class</label>
                        <input type="text" name="page_icon" class="form-control form-control-sm mono" value="fa-light fa-link" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">URL / Route</label>
                        <input type="text" name="page_url" class="form-control form-control-sm mono" placeholder="web/batches/index.php" required>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label small fw-semibold">Scope</label>
                        <select name="user_access_type" class="form-select form-select-sm">
                            <option value="All">All</option>
                            <option value="Mobilizer">Mobilizer</option>
                            <option value="Admin">Admin</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-teal btn-sm w-100">Save Page</button>
                    </div>
                </form>
            </div>
        </div>
        <div class="card card-nielit">
            <div class="card-header">Dynamic Role Privileges (<code>pageaccess</code> · Admin 01 always has all privileges)</div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 table-nielit">
                    <thead><tr><th>ID</th><th>Page</th><th>URL</th><th>Role Permissions (<code>usercode</code>)</th><th>Save</th></tr></thead>
                    <tbody>
                        <?php if ($navMgmt['pages'] === []): ?>
                            <tr><td colspan="5" class="text-center text-muted py-3">Import <code>db/schema_extended.sql</code> to manage navigation tables.</td></tr>
                        <?php else: ?>
                            <?php foreach ($navMgmt['pages'] as $pg): ?>
                                <?php
                                $assigned = $navMgmt['accessMap'][$pg['pgid']] ?? [];
                                $formId = 'pgAcc_' . preg_replace('/[^A-Za-z0-9_]/', '_', $pg['pgid']);
                                ?>
                                <tr>
                                    <td class="mono fw-semibold"><?= e($pg['pgid']) ?></td>
                                    <td><i class="<?= e(NavigationService::normalizeIconClass($pg['page_icon'])) ?> me-1 text-primary"></i><?= e($pg['page_name']) ?></td>
                                    <td class="mono small text-muted"><?= e($pg['page_url']) ?></td>
                                    <td>
                                        <form id="<?= e($formId) ?>" method="post" class="d-none">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="save_page_access">
                                            <input type="hidden" name="pgid" value="<?= e($pg['pgid']) ?>">
                                        </form>
                                        <div class="d-flex flex-wrap gap-2 small">
                                            <?php foreach ($navMgmt['userTypes'] as $ut): ?>
                                                <?php
                                                $uc = (string) $ut['usercode'];
                                                $isAdminCode = ($uc === '01');
                                                $checked = $isAdminCode || in_array($uc, $assigned, true);
                                                ?>
                                                <label class="form-check form-check-inline mb-0">
                                                    <input type="checkbox" form="<?= e($formId) ?>" name="usercodes[]" value="<?= e($uc) ?>" class="form-check-input"
                                                        <?= $checked ? 'checked' : '' ?> <?= $isAdminCode ? 'disabled' : '' ?>>
                                                    <span class="form-check-label"><?= e($ut['usertype']) ?> (<?= e($uc) ?>)</span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </td>
                                    <td><button type="submit" form="<?= e($formId) ?>" class="btn btn-outline-primary btn-sm">Update</button></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="tabStatusMaster">
        <div class="card card-nielit">
            <div class="card-header">System Status Codes (<code>status_master</code>)</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 table-nielit">
                    <thead><tr><th>ID</th><th>Code</th><th>Description</th></tr></thead>
                    <tbody>
                        <?php if ($navMgmt['statuses'] === []): ?>
                            <tr><td colspan="3" class="text-center text-muted py-3">Import <code>db/schema_extended.sql</code> to load status codes.</td></tr>
                        <?php else: ?>
                            <?php foreach ($navMgmt['statuses'] as $st): ?>
                                <tr>
                                    <td class="mono"><?= (int) $st['status_id'] ?></td>
                                    <td class="mono fw-bold text-primary"><?= e($st['status_abr']) ?></td>
                                    <td><?= e($st['status_dts']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
<script>
document.querySelectorAll('.mob-course-select').forEach((sel) => {
    sel.addEventListener('change', () => {
        const mob = sel.dataset.mob || '';
        const detail = document.getElementById('courseDetail_' + mob);
        const form = document.getElementById('courseToggleForm_' + mob);
        if (!detail || !form) return;

        const opt = sel.options[sel.selectedIndex];
        if (!opt || !opt.value) {
            detail.innerHTML = '<div class="text-muted">Select a course from the dropdown to inspect details or update authorization.</div>';
            form.classList.add('d-none');
            return;
        }

        const isAuth = opt.dataset.status === '1';
        detail.innerHTML = '';

        const topRow = document.createElement('div');
        topRow.className = 'd-flex justify-content-between align-items-center mb-2';
        const codeSpan = document.createElement('span');
        codeSpan.className = 'badge bg-dark mono';
        codeSpan.textContent = 'Code: ' + opt.value;
        const statSpan = document.createElement('span');
        statSpan.className = 'badge ' + (isAuth ? 'bg-success' : 'bg-danger');
        statSpan.textContent = isAuth ? 'Authorised' : 'Suspended';
        topRow.append(codeSpan, statSpan);

        const titleDiv = document.createElement('div');
        titleDiv.className = 'fw-semibold text-dark mb-1';
        titleDiv.textContent = opt.dataset.name || '';

        const metaDiv = document.createElement('div');
        metaDiv.className = 'text-muted';
        metaDiv.textContent = (opt.dataset.domain || '') + ' · ' + (opt.dataset.duration || '0') + ' hrs';

        detail.append(topRow, titleDiv, metaDiv);

        form.querySelector('input[name="course_code"]').value = opt.value;
        form.querySelector('input[name="status"]').value = isAuth ? '0' : '1';
        const btn = form.querySelector('button[type="submit"]');
        btn.className = 'btn btn-sm w-100 ' + (isAuth ? 'btn-outline-danger' : 'btn-outline-success');
        btn.textContent = isAuth ? 'Suspend Course Authorization' : 'Restore Course Authorization';
        form.classList.remove('d-none');
    });
});
</script>
