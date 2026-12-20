<?php
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

$currentUser = requireRole($pdo, 'admin');

$reportTypes = [
    'daily_issue'      => 'Daily Issue Report',
    'monthly_issue'    => 'Monthly Issue Report',
    'returns'          => 'Book Return Report',
    'overdue'          => 'Overdue Book Report',
    'member_borrowing' => 'Member Borrowing Report',
    'fine_collection'  => 'Fine Collection Report',
    'most_borrowed'    => 'Most Borrowed Books',
    'category_stats'   => 'Category-Wise Book Statistics',
];

$type = trim($_GET['type'] ?? 'daily_issue');
if (!array_key_exists($type, $reportTypes)) {
    $type = 'daily_issue';
}

// Default date window: last 6 months through today (so seeded records appear immediately)
$defaultFrom = date('Y-m-d', strtotime('-6 months'));
$defaultTo   = date('Y-m-d');

$fromDate = trim($_GET['from'] ?? $defaultFrom);
$toDate   = trim($_GET['to'] ?? $defaultTo);

$fromObj = DateTimeImmutable::createFromFormat('Y-m-d', $fromDate);
$toObj   = DateTimeImmutable::createFromFormat('Y-m-d', $toDate);

if (!$fromObj || $fromObj->format('Y-m-d') !== $fromDate) {
    $fromDate = $defaultFrom;
}
if (!$toObj || $toObj->format('Y-m-d') !== $toDate) {
    $toDate = $defaultTo;
}
if ($fromDate > $toDate) {
    [$fromDate, $toDate] = [$toDate, $fromDate];
}

$dailyFineRate = (float)getSetting($pdo, 'daily_fine_rate', '5.00');
$columns       = [];
$rows          = [];
$summaryLabel  = '';
$usesDateRange = true;

