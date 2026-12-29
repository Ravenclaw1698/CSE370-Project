<?php
require_once "../includes/auth_check.php";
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
?>
<!DOCTYPE html>
<html>
<head><title>Branch Reports</title></head>
<body>
    <h1><?= htmlspecialchars($report["Branch_Name"]) ?> — Financial &amp; Placement Report</h1>
    <p>District: <?= htmlspecialchars($report["District"]) ?></p>
    <a href="dashboard.php">← Back to Dashboard</a> |
    <a href="expenses.php">Branch Expenses</a> |
    <a href="../auth/logout.php">Logout</a>

    <h2>1. Live Financial &amp; Placement Summary</h2>
    <table border="1" cellpadding="8">
        <tr>
            <th>Cash Balance</th><th>Total Expenses</th><th>Active Loans</th>
            <th>Overdue Loans</th><th>Overdue Rate (%)</th><th>Hired Beneficiaries</th>
        </tr>
        <tr>
            <td><?= number_format((float)$report["AvailableFund"], 2) ?></td>
            <td><?= number_format((float)$report["TotalExpenses"], 2) ?></td>
            <td><?= $report["ActiveLoans"] ?></td>
            <td><?= $report["OverdueLoans"] ?></td>
            <td><?= $report["OverdueInstallmentRatePct"] ?>%</td>
            <td><?= $report["HiredBeneficiaries"] ?></td>
        </tr>
    </table>

    <h2>2. Loan Portfolio by Status</h2>
    <table border="1" cellpadding="8">
        <tr><th>Status</th><th>Loan Count</th><th>Total Principal</th></tr>
        <?php while ($row = $loanPortfolio->fetch_assoc()): ?>
        <tr>
            <td><?= htmlspecialchars($row["LoanStatus"]) ?></td>
            <td><?= $row["LoanCount"] ?></td>
            <td><?= number_format((float)$row["TotalPrincipal"], 2) ?></td>
        </tr>
        <?php endwhile; ?>
    </table>

    <h2>3. Overdue &amp; Partial Installments Watchlist</h2>
    <?php if ($overdueList->num_rows === 0): ?>
        <p>No overdue or partial installments right now!</p>
    <?php else: ?>
        <table border="1" cellpadding="8">
            <tr><th>Loan #</th><th>Borrower</th><th>Installment #</th><th>Due Date</th><th>Remaining Due</th><th>Status</th></tr>
            <?php while ($row = $overdueList->fetch_assoc()): ?>
            <tr>
                <td><?= $row["LoanID"] ?></td>
                <td><?= htmlspecialchars($row["BorrowerName"]) ?></td>
                <td><?= $row["InstallmentNo"] ?></td>
                <td><?= htmlspecialchars($row["DueDate"]) ?></td>
                <td><?= number_format((float)$row["RemainingDue"], 2) ?></td>
                <td><b><?= htmlspecialchars($row["Payment_Status"]) ?></b></td>
            </tr>
            <?php endwhile; ?>
        </table>
    <?php endif; ?>

    <h2>4. Job Application Funnel</h2>
    <table border="1" cellpadding="8">
        <tr><th>Stage</th><th>Applications</th></tr>
        <?php while ($row = $hiringFunnel->fetch_assoc()): ?>
        <tr>
            <td><?= htmlspecialchars($row["StageStatus"]) ?></td>
            <td><?= $row["TotalApplications"] ?></td>
        </tr>
        <?php endwhile; ?>
    </table>

    <h2>5. Successfully Hired Beneficiaries</h2>
    <?php if ($hiredList->num_rows === 0): ?>
        <p>No beneficiaries hired yet.</p>
    <?php else: ?>
        <table border="1" cellpadding="8">
            <tr><th>Beneficiary</th><th>Job Title</th><th>Company</th><th>Salary</th><th>Interview Score</th></tr>
            <?php while ($row = $hiredList->fetch_assoc()): ?>
            <tr>
                <td><?= htmlspecialchars($row["BeneficiaryName"]) ?></td>
                <td><?= htmlspecialchars($row["JobTitle"]) ?></td>
                <td><?= htmlspecialchars($row["CompanyName"]) ?></td>
                <td><?= number_format((float)$row["Salary"], 2) ?></td>
                <td><?= htmlspecialchars($row["Interview_Score"] ?? "—") ?></td>
            </tr>
            <?php endwhile; ?>
        </table>
    <?php endif; ?>
</body>
</html>