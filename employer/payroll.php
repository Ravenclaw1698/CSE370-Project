<?php
require_once "../includes/auth_check.php";
requireRole("employer");

$employerId = (int)$_SESSION["user_id"];
$error      = "";
$success    = "";

// 1. Handle "Disburse Monthly Salary" form submission
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "disburse_payroll") {
    $beneficiaryId = (int)($_POST["beneficiary_id"] ?? 0);
    $payMonth      = trim($_POST["pay_month"] ?? "");
    $grossSalary   = (float)($_POST["gross_salary"] ?? 0);
    $savingsPct    = (float)($_POST["savings_pct"] ?? 0);

    if ($beneficiaryId <= 0) {
        $error = "Please select a hired employee.";
    } elseif (!preg_match('/^\d{4}-\d{2}$/', $payMonth)) {
        $error = "Please enter a valid pay month (YYYY-MM).";
    } elseif ($grossSalary <= 0) {
        $error = "Gross salary must be greater than 0.";
    } elseif ($savingsPct < 0 || $savingsPct > 70) {
        // Active loans auto-deduct up to 30%, so capping savings at 70% keeps Net_Paid >= 0
        $error = "Savings deduction percentage must be between 0 and 70.";
    } else {
        // Confirm this beneficiary is actually Hired by this employer
        $stmtHired = $conn->prepare("
            SELECT a.BeneficiaryUserID
            FROM APPLICATION a
            JOIN JOB_POSTING jp ON a.JobID = jp.JobID
            WHERE jp.EmployerUserID = ?
              AND a.BeneficiaryUserID = ?
              AND a.StageStatus = 'Hired'
            LIMIT 1
        ");
        $stmtHired->bind_param("ii", $employerId, $beneficiaryId);
        $stmtHired->execute();

        if ($stmtHired->get_result()->num_rows === 0) {
            $error = "You can only disburse payroll to beneficiaries hired by your company.";
        } else {
            // Prevent accidental duplicate salary payout for the same employee & month
            $stmtDup = $conn->prepare("
                SELECT PayrollID
                FROM PAYROLL_DISBURSEMENT
                WHERE EmployerUserID = ?
                  AND BeneficiaryUserID = ?
                  AND Pay_Month = ?
                LIMIT 1
            ");
            $stmtDup->bind_param("iis", $employerId, $beneficiaryId, $payMonth);
            $stmtDup->execute();

            if ($stmtDup->get_result()->num_rows > 0) {
                $error = "Payroll has already been disbursed to this employee for " . $payMonth . ".";
            } else {
                try {
                    // Stored procedure sp_disburse_payroll automatically:
                    // 1) deducts up to 30% of gross salary toward the earliest unpaid loan installment
                    // 2) credits Savings_Pct% into SAVINGS_ACCOUNT & logs SAVINGS_TRANSACTION
                    // 3) records the net payout in PAYROLL_DISBURSEMENT
                    $stmtCall = $conn->prepare("CALL sp_disburse_payroll(?, ?, ?, ?, ?)");
                    $stmtCall->bind_param("iisdd", $employerId, $beneficiaryId, $payMonth, $grossSalary, $savingsPct);
                    if (!$stmtCall->execute()) {
                        throw new mysqli_sql_exception($stmtCall->error, $stmtCall->errno);
                    }
                    $stmtCall->close();

                    // Clear any remaining result sets from CALL so future queries stay in sync
                    while ($conn->more_results() && $conn->next_result()) {
                    }

                    header("Location: payroll.php?msg=disbursed");
                    exit;
                } catch (mysqli_sql_exception $e) {
                    $error = "Payroll disbursement failed: " . $e->getMessage();
                }
            }
        }
    }
}

if (($_GET["msg"] ?? "") === "disbursed") {
    $success = "Payroll disbursed! Active loan repayment and savings deposit were applied automatically.";
}

// 2. Load beneficiaries hired by this employer (with active loan count)
$hiredRows       = [];
$dropdownWorkers = [];

$stmtWorkers = $conn->prepare("
    SELECT a.BeneficiaryUserID,
           CONCAT(u.FirstName, ' ', u.LastName) AS EmployeeName,
           jp.Title AS JobTitle,
           jp.Salary AS JobSalary,
           (
               SELECT COUNT(*)
               FROM LOAN l
               WHERE l.BeneficiaryUserID = a.BeneficiaryUserID
                 AND l.LoanStatus = 'Disbursed'
           ) AS ActiveLoanCount
    FROM APPLICATION a
    JOIN JOB_POSTING jp ON a.JobID = jp.JobID
    JOIN `USER` u ON a.BeneficiaryUserID = u.UserID
    WHERE jp.EmployerUserID = ?
      AND a.StageStatus = 'Hired'
    ORDER BY u.FirstName, u.LastName
");
$stmtWorkers->bind_param("i", $employerId);
$stmtWorkers->execute();
$resWorkers = $stmtWorkers->get_result();

while ($row = $resWorkers->fetch_assoc()) {
    $hiredRows[] = $row;
    $bId = (int)$row["BeneficiaryUserID"];
    if (!isset($dropdownWorkers[$bId])) {
        $dropdownWorkers[$bId] = $row;
    }
}

// 3. Load payroll disbursement history for this employer
$stmtHistory = $conn->prepare("
    SELECT p.PayrollID,
           p.Pay_Month,
           CONCAT(u.FirstName, ' ', u.LastName) AS EmployeeName,
           p.LoanID,
           p.Gross_Salary,
           p.Loan_Deduction,
           p.Savings_Deduction,
           p.Net_Paid,
           p.DisbursedDate
    FROM PAYROLL_DISBURSEMENT p
    JOIN `USER` u ON p.BeneficiaryUserID = u.UserID
    WHERE p.EmployerUserID = ?
    ORDER BY p.PayrollID DESC
");
$stmtHistory->bind_param("i", $employerId);
$stmtHistory->execute();
$history = $stmtHistory->get_result();
?>
<!DOCTYPE html>
<html>
<head><title>Monthly Payroll Disbursement</title></head>
<body>
    <h1>Monthly Payroll Disbursement</h1>
    <p>
        <a href="dashboard.php">&larr; Back to Dashboard</a> |
        <a href="jobs.php">Post &amp; Manage Jobs</a> |
        <a href="applicants.php">Applicants &amp; Interviews</a> |
        <a href="../auth/logout.php">Logout</a>
    </p>

    <?php if ($error !== ""): ?>
        <p style="color: red;"><b><?= htmlspecialchars($error) ?></b></p>
    <?php endif; ?>
    <?php if ($success !== ""): ?>
        <p style="color: green;"><b><?= htmlspecialchars($success) ?></b></p>
    <?php endif; ?>

    <h2>Hired Employees</h2>
    <?php if (empty($hiredRows)): ?>
        <p>
            No beneficiaries have been hired yet.
            Go to <a href="applicants.php">Applicants &amp; Interviews</a> and hire an applicant first.
        </p>
    <?php else: ?>
        <table border="1" cellpadding="8">
            <tr>
                <th>Employee</th>
                <th>Job Title</th>
                <th>Monthly Salary</th>
                <th>Active Disbursed Loan?</th>
            </tr>
            <?php foreach ($hiredRows as $emp): ?>
            <tr>
                <td><?= htmlspecialchars($emp["EmployeeName"]) ?></td>
                <td><?= htmlspecialchars($emp["JobTitle"]) ?></td>
                <td><?= number_format((float)$emp["JobSalary"], 2) ?></td>
                <td><?= ((int)$emp["ActiveLoanCount"] > 0) ? "Yes (Auto loan deduction applies)" : "No" ?></td>
            </tr>
            <?php endforeach; ?>
        </table>

        <h2>Disburse Monthly Salary</h2>
        <p>
            <i>
                How automatic deductions work: if the employee has an active disbursed loan, up to <b>30%</b>
                of gross salary automatically pays their earliest unpaid installment, and the chosen
                <b>Savings %</b> is credited directly to their savings account.
            </i>
        </p>
        <form method="POST">
            <input type="hidden" name="action" value="disburse_payroll">

            <label>Select Hired Employee:
                <select name="beneficiary_id" required>
                    <option value="">-- Choose employee --</option>
                    <?php foreach ($dropdownWorkers as $w): ?>
                        <option value="<?= (int)$w["BeneficiaryUserID"] ?>">
                            <?= htmlspecialchars($w["EmployeeName"]) ?>
                            — <?= htmlspecialchars($w["JobTitle"]) ?>
                            (Salary: <?= number_format((float)$w["JobSalary"], 2) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </label><br><br>

            <label>Pay Month (YYYY-MM):
                <input type="month" name="pay_month" value="<?= date("Y-m") ?>" required>
            </label><br><br>

            <label>Gross Salary:
                <input type="number" name="gross_salary" step="0.01" min="1" required>
            </label><br><br>

            <label>Savings Deduction (%):
                <input type="number" name="savings_pct" step="0.01" min="0" max="70" value="10" required>
            </label><br><br>

            <button type="submit">Disburse Salary</button>
        </form>
    <?php endif; ?>

    <h2>Payroll Disbursement History</h2>
    <?php if ($history->num_rows === 0): ?>
        <p>No payroll disbursements recorded yet.</p>
    <?php else: ?>
        <table border="1" cellpadding="8">
            <tr>
                <th>Payroll #</th>
                <th>Pay Month</th>
                <th>Employee</th>
                <th>Loan #</th>
                <th>Gross Salary</th>
                <th>Loan Deduction</th>
                <th>Savings Deduction</th>
                <th>Net Paid</th>
                <th>Disbursed Date</th>
            </tr>
            <?php while ($row = $history->fetch_assoc()): ?>
            <tr>
                <td><?= (int)$row["PayrollID"] ?></td>
                <td><?= htmlspecialchars($row["Pay_Month"]) ?></td>
                <td><?= htmlspecialchars($row["EmployeeName"]) ?></td>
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