// ============================================================================
// Execute the Selected Report Query (100% Live PDO Prepared Statements)
// ============================================================================
switch ($type) {
    case 'daily_issue':
        $columns = ['Issue Date', 'TXN Code', 'Book Title', 'ISBN', 'Member Name', 'Student/Emp ID', 'Due Date', 'Status', 'Issued By'];
        $stmt = $pdo->prepare(
            "SELECT bi.issue_date, bi.transaction_code, b.title, b.isbn,
                    u.full_name AS member_name, m.institutional_id,
                    bi.due_date, bi.status, staff.full_name AS issued_by_name
             FROM book_issues bi
             INNER JOIN books b ON b.id = bi.book_id
             INNER JOIN members m ON m.id = bi.member_id
             INNER JOIN users u ON u.id = m.user_id
             INNER JOIN users staff ON staff.id = bi.issued_by
             WHERE bi.issue_date BETWEEN ? AND ?
             ORDER BY bi.issue_date DESC, bi.id DESC"
        );
        $stmt->execute([$fromDate, $toDate]);
        foreach ($stmt->fetchAll() as $r) {
            $rows[] = [
                $r['issue_date'],
                $r['transaction_code'],
                $r['title'],
                $r['isbn'],
                $r['member_name'],
                $r['institutional_id'],
                $r['due_date'],
                ucfirst($r['status']),
                $r['issued_by_name'],
            ];
        }
        $summaryLabel = count($rows) . ' book issue transaction(s) recorded in selected period.';
        break;

    case 'monthly_issue':
        $columns = ['Month', 'Total Issued', 'Returned', 'Currently Active', 'Overdue'];
        $stmt = $pdo->prepare(
            "SELECT DATE_FORMAT(issue_date, '%Y-%m') AS month_key,
                    COUNT(*) AS total_issued,
                    SUM(CASE WHEN status = 'returned' THEN 1 ELSE 0 END) AS returned_count,
                    SUM(CASE WHEN status = 'issued' THEN 1 ELSE 0 END) AS active_count,
                    SUM(CASE WHEN status = 'overdue' THEN 1 ELSE 0 END) AS overdue_count
             FROM book_issues
             WHERE issue_date BETWEEN ? AND ?
             GROUP BY DATE_FORMAT(issue_date, '%Y-%m')
             ORDER BY month_key DESC"
        );
        $stmt->execute([$fromDate, $toDate]);
        $totalIssuedSum = 0;
        foreach ($stmt->fetchAll() as $r) {
            $totalIssuedSum += (int)$r['total_issued'];
            $monthDisplay = date('F Y', strtotime($r['month_key'] . '-01'));
            $rows[] = [
                $monthDisplay,
                (int)$r['total_issued'],
                (int)$r['returned_count'],
                (int)$r['active_count'],
                (int)$r['overdue_count'],
            ];
        }
        $summaryLabel = $totalIssuedSum . ' total issues across ' . count($rows) . ' active month(s).';
        break;

    case 'returns':
        $columns = ['Return Date', 'TXN Code', 'Book Title', 'Member Name', 'Member Code', 'Due Date', 'Overdue Days', 'Fine Assessed', 'Received By'];
        $stmt = $pdo->prepare(
            "SELECT bi.return_date, bi.transaction_code, b.title,
                    u.full_name AS member_name, m.member_code, bi.due_date,
                    COALESCE(f.overdue_days, 0) AS overdue_days,
                    COALESCE(f.fine_amount, 0.00) AS fine_amount,
                    COALESCE(staff.full_name, '—') AS returned_by_name
             FROM book_issues bi
             INNER JOIN books b ON b.id = bi.book_id
             INNER JOIN members m ON m.id = bi.member_id
             INNER JOIN users u ON u.id = m.user_id
             LEFT JOIN fines f ON f.issue_id = bi.id
             LEFT JOIN users staff ON staff.id = bi.returned_by
             WHERE bi.status = 'returned' AND bi.return_date BETWEEN ? AND ?
             ORDER BY bi.return_date DESC, bi.id DESC"
        );
        $stmt->execute([$fromDate, $toDate]);
        $fineTotal = 0.0;
        foreach ($stmt->fetchAll() as $r) {
            $fineTotal += (float)$r['fine_amount'];
            $rows[] = [
                $r['return_date'],
                $r['transaction_code'],
                $r['title'],
                $r['member_name'],
                $r['member_code'],
                $r['due_date'],
                (int)$r['overdue_days'],
                formatCurrency($r['fine_amount']),
                $r['returned_by_name'],
            ];
        }
        $summaryLabel = count($rows) . ' return(s) processed · Total fines assessed: ' . formatCurrency($fineTotal) . '.';
        break;

    case 'overdue':
        $usesDateRange = false;
        $columns = ['TXN Code', 'Book Title', 'ISBN', 'Member Name', 'Student/Emp ID', 'Phone', 'Issue Date', 'Due Date', 'Days Overdue', 'Est. Fine'];
        $stmt =$pdo->query(
            "SELECT bi.transaction_code, b.title, b.isbn,
                    u.full_name AS member_name, m.institutional_id, m.phone,
                    bi.issue_date, bi.due_date,
                    DATEDIFF(CURDATE(), bi.due_date) AS overdue_days
             FROM book_issues bi
             INNER JOIN books b ON b.id = bi.book_id
             INNER JOIN members m ON m.id = bi.member_id
             INNER JOIN users u ON u.id = m.user_id
             WHERE bi.status = 'overdue'
             ORDER BY bi.due_date ASC"
        );
        $estFineSum = 0.0;
        foreach ($stmt->fetchAll() as $r) {$late = max(0, (int)$r['overdue_days']);$est  = $late * $dailyFineRate;
            $estFineSum +=$est;
            $rows[] = [$r['transaction_code'],
                $r['title'],$r['isbn'],
                $r['member_name'],$r['institutional_id'],
                $r['phone'],$r['issue_date'],
                $r['due_date'],$late,
                formatCurrency($est),
            ];
        }
        $summaryLabel = count($rows) . ' currently overdue book(s) · Estimated accruing fines: ' . formatCurrency($estFineSum) . '.';
        break;

    case 'member_borrowing':
        $columns = ['Member Code', 'Full Name', 'Student/Emp ID', 'Department', 'Status', 'Total Borrows (Range)', 'Active Loans', 'Outstanding Fines'];
        $stmt =$pdo->prepare(
            "SELECT m.member_code, u.full_name, m.institutional_id, m.department, m.membership_status,
                    COUNT(bi.id) AS range_borrows,
                    (SELECT COUNT(*) FROM book_issues b2 WHERE b2.member_id = m.id AND b2.status IN ('issued', 'overdue')) AS active_loans,
                    (SELECT COALESCE(SUM(f.fine_amount - f.paid_amount), 0) FROM fines f WHERE f.member_id = m.id AND f.status IN ('unpaid', 'partial')) AS unpaid_fines
             FROM members m
             INNER JOIN users u ON u.id = m.user_id
             LEFT JOIN book_issues bi ON bi.member_id = m.id AND bi.issue_date BETWEEN ? AND ?
             GROUP BY m.id, m.member_code, u.full_name, m.institutional_id, m.department, m.membership_status
             ORDER BY range_borrows DESC, u.full_name ASC"
        );
        $stmt->execute([$fromDate,$toDate]);
        foreach ($stmt->fetchAll() as $r) {$rows[] = [
                $r['member_code'],$r['full_name'],
                $r['institutional_id'],$r['department'],
                ucfirst($r['membership_status']),
                (int)$r['range_borrows'],
                (int)$r['active_loans'],
                formatCurrency($r['unpaid_fines']),
            ];
        }
        $summaryLabel = count($rows) . ' member(s) analyzed for borrowing activity in selected date range.';
        break;

    case 'fine_collection':
        $columns = ['Payment Date', 'Receipt #', 'TXN Code', 'Member Name', 'Member Code', 'Method', 'Amount Paid', 'Received By', 'Reference'];
        $stmt =$pdo->prepare(
            "SELECT fp.payment_date, fp.receipt_number, bi.transaction_code,
                    u.full_name AS member_name, m.member_code,
                    fp.payment_method, fp.amount_paid,
                    staff.full_name AS received_by_name, fp.reference_note
             FROM fine_payments fp
             INNER JOIN fines f ON f.id = fp.fine_id
             INNER JOIN book_issues bi ON bi.id = f.issue_id
             INNER JOIN members m ON m.id = fp.member_id
             INNER JOIN users u ON u.id = m.user_id
             INNER JOIN users staff ON staff.id = fp.received_by
             WHERE DATE(fp.payment_date) BETWEEN ? AND ?
             ORDER BY fp.payment_date DESC, fp.id DESC"
        );
        $stmt->execute([$fromDate, $toDate]);$collectedSum = 0.0;
        foreach ($stmt->fetchAll() as $r) {$collectedSum += (float)$r['amount_paid'];$rows[] = [
                date('Y-m-d H:i', strtotime($r['payment_date'])),$r['receipt_number'],
                $r['transaction_code'],$r['member_name'],
                $r['member_code'],$r['payment_method'],
                formatCurrency($r['amount_paid']),
                $r['received_by_name'],$r['reference_note'] ?: '—',
            ];
        }
        $summaryLabel = count($rows) . ' payment receipt(s) · Total Collected: ' . formatCurrency($collectedSum) . '.';
        break;

    case 'most_borrowed':
        $columns = ['Rank', 'Book Title', 'Author', 'ISBN', 'Category', 'Times Borrowed', 'Total Copies', 'Available Now'];
        $stmt =$pdo->prepare(
            "SELECT b.title, b.author, b.isbn, c.name AS category_name,
                    COUNT(bi.id) AS borrow_count, b.total_copies, b.available_copies
             FROM book_issues bi
             INNER JOIN books b ON b.id = bi.book_id
             INNER JOIN categories c ON c.id = b.category_id
             WHERE bi.issue_date BETWEEN ? AND ?
             GROUP BY b.id, b.title, b.author, b.isbn, c.name, b.total_copies, b.available_copies
             ORDER BY borrow_count DESC, b.title ASC"
        );
        $stmt->execute([$fromDate, $toDate]);$rank = 1;
        foreach ($stmt->fetchAll() as $r) {$rows[] = [
                '#' . $rank++,
                $r['title'],$r['author'],
                $r['isbn'],$r['category_name'],
                (int)$r['borrow_count'],
                (int)$r['total_copies'],
                (int)$r['available_copies'],
            ];
        }
        $summaryLabel = count($rows) . ' distinct title(s) circulated in selected period.';
        break;

    case 'category_stats':
        $usesDateRange = false;
        $columns = ['Category', 'Total Titles', 'Total Copies', 'Available Copies', 'Currently Issued', 'All-Time Borrows'];
        $stmt =$pdo->query(
            "SELECT c.name,
                    COUNT(DISTINCT b.id) AS title_count,
                    COALESCE(SUM(b.total_copies), 0) AS total_copies,
                    COALESCE(SUM(b.available_copies), 0) AS available_copies,
                    COALESCE(SUM(b.total_copies - b.available_copies), 0) AS currently_issued,
                    (SELECT COUNT(*)
                     FROM book_issues bi
                     INNER JOIN books b2 ON b2.id = bi.book_id
                     WHERE b2.category_id = c.id) AS all_time_borrows
             FROM categories c
             LEFT JOIN books b ON b.category_id = c.id
             GROUP BY c.id, c.name
             ORDER BY title_count DESC, c.name ASC"
        );
        $grandCopies = 0;
        foreach ($stmt->fetchAll() as$r) {
            $grandCopies += (int)$r['total_copies'];
            $rows[] = [$r['name'],
                (int)$r['title_count'],
                (int)$r['total_copies'],
                (int)$r['available_copies'],
                (int)$r['currently_issued'],
                (int)$r['all_time_borrows'],
            ];
        }
        $summaryLabel = count($rows) . ' categories · Total catalog inventory: ' . $grandCopies . ' copies.';
        break;
}

