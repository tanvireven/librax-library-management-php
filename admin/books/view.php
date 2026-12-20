<?php
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'admin');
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
    setFlash('warning', 'Book record not found.');
    redirect('admin/books/index.php');
}

// Fetch circulation history for this book
$historyStmt = $pdo->prepare(
    "SELECT bi.transaction_code, bi.issue_date, bi.due_date, bi.return_date, bi.status,
            m.id AS member_id, m.member_code, m.institutional_id, u.full_name AS member_name
     FROM book_issues bi
     INNER JOIN members m ON m.id = bi.member_id
     INNER JOIN users u ON u.id = m.user_id
     WHERE bi.book_id = ?
     ORDER BY bi.id DESC
     LIMIT 20"
);
$historyStmt->execute([$bookId]);
$history = $historyStmt->fetchAll();

$pageTitle = $book['title'];
$breadcrumbs = [
    ['label' => 'Admin', 'url' => BASE_URL . '/admin/dashboard.php'],
    ['label' => 'Books', 'url' => BASE_URL . '/admin/books/index.php'],
    ['label' => 'Book Details', 'url' => ''],
];

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1"><?= e($book['title']) ?></h1>
        <p class="small text-muted mb-0">Book ID #<?= (int)$book['id'] ?> &middot; ISBN <?= e($book['isbn']) ?></p>
    </div>
    <div class="d-flex gap-2">
        <?php if ((int)$book['available_copies'] > 0): ?>
            <a href="<?= BASE_URL ?>/admin/issues/index.php?book_id=<?= (int)$book['id'] ?>" class="btn btn-teal btn-sm px-3">
                <i class="bi bi-box-arrow-up-right me-1"></i>Issue Copy
            </a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/admin/books/edit.php?id=<?= (int)$book['id'] ?>" class="btn btn-indigo btn-sm px-3">
            <i class="bi bi-pencil me-1"></i>Edit Book
        </a>
        <a href="<?= BASE_URL ?>/admin/books/index.php" class="btn btn-outline-secondary btn-sm">Back</a>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-3">
        <div class="lx-card p-3 text-center h-100">
            <img src="<?= e(getBookCoverUrl($book['cover_image'], $book['title'])) ?>"
                 alt="<?= e($book['title']) ?>"
                 class="img-fluid rounded border mb-3" style="max-height: 280px; object-fit: cover;">

            <div class="d-flex justify-content-around border-top pt-3 small" style="border-color: var(--lx-border) !important;">
                <div>
                    <div class="text-muted">Total</div>
                    <div class="fw-bold fs-5"><?= (int)$book['total_copies'] ?></div>
                </div>
                <div>
                    <div class="text-muted">Available</div>
                    <div class="fw-bold fs-5 <?= (int)$book['available_copies'] > 0 ? 'text-teal' : 'text-danger' ?>">
                        <?= (int)$book['available_copies'] ?>
                    </div>
                </div>
                <div>
                    <div class="text-muted">Issued</div>
                    <div class="fw-bold fs-5 text-indigo">
                        <?= max(0, (int)$book['total_copies'] - (int)$book['available_copies']) ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-9">
        <div class="lx-card p-4 h-100">
            <div class="d-flex flex-wrap gap-2 mb-3">
                <span class="badge badge-soft-teal px-3 py-2"><?= e($book['category_name']) ?></span>
                <span class="badge <?= (int)$book['available_copies'] > 0 ? 'badge-soft-success' : 'badge-soft-danger' ?> px-3 py-2">
                    <?= (int)$book['available_copies'] > 0 ? 'Available for Borrowing' : 'All Copies Currently Checked Out' ?>
                </span>
            </div>

            <div class="row g-3 small mb-4">
                <div class="col-sm-6 col-md-4">
                    <div class="text-muted">Author</div>
                    <div class="fw-semibold"><?= e($book['author']) ?></div>
                </div>
                <div class="col-sm-6 col-md-4">
                    <div class="text-muted">Publisher</div>
                    <div class="fw-semibold"><?= e($book['publisher'] ?: '—') ?></div>
                </div>
                <div class="col-sm-6 col-md-4">
                    <div class="text-muted">ISBN</div>
                    <div class="fw-semibold"><code><?= e($book['isbn']) ?></code></div>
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
                    <div class="text-muted">Shelf / Rack Location</div>
                    <div class="fw-semibold text-indigo"><i class="bi bi-geo-alt me-1"></i><?= e($book['shelf_location']) ?></div>
                </div>
                <div class="col-sm-6 col-md-4">
                    <div class="text-muted">Added to Catalog</div>
                    <div class="fw-semibold"><?= e(formatDate($book['added_date'])) ?></div>
                </div>
            </div>

            <h2 class="h6 fw-bold mb-2">Synopsis / Description</h2>
            <p class="small text-muted mb-0">
                <?= nl2br(e($book['description'] ?: 'No description recorded for this book.')) ?>
            </p>
        </div>
    </div>
</div>

<!-- Book Circulation History -->
<div class="lx-card overflow-hidden">
    <div class="lx-card-header">
        <h2 class="h6 fw-bold mb-0">Circulation History (<?= count($history) ?>)</h2>
    </div>
    <?php if (empty($history)): ?>
        <div class="lx-empty-state">
            <i class="bi bi-journal-text"></i>
            <div>This book has not been borrowed yet.</div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>TXN Code</th>
                        <th>Borrower</th>
                        <th>Issue Date</th>
                        <th>Due Date</th>
                        <th>Return Date</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($history as $row): ?>
                        <tr>
                            <td class="fw-semibold text-indigo"><?= e($row['transaction_code']) ?></td>
                            <td>
                                <a href="<?= BASE_URL ?>/admin/members/view.php?id=<?= (int)$row['member_id'] ?>" class="fw-semibold text-decoration-none">
                                    <?= e($row['member_name']) ?>
                                </a>
                                <div class="text-muted"><?= e($row['member_code']) ?> &middot; <?= e($row['institutional_id']) ?></div>
                            </td>
                            <td><?= e(formatDate($row['issue_date'])) ?></td>
                            <td><?= e(formatDate($row['due_date'])) ?></td>
                            <td><?= e(formatDate($row['return_date'])) ?></td>
                            <td>
                                <span class="badge <?= e(getStatusBadgeClass($row['status'])) ?>">
                                    <?= e(ucfirst($row['status'])) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>