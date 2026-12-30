<?php
require_once "../includes/auth_check.php";
require_once "../includes/layout.php";
requireRole("admin");

$adminId = $_SESSION["user_id"];

// 1. Live Branch KPI Report (from SQL VIEW v_branch_report)
$stmt = $conn->prepare("
    SELECT r.*
    FROM v_branch_report r
    JOIN BRANCH_ADMIN ba ON r.BranchID = ba.BranchID
    WHERE ba.UserID = ?
");
$stmt->bind_param("i", $adminId);
$stmt->execute();
$report   = $stmt->get_result()->fetch_assoc();
$branchId = (int)$report["BranchID"];

// 2. Loan Portfolio Breakdown by Status (GROUP BY + COUNT + SUM)
$stmtLoans = $conn->prepare("
    SELECT LoanStatus, COUNT(*) AS LoanCount, SUM(PrincipalAmount) AS TotalPrincipal
    FROM LOAN
    WHERE BranchID = ?
    GROUP BY LoanStatus
");
$stmtLoans->bind_param("i", $branchId);
$stmtLoans->execute();
$loanPortfolio = $stmtLoans->get_result();

// 3. Overdue / Partial Installments Watchlist (3-table JOIN)
$stmtOverdue = $conn->prepare("
    SELECT l.LoanID,
           CONCAT(u.FirstName, ' ', u.LastName) AS BorrowerName,
           i.InstallmentNo,
           i.DueDate,
           (i.PrincipalDue + i.InterestDue + i.LatePenalty - i.AmountPaid) AS RemainingDue,
           i.Payment_Status
    FROM INSTALLMENT i
    JOIN LOAN l ON i.LoanID = l.LoanID
    JOIN `USER` u ON l.BeneficiaryUserID = u.UserID
    WHERE l.BranchID = ? AND i.Payment_Status IN ('Overdue', 'Partial')
    ORDER BY i.DueDate ASC
");
$stmtOverdue->bind_param("i", $branchId);
$stmtOverdue->execute();
$overdueList = $stmtOverdue->get_result();

// 4. Job Placement Funnel by Stage (GROUP BY)
$stmtFunnel = $conn->prepare("
    SELECT a.StageStatus, COUNT(*) AS TotalApplications
    FROM APPLICATION a
    JOIN BENEFICIARY b ON a.BeneficiaryUserID = b.UserID
    WHERE b.BranchID = ?
    GROUP BY a.StageStatus
");
$stmtFunnel->bind_param("i", $branchId);
$stmtFunnel->execute();
$hiringFunnel = $stmtFunnel->get_result();

// 5. Successfully Hired Beneficiaries (5-table JOIN)
$stmtHired = $conn->prepare("
    SELECT CONCAT(u.FirstName, ' ', u.LastName) AS BeneficiaryName,
           jp.Title AS JobTitle,
           e.CompanyName,
           jp.Salary,
           a.Interview_Score
    FROM APPLICATION a
    JOIN BENEFICIARY b  ON a.BeneficiaryUserID = b.UserID
    JOIN `USER` u       ON b.UserID = u.UserID
    JOIN JOB_POSTING jp ON a.JobID = jp.JobID
    JOIN EMPLOYER e     ON jp.EmployerUserID = e.UserID
    WHERE b.BranchID = ? AND a.StageStatus = 'Hired'
    ORDER BY a.AppliedDate DESC
");
$stmtHired->bind_param("i", $branchId);
$stmtHired->execute();
$hiredList = $stmtHired->get_result();
render_app_start(
    "Live Financial & Placement Reports",
    $report["Branch_Name"] . " · " . $report["District"] . " District",
    "reports",
    $conn
);
?>
    <section class="kpi-grid">
        <div class="kpi-card featured">
            <div class="kpi-label"><span>Cash Balance</span></div>
            <div class="kpi-value">৳<?= number_format((float)$report["AvailableFund"], 2) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label"><span>Total Expenses</span></div>
            <div class="kpi-value">৳<?= number_format((float)$report["TotalExpenses"], 2) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label"><span>Active / Overdue Loans</span></div>
            <div class="kpi-value"><?= (int)$report["ActiveLoans"] ?> <span style="font-size:14px;color:var(--text-muted);">/ <?= (int)$report["OverdueLoans"] ?> overdue</span></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label"><span>Overdue Rate</span></div>
            <div class="kpi-value"><?= number_format((float)$report["OverdueInstallmentRatePct"], 2) ?>%</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label"><span>Hired Beneficiaries</span></div>
            <div class="kpi-value"><?= (int)$report["HiredBeneficiaries"] ?></div>
        </div>
    </section>

    <section class="two-col-grid">
        <div class="bento-card">
            <div class="bento-card-head">
                <div>
                    <h2>Loan Portfolio by Status</h2>
                    <p class="bento-card-desc">Aggregated across all branch loans.</p>
                </div>
            </div>
            <div class="table-wrap">
                <table>
                    <tr><th>Status</th><th>Loan Count</th><th>Total Principal</th></tr>
                    <?php while ($row = $loanPortfolio->fetch_assoc()): ?>
                    <tr>
                        <td><b><?= htmlspecialchars($row["LoanStatus"]) ?></b></td>
                        <td class="tabular"><?= $row["LoanCount"] ?></td>
                        <td class="tabular">৳<?= number_format((float)$row["TotalPrincipal"], 2) ?></td>
                    </tr>
                    <?php endwhile; ?>
                </table>
            </div>
        </div>

        <div class="bento-card">
            <div class="bento-card-head">
                <div>
                    <h2>Job Application Funnel</h2>
                    <p class="bento-card-desc">Branch beneficiary hiring stages.</p>
                </div>
            </div>
            <div class="table-wrap">
                <table>
                    <tr><th>Stage</th><th>Applications</th></tr>
                    <?php while ($row = $hiringFunnel->fetch_assoc()): ?>
                    <tr>
                        <td><b><?= htmlspecialchars($row["StageStatus"]) ?></b></td>
                        <td class="tabular"><?= $row["TotalApplications"] ?></td>
                    </tr>
                    <?php endwhile; ?>
                </table>
            </div>
        </div>
    </section>

    <section class="bento-card">
        <div class="bento-card-head">
            <div>
                <h2>Overdue &amp; Partial Installments Watchlist</h2>
                <p class="bento-card-desc">Active repayments requiring field officer follow-up.</p>
            </div>
        </div>
        <?php if ($overdueList->num_rows === 0): ?>
            <div class="empty-state">No overdue or partial installments right now!</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <tr><th>Loan #</th><th>Borrower</th><th>Installment #</th><th>Due Date</th><th>Remaining Due</th><th>Status</th></tr>
                    <?php while ($row = $overdueList->fetch_assoc()): ?>
                    <tr>
                        <td class="tabular">#<?= $row["LoanID"] ?></td>
                        <td><strong><?= htmlspecialchars($row["BorrowerName"]) ?></strong></td>
                        <td class="tabular">#<?= $row["InstallmentNo"] ?></td>
                        <td class="tabular"><?= htmlspecialchars($row["DueDate"]) ?></td>
                        <td class="tabular">৳<?= number_format((float)$row["RemainingDue"], 2) ?></td>
                        <td><b><?= htmlspecialchars($row["Payment_Status"]) ?></b></td>
                    </tr>
                    <?php endwhile; ?>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="bento-card">
        <div class="bento-card-head">
            <div>
                <h2>Successfully Hired Beneficiaries</h2>
                <p class="bento-card-desc">Verified placements linked to partner employers.</p>
            </div>
        </div>
        <?php if ($hiredList->num_rows === 0): ?>
            <div class="empty-state">No beneficiaries hired yet.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <tr><th>Beneficiary</th><th>Job Title</th><th>Company</th><th>Salary</th><th>Interview Score</th></tr>
                    <?php while ($row = $hiredList->fetch_assoc()): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($row["BeneficiaryName"]) ?></strong></td>
                        <td><?= htmlspecialchars($row["JobTitle"]) ?></td>
                        <td><?= htmlspecialchars($row["CompanyName"]) ?></td>
                        <td class="tabular">৳<?= number_format((float)$row["Salary"], 2) ?></td>
                        <td class="tabular"><?= htmlspecialchars($row["Interview_Score"] ?? "—") ?></td>
                    </tr>
                    <?php endwhile; ?>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php render_app_end(); ?>