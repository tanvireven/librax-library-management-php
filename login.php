<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

$activeUser = getCurrentUser($pdo);
if ($activeUser) {
    redirect(getDashboardPathByRole($activeUser['role']));
}

$error = '';
$email = '';
$flash = consumeFlash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $result = loginUser($pdo, $email, $password);
        if ($result['success']) {
            setFlash('success', 'Welcome back, ' . ($_SESSION['user_name'] ?? 'User') . '!');
            redirect(getDashboardPathByRole($result['role']));
        }
        $error = $result['error'];
    }
}

$libraryName = getSetting($pdo, 'library_name', 'LibraX — PSTU Central Library');
$uniName     = getSetting($pdo, 'university_name', 'Patuakhali Science and Technology University');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — <?= e(APP_NAME) ?></title>
    <script>
        if (localStorage.getItem('librax_theme') === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
        }
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
</head>
<body>
<div class="lx-auth-page row g-0">
    <!-- Left University Branding Panel -->
    <div class="col-lg-6 d-none d-lg-flex lx-auth-hero">
        <div class="d-flex align-items-center gap-3">
            <span class="lx-brand-logo" style="width: 44px; height: 44px; font-size: 1.3rem;">
                <i class="bi bi-book-half"></i>
            </span>
            <div>
                <div class="fw-bold fs-4 lh-1"><?= e(APP_NAME) ?></div>
                <small class="text-white-50">Modern Library Management System</small>
            </div>
        </div>

        <div class="my-auto py-4" style="max-width: 480px;">
            <span class="badge rounded-pill mb-3 px-3 py-2" style="background: rgba(13,148,136,0.28); color: #99F6E4;">
                <i class="bi bi-mortarboard-fill me-1"></i><?= e($uniName) ?>
            </span>
            <h1 class="display-6 fw-bold mb-3">Intelligent Academic Circulation &amp; Catalog Control.</h1>
            <p class="text-white-50 mb-4">
                Unified portal for Administrators, Librarians, and Students to manage cataloging, real-time copy availability, due dates, overdue fines, and institutional reports.
            </p>
            <div class="row g-3 small">
                <div class="col-6">
                    <div class="p-3 rounded-3" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.09);">
                        <i class="bi bi-shield-lock-fill text-info fs-5 d-block mb-1"></i>
                        <div class="fw-semibold">Role-Based Access</div>
                        <div class="text-white-50">Admin, Librarian &amp; Member portals</div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="p-3 rounded-3" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.09);">
                        <i class="bi bi-graph-up-arrow text-info fs-5 d-block mb-1"></i>
                        <div class="fw-semibold">ACID Circulation</div>
                        <div class="text-white-50">Transactional issue, return &amp; fines</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="small text-white-50">
            &copy; <?= date('Y') ?> <?= e($libraryName) ?>
        </div>
    </div>

    <!-- Right Sign-In Form -->
    <div class="col-lg-6 d-flex align-items-center justify-content-center p-4">
        <div class="lx-auth-card">
            <div class="d-lg-none d-flex align-items-center gap-2 mb-4">
                <span class="lx-brand-logo"><i class="bi bi-book-half"></i></span>
                <span class="fw-bold fs-4"><?= e(APP_NAME) ?></span>
            </div>

            <h2 class="h4 fw-bold mb-1">Sign in to <?= e(APP_NAME) ?></h2>
            <p class="small text-muted mb-4">Enter your institutional credentials to access your portal.</p>

            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?> py-2 small"><?= e($flash['message']) ?></div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger py-2 small">
                    <i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= BASE_URL ?>/login.php" data-loading novalidate>
                <?= csrfField() ?>

                <div class="mb-3">
                    <label for="email" class="form-label small fw-semibold">Email Address</label>
                    <input type="email" id="email" name="email" class="form-control"
                           placeholder="name@pstu.ac.bd" value="<?= e($email) ?>" required autofocus>
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label small fw-semibold">Password</label>
                    <div class="input-group">
                        <input type="password" id="password" name="password" class="form-control"
                               placeholder="Enter your password" required>
                        <button class="btn btn-outline-secondary" type="button" id="togglePasswordBtn" title="Show/Hide Password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-indigo w-100 py-2 fw-semibold" data-loading-text="Signing in...">
                    <i class="bi bi-box-arrow-in-right me-1"></i>Sign In
                </button>
            </form>

            <p class="text-center small text-muted mt-3 mb-4">
                New student or faculty member?
                <a href="<?= BASE_URL ?>/register.php" class="fw-semibold text-decoration-none">Register Membership</a>
            </p>

            <!-- Quick Demo Account Switcher for Technical Presentation -->
            <div class="p-3 rounded-3 border small" style="background-color: var(--lx-surface-subtle); border-color: var(--lx-border) !important;">
                <div class="fw-semibold mb-2 text-muted">
                    <i class="bi bi-lightning-charge-fill text-indigo me-1"></i>Demo Credentials (Click to Fill)
                </div>
                <div class="d-flex flex-wrap gap-1">
                    <button type="button" class="btn btn-sm btn-outline-indigo demo-fill-btn"
                            data-email="admin@librax.edu" data-pass="password">Admin</button>
                    <button type="button" class="btn btn-sm btn-outline-teal demo-fill-btn"
                            data-email="librarian@librax.edu" data-pass="password">Librarian</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary demo-fill-btn"
                            data-email="tanvir@pstu.ac.bd" data-pass="password">Member</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.getElementById('togglePasswordBtn')?.addEventListener('click', function () {
        const input = document.getElementById('password');
        const icon = this.querySelector('i');
        const isPass = input.type === 'password';
        input.type = isPass ? 'text' : 'password';
        icon.className = isPass ? 'bi bi-eye-slash' : 'bi bi-eye';
    });

    document.querySelectorAll('.demo-fill-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('email').value = this.dataset.email;
            document.getElementById('password').value = this.dataset.pass;
        });
    });
</script>
</body>
</html>