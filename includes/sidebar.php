<?php
$role = $currentUser['role'] ?? '';
$dashboardHref = BASE_URL . '/' . getDashboardPathByRole($role);
?>
<div id="sidebarBackdrop" class="lx-sidebar-backdrop"></div>

<aside class="lx-sidebar" aria-label="Primary Navigation">
    <a href="<?= e($dashboardHref) ?>" class="lx-brand">
        <span class="lx-brand-logo">
            <i class="bi bi-book-half"></i>
        </span>
        <div class="lx-brand-text">
            <div class="lx-brand-name"><?= e(APP_NAME) ?></div>
            <div class="lx-brand-sub">PSTU Library LMS</div>
        </div>
    </a>

    <nav class="lx-sidebar-nav">
        <?php if ($role === 'admin'): ?>
            <div class="lx-nav-section">Overview</div>
            <a href="<?= BASE_URL ?>/admin/dashboard.php"
               class="lx-nav-link <?= isNavActive('/admin/dashboard.php') ? 'active' : '' ?>" title="Dashboard">
                <i class="bi bi-grid-1x2-fill"></i>
                <span class="lx-nav-label">Dashboard</span>
            </a>

            <div class="lx-nav-section">Catalog &amp; Members</div>
            <a href="<?= BASE_URL ?>/admin/books/index.php"
               class="lx-nav-link <?= isNavActive('/admin/books/') ? 'active' : '' ?>" title="Books Catalog">
                <i class="bi bi-journal-bookmark-fill"></i>
                <span class="lx-nav-label">Books Catalog</span>
            </a>
            <a href="<?= BASE_URL ?>/admin/categories/index.php"
               class="lx-nav-link <?= isNavActive('/admin/categories/') ? 'active' : '' ?>" title="Categories">
                <i class="bi bi-tags-fill"></i>
                <span class="lx-nav-label">Categories</span>
            </a>
            <a href="<?= BASE_URL ?>/admin/members/index.php"
               class="lx-nav-link <?= isNavActive('/admin/members/') ? 'active' : '' ?>" title="Members">
                <i class="bi bi-people-fill"></i>
                <span class="lx-nav-label">Members</span>
            </a>

            <div class="lx-nav-section">Circulation</div>
            <a href="<?= BASE_URL ?>/admin/issues/index.php"
               class="lx-nav-link <?= isNavActive('/admin/issues/') ? 'active' : '' ?>" title="Book Issues">
                <i class="bi bi-box-arrow-up-right"></i>
                <span class="lx-nav-label">Issue Books</span>
            </a>
            <a href="<?= BASE_URL ?>/admin/returns/index.php"
               class="lx-nav-link <?= isNavActive('/admin/returns/') ? 'active' : '' ?>" title="Book Returns">
                <i class="bi bi-arrow-return-left"></i>
                <span class="lx-nav-label">Return Books</span>
            </a>
            <a href="<?= BASE_URL ?>/admin/fines/index.php"
               class="lx-nav-link <?= isNavActive('/admin/fines/') ? 'active' : '' ?>" title="Fine Management">
                <i class="bi bi-cash-coin"></i>
                <span class="lx-nav-label">Fine Management</span>
            </a>

            <div class="lx-nav-section">Analytics &amp; System</div>
            <a href="<?= BASE_URL ?>/admin/reports/index.php"
               class="lx-nav-link <?= isNavActive('/admin/reports/') ? 'active' : '' ?>" title="Reports">
                <i class="bi bi-bar-chart-line-fill"></i>
                <span class="lx-nav-label">Reports &amp; Export</span>
            </a>
            <a href="<?= BASE_URL ?>/admin/users/index.php"
               class="lx-nav-link <?= isNavActive('/admin/users/') ? 'active' : '' ?>" title="Librarians &amp; Staff">
                <i class="bi bi-person-badge-fill"></i>
                <span class="lx-nav-label">Staff &amp; Librarians</span>
            </a>
            <a href="<?= BASE_URL ?>/admin/logs/index.php"
               class="lx-nav-link <?= isNavActive('/admin/logs/') ? 'active' : '' ?>" title="Activity Logs">
                <i class="bi bi-clock-history"></i>
                <span class="lx-nav-label">Activity Logs</span>
            </a>
            <a href="<?= BASE_URL ?>/admin/settings/index.php"
               class="lx-nav-link <?= isNavActive('/admin/settings/') ? 'active' : '' ?>" title="Settings">
                <i class="bi bi-sliders"></i>
                <span class="lx-nav-label">System Settings</span>
            </a>

        <?php elseif ($role === 'librarian'): ?>
            <div class="lx-nav-section">Circulation Desk</div>
            <a href="<?= BASE_URL ?>/librarian/dashboard.php"
               class="lx-nav-link <?= isNavActive('/librarian/dashboard.php') ? 'active' : '' ?>" title="Dashboard">
                <i class="bi bi-grid-1x2-fill"></i>
                <span class="lx-nav-label">Dashboard</span>
            </a>
            <a href="<?= BASE_URL ?>/librarian/catalog.php"
               class="lx-nav-link <?= isNavActive('/librarian/catalog.php') ? 'active' : '' ?>" title="Book Catalog">
                <i class="bi bi-journal-bookmark-fill"></i>
                <span class="lx-nav-label">Book Catalog</span>
            </a>
            <a href="<?= BASE_URL ?>/librarian/members.php"
               class="lx-nav-link <?= isNavActive('/librarian/members.php') ? 'active' : '' ?>" title="Members">
                <i class="bi bi-people-fill"></i>
                <span class="lx-nav-label">Members</span>
            </a>

            <div class="lx-nav-section">Operations</div>
            <a href="<?= BASE_URL ?>/librarian/issue-book.php"
               class="lx-nav-link <?= isNavActive('/librarian/issue-book.php') ? 'active' : '' ?>" title="Issue Book">
                <i class="bi bi-box-arrow-up-right"></i>
                <span class="lx-nav-label">Issue Book</span>
            </a>
            <a href="<?= BASE_URL ?>/librarian/return-book.php"
               class="lx-nav-link <?= isNavActive('/librarian/return-book.php') ? 'active' : '' ?>" title="Return Book">
                <i class="bi bi-arrow-return-left"></i>
                <span class="lx-nav-label">Return Book</span>
            </a>
            <a href="<?= BASE_URL ?>/librarian/fines.php"
               class="lx-nav-link <?= isNavActive('/librarian/fines.php') ? 'active' : '' ?>" title="Fines">
                <i class="bi bi-cash-coin"></i>
                <span class="lx-nav-label">Fines &amp; Receipts</span>
            </a>

        <?php else: ?>
            <div class="lx-nav-section">Member Portal</div>
            <a href="<?= BASE_URL ?>/member/dashboard.php"
               class="lx-nav-link <?= isNavActive('/member/dashboard.php') ? 'active' : '' ?>" title="Dashboard">
                <i class="bi bi-grid-1x2-fill"></i>
                <span class="lx-nav-label">Dashboard</span>
            </a>
            <a href="<?= BASE_URL ?>/member/catalog.php"
               class="lx-nav-link <?= isNavActive('/member/catalog.php') || isNavActive('/member/book-details.php') ? 'active' : '' ?>" title="Browse Books">
                <i class="bi bi-search"></i>
                <span class="lx-nav-label">Browse Catalog</span>
            </a>
            <a href="<?= BASE_URL ?>/member/my-books.php"
               class="lx-nav-link <?= isNavActive('/member/my-books.php') ? 'active' : '' ?>" title="My Borrowed Books">
                <i class="bi bi-book-fill"></i>
                <span class="lx-nav-label">My Borrowed Books</span>
            </a>
            <a href="<?= BASE_URL ?>/member/my-fines.php"
               class="lx-nav-link <?= isNavActive('/member/my-fines.php') ? 'active' : '' ?>" title="My Fines">
                <i class="bi bi-receipt-cutoff"></i>
                <span class="lx-nav-label">My Fines</span>
            </a>
            <a href="<?= BASE_URL ?>/member/profile.php"
               class="lx-nav-link <?= isNavActive('/member/profile.php') ? 'active' : '' ?>" title="My Profile">
                <i class="bi bi-person-circle"></i>
                <span class="lx-nav-label">My Profile</span>
            </a>
        <?php endif; ?>
    </nav>

    <div class="lx-sidebar-footer">
        <div class="d-flex align-items-center gap-2">
            <span class="badge badge-soft-teal text-uppercase"><?= e($role) ?></span>
            <span class="lx-sidebar-footer-text text-truncate">v1.0 &middot; PSTU</span>
        </div>
    </div>
</aside>