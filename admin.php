<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
start_app_session();

$errors = [];
$message = '';
$configured = get_database()->query('SELECT 1 FROM admins LIMIT 1')->fetchColumn() !== false;
$section = isset($_GET['section']) && is_string($_GET['section']) ? $_GET['section'] : 'applications';
if (!in_array($section, ['applications', 'password'], true)) {
    $section = 'applications';
}

if (!empty($_SESSION['admin_authenticated'])) {
    if (isset($_SESSION['admin_last_activity']) && time() - (int) $_SESSION['admin_last_activity'] > 1800) {
        unset($_SESSION['admin_authenticated'], $_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_last_activity']);
        session_regenerate_id(true);
        $message = 'Your session expired. Please sign in again.';
    } else {
        $_SESSION['admin_last_activity'] = time();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';

    if (!csrf_is_valid()) {
        $errors[] = 'Your form session expired. Please refresh the page and try again.';
    } elseif ($action === 'login' && empty($_SESSION['admin_authenticated'])) {
        $username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
        $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        if (!$configured) {
            $errors[] = 'Admin access is not set up yet. Follow the setup instructions in README.md.';
        } else {
            $statement = get_database()->prepare('SELECT id, password_hash FROM admins WHERE username = :username LIMIT 1');
            $statement->execute([':username' => $username]);
            $admin = $statement->fetch();
            if ($admin && password_verify($password, $admin['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['admin_authenticated'] = true;
                $_SESSION['admin_id'] = (int) $admin['id'];
                $_SESSION['admin_username'] = $username;
                $_SESSION['admin_last_activity'] = time();
                header('Location: admin.php');
                exit;
            }
            $errors[] = 'The username or password was not correct.';
        }
    } elseif ($action === 'logout' && !empty($_SESSION['admin_authenticated'])) {
        $_SESSION = [];
        session_regenerate_id(true);
        header('Location: admin.php');
        exit;
    } elseif ($action === 'update_status' && !empty($_SESSION['admin_authenticated'])) {
        $submissionId = filter_var($_POST['submission_id'] ?? null, FILTER_VALIDATE_INT);
        $status = isset($_POST['status']) && is_string($_POST['status']) ? $_POST['status'] : '';
        $returnPage = filter_var($_POST['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $returnPage = $returnPage === false ? 1 : $returnPage;

        if (!$submissionId || !in_array($status, submission_statuses(), true)) {
            $errors[] = 'Choose a valid application status.';
        } else {
            try {
                $statement = get_database()->prepare('UPDATE submissions SET status = :status WHERE id = :id');
                $statement->execute([':status' => $status, ':id' => $submissionId]);
                $_SESSION['admin_message'] = $statement->rowCount() > 0
                    ? 'Application status updated.'
                    : 'No status change was needed.';
                header('Location: admin.php' . ($returnPage > 1 ? '?page=' . $returnPage : ''));
                exit;
            } catch (PDOException $exception) {
                error_log('Applicant status update failed: ' . $exception->getMessage());
                $errors[] = 'The application status could not be updated. Please try again.';
            }
        }
    } elseif ($action === 'change_password' && !empty($_SESSION['admin_authenticated'])) {
        $currentPassword = isset($_POST['current_password']) && is_string($_POST['current_password']) ? $_POST['current_password'] : '';
        $newPassword = isset($_POST['new_password']) && is_string($_POST['new_password']) ? $_POST['new_password'] : '';
        $confirmPassword = isset($_POST['confirm_password']) && is_string($_POST['confirm_password']) ? $_POST['confirm_password'] : '';
        $adminId = (int) ($_SESSION['admin_id'] ?? 0);

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $errors[] = 'Complete all password fields.';
        } elseif (strlen($newPassword) < 12) {
            $errors[] = 'Choose a new password with at least 12 characters.';
        } elseif ($newPassword !== $confirmPassword) {
            $errors[] = 'The new password and confirmation do not match.';
        } else {
            try {
                $statement = get_database()->prepare('SELECT password_hash FROM admins WHERE id = :id LIMIT 1');
                $statement->execute([':id' => $adminId]);
                $admin = $statement->fetch();

                if (!$admin || !password_verify($currentPassword, $admin['password_hash'])) {
                    $errors[] = 'The current password is not correct.';
                } elseif (password_verify($newPassword, $admin['password_hash'])) {
                    $errors[] = 'Choose a new password different from your current password.';
                } else {
                    $statement = get_database()->prepare('UPDATE admins SET password_hash = :password_hash WHERE id = :id');
                    $statement->execute([
                        ':password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                        ':id' => $adminId,
                    ]);
                    $_SESSION['admin_message'] = 'Your password has been changed.';
                    header('Location: password.php');
                    exit;
                }
            } catch (PDOException $exception) {
                error_log('Admin password update failed: ' . $exception->getMessage());
                $errors[] = 'Your password could not be changed. Please try again.';
            }
        }
    }
}

if (!empty($_SESSION['admin_message'])) {
    $message = (string) $_SESSION['admin_message'];
    unset($_SESSION['admin_message']);
}

$pageSize = 10;
$requestedPage = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$page = $requestedPage === false ? 1 : $requestedPage;
$totalSubmissions = 0;
$totalPages = 1;
$submissions = [];
$loadError = '';
if (!empty($_SESSION['admin_authenticated']) && $section === 'applications') {
    try {
        $database = get_database();
        $totalSubmissions = (int) $database->query('SELECT COUNT(*) FROM submissions')->fetchColumn();
        $totalPages = max(1, (int) ceil($totalSubmissions / $pageSize));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $pageSize;
        $statement = $database->prepare('SELECT * FROM submissions ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset');
        $statement->bindValue(':limit', $pageSize, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();
        $submissions = $statement->fetchAll();
    } catch (PDOException $exception) {
        error_log('Applicant dashboard load failed: ' . $exception->getMessage());
        $loadError = 'Applications could not be loaded. Check the database setup and try again.';
    }
}
$firstResult = $totalSubmissions > 0 ? ($page - 1) * $pageSize + 1 : 0;
$lastResult = min($page * $pageSize, $totalSubmissions);
$firstPageLink = max(1, $page - 2);
$lastPageLink = min($totalPages, $page + 2);

$token = csrf_token();
?>
<!doctype html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hiring team | Warlen Industrial Sales Corporation</title>
    <link rel="icon" type="image/png" href="logo.png">
    <script>
        try {
            var savedAdminTheme = localStorage.getItem('warlen-admin-theme');
            if (savedAdminTheme === 'light' || savedAdminTheme === 'dark') {
                document.documentElement.dataset.adminTheme = savedAdminTheme;
            }
            if (localStorage.getItem('warlen-admin-sidebar') === 'collapsed') {
                document.documentElement.dataset.adminSidebar = 'collapsed';
            }
        } catch (error) {}
    </script>
    <link rel="stylesheet" href="style.css">
</head>
<body class="admin-page<?= !empty($_SESSION['admin_authenticated']) ? ' admin-authenticated' : '' ?>">
<main class="page-shell">
    <header class="site-header">
        <?php if (!empty($_SESSION['admin_authenticated'])): ?>
            <div class="admin-topbar-start">
                <button class="admin-sidebar-toggle" id="adminSidebarToggle" type="button" aria-label="Collapse sidebar" aria-expanded="true" aria-controls="adminSidebar">
                    <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"></path></svg>
                </button>
                <div class="admin-topbar-title"><span class="admin-topbar-dot" aria-hidden="true"></span><?= $section === 'password' ? 'Account security' : 'Hiring dashboard' ?></div>
            </div>
            <div class="admin-topbar-actions">
                <button class="admin-theme-toggle" id="adminThemeToggle" type="button" aria-label="Switch to light mode" aria-pressed="false">
                    <span class="admin-theme-icon" id="adminThemeIcon" aria-hidden="true">☼</span><span class="admin-theme-label" id="adminThemeLabel">Light mode</span>
                </button>
                <span class="admin-topbar-user"><?= escape_html($_SESSION['admin_username'] ?? 'Admin') ?></span>
            </div>
        <?php else: ?>
            <a class="brand" href="index.php"><img class="brand-logo" src="logo.png" alt="Warlen Industrial Sales Corporation logo" width="34" height="34"><span><strong>Warlen Industrial</strong> <strong>Sales Corporation</strong></span></a>
            <a class="header-note header-link" href="index.php">← Back to application form</a>
        <?php endif; ?>
    </header>

    <?php if (empty($_SESSION['admin_authenticated'])): ?>
        <section class="login-card">
            <div class="login-symbol" aria-hidden="true">↗</div>
            <p class="eyebrow">Private workspace</p>
            <h1>Hiring team sign in</h1>
            <p class="login-description">Enter your admin password to review applicant submissions.</p>

            <?php if ($message !== ''): ?><div class="notice notice-success" role="status"><?= escape_html($message) ?></div><?php endif; ?>
            <?php if (!$configured): ?><div class="notice notice-error" role="alert">No admin account is set up yet. Configure the initial admin credentials and reload this page.</div><?php endif; ?>
            <?php if ($errors): ?><div class="notice notice-error" role="alert"><?php foreach ($errors as $error): ?><p><?= escape_html($error) ?></p><?php endforeach; ?></div><?php endif; ?>

            <form method="post" action="admin.php" class="login-form">
                <input type="hidden" name="csrf_token" value="<?= escape_html($token) ?>">
                <input type="hidden" name="action" value="login">
                <div class="field"><label for="username">Admin username</label><input id="username" name="username" type="text" autocomplete="username" maxlength="80" required></div>
                <div class="field"><label for="password">Admin password</label><input id="password" name="password" type="password" autocomplete="current-password" required></div>
                <button class="button button-primary button-wide" type="submit">Sign in <span aria-hidden="true">→</span></button>
            </form>
        </section>
    <?php else: ?>
        <section class="admin-workspace">
            <aside class="admin-sidebar" id="adminSidebar">
                <a class="admin-sidebar-brand" href="admin.php" aria-label="Warlen hiring portal" title="Warlen hiring portal">
                    <img src="logo.png" alt="" width="34" height="34">
                    <span><strong>WARLEN</strong><small>HIRING PORTAL</small></span>
                </a>
                <nav class="admin-nav" aria-label="Admin sections">
                    <a class="admin-nav-link<?= $section === 'applications' ? ' is-active' : '' ?>" href="admin.php" aria-label="Applications" title="Applications"<?= $section === 'applications' ? ' aria-current="page"' : '' ?>>
                        <svg class="admin-nav-icon" aria-hidden="true" viewBox="0 0 24 24"><rect x="4" y="4" width="16" height="16" rx="2"></rect><path d="M8 9h8M8 13h8M8 17h5"></path></svg><span>Applications</span>
                    </a>
                </nav>
                <div class="sidebar-spacer" aria-hidden="true"></div>
                <div class="sidebar-account">
                    <span class="sidebar-avatar" aria-hidden="true"><?= escape_html(strtoupper(substr((string) ($_SESSION['admin_username'] ?? 'A'), 0, 1))) ?></span>
                    <span><strong><?= escape_html($_SESSION['admin_username'] ?? 'Admin') ?></strong><small>Hiring team</small></span>
                </div>
                <nav class="admin-nav admin-nav-bottom" aria-label="Account options">
                    <a class="admin-nav-link<?= $section === 'password' ? ' is-active' : '' ?>" href="password.php" aria-label="Password" title="Password"<?= $section === 'password' ? ' aria-current="page"' : '' ?>>
                        <svg class="admin-nav-icon" aria-hidden="true" viewBox="0 0 24 24"><circle cx="8" cy="15" r="4"></circle><path d="m11 12 8-8 3 3-3 3-2-2-3 3"></path></svg><span>Password</span>
                    </a>
                    <form method="post" action="admin.php" class="sidebar-logout-form">
                        <input type="hidden" name="csrf_token" value="<?= escape_html($token) ?>">
                        <input type="hidden" name="action" value="logout">
                        <button class="admin-nav-link admin-nav-button" type="submit" aria-label="Sign out" title="Sign out">
                            <svg class="admin-nav-icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M10 17l5-5-5-5M15 12H3"></path><path d="M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"></path></svg><span>Sign out</span>
                        </button>
                    </form>
                </nav>
            </aside>

            <div class="admin-content">
                <section class="dashboard-heading">
                    <div><p class="eyebrow">Hiring team workspace</p><h1><?= $section === 'password' ? 'Password' : 'Applications' ?></h1><p><?= $section === 'password' ? 'Update your admin sign-in password.' : 'Review and track every applicant submission.' ?></p></div>
                </section>

                <?php if ($message !== ''): ?><div class="notice notice-success" role="status"><?= escape_html($message) ?></div><?php endif; ?>
                <?php if ($errors): ?><div class="notice notice-error" role="alert"><?php foreach ($errors as $error): ?><p><?= escape_html($error) ?></p><?php endforeach; ?></div><?php endif; ?>
                <?php if ($loadError !== ''): ?><div class="notice notice-error" role="alert"><?= escape_html($loadError) ?></div><?php endif; ?>

                <?php if ($section === 'applications'): ?>
        <section class="dashboard-card">
            <div class="table-heading"><div><h2>Applicant submissions</h2><p>Showing <?= $firstResult ?>–<?= $lastResult ?> of <?= $totalSubmissions ?> <?= $totalSubmissions === 1 ? 'application' : 'applications' ?> · newest first</p></div></div>
            <?php if (!$submissions && $loadError === ''): ?>
                <div class="empty-state"><span aria-hidden="true">✦</span><h3>No applications yet</h3><p>New applicant submissions will appear here.</p></div>
            <?php elseif ($submissions): ?>
                <div class="table-scroll">
                    <table>
                        <thead><tr><th>Date received</th><th>Applicant</th><th>Position</th><th>Application details</th><th>Status</th></tr></thead>
                        <tbody>
                        <?php foreach ($submissions as $submission): ?>
                            <tr>
                                <td class="date-cell"><?= escape_html(date('M j, Y', strtotime($submission['created_at']))) ?><span><?= escape_html(date('g:i A', strtotime($submission['created_at']))) ?></span></td>
                                <td class="applicant-cell"><strong><?= escape_html($submission['applicant_name']) ?></strong><a href="mailto:<?= escape_html($submission['email']) ?>"><?= escape_html($submission['email']) ?></a><?php if (!empty($submission['phone'])): ?><span><?= escape_html($submission['phone']) ?></span><?php endif; ?></td>
                                <td><strong><?= escape_html($submission['position']) ?></strong><span class="table-subtext"><?= escape_html($submission['educational_attainment']) ?> · <?= escape_html($submission['years_of_experience']) ?> yrs exp.</span></td>
                                <td>
                                    <button class="details-trigger" type="button" aria-haspopup="dialog" aria-controls="applicationDetailsModal" aria-label="Read details for <?= escape_html($submission['applicant_name']) ?>" data-details-template="applicationDetails-<?= (int) $submission['id'] ?>" data-applicant-name="<?= escape_html($submission['applicant_name']) ?>" data-position="<?= escape_html($submission['position']) ?>">Read details</button>
                                    <template id="applicationDetails-<?= (int) $submission['id'] ?>"><div class="application-details">
                                        <?php
                                        $detailRows = [
                                            'Current address' => $submission['current_address'],
                                            'Date of birth' => !empty($submission['date_of_birth']) ? date('M j, Y', strtotime($submission['date_of_birth'])) : '',
                                            'Age' => isset($submission['age']) ? $submission['age'] . ' yrs' : '',
                                            'Software proficiency' => $submission['software_proficiency'],
                                            'Educational attainment' => $submission['educational_attainment'],
                                            'Year graduated / last attended' => $submission['year_graduated'],
                                            'Total years of experience' => $submission['years_of_experience'],
                                            'Willing to be deployed outside home province' => $submission['willing_deploy'],
                                            'Licenses & certificates' => $submission['licenses_certificates'],
                                            'PRC / TESDA license no.' => $submission['prc_tesda_number'] ?: '—',
                                        ];
                                        if (!empty($submission['details'])) {
                                            $detailRows['Additional details'] = $submission['details'];
                                        }
                                        foreach ($detailRows as $label => $value): ?>
                                            <p class="detail-item"><span class="detail-label"><?= escape_html($label) ?></span><?= nl2br(escape_html((string) $value)) ?></p>
                                        <?php endforeach; ?>
                                        <p class="detail-item"><span class="detail-label">Documents</span><?php
                                            foreach (['photo' => '2×2 photo', 'tor' => 'Transcript of record', 'cv' => 'CV / Resume'] as $kind => $docLabel):
                                                if (empty($submission[$kind . '_path'])) continue; ?>
                                                <a class="doc-link" href="download.php?id=<?= (int) $submission['id'] ?>&amp;kind=<?= $kind ?>" data-kind="<?= $kind ?>" data-label="<?= escape_html($docLabel) ?>"><?= escape_html($docLabel) ?></a><?php
                                            endforeach; ?>
                                        </p>
                                    </div></template>
                                </td>
                                <td>
                                    <form method="post" action="admin.php" class="status-form">
                                        <input type="hidden" name="csrf_token" value="<?= escape_html($token) ?>">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="submission_id" value="<?= (int) $submission['id'] ?>">
                                        <input type="hidden" name="page" value="<?= $page ?>">
                                        <select name="status" aria-label="Status for <?= escape_html($submission['applicant_name']) ?>">
                                            <?php foreach (submission_statuses() as $status): ?>
                                                <option value="<?= escape_html($status) ?>" <?= $submission['status'] === $status ? 'selected' : '' ?>><?= escape_html($status) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button class="button button-small" type="submit">Update</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($totalPages > 1): ?>
                    <nav class="pagination" aria-label="Application pages">
                        <?php if ($page > 1): ?><a class="pagination-link" href="admin.php?page=<?= $page - 1 ?>" aria-label="Previous page">← Previous</a><?php endif; ?>
                        <div class="pagination-pages">
                            <?php if ($firstPageLink > 1): ?><a class="pagination-link" href="admin.php?page=1">1</a><?php if ($firstPageLink > 2): ?><span class="pagination-ellipsis" aria-hidden="true">…</span><?php endif; ?><?php endif; ?>
                            <?php for ($pageLink = $firstPageLink; $pageLink <= $lastPageLink; $pageLink++): ?>
                                <?php if ($pageLink === $page): ?><span class="pagination-link is-current" aria-current="page"><?= $pageLink ?></span><?php else: ?><a class="pagination-link" href="admin.php?page=<?= $pageLink ?>"><?= $pageLink ?></a><?php endif; ?>
                            <?php endfor; ?>
                            <?php if ($lastPageLink < $totalPages): ?><?php if ($lastPageLink < $totalPages - 1): ?><span class="pagination-ellipsis" aria-hidden="true">…</span><?php endif; ?><a class="pagination-link" href="admin.php?page=<?= $totalPages ?>"><?= $totalPages ?></a><?php endif; ?>
                        </div>
                        <?php if ($page < $totalPages): ?><a class="pagination-link" href="admin.php?page=<?= $page + 1 ?>" aria-label="Next page">Next →</a><?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
                <?php else: ?>
                    <section class="dashboard-card password-card">
                        <div class="table-heading"><div><h2>Change your password</h2><p>Use at least 12 characters and keep it private.</p></div></div>
                        <div class="password-card-body">
                            <form method="post" action="password.php" class="password-form">
                                <input type="hidden" name="csrf_token" value="<?= escape_html($token) ?>">
                                <input type="hidden" name="action" value="change_password">
                                <div class="field"><label for="current-password">Current password</label><input id="current-password" name="current_password" type="password" autocomplete="current-password" required></div>
                                <div class="field"><label for="new-password">New password</label><input id="new-password" name="new_password" type="password" autocomplete="new-password" minlength="12" required></div>
                                <div class="field"><label for="confirm-password">Confirm new password</label><input id="confirm-password" name="confirm_password" type="password" autocomplete="new-password" minlength="12" required></div>
                                <button class="button button-primary" type="submit">Save new password</button>
                            </form>
                        </div>
                    </section>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <footer class="site-footer"><span>Warlen Industrial Sales Corporation</span><span>Private hiring team area</span></footer>
</main>

<div class="details-modal" id="applicationDetailsModal" hidden>
    <div class="details-modal-backdrop" data-details-close></div>
    <section class="details-modal-box" role="dialog" aria-modal="true" aria-labelledby="applicationDetailsTitle" aria-describedby="applicationDetailsSubtitle" tabindex="-1">
        <header class="details-modal-header">
            <div>
                <span class="details-modal-eyebrow">Application review</span>
                <h2 id="applicationDetailsTitle">Application details</h2>
                <p id="applicationDetailsSubtitle"></p>
            </div>
            <button class="details-modal-close" type="button" data-details-close aria-label="Close application details">×</button>
        </header>
        <div class="details-modal-content" id="applicationDetailsContent"></div>
    </section>
</div>

<div class="doc-modal" id="docModal" hidden>
    <div class="doc-modal-backdrop" data-close></div>
    <div class="doc-modal-box" role="dialog" aria-modal="true" aria-labelledby="docModalTitle">
        <div class="doc-modal-header">
            <h2 id="docModalTitle">Document</h2>
            <div class="doc-modal-actions">
                <a class="button button-small" id="docModalDownload" href="#" download>Download</a>
                <button class="button button-small" type="button" data-close aria-label="Close">✕</button>
            </div>
        </div>
        <iframe class="doc-modal-frame" id="docModalFrame" title="Document preview"></iframe>
    </div>
</div>

<?php if (!empty($_SESSION['admin_authenticated'])): ?>
    <div class="signout-modal" id="signoutModal" hidden>
        <div class="signout-modal-backdrop" data-logout-cancel></div>
        <section class="signout-modal-box" role="dialog" aria-modal="true" aria-labelledby="signoutModalTitle" aria-describedby="signoutModalDescription">
            <span class="signout-modal-icon" aria-hidden="true">↗</span>
            <h2 id="signoutModalTitle">Sign out?</h2>
            <p id="signoutModalDescription">Are you sure you want to sign out of the hiring dashboard?</p>
            <div class="signout-modal-actions">
                <button class="signout-modal-cancel" type="button" data-logout-cancel>Stay here</button>
                <button class="signout-modal-confirm" id="confirmSignout" type="button">Yes, sign out</button>
            </div>
        </section>
    </div>
<?php endif; ?>

<script>
(function () {
    var modal = document.getElementById('applicationDetailsModal');
    var content = document.getElementById('applicationDetailsContent');
    var subtitle = document.getElementById('applicationDetailsSubtitle');
    var dialog = modal && modal.querySelector('[role="dialog"]');
    var closeButton = modal && modal.querySelector('.details-modal-close');
    var documentModal = document.getElementById('docModal');
    if (!modal || !content || !subtitle || !dialog || !closeButton) return;

    var returnFocus = null;

    function openModal(button) {
        var template = document.getElementById(button.dataset.detailsTemplate);
        if (!template) return;

        returnFocus = button;
        content.replaceChildren(template.content.cloneNode(true));
        subtitle.textContent = [button.dataset.applicantName, button.dataset.position].filter(Boolean).join(' · ');
        modal.hidden = false;
        document.body.style.overflow = 'hidden';
        closeButton.focus();
    }

    function closeModal() {
        modal.hidden = true;
        content.replaceChildren();
        document.body.style.overflow = documentModal && !documentModal.hidden ? 'hidden' : '';
        if (returnFocus) returnFocus.focus();
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest('.details-trigger');
        if (button) {
            openModal(button);
            return;
        }
        if (!modal.hidden && event.target.closest('[data-details-close]')) closeModal();
    });

    document.addEventListener('keydown', function (event) {
        if (modal.hidden || (documentModal && !documentModal.hidden)) return;

        if (event.key === 'Escape') {
            event.preventDefault();
            closeModal();
        } else if (event.key === 'Tab') {
            var focusable = Array.prototype.slice.call(dialog.querySelectorAll('a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])'));
            if (!focusable.length) {
                event.preventDefault();
                dialog.focus();
                return;
            }

            var first = focusable[0];
            var last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    });
})();

(function () {
    var toggle = document.getElementById('adminSidebarToggle');
    if (!toggle) return;

    function setCollapsed(collapsed, savePreference) {
        document.documentElement.dataset.adminSidebar = collapsed ? 'collapsed' : 'expanded';
        toggle.setAttribute('aria-expanded', String(!collapsed));
        toggle.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');

        if (savePreference) {
            try {
                localStorage.setItem('warlen-admin-sidebar', collapsed ? 'collapsed' : 'expanded');
            } catch (error) {}
        }
    }

    setCollapsed(document.documentElement.dataset.adminSidebar === 'collapsed', false);
    toggle.addEventListener('click', function () {
        setCollapsed(document.documentElement.dataset.adminSidebar !== 'collapsed', true);
    });
})();

(function () {
    var toggle = document.getElementById('adminThemeToggle');
    if (!toggle) return;

    var icon = document.getElementById('adminThemeIcon');
    var label = document.getElementById('adminThemeLabel');

    function setTheme(theme, savePreference) {
        var isLight = theme === 'light';
        document.documentElement.dataset.adminTheme = isLight ? 'light' : 'dark';
        toggle.setAttribute('aria-pressed', String(isLight));
        toggle.setAttribute('aria-label', 'Switch to ' + (isLight ? 'dark' : 'light') + ' mode');
        icon.textContent = isLight ? '☾' : '☼';
        label.textContent = isLight ? 'Dark mode' : 'Light mode';

        if (savePreference) {
            try {
                localStorage.setItem('warlen-admin-theme', isLight ? 'light' : 'dark');
            } catch (error) {}
        }
    }

    setTheme(document.documentElement.dataset.adminTheme, false);
    toggle.addEventListener('click', function () {
        setTheme(document.documentElement.dataset.adminTheme === 'light' ? 'dark' : 'light', true);
    });
})();

(function () {
    var form = document.querySelector('.sidebar-logout-form');
    var modal = document.getElementById('signoutModal');
    var cancelButton = modal && modal.querySelector('[data-logout-cancel].signout-modal-cancel');
    var confirmButton = document.getElementById('confirmSignout');
    if (!form || !modal || !cancelButton || !confirmButton) return;

    var returnFocus = null;

    function closeModal() {
        modal.hidden = true;
        document.body.style.overflow = '';
        if (returnFocus) returnFocus.focus();
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        returnFocus = document.activeElement;
        modal.hidden = false;
        document.body.style.overflow = 'hidden';
        cancelButton.focus();
    });

    cancelButton.addEventListener('click', closeModal);
    confirmButton.addEventListener('click', function () {
        form.submit();
    });

    modal.addEventListener('click', function (event) {
        if (event.target.classList.contains('signout-modal-backdrop')) closeModal();
    });

    document.addEventListener('keydown', function (event) {
        if (modal.hidden) return;

        if (event.key === 'Escape') {
            event.preventDefault();
            closeModal();
        } else if (event.key === 'Tab') {
            var first = cancelButton;
            var last = confirmButton;
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    });
})();

(function () {
    var modal = document.getElementById('docModal');
    var frame = document.getElementById('docModalFrame');
    var title = document.getElementById('docModalTitle');
    var download = document.getElementById('docModalDownload');
    var closeButton = modal && modal.querySelector('button[data-close]');
    var detailsModal = document.getElementById('applicationDetailsModal');
    if (!modal || !frame) return;

    var returnFocus = null;

    function openModal(link) {
        var url = new URL(link.href, window.location.origin);
        url.searchParams.set('inline', '1');
        returnFocus = link;
        frame.src = url.toString();
        title.textContent = link.dataset.label || 'Document';
        download.href = link.href;
        modal.hidden = false;
        document.body.style.overflow = 'hidden';
        if (closeButton) closeButton.focus();
    }

    function closeModal() {
        modal.hidden = true;
        frame.src = 'about:blank';
        document.body.style.overflow = detailsModal && !detailsModal.hidden ? 'hidden' : '';
        if (returnFocus) returnFocus.focus();
    }

    document.addEventListener('click', function (event) {
        var link = event.target.closest('.doc-link');
        if (link) {
            event.preventDefault();
            openModal(link);
            return;
        }
        if (event.target.closest('[data-close]')) {
            closeModal();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !modal.hidden) closeModal();
    });
})();
</script>
</body>
</html>