// ============================================================================
// CSV Export Stream (UTF-8 BOM + Spreadsheet Formula-Injection Protection)
// ============================================================================
if (($_GET['export'] ?? '') === 'csv') {
    $filename = 'librax_' .$type . '_' . date('Ymd_His') . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    // UTF-8 BOM ensures Excel opens ৳ currency symbols without garbling
    fwrite($out, "\xEF\xBB\xBF");

    fputcsv($out,$columns);

    foreach ($rows as$row) {
        $safeRow = array_map(static function ($cell) {
            $val = (string)$cell;
            if ($val !== '' && in_array($val[0], ['=', '+', '-', '@'], true)) {
                return "'" . $val;
            }
            return $val;
        }, $row);
        fputcsv($out,$safeRow);
    }

    fclose($out);

    logActivity(
        $pdo,
        (int)$currentUser['id'],
        'REPORT_EXPORTED',
        "Exported {$reportTypes[$type]} to CSV ({$fromDate} to {$toDate}).",
        'report',
        null
    );
    exit;
}

$pageTitle = 'Reports & Analytics';$breadcrumbs = [
    ['label' => 'Admin', 'url' => BASE_URL . '/admin/dashboard.php'],
    ['label' => 'Reports & Analytics', 'url' => ''],
];

$libraryName = getSetting($pdo, 'library_name', 'LibraX — PSTU Central Library');
$uniName     = getSetting($pdo, 'university_name', 'Patuakhali Science and Technology University');

