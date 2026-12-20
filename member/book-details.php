<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'member');
$bookId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$stmt = $pdo->prepare(
    "SELECT b.*, c.name AS category_name
     FROM books b
     INNER JOIN categories c ON c.id = b.category_id
     WHERE b.id = ?
     LIMIT 1"
);
$stmt->execute([$bookId]);
$book = $stmt->fetch();

if (!$book) {
    setFlash('warning', 'Book not found in the catalog.');
    redirect('member/catalog.php');
}

// Check if this member already currently holds a copy of this book
$holdingStmt = $pdo->prepare(
    "SELECT transaction_code, due_date, status
     FROM book_issues
     WHERE member_id = ? AND book_id = ? AND status IN ('issued', 'overdue')
     LIMIT 1"
);
$holdingStmt->execute([(int)$currentUser['member_id'], $bookId]);
$myActiveLoan = $holdingStmt->fetch();

$borrowDays = (int)getSetting($pdo, 'borrow_duration_days', '14');
$fineRate   = (float)getSetting($pdo, 'daily_fine_rate', '5.00');

$pageTitle = $book['title'];
$breadcrumbs = [
    ['label' => 'Member Portal', 'url' => BASE_URL . '/member/dashboard.php'],
    ['label' => 'Catalog', 'url' => BASE_URL . '/member/catalog.php'],
    ['label' => $book['title'], 'url' => ''],
];

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="mb-3">
    <a href="<?= BASE_URL ?>/member/catalog.php" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Back to Catalog
    </a>
</div>

<div class="lx-card p-4">
    <div class="row g-4">
        <div class="col-md-4 col-lg-3 text-center">
            <img src="<?= e(getBookCoverUrl($book['cover_image'], $book['title'])) ?>"
                 alt="<?= e($book['title']) ?>"
                 class="img-fluid rounded border shadow-sm mb-3" style="max-height: 310px; object-fit: cover;">

            <div class="p-3 rounded-3 small" style="background-color: var(--lx-surface-subtle);">
                <div class="text-muted mb-1">Shelf Location</div>
                <div class="fw-bold fs-6 text-indigo">
                    <i class="bi bi-geo-alt-fill me-1"></i><?= e($book['shelf_location']) ?>
                </div>
            </div>
        </div>

        <div class="col-md-8 col-lg-9">
            <div class="d-flex flex-wrap gap-2 mb-2">
                <span class="badge badge-soft-teal px-3 py-2"><?= e($book['category_name']) ?></span>
                <?php if ((int)$book['available_copies'] > 0): ?>
                    <span class="badge badge-soft-success px-3 py-2">
                        <?= (int)$book['available_copies'] ?> of <?= (int)$book['total_copies'] ?> Copies Available
                    </span>
                <?php else: ?>
                    <span class="badge badge-soft-danger px-3 py-2">All Copies Currently Issued</span>
                <?php endif; ?>
            </div>

            <h1 class="h3 fw-bold mb-1"><?= e($book['title']) ?></h1>
            <p class="text-muted mb-4">by <strong><?= e($book['author']) ?></strong></p>

            <?php if ($myActiveLoan): ?>
                <div class="alert alert-info py-2 small mb-4">
                    <i class="bi bi-info-circle-fill me-1"></i>
                    You currently have this book checked out (<strong><?= e($myActiveLoan['transaction_code']) ?></strong>) &mdash;
                    Due on <strong><?= e(formatDate($myActiveLoan['due_date'])) ?></strong>.
                </div>
            <?php endif; ?>

            <div class="row g-3 small mb-4">
                <div class="col-sm-6 col-md-4">
                    <div class="text-muted">ISBN</div>
                    <div class="fw-semibold"><code><?= e($book['isbn']) ?></code></div>
                </div>
                <div class="col-sm-6 col-md-4">
                    <div class="text-muted">Publisher</div>
                    <div class="fw-semibold"><?= e($book['publisher'] ?: '—') ?></div>
                </div>
                <div class="col-sm-6 col-md-4">
                    <div class="text-muted">Publication Year</div>
                    <div class="fw-semibold"><?= e($book['publication_year'] ? (string)$book['publication_year'] : '—') ?></div>
                </div>
                <div class="col-sm-6 col-md-4">
                    <div class="text-muted">Edition</div>
                    <div class="fw-semibold"><?= e($book['edition'] ?: '—') ?></div>
                </div>
                <div class="col-sm-6 col-md-4">
                    <div class="text-muted">Language</div>
                    <div class="fw-semibold"><?= e($book['language']) ?></div>
                </div>
                <div class="col-sm-6 col-md-4">
                    <div class="text-muted">Standard Loan Policy</div>
                    <div class="fw-semibold"><?= $borrowDays ?> days (<?= e(formatCurrency($fineRate)) ?>/day late)</div>
                </div>
            </div>

            <h2 class="h6 fw-bold mb-2">About This Book</h2>
            <p class="small text-muted mb-4">
                <?= nl2br(e($book['description'] ?: 'No synopsis available for this title.')) ?>
            </p>

            <div class="p-3 rounded-3 border small" style="border-color: var(--lx-border) !important;">
                <i class="bi bi-building-check text-teal me-1"></i>
                <strong>How to Borrow:</strong> Present your Member Code (<code><?= e($currentUser['member_code']) ?></code>) or Student ID
                (<code><?= e($currentUser['institutional_id']) ?></code>) at the Central Library Circulation Desk with shelf reference
                <strong><?= e($book['shelf_location']) ?></strong>.
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>