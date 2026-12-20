<?php
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'admin');
$pageTitle   = 'Books Catalog';
$breadcrumbs = [
    ['label' => 'Admin', 'url' => BASE_URL . '/admin/dashboard.php'],
    ['label' => 'Books Catalog', 'url' => ''],
];

// Handle Safe Book Deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid security token. Please try again.');
        redirect('admin/books/index.php');
    }

    $bookId = (int)($_POST['book_id'] ?? 0);
    $bookStmt = $pdo->prepare('SELECT id, title, isbn, cover_image FROM books WHERE id = ? LIMIT 1');
    $bookStmt->execute([$bookId]);
    $book = $bookStmt->fetch();

    if (!$book) {
        setFlash('warning', 'Book record not found.');
        redirect('admin/books/index.php');
    }

    // Block deletion if circulation records reference this book
    $issueCheck = $pdo->prepare('SELECT COUNT(*) FROM book_issues WHERE book_id = ?');
    $issueCheck->execute([$bookId]);
    $issueCount = (int)$issueCheck->fetchColumn();

    if ($issueCount > 0) {
        setFlash('warning', "Cannot delete \"{$book['title']}\" because it has {$issueCount} circulation record(s). Keep it to preserve audit history.");
        redirect('admin/books/index.php');
    }

    $pdo->prepare('DELETE FROM books WHERE id = ?')->execute([$bookId]);

    // Remove uploaded cover file if it exists
    if (!empty($book['cover_image'])) {
        $coverPath = ROOT_PATH . '/uploads/books/' . basename($book['cover_image']);
        if (file_exists($coverPath)) {
            @unlink($coverPath);
        }
    }

    logActivity($pdo, (int)$currentUser['id'], 'BOOK_DELETED', "Deleted book \"{$book['title']}\" (ISBN: {$book['isbn']}).", 'book', $bookId);
    setFlash('success', "Book \"{$book['title']}\" deleted successfully.");
    redirect('admin/books/index.php');
}

// Filters, Sorting & Pagination
$search       = trim($_GET['q'] ?? '');
$categoryId   = isset($_GET['category']) ? (int)$_GET['category'] : 0;
$availability = trim($_GET['availability'] ?? '');
$sort         = trim($_GET['sort'] ?? 'newest');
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

$orderBy = match ($sort) {
    'title_asc'  => 'b.title ASC',
    'title_desc' => 'b.title DESC',
    'avail_desc' => 'b.available_copies DESC, b.title ASC',
    'year_desc'  => 'b.publication_year DESC, b.title ASC',
    default      => 'b.id DESC',
};

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM books b {$whereSql}");
$countStmt->execute($params);
$totalRows  = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$dataStmt = $pdo->prepare(
    "SELECT b.*, c.name AS category_name
     FROM books b
     INNER JOIN categories c ON c.id = b.category_id
     {$whereSql}
     ORDER BY {$orderBy}
     LIMIT {$perPage} OFFSET {$offset}"
);
$dataStmt->execute($params);
$books = $dataStmt->fetchAll();

$queryParams = array_filter([
    'q'            => $search,
    'category'     => $categoryId ?: null,
    'availability' => $availability,
    'sort'         => $sort !== 'newest' ? $sort : null,
]);

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Books Catalog</h1>
        <p class="small text-muted mb-0">Showing <?= count($books) ?> of <?= number_format($totalRows) ?> matching title(s).</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= BASE_URL ?>/admin/categories/index.php" class="btn btn-outline-secondary btn-sm px-3">
            <i class="bi bi-tags me-1"></i>Categories
        </a>
        <a href="<?= BASE_URL ?>/admin/books/create.php" class="btn btn-indigo btn-sm px-3">
            <i class="bi bi-plus-circle me-1"></i>Add New Book
        </a>
    </div>
</div>

