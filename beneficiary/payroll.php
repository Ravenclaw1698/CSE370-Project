<?php
require_once "../includes/auth_check.php";
require_once "../includes/layout.php";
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
render_app_start(
    "Salary & Payroll History",
    "Track monthly salary slips, automatic loan deductions, and savings credits",
    "payroll",
    $conn
);
?>
    <section class="kpi-grid">
        <div class="kpi-card featured">
            <div class="kpi-label"><span>Total Savings Balance</span></div>
            <div class="kpi-value">৳<?= number_format((float)($savings["Current_Balance"] ?? 0), 2) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label"><span>Locked (Guarantor)</span></div>
            <div class="kpi-value">৳<?= number_format((float)($savings["LockedAmount"] ?? 0), 2) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label"><span>Available Balance</span></div>
            <div class="kpi-value">৳<?= number_format((float)($savings["Available_Balance"] ?? 0), 2) ?></div>
        </div>
    </section>

    <section class="bento-card">
        <div class="bento-card-head">
            <div>
                <h2>My Salary Disbursement Slips</h2>
                <p class="bento-card-desc">Whenever your employer pays your monthly salary, automatic loan repayments and savings deposits appear here.</p>
            </div>
        </div>

        <?php if ($payrolls->num_rows === 0): ?>
            <div class="empty-state">No salary disbursements received yet.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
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
                        <td class="tabular">#<?= (int)$row["PayrollID"] ?></td>
                        <td class="mono"><?= htmlspecialchars($row["Pay_Month"]) ?></td>
                        <td><strong><?= htmlspecialchars($row["CompanyName"]) ?></strong></td>
                        <td class="tabular"><?= $row["LoanID"] !== null ? "#" . (int)$row["LoanID"] : "None" ?></td>
                        <td class="tabular">৳<?= number_format((float)$row["Gross_Salary"], 2) ?></td>
                        <td class="tabular">৳<?= number_format((float)$row["Loan_Deduction"], 2) ?></td>
                        <td class="tabular">৳<?= number_format((float)$row["Savings_Deduction"], 2) ?></td>
                        <td class="tabular"><strong>৳<?= number_format((float)$row["Net_Paid"], 2) ?></strong></td>
                        <td class="tabular"><?= htmlspecialchars($row["DisbursedDate"]) ?></td>
                    </tr>
                    <?php endwhile; ?>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php render_app_end(); ?>