$exportUrl = BASE_URL . '/admin/reports/index.php?' . http_build_query([
    'type'   => $type,
    'from'   => $fromDate,
    'to'     => $toDate,
    'export' => 'csv',
]);

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<!-- Screen Header & Export Actions -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 lx-no-print">
    <div>
        <h1 class="h4 fw-bold mb-1">Reports &amp; Institutional Analytics</h1>
        <p class="small text-muted mb-0">Generate real-time library reports, filter by date range, export to CSV, or print clean A4 PDFs.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e($exportUrl) ?>" class="btn btn-teal btn-sm px-3">
            <i class="bi bi-file-earmark-spreadsheet me-1"></i>Export CSV
        </a>
        <button type="button" onclick="window.print()" class="btn btn-indigo btn-sm px-3">
            <i class="bi bi-printer me-1"></i>Print / Save PDF
        </button>
    </div>
</div>

<!-- Report Selector & Date Range Filter -->
<div class="lx-card p-3 mb-4 lx-no-print">
    <form method="GET" action="<?= BASE_URL ?>/admin/reports/index.php" class="row g-2 align-items-end">
        <div class="col-md-5">
            <label for="reportType" class="form-label small fw-semibold mb-1">Report Type</label>
            <select id="reportType" name="type" class="form-select form-select-sm" onchange="this.form.submit()">
                <?php foreach ($reportTypes as $key =>$label): ?>
                    <option value="<?= e($key) ?>" <?= $type ===$key ? 'selected' : '' ?>>
                        <?= e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-sm-6 col-md-2">
            <label for="fromDate" class="form-label small fw-semibold mb-1">From Date</label>
            <input type="date" id="fromDate" name="from" class="form-control form-control-sm"
                   value="<?= e($fromDate) ?>" <?= !$usesDateRange ? 'disabled' : '' ?>>
        </div>

        <div class="col-sm-6 col-md-2">
            <label for="toDate" class="form-label small fw-semibold mb-1">To Date</label>
            <input type="date" id="toDate" name="to" class="form-control form-control-sm"
                   value="<?= e($toDate) ?>" <?= !$usesDateRange ? 'disabled' : '' ?>>
        </div>

        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-indigo btn-sm flex-grow-1">Generate Report</button>
            <a href="<?= BASE_URL ?>/admin/reports/index.php?type=<?= e($type) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
    </form>

    <!-- Quick Report Pills -->
    <div class="d-flex flex-wrap gap-1 mt-3 pt-2 border-top" style="border-color: var(--lx-border) !important;">
        <?php foreach ($reportTypes as $key =>$label): ?>
            <a href="<?= BASE_URL ?>/admin/reports/index.php?type=<?= e($key) ?>&amp;from=<?= e($fromDate) ?>&amp;to=<?= e($toDate) ?>"
               class="btn btn-sm <?= $type ===$key ? 'btn-indigo' : 'btn-outline-secondary' ?>"
               style="font-size: 0.76rem;">
                <?= e($label) ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<!-- Print-Ready Report Sheet -->
