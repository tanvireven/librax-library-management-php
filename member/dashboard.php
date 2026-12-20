<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'member');
$memberId    = (int)$currentUser['member_id'];
$pageTitle   = 'Member Dashboard';
$breadcrumbs = [
    ['label' => 'Member Portal', 'url' => BASE_URL . '/member/dashboard.php'],
    ['label' => 'Dashboard', 'url' => ''],
];

$maxBorrowLimit = (int)getSetting($pdo, 'max_borrow_limit', '3');
$dailyFineRate  = (float)getSetting($pdo, 'daily_fine_rate', '5.00');

// Member-scoped KPIs (strictly bound to $memberId to prevent cross-member data exposure)
$activeStmt = $pdo->prepare("SELECT COUNT(*) FROM book_issues WHERE member_id = ? AND status IN ('issued', 'overdue')");
$activeStmt->execute([$memberId]);
$activeBorrows = (int)$activeStmt->fetchColumn();

$overdueStmt = $pdo->prepare("SELECT COUNT(*) FROM book_issues WHERE member_id = ? AND status = 'overdue'");
$overdueStmt->execute([$memberId]);
$overdueCount = (int)$overdueStmt->fetchColumn();

$historyStmt = $pdo->prepare("SELECT COUNT(*) FROM book_issues WHERE member_id = ?");
$historyStmt->execute([$memberId]);
$totalHistory = (int)$historyStmt->fetchColumn();

$fineStmt = $pdo->prepare(
    "SELECT COALESCE(SUM(fine_amount - paid_amount), 0)
     FROM fines
     WHERE member_id = ? AND status IN ('unpaid', 'partial')"
);
$fineStmt->execute([$memberId]);
$outstandingFines = (float)$fineStmt->fetchColumn();

// Currently Borrowed Books
$currentBooksStmt = $pdo->prepare(
    "SELECT bi.transaction_code, bi.issue_date, bi.due_date, bi.status,
            DATEDIFF(CURDATE(), bi.due_date) AS days_past_due,
            b.id AS book_id, b.title, b.author, b.shelf_location
     FROM book_issues bi
     INNER JOIN books b ON b.id = bi.book_id
     WHERE bi.member_id = ? AND bi.status IN ('issued', 'overdue')
     ORDER BY bi.due_date ASC"
);
$currentBooksStmt->execute([$memberId]);
$currentBooks = $currentBooksStmt->fetchAll();

// Recently Added Available Books
$newArrivals = $pdo->query(
    "SELECT b.id, b.title, b.author, b.cover_image, b.available_copies, c.name AS category_name
     FROM books b
     INNER JOIN categories c ON c.id = b.category_id
     WHERE b.available_copies > 0
     ORDER BY b.added_date DESC, b.id DESC
     LIMIT 4"
)->fetchAll();

require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- Member Welcome Banner -->
<div class="lx-card p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div class="d-flex align-items-center gap-3">
            <img src="<?= e(getAvatarUrl($currentUser['avatar'] ?? null, $currentUser['full_name'])) ?>"
                 alt="<?= e($currentUser['full_name']) ?>"
                 class="rounded-circle object-fit-cover border" width="56" height="56">
            <div>
                <h1 class="h5 fw-bold mb-1">Welcome, <?= e($currentUser['full_name']) ?></h1>
                <div class="small text-muted">
                    <span class="badge badge-soft-indigo me-1"><?= e($currentUser['member_code']) ?></span>
                    <strong><?= e($currentUser['institutional_id']) ?></strong> &middot;
                    <?= e($currentUser['department']) ?> &middot; <?= e($currentUser['designation']) ?>
                </div>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <a href="<?= BASE_URL ?>/member/catalog.php" class="btn btn-indigo btn-sm px-3">
                <i class="bi bi-search me-1"></i>Browse Catalog
            </a>
            <a href="<?= BASE_URL ?>/member/my-books.php" class="btn btn-outline-teal btn-sm px-3">
                <i class="bi bi-book me-1"></i>Borrowing History
            </a>
        </div>
    </div>
</div>

