<?php
require_once "../config/db.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: ../auth/login.php");
    exit;
}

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
?>
<!DOCTYPE html>
<html>
<head><title>Branch Admin Dashboard</title></head>
<body>
    <h1>Welcome, <?= htmlspecialchars($_SESSION["name"]) ?> (Branch Admin)</h1>

    <!-- NEW: Links to Detailed Reports & Branch Expenses -->
    <a href="reports.php">Detailed Financial &amp; Placement Reports</a> |
    <a href="expenses.php">Branch Expenses</a> |
    <a href="loans.php">Loan Approvals & Schedules</a> |
    <a href="installments.php">Installment Payments & Fines</a> |

    <a href="../auth/logout.php">Logout</a>

    <h2><?= htmlspecialchars($report["Branch_Name"]) ?> — Live Report</h2>
    <ul>
        <li>Available Fund: <?= $report["AvailableFund"] ?></li>
        <li>Total Expenses: <?= $report["TotalExpenses"] ?></li>
        <li>Active Loans: <?= $report["ActiveLoans"] ?></li>
        <li>Overdue Installment Rate: <?= $report["OverdueInstallmentRatePct"] ?>%</li>
        <li>Hired Beneficiaries: <?= $report["HiredBeneficiaries"] ?></li>
    </ul>
</body>
</html>