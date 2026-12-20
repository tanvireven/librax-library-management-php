<?php
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'admin');
$pageTitle   = 'Add New Book';
$breadcrumbs = [
    ['label' => 'Admin', 'url' => BASE_URL . '/admin/dashboard.php'],
    ['label' => 'Books', 'url' => BASE_URL . '/admin/books/index.php'],
    ['label' => 'Add Book', 'url' => ''],
];

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();
$error = '';

$form = [
    'isbn'             => '',
    'title'            => '',
    'author'           => '',
    'publisher'        => '',
    'category_id'      => '',
    'publication_year' => date('Y'),
    'edition'          => '',
    'language'         => 'English',
    'total_copies'     => '1',
    'shelf_location'   => '',
    'added_date'       => date('Y-m-d'),
    'description'      => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $k => $_) {
        $form[$k] = trim($_POST[$k] ?? '');
    }

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token. Please refresh and try again.';
    } elseif ($form['isbn'] === '' || $form['title'] === '' || $form['author'] === '' || $form['shelf_location'] === '') {
        $error = 'ISBN, Title, Author, and Shelf/Rack Location are required.';
    } elseif ((int)$form['category_id'] <= 0) {
        $error = 'Please select a valid category.';
    } elseif ((int)$form['total_copies'] < 1) {
        $error = 'Total copies must be at least 1.';
    } else {
        // Check duplicate ISBN
        $isbnCheck = $pdo->prepare('SELECT id FROM books WHERE isbn = ? LIMIT 1');
        $isbnCheck->execute([$form['isbn']]);
        if ($isbnCheck->fetch()) {
            $error = 'A book with this ISBN already exists in the catalog.';
        } else {
            // Optional Cover Image Upload
            $coverFilename = null;
            if (!empty($_FILES['cover_image']) && $_FILES['cover_image']['error'] !== UPLOAD_ERR_NO_FILE) {
                $upload = uploadImage($_FILES['cover_image'], 'books', 'book');
                if (!$upload['success']) {
                    $error = $upload['error'];
                } else {
                    $coverFilename = $upload['filename'];
                }
            }

            if ($error === '') {
                $totalCopies = (int)$form['total_copies'];
                $pubYear     = $form['publication_year'] !== '' ? (int)$form['publication_year'] : null;
                $addedDate   = $form['added_date'] !== '' ? $form['added_date'] : date('Y-m-d');

                $stmt = $pdo->prepare(
                    "INSERT INTO books
                     (isbn, title, author, publisher, category_id, publication_year, edition, language,
                      description, cover_image, total_copies, available_copies, shelf_location, added_date)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt->execute([
                    $form['isbn'],
                    $form['title'],
                    $form['author'],
                    $form['publisher'] !== '' ? $form['publisher'] : null,
                    (int)$form['category_id'],
                    $pubYear,
                    $form['edition'] !== '' ? $form['edition'] : null,
                    $form['language'] !== '' ? $form['language'] : 'English',
                    $form['description'] !== '' ? $form['description'] : null,
                    $coverFilename,
                    $totalCopies,
                    $totalCopies, // Newly added book has all copies available
                    strtoupper($form['shelf_location']),
                    $addedDate,
                ]);
                $newBookId = (int)$pdo->lastInsertId();

                logActivity(
                    $pdo,
                    (int)$currentUser['id'],
                    'BOOK_ADDED',
                    "Added book \"{$form['title']}\" (ISBN: {$form['isbn']}, Copies: {$totalCopies}).",
                    'book',
                    $newBookId
                );

                setFlash('success', "Book \"{$form['title']}\" added to the catalog.");
                redirect('admin/books/view.php?id=' . $newBookId);
            }
        }
    }
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Add New Book</h1>
        <p class="small text-muted mb-0">Catalog a new title with ISBN, shelf location, copies, and cover image.</p>
    </div>
    <a href="<?= BASE_URL ?>/admin/books/index.php" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Back to Catalog
    </a>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger py-2 small">
        <i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?>
    </div>
<?php endif; ?>

<div class="lx-card p-4">
    <form method="POST" action="<?= BASE_URL ?>/admin/books/create.php" enctype="multipart/form-data" data-loading>
        <?= csrfField() ?>

        <div class="row g-3">
            <div class="col-md-4">
                <label for="isbn" class="form-label small fw-semibold">ISBN *</label>
                <input type="text" id="isbn" name="isbn" class="form-control"
                       placeholder="e.g. 978-0134685991" value="<?= e($form['isbn']) ?>" required>
            </div>

            <div class="col-md-8">
                <label for="title" class="form-label small fw-semibold">Book Title *</label>
                <input type="text" id="title" name="title" class="form-control"
                       placeholder="Enter full book title" value="<?= e($form['title']) ?>" required>
            </div>

            <div class="col-md-6">
                <label for="author" class="form-label small fw-semibold">Author(s) *</label>
                <input type="text" id="author" name="author" class="form-control"
                       placeholder="e.g. Joshua Bloch" value="<?= e($form['author']) ?>" required>
            </div>

            <div class="col-md-6">
                <label for="publisher" class="form-label small fw-semibold">Publisher</label>
                <input type="text" id="publisher" name="publisher" class="form-control"
                       placeholder="e.g. Addison-Wesley" value="<?= e($form['publisher']) ?>">
            </div>

            <div class="col-md-4">
                <label for="category_id" class="form-label small fw-semibold">Category *</label>
                <select id="category_id" name="category_id" class="form-select" required>
                    <option value="">Select Category</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>" <?= (int)$form['category_id'] === (int)$cat['id'] ? 'selected' : '' ?>>
                            <?= e($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-2">
                <label for="publication_year" class="form-label small fw-semibold">Pub. Year</label>
                <input type="number" id="publication_year" name="publication_year" class="form-control"
                       min="1450" max="<?= date('Y') + 1 ?>" value="<?= e($form['publication_year']) ?>">
            </div>

            <div class="col-md-3">
                <label for="edition" class="form-label small fw-semibold">Edition</label>
                <input type="text" id="edition" name="edition" class="form-control"
                       placeholder="e.g. 3rd Edition" value="<?= e($form['edition']) ?>">
            </div>

            <div class="col-md-3">
                <label for="language" class="form-label small fw-semibold">Language</label>
                <input type="text" id="language" name="language" class="form-control"
                       value="<?= e($form['language']) ?>">
            </div>

            <div class="col-md-3">
                <label for="total_copies" class="form-label small fw-semibold">Total Copies *</label>
                <input type="number" id="total_copies" name="total_copies" class="form-control"
                       min="1" max="500" value="<?= e($form['total_copies']) ?>" required>
            </div>

            <div class="col-md-3">
                <label for="shelf_location" class="form-label small fw-semibold">Shelf / Rack Number *</label>
                <input type="text" id="shelf_location" name="shelf_location" class="form-control"
                       placeholder="e.g. RACK-A2-05" value="<?= e($form['shelf_location']) ?>" required>
            </div>

            <div class="col-md-3">
                <label for="added_date" class="form-label small fw-semibold">Added Date *</label>
                <input type="date" id="added_date" name="added_date" class="form-control"
                       value="<?= e($form['added_date']) ?>" required>
            </div>

            <div class="col-md-3">
                <label for="cover_image" class="form-label small fw-semibold">Book Cover (JPG/PNG/WEBP)</label>
                <input type="file" id="cover_image" name="cover_image" class="form-control"
                       accept=".jpg,.jpeg,.png,.webp">
                <div class="form-text">Max 2 MB. Optional.</div>
            </div>

            <div class="col-12">
                <label for="description" class="form-label small fw-semibold">Description / Synopsis</label>
                <textarea id="description" name="description" class="form-control" rows="4"
                          placeholder="Brief summary of book contents and academic focus..."><?= e($form['description']) ?></textarea>
            </div>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-indigo px-4 fw-semibold" data-loading-text="Saving book...">
                <i class="bi bi-check2-circle me-1"></i>Save Book to Catalog
            </button>
            <a href="<?= BASE_URL ?>/admin/books/index.php" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
</div>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>