<!-- Member KPIs -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Currently Borrowed</div>
                <div class="lx-kpi-value text-indigo"><?= $activeBorrows ?> <span class="fs-6 text-muted">/ <?= $maxBorrowLimit ?></span></div>
            </div>
            <span class="lx-kpi-icon badge-soft-indigo"><i class="bi bi-book-half"></i></span>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Overdue Books</div>
                <div class="lx-kpi-value text-danger"><?= $overdueCount ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-danger"><i class="bi bi-exclamation-circle-fill"></i></span>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Total Loans (All Time)</div>
                <div class="lx-kpi-value text-teal"><?= $totalHistory ?></div>
            </div>
            <span class="lx-kpi-icon badge-soft-teal"><i class="bi bi-clock-history"></i></span>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="lx-kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="lx-kpi-label">Outstanding Fines</div>
                <div class="lx-kpi-value <?= $outstandingFines > 0 ? 'text-warning' : 'text-success' ?>">
                    <?= e(formatCurrency($outstandingFines)) ?>
                </div>
            </div>
            <span class="lx-kpi-icon badge-soft-warning"><i class="bi bi-receipt-cutoff"></i></span>
        </div>
    </div>
</div>

<!-- Currently Borrowed Books -->
<div class="lx-card overflow-hidden mb-4">
    <div class="lx-card-header">
        <h2 class="h6 fw-bold mb-0">My Currently Borrowed Books</h2>
        <a href="<?= BASE_URL ?>/member/my-books.php" class="small fw-semibold text-decoration-none">Full History &rarr;</a>
    </div>
    <?php if (empty($currentBooks)): ?>
        <div class="lx-empty-state">
            <i class="bi bi-journal-check text-teal"></i>
            <div class="fw-semibold">No books currently checked out</div>
            <small>Browse the university catalog to find available books on the shelves.</small>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>TXN Code</th>
                        <th>Book Title &amp; Author</th>
                        <th>Issue Date</th>
                        <th>Due Date</th>
                        <th>Status</th>
                        <th class="text-end">Est. Fine</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($currentBooks as $cb): ?>
                        <?php
                        $lateDays = max(0, (int)$cb['days_past_due']);
                        $estFine = $lateDays * $dailyFineRate;
                        ?>
                        <tr>
                            <td class="fw-semibold text-indigo"><?= e($cb['transaction_code']) ?></td>
                            <td>
                                <a href="<?= BASE_URL ?>/member/book-details.php?id=<?= (int)$cb['book_id'] ?>"
                                   class="fw-semibold text-decoration-none">
                                    <?= e($cb['title']) ?>
                                </a>
                                <div class="text-muted"><?= e($cb['author']) ?></div>
                            </td>
                            <td><?= e(formatDate($cb['issue_date'])) ?></td>
                            <td class="<?= $lateDays > 0 ? 'text-danger fw-semibold' : '' ?>">
                                <?= e(formatDate($cb['due_date'])) ?>
                            </td>
                            <td>
                                <span class="badge <?= e(getStatusBadgeClass($cb['status'])) ?>">
                                    <?= $lateDays > 0 ? 'Overdue (' . $lateDays . 'd)' : 'Issued' ?>
                                </span>
                            </td>
                            <td class="text-end fw-semibold"><?= e(formatCurrency($estFine)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Available Books Spotlight -->
<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="h6 fw-bold mb-0">Available in Catalog</h2>
    <a href="<?= BASE_URL ?>/member/catalog.php" class="small fw-semibold text-decoration-none">Explore All Books &rarr;</a>
</div>

<div class="row g-3">
    <?php foreach ($newArrivals as $book): ?>
        <div class="col-sm-6 col-lg-3">
            <div class="lx-card h-100 overflow-hidden d-flex flex-column">
                <img src="<?= e(getBookCoverUrl($book['cover_image'], $book['title'])) ?>"
                     alt="<?= e($book['title']) ?>"
                     class="w-100 object-fit-cover" style="height: 170px;">
                <div class="p-3 d-flex flex-column flex-grow-1">
                    <span class="badge badge-soft-teal align-self-start mb-2"><?= e($book['category_name']) ?></span>
                    <div class="fw-bold small mb-1"><?= e($book['title']) ?></div>
                    <div class="text-muted small mb-3"><?= e($book['author']) ?></div>
                    <div class="mt-auto d-flex justify-content-between align-items-center">
                        <span class="badge badge-soft-success"><?= (int)$book['available_copies'] ?> available</span>
                        <a href="<?= BASE_URL ?>/member/book-details.php?id=<?= (int)$book['id'] ?>"
                           class="btn btn-sm btn-outline-indigo">Details</a>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>