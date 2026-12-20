<?php
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'admin');
$pageTitle   = 'System Settings';
$breadcrumbs = [
    ['label' => 'Admin', 'url' => BASE_URL . '/admin/dashboard.php'],
    ['label' => 'System Settings', 'url' => ''],
];

$error = '';
$settings = getSystemSettings($pdo, true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid security token. Please refresh and try again.');
        redirect('admin/settings/index.php');
    }

    $libraryName   = trim($_POST['library_name'] ?? '');
    $uniName       = trim($_POST['university_name'] ?? '');
    $contactEmail  = trim($_POST['contact_email'] ?? '');
    $maxBorrow     = (int)($_POST['max_borrow_limit'] ?? 3);
    $borrowDays    = (int)($_POST['borrow_duration_days'] ?? 14);
    $dailyFineRate = (float)($_POST['daily_fine_rate'] ?? 5.00);

    if (strlen($libraryName) < 3 || strlen($uniName) < 3) {
        $error = 'Library name and University name must be at least 3 characters.';
    } elseif (!filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid library contact email address.';
    } elseif ($maxBorrow < 1 || $maxBorrow > 50) {
        $error = 'Maximum borrowed books limit must be between 1 and 50.';
    } elseif ($borrowDays < 1 || $borrowDays > 180) {
        $error = 'Borrowing duration must be between 1 and 180 days.';
    } elseif ($dailyFineRate < 0 || $dailyFineRate > 1000) {
        $error = 'Daily fine rate must be between 0 and 1000.';
    } else {
        $updates = [
            'library_name'         => $libraryName,
            'university_name'      => $uniName,
            'contact_email'        => $contactEmail,
            'max_borrow_limit'     => (string)$maxBorrow,
            'borrow_duration_days' => (string)$borrowDays,
            'daily_fine_rate'      => number_format($dailyFineRate, 2, '.', ''),
        ];

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "INSERT INTO system_settings (setting_key, setting_value, setting_label, setting_type, updated_by)
                 VALUES (?, ?, ?, 'text', ?)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)"
            );

            $labels = [
                'library_name'         => 'Library Display Name',
                'university_name'      => 'Institution Name',
                'contact_email'        => 'Library Contact Email',
                'max_borrow_limit'     => 'Maximum Borrowed Books',
                'borrow_duration_days' => 'Default Loan Duration (Days)',
                'daily_fine_rate'      => 'Overdue Fine Rate (BDT/Day)',
            ];

            foreach ($updates as $k => $v) {
                $stmt->execute([$k, $v, $labels[$k], (int)$currentUser['id']]);
            }

            $pdo->commit();

            logActivity(
                $pdo,
                (int)$currentUser['id'],
                'SETTINGS_UPDATED',
                "Updated library policy settings (Max Books: {$maxBorrow}, Duration: {$borrowDays}d, Fine: " . formatCurrency($dailyFineRate) . "/day).",
                'setting',
                null
            );

            setFlash('success', 'System settings updated and applied immediately.');
            redirect('admin/settings/index.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = 'Failed to save system settings. Please try again.';
        }
    }
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">System Settings</h1>
        <p class="small text-muted mb-0">Configure institutional identity, borrowing limits, loan duration, and daily overdue fine rates.</p>
    </div>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger py-2 small">
        <i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="lx-card p-4">
            <form method="POST" action="<?= BASE_URL ?>/admin/settings/index.php" data-loading>
                <?= csrfField() ?>

                <h2 class="h6 fw-bold text-indigo mb-3">Institution &amp; Branding</h2>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label for="library_name" class="form-label small fw-semibold">Library Display Name *</label>
                        <input type="text" id="library_name" name="library_name" class="form-control"
                               value="<?= e($_POST['library_name'] ?? $settings['library_name']) ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label for="contact_email" class="form-label small fw-semibold">Contact Email *</label>
                        <input type="email" id="contact_email" name="contact_email" class="form-control"
                               value="<?= e($_POST['contact_email'] ?? $settings['contact_email']) ?>" required>
                    </div>

                    <div class="col-12">
                        <label for="university_name" class="form-label small fw-semibold">University / Institution Name *</label>
                        <input type="text" id="university_name" name="university_name" class="form-control"
                               value="<?= e($_POST['university_name'] ?? $settings['university_name']) ?>" required>
                    </div>
                </div>

                <hr class="my-4" style="border-color: var(--lx-border);">

                <h2 class="h6 fw-bold text-teal mb-3">Circulation &amp; Overdue Fine Policy</h2>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="max_borrow_limit" class="form-label small fw-semibold">Max Borrowed Books *</label>
                        <input type="number" id="max_borrow_limit" name="max_borrow_limit" class="form-control"
                               min="1" max="50"
                               value="<?= e($_POST['max_borrow_limit'] ?? $settings['max_borrow_limit']) ?>" required>
                        <div class="form-text">Active books allowed per member.</div>
                    </div>

                    <div class="col-md-4">
                        <label for="borrow_duration_days" class="form-label small fw-semibold">Loan Duration (Days) *</label>
                        <input type="number" id="borrow_duration_days" name="borrow_duration_days" class="form-control"
                               min="1" max="180"
                               value="<?= e($_POST['borrow_duration_days'] ?? $settings['borrow_duration_days']) ?>" required>
                        <div class="form-text">Auto-calculates due date on issue.</div>
                    </div>

                    <div class="col-md-4">
                        <label for="daily_fine_rate" class="form-label small fw-semibold">Daily Fine Rate (<?= e(APP_CURRENCY) ?>) *</label>
                        <input type="number" step="0.01" min="0" max="1000" id="daily_fine_rate" name="daily_fine_rate" class="form-control"
                               value="<?= e($_POST['daily_fine_rate'] ?? $settings['daily_fine_rate']) ?>" required>
                        <div class="form-text">Applied per overdue day on return.</div>
                    </div>
                </div>

                <div class="mt-4">
                    <button type="submit" class="btn btn-indigo px-4 fw-semibold" data-loading-text="Saving settings...">
                        <i class="bi bi-check2-circle me-1"></i>Save Policy Settings
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="lx-card p-4 h-100">
            <h2 class="h6 fw-bold mb-3"><i class="bi bi-info-circle text-indigo me-1"></i>How Policy Changes Apply</h2>
            <ul class="small text-muted ps-3 d-flex flex-column gap-2 mb-0">
                <li><strong>Max Borrowed Books:</strong> Enforced immediately on all new book issues across Admin and Librarian desks.</li>
                <li><strong>Loan Duration:</strong> Sets the default due date automatically whenever a book is checked out.</li>
                <li><strong>Daily Fine Rate:</strong> Applied to newly processed late returns. Previously recorded fines preserve their original snapshotted <code>daily_rate</code> for accounting accuracy.</li>
                <li><strong>Institution Details:</strong> Automatically reflected on printable fine payment receipts and exported institutional reports.</li>
            </ul>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>