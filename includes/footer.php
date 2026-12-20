</main>

        <footer class="lx-footer px-4 py-3 border-top small text-muted d-flex flex-wrap justify-content-between align-items-center gap-2"
                style="border-color: var(--lx-border) !important;">
            <span>&copy; <?= date('Y') ?> <strong><?= e(APP_NAME) ?></strong> &mdash; <?= e(getSetting($pdo, 'university_name', 'Patuakhali Science and Technology University')) ?></span>
            <span>Core PHP 8 &middot; MySQL PDO &middot; Bootstrap 5</span>
        </footer>
    </div><!-- /.lx-main -->
</div><!-- /.lx-shell -->

<!-- Reusable Confirmation Modal for Destructive Actions -->
<div class="modal fade" id="lxConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header border-0 pb-1">
                <h5 class="modal-title fw-bold fs-6">
                    <i class="bi bi-exclamation-triangle-fill text-warning me-2"></i>Confirm Action
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-1 small text-muted" id="lxConfirmMessage">
                Are you sure you want to proceed?
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-danger" id="lxConfirmProceedBtn">Yes, Confirm</button>
            </div>
        </div>
    </div>
</div>

<!-- Bootstrap 5.3.9 JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>

<?php if (!empty($includeCharts)): ?>
    <!-- Chart.js 4.6.3 -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.6.3/dist/chart.umd.min.js"></script>
<?php endif; ?>

<script src="<?= BASE_URL ?>/assets/js/app.js"></script>

<?php if (!empty($extraScripts)): ?>
    <?= $extraScripts ?>
<?php endif; ?>
</body>
</html>