<!-- Search & Filter Bar -->
<div class="lx-card p-3 mb-4">
    <form method="GET" action="<?= BASE_URL ?>/admin/books/index.php" class="row g-2 align-items-center">
        <div class="col-md-4">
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
                <option value="">All Availability</option>
                <option value="available" <?= $availability === 'available' ? 'selected' : '' ?>>Available Only</option>
                <option value="unavailable" <?= $availability === 'unavailable' ? 'selected' : '' ?>>Out of Stock</option>
            </select>
        </div>
        <div class="col-sm-6 col-md-2">
            <select name="sort" class="form-select form-select-sm">
                <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest Added</option>
                <option value="title_asc" <?= $sort === 'title_asc' ? 'selected' : '' ?>>Title (A–Z)</option>
                <option value="title_desc" <?= $sort === 'title_desc' ? 'selected' : '' ?>>Title (Z–A)</option>
                <option value="avail_desc" <?= $sort === 'avail_desc' ? 'selected' : '' ?>>Most Available</option>
                <option value="year_desc" <?= $sort === 'year_desc' ? 'selected' : '' ?>>Publication Year</option>
            </select>
        </div>
        <div class="col-sm-6 col-md-1 d-grid">
            <button type="submit" class="btn btn-indigo btn-sm">Filter</button>
        </div>
        <?php if (!empty($queryParams)): ?>
            <div class="col-12 pt-1">
                <a href="<?= BASE_URL ?>/admin/books/index.php" class="small text-decoration-none text-muted">
                    <i class="bi bi-x-circle me-1"></i>Clear active filters
                </a>
            </div>
        <?php endif; ?>
    </form>
</div>

<!-- Books Table -->
<div class="lx-card overflow-hidden">
    <?php if (empty($books)): ?>
        <div class="lx-empty-state">
            <i class="bi bi-journal-x"></i>
            <div class="fw-semibold">No books match your filters</div>
            <small>Try clearing your search or add a new book to the catalog.</small>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>Book</th>
                        <th>ISBN &amp; Shelf</th>
                        <th>Category</th>
                        <th>Copies</th>
                        <th>Added</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($books as $book): ?>
                        <?php $avail = (int)$book['available_copies']; $total = (int)$book['total_copies']; ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    <img src="<?= e(getBookCoverUrl($book['cover_image'], $book['title'])) ?>"
                                         alt="<?= e($book['title']) ?>"
                                         class="rounded border object-fit-cover flex-shrink-0"
                                         width="42" height="56">
                                    <div class="min-w-0">
                                        <a href="<?= BASE_URL ?>/admin/books/view.php?id=<?= (int)$book['id'] ?>"
                                           class="fw-semibold text-decoration-none d-block">
                                            <?= e($book['title']) ?>
                                        </a>
                                        <div class="text-muted">
                                            <?= e($book['author']) ?>
                                            <?php if (!empty($book['publication_year'])): ?>
                                                &middot; <?= (int)$book['publication_year'] ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="fw-medium"><code><?= e($book['isbn']) ?></code></div>
                                <small class="text-muted"><i class="bi bi-geo-alt me-1"></i><?= e($book['shelf_location']) ?></small>
                            </td>
                            <td>
                                <span class="badge badge-soft-teal"><?= e($book['category_name']) ?></span>
                            </td>
                            <td>
                                <span class="badge <?= $avail > 0 ? 'badge-soft-success' : 'badge-soft-danger' ?>">
                                    <?= $avail ?> / <?= $total ?> avail
                                </span>
                            </td>
                            <td class="text-muted"><?= e(formatDate($book['added_date'])) ?></td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    <a href="<?= BASE_URL ?>/admin/books/view.php?id=<?= (int)$book['id'] ?>"
                                       class="btn btn-outline-secondary btn-sm" title="View Details">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                    <a href="<?= BASE_URL ?>/admin/books/edit.php?id=<?= (int)$book['id'] ?>"
                                       class="btn btn-outline-indigo btn-sm" title="Edit Book">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <form method="POST"
                                          action="<?= BASE_URL ?>/admin/books/index.php"
                                          data-confirm="Delete '<?= e($book['title']) ?>'? Books with borrowing history cannot be deleted.">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="book_id" value="<?= (int)$book['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Delete Book">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="px-3 py-3 border-top d-flex flex-wrap justify-content-between align-items-center gap-2"
                 style="border-color: var(--lx-border) !important;">
                <small class="text-muted">Page <?= $page ?> of <?= $totalPages ?></small>
                <?= renderPagination($page, $totalPages, $queryParams) ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>