<?php
require_once "../includes/auth_check.php";
requireRole("beneficiary");

$userId = (int)$_SESSION["user_id"];

// 1. Load savings summary (from SQL View v_savings_overview)
$stmtSavings = $conn->prepare("
    SELECT Current_Balance, LockedAmount, Available_Balance
    FROM v_savings_overview
    WHERE BeneficiaryUserID = ?
");
$stmtSavings->bind_param("i", $userId);
$stmtSavings->execute();
$savings = $stmtSavings->get_result()->fetch_assoc();

// 2. Load salary & payroll disbursement history for this beneficiary
$stmtPayroll = $conn->prepare("
    SELECT p.PayrollID,
           p.Pay_Month,
           e.CompanyName,
           p.LoanID,
           p.Gross_Salary,
           p.Loan_Deduction,
           p.Savings_Deduction,
           p.Net_Paid,
           p.DisbursedDate
    FROM PAYROLL_DISBURSEMENT p
    JOIN EMPLOYER e ON p.EmployerUserID = e.UserID
    WHERE p.BeneficiaryUserID = ?
    ORDER BY p.PayrollID DESC
");
$stmtPayroll->bind_param("i", $userId);
$stmtPayroll->execute();
$payrolls = $stmtPayroll->get_result();
?>
<!DOCTYPE html>
<html>
<head><title>My Salary &amp; Payroll History</title></head>
<body>
    <h1>My Salary &amp; Payroll History</h1>
    <p>Logged in as: <b><?= htmlspecialchars($_SESSION["name"]) ?></b></p>
    <p>
        <a href="dashboard.php">&larr; Back to Dashboard</a> |
        <a href="jobs.php">Browse &amp; Apply for Jobs</a> |
        <a href="loans.php">My Loans</a> |
        <a href="../auth/logout.php">Logout</a>
    </p>

    <h2>My Current Savings Account</h2>
    <ul>
        <li>Total Balance: <b><?= number_format((float)($savings["Current_Balance"] ?? 0), 2) ?></b></li>
        <li>Locked (Guarantor): <?= number_format((float)($savings["LockedAmount"] ?? 0), 2) ?></li>
        <li>Available Balance: <?= number_format((float)($savings["Available_Balance"] ?? 0), 2) ?></li>
    </ul>

    <h2>My Salary Disbursement Slips</h2>
    <p>
        <i>
            Whenever your employer pays your monthly salary, any automatic loan repayment and savings deposit
            appear below.
        </i>
    </p>

    <?php if ($payrolls->num_rows === 0): ?>
        <p>No salary disbursements received yet.</p>
    <?php else: ?>
        <table border="1" cellpadding="8">
            <tr>
                <th>Payroll #</th>
                <th>Pay Month</th>
                <th>Company</th>
                <th>Loan #</th>
                <th>Gross Salary</th>
                <th>Auto Loan Deduction</th>
                <th>Auto Savings Credit</th>
                <th>Net Paid</th>
                <th>Disbursed Date</th>
            </tr>
            <?php while ($row = $payrolls->fetch_assoc()): ?>
            <tr>
                <td><?= (int)$row["PayrollID"] ?></td>
                <td><?= htmlspecialchars($row["Pay_Month"]) ?></td>
                <td><?= htmlspecialchars($row["CompanyName"]) ?></td>
                <td><?= $row["LoanID"] !== null ? "#" . (int)$row["LoanID"] : "None" ?></td>
                <td><?= number_format((float)$row["Gross_Salary"], 2) ?></td>
                <td><?= number_format((float)$row["Loan_Deduction"], 2) ?></td>
                <td><?= number_format((float)$row["Savings_Deduction"], 2) ?></td>
                <td><b><?= number_format((float)$row["Net_Paid"], 2) ?></b></td>
                <td><?= htmlspecialchars($row["DisbursedDate"]) ?></td>
            </tr>
            <?php endwhile; ?>
        </table>
    <?php endif; ?>
</body>
</html>
