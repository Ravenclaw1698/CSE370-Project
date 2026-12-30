<?php
require_once "../includes/auth_check.php";
require_once "../includes/layout.php";
requireRole("admin");

// Fetch live report for this Branch Admin's branch (Requirement #10)
$adminId = $_SESSION["user_id"];
$stmt = $conn->prepare("
    SELECT r.*
    FROM v_branch_report r
    JOIN BRANCH_ADMIN ba ON r.BranchID = ba.BranchID
    WHERE ba.UserID = ?
");
$stmt->bind_param("i", $adminId);
$stmt->execute();
$report = $stmt->get_result()->fetch_assoc();

render_app_start(
    "Branch Overview",
    $report["Branch_Name"] . " · " . $report["District"] . " District",
    "dashboard",
    $conn
);
?>
<section class="kpi-grid">
    <div class="kpi-card featured">
        <div class="kpi-label"><span>Available Fund</span></div>
        <div class="kpi-value">৳<?= number_format((float)$report["AvailableFund"], 2) ?></div>
        <div class="kpi-sub">Live branch cash liquidity</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label"><span>Total Expenses</span></div>
        <div class="kpi-value">৳<?= number_format((float)$report["TotalExpenses"], 2) ?></div>
        <div class="kpi-sub">Recorded branch operating costs</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label"><span>Active Loans</span></div>
        <div class="kpi-value"><?= (int)$report["ActiveLoans"] ?></div>
        <div class="kpi-sub"><?= (int)$report["OverdueLoans"] ?> with overdue installments</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label"><span>Overdue Rate</span></div>
        <div class="kpi-value"><?= number_format((float)$report["OverdueInstallmentRatePct"], 2) ?>%</div>
        <div class="progress-track">
            <div class="progress-fill" style="width:<?= min(100, max(0, (float)$report["OverdueInstallmentRatePct"])) ?>%;background:<?= ((float)$report["OverdueInstallmentRatePct"] > 0 ? 'var(--error)' : 'var(--success)') ?>;"></div>
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label"><span>Hired Beneficiaries</span></div>
        <div class="kpi-value"><?= (int)$report["HiredBeneficiaries"] ?></div>
        <div class="kpi-sub">Placed with partner employers</div>
    </div>
</section>

<section class="bento-card">
    <div class="bento-card-head">
        <div>
            <h2>Quick Branch Actions</h2>
            <p class="bento-card-desc">Jump directly into loan approvals, installment collection, expenses, or full reports.</p>
        </div>
    </div>
    <div class="two-col-grid">
        <div class="item-row">
            <div>
                <div class="item-row-title">Loan Approvals &amp; Schedules</div>
                <div class="item-row-meta">Review co-guarantors &amp; disburse pending loans</div>
            </div>
            <a href="loans.php" class="btn btn-sm">Open &rarr;</a>
        </div>
        <div class="item-row">
            <div>
                <div class="item-row-title">Installment Payments &amp; Late Fines</div>
                <div class="item-row-meta">Record full/partial repayments and assess overdue penalties</div>
            </div>
            <a href="installments.php" class="btn btn-sm">Open &rarr;</a>
        </div>
        <div class="item-row">
            <div>
                <div class="item-row-title">Branch Expenses</div>
                <div class="item-row-meta">Log rent, field transport, utilities &amp; audit cash balance</div>
            </div>
            <a href="expenses.php" class="btn btn-secondary btn-sm">Open &rarr;</a>
        </div>
        <div class="item-row">
            <div>
                <div class="item-row-title">Detailed Financial &amp; Placement Reports</div>
                <div class="item-row-meta">Portfolio breakdown, overdue watchlist &amp; hiring funnel</div>
            </div>
            <a href="reports.php" class="btn btn-secondary btn-sm">Open &rarr;</a>
        </div>
    </div>
</section>
<?php render_app_end(); ?>