<div class="lx-card overflow-hidden">
    <div class="p-4 border-bottom" style="border-color: var(--lx-border) !important;">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div>
                <div class="small text-uppercase fw-bold text-indigo"><?= e($uniName) ?></div>
                <h2 class="h5 fw-bold mb-1"><?= e($reportTypes[$type]) ?></h2>
                <div class="small text-muted"><?= e($summaryLabel) ?></div>
            </div>
            <div class="text-md-end small text-muted">
                <div><strong><?= e($libraryName) ?></strong></div>
                <?php if ($usesDateRange): ?>
                    <div>Period: <strong><?= e(formatDate($fromDate)) ?></strong> to <strong><?= e(formatDate($toDate)) ?></strong></div>
                <?php else: ?>
                    <div>Snapshot As Of: <strong><?= e(date('d M Y')) ?></strong></div>
                <?php endif; ?>
                <div>Generated: <?= e(date('d M Y, h:i A')) ?> by <?= e($currentUser['full_name']) ?></div>
            </div>
        </div>
    </div>

    <?php if (empty($rows)): ?>
        <div class="lx-empty-state">
            <i class="bi bi-file-earmark-bar-graph"></i>
            <div class="fw-semibold">No records found for this report</div>
            <small>Try expanding the date range or switching to another report type.</small>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <?php foreach ($columns as$col): ?>
                            <th><?= e($col) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as$row): ?>
                        <tr>
                            <?php foreach ($row as $idx =>$cell): ?>
                                <td class="<?= $idx === 0 ? 'fw-semibold' : '' ?>">
                                    <?= e((string)$cell) ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>