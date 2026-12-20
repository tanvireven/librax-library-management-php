<?php
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'librarian');
$pageTitle   = 'Book Catalog';
$breadcrumbs = [
    ['label' => 'Librarian', 'url' => BASE_URL . '/librarian/dashboard.php'],
    ['label' => 'Book Catalog', 'url' => ''],
];

$search       = trim($_GET['q'] ?? '');
$categoryId   = isset($_GET['category']) ? (int)$_GET['category'] : 0;
$availability = trim($_GET['availability'] ?? '');
$page         = max(1, (int)($_GET['page'] ?? 1));
$perPage      = 10;

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();

$where = [];
$params = [];

if ($search !== '') {
    $where[] = '(b.title LIKE ? OR b.author LIKE ? OR b.isbn LIKE ? OR b.shelf_location LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($categoryId > 0) {
    $where[] = 'b.category_id = ?';
    $params[] = $categoryId;
}
if ($availability === 'available') {
    $where[] = 'b.available_copies > 0';
} elseif ($availability === 'unavailable') {
    $where[] = 'b.available_copies = 0';
} else {
    $availability = '';
}

$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM books b {$whereSql}");
$countStmt->execute($params);
$totalRows  = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT b.*, c.name AS category_name
     FROM books b
     INNER JOIN categories c ON c.id = b.category_id
     {$whereSql}
     ORDER BY b.title ASC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$books = $stmt->fetchAll();

$queryParams = array_filter([
    'q'            => $search,
    'category'     => $categoryId ?: null,
    'availability' => $availability,
]);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Library Book Catalog</h1>
        <p class="small text-muted mb-0">Check shelf locations, real-time copy availability, and issue books directly.</p>
    </div>
    <a href="<?= BASE_URL ?>/librarian/issue-book.php" class="btn btn-indigo btn-sm px-3">
        <i class="bi bi-box-arrow-up-right me-1"></i>Issue Desk
    </a>
</div>

<div class="lx-card p-3 mb-4">
    <form method="GET" action="<?= BASE_URL ?>/librarian/catalog.php" class="row g-2 align-items-center">
        <div class="col-md-5">
            <input type="search" name="q" class="form-control form-control-sm"
                   placeholder="Search title, author, ISBN, or rack..." value="<?= e($search) ?>">
        </div>
        <div class="col-sm-6 col-md-3">
            <select name="category" class="form-select form-select-sm">
                <option value="">All Categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int)$cat['id'] ?>" <?= $categoryId === (int)$cat['id'] ? 'selected' : '' ?>>
                        <?= e($cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-6 col-md-2">
            <select name="availability" class="form-select form-select-sm">
                <option value="">All Copies</option>
                <option value="available" <?= $availability === 'available' ? 'selected' : '' ?>>Available Only</option>
                <option value="unavailable" <?= $availability === 'unavailable' ? 'selected' : '' ?>>Out of Stock</option>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-indigo btn-sm flex-grow-1">Search</button>
            <?php if (!empty($queryParams)): ?>
                <a href="<?= BASE_URL ?>/librarian/catalog.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="lx-card overflow-hidden">
    <?php if (empty($books)): ?>
        <div class="lx-empty-state">
            <i class="bi bi-search"></i>
            <div class="fw-semibold">No books matched your search</div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>Book Title &amp; Author</th>
                        <th>ISBN</th>
                        <th>Category</th>
                        <th>Shelf</th>
                        <th>Availability</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($books as $b): ?>
                        <?php $avail = (int)$b['available_copies']; ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <img src="<?= e(getBookCoverUrl($b['cover_image'], $b['title'])) ?>"
                                         alt="<?= e($b['title']) ?>"
                                         class="rounded border object-fit-cover flex-shrink-0" width="36" height="48">
                                    <div>
                                        <div class="fw-semibold"><?= e($b['title']) ?></div>
                                        <div class="text-muted"><?= e($b['author']) ?> &middot; <?= e($b['edition'] ?: 'Standard') ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><code><?= e($b['isbn']) ?></code></td>
                            <td><span class="badge badge-soft-teal"><?= e($b['category_name']) ?></span></td>
                            <td class="fw-medium"><?= e($b['shelf_location']) ?></td>
                            <td>
                                <span class="badge <?= $avail > 0 ? 'badge-soft-success' : 'badge-soft-danger' ?>">
                                    <?= $avail ?> / <?= (int)$b['total_copies'] ?> avail
                                </span>
                            </td>
                            <td class="text-end">
                                <?php if ($avail > 0): ?>
                                    <a href="<?= BASE_URL ?>/librarian/issue-book.php?book_id=<?= (int)$b['id'] ?>"
                                       class="btn btn-teal btn-sm">
                                        <i class="bi bi-box-arrow-up-right me-1"></i>Issue
                                    </a>
                                <?php else: ?>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" disabled>Unavailable</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="px-3 py-3 border-top d-flex justify-content-between align-items-center"
                 style="border-color: var(--lx-border) !important;">
                <small class="text-muted">Page <?= $page ?> of <?= $totalPages ?></small>
                <?= renderPagination($page, $totalPages, $queryParams) ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>