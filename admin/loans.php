<?php
require_once "../includes/auth_check.php";
require_once "../includes/layout.php";
requireRole("admin");

$adminId = $_SESSION["user_id"];
$success = "";
$error   = "";

// 1. Find which branch this Branch Admin manages
$stmtBranch = $conn->prepare("SELECT BranchID FROM BRANCH_ADMIN WHERE UserID = ?");
$stmtBranch->bind_param("i", $adminId);
$stmtBranch->execute();
$adminRow = $stmtBranch->get_result()->fetch_assoc();

if (!$adminRow) {
    die("No branch is assigned to this admin account.");
}
$branchId = $adminRow["BranchID"];

// 2. Read optional search text (Lab 1: LIKE) and selected loan ID
$search = trim($_GET["search"] ?? "");
$like   = "%" . $search . "%";

$viewLoanId = 0;
if (isset($_GET["view_loan"])) {
    $viewLoanId = (int)$_GET["view_loan"];
}

// 3. Handle "Approve & Disburse" button click
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["loan_id"])) {
    $loanId = (int)$_POST["loan_id"];

    // Make sure this loan belongs to this admin's branch
    $stmtCheck = $conn->prepare("SELECT LoanID FROM LOAN WHERE LoanID = ? AND BranchID = ?");
    $stmtCheck->bind_param("ii", $loanId, $branchId);
    $stmtCheck->execute();

    if ($stmtCheck->get_result()->num_rows === 0) {
        $error = "Loan #$loanId does not belong to your branch.";
    } else {
        try {
            // Call the database stored procedure (checks rules and runs in a transaction)
            $stmtApprove = $conn->prepare("CALL sp_approve_and_disburse_loan(?, ?)");
            $stmtApprove->bind_param("ii", $loanId, $adminId);
            $stmtApprove->execute();
            $stmtApprove->close();

            // Clear the extra packet MySQL sends after CALL before running more queries
            while ($conn->more_results() && $conn->next_result()) {
                if ($extra = $conn->store_result()) {
                    $extra->free();
                }
            }

            $success    = "Loan #$loanId approved and disbursed!";
            $viewLoanId = $loanId;
        } catch (mysqli_sql_exception $e) {
            $error = "Could not approve loan: " . $e->getMessage();
        }
    }
}

// 4. Branch live summary from SQL View (runs after POST so numbers update right away)
$stmtReport = $conn->prepare("
    SELECT Branch_Name, AvailableFund, ActiveLoans, OverdueInstallmentRatePct
    FROM v_branch_report
    WHERE BranchID = ?
");
$stmtReport->bind_param("i", $branchId);
$stmtReport->execute();
$report = $stmtReport->get_result()->fetch_assoc();

// 5. Pending loans in this branch (JOIN + LEFT JOIN + COUNT + GROUP BY + LIKE + ORDER BY)
$stmtPending = $conn->prepare("
    SELECT l.LoanID, u.FirstName, u.LastName, l.PrincipalAmount,
           l.InterestRate, l.Tenure_Weeks, l.Purpose, l.AppliedDate,
           s.Available_Balance,
           COUNT(lg.Guarantor_BeneficiaryID) AS GuarantorCount
    FROM LOAN l
    INNER JOIN USER u ON l.BeneficiaryUserID = u.UserID
    LEFT JOIN v_savings_overview s ON l.BeneficiaryUserID = s.BeneficiaryUserID
    LEFT JOIN LOAN_GUARANTOR lg ON l.LoanID = lg.LoanID
    WHERE l.BranchID = ?
      AND l.LoanStatus = 'Pending'
      AND (u.FirstName LIKE ? OR u.LastName LIKE ?)
    GROUP BY l.LoanID, u.FirstName, u.LastName, l.PrincipalAmount,
             l.InterestRate, l.Tenure_Weeks, l.Purpose, l.AppliedDate,
             s.Available_Balance
    ORDER BY l.LoanID DESC
");
$stmtPending->bind_param("iss", $branchId, $like, $like);
$stmtPending->execute();
$pendingLoans = $stmtPending->get_result();

// 6. All other loans (Active, Repaid, etc.) in this branch
$stmtOther = $conn->prepare("
    SELECT l.LoanID, u.FirstName, u.LastName, l.PrincipalAmount,
           l.InterestRate, l.Tenure_Weeks, l.Purpose, l.LoanStatus,
           l.AppliedDate, l.DisbursedDate
    FROM LOAN l
    INNER JOIN USER u ON l.BeneficiaryUserID = u.UserID
    WHERE l.BranchID = ?
      AND l.LoanStatus != 'Pending'
      AND (u.FirstName LIKE ? OR u.LastName LIKE ?)
    ORDER BY l.LoanID DESC
");
$stmtOther->bind_param("iss", $branchId, $like, $like);
$stmtOther->execute();
$otherLoans = $stmtOther->get_result();

// 7. If a loan is selected with "View", load its co-guarantors and installment schedule
$selectedLoan = null;
$guarantors   = null;
$installments = null;

if ($viewLoanId > 0) {
    $stmtInfo = $conn->prepare("
        SELECT l.LoanID, l.PrincipalAmount, l.LoanStatus, u.FirstName, u.LastName
        FROM LOAN l
        INNER JOIN USER u ON l.BeneficiaryUserID = u.UserID
        WHERE l.LoanID = ? AND l.BranchID = ?
    ");
    $stmtInfo->bind_param("ii", $viewLoanId, $branchId);
    $stmtInfo->execute();
    $selectedLoan = $stmtInfo->get_result()->fetch_assoc();

    if ($selectedLoan) {
        // Simple 2-table INNER JOIN for co-guarantor names
        $stmtG = $conn->prepare("
            SELECT u.FirstName, u.LastName
            FROM LOAN_GUARANTOR lg
            INNER JOIN USER u ON lg.Guarantor_BeneficiaryID = u.UserID
            WHERE lg.LoanID = ?
        ");
        $stmtG->bind_param("i", $viewLoanId);
        $stmtG->execute();
        $guarantors = $stmtG->get_result();

        // Simple SELECT for installment schedule
        $stmtInst = $conn->prepare("
            SELECT InstallmentNo, DueDate, PrincipalDue, InterestDue,
                   (PrincipalDue + InterestDue + LatePenalty) AS TotalDue,
                   AmountPaid, LatePenalty, Payment_Status, PaidDate
            FROM INSTALLMENT
            WHERE LoanID = ?
            ORDER BY InstallmentNo ASC
        ");

        $stmtInst->bind_param("i", $viewLoanId);
        $stmtInst->execute();
        $installments = $stmtInst->get_result();
    }
}
render_app_start(
    "Loan Approvals & Schedules",
    $report["Branch_Name"] . " · Review guarantors & disburse pending loans",
    "loans",
    $conn
);
?>
<div class="page-content" style="display:flex;flex-direction:column;gap:20px;">
    <?php if ($success != ""): ?>
        <div class="alert alert-success"><b><?= htmlspecialchars($success) ?></b></div>
    <?php endif; ?>
    <?php if ($error != ""): ?>
        <div class="alert alert-error"><b><?= htmlspecialchars($error) ?></b></div>
    <?php endif; ?>

    <section class="kpi-grid">
        <div class="kpi-card featured">
            <div class="kpi-label"><span>Available Fund</span></div>
            <div class="kpi-value">৳<?= number_format((float)$report["AvailableFund"], 2) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label"><span>Active Loans</span></div>
            <div class="kpi-value"><?= (int)$report["ActiveLoans"] ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label"><span>Overdue Rate</span></div>
            <div class="kpi-value"><?= number_format((float)$report["OverdueInstallmentRatePct"], 2) ?>%</div>
        </div>
    </section>

    <!-- Search form -->
    <form method="GET" class="bento-card form-inline" style="padding:16px 20px;">
        <label>Search Borrower Name
            <input type="text" name="search" placeholder="Type first or last name..." value="<?= htmlspecialchars($search) ?>">
        </label>
        <button type="submit" class="btn">Search</button>
        <a href="loans.php" class="btn btn-secondary">Clear</a>
    </form>

    <h2>Pending Loan Applications</h2>
    <?php if ($pendingLoans->num_rows == 0): ?>
        <p>No pending loan applications found.</p>
    <?php else: ?>
        <table border="1" cellpadding="6" cellspacing="0">
            <tr>
                <th>Loan ID</th>
                <th>Borrower</th>
                <th>Avail. Savings</th>
                <th>Principal</th>
                <th>Rate (%)</th>
                <th>Weeks</th>
                <th>Purpose</th>
                <th>Applied</th>
                <th>Guarantors</th>
                <th>Action</th>
            </tr>
            <?php while ($loan = $pendingLoans->fetch_assoc()): ?>
                <tr>
                    <td><?= $loan["LoanID"] ?></td>
                    <td><?= htmlspecialchars($loan["FirstName"] . " " . $loan["LastName"]) ?></td>
                    <td><?= $loan["Available_Balance"] ?? 0 ?></td>
                    <td><?= $loan["PrincipalAmount"] ?></td>
                    <td><?= $loan["InterestRate"] ?></td>
                    <td><?= $loan["Tenure_Weeks"] ?></td>
                    <td><?= htmlspecialchars($loan["Purpose"]) ?></td>
                    <td><?= $loan["AppliedDate"] ?></td>
                    <td>
                        <?= $loan["GuarantorCount"] ?>
                        (<a href="?view_loan=<?= $loan["LoanID"] ?>">View</a>)
                    </td>
                    <td>
                        <form method="POST">
                            <input type="hidden" name="loan_id" value="<?= $loan["LoanID"] ?>">
                            <button type="submit">Approve &amp; Disburse</button>
                        </form>
                    </td>
                </tr>
            <?php endwhile; ?>
        </table>
    <?php endif; ?>

    <h2>Disbursed / Other Loans</h2>
    <?php if ($otherLoans->num_rows == 0): ?>
        <p>No disbursed or other loans found.</p>
    <?php else: ?>
        <table border="1" cellpadding="6" cellspacing="0">
            <tr>
                <th>Loan ID</th>
                <th>Borrower</th>
                <th>Principal</th>
                <th>Rate (%)</th>
                <th>Weeks</th>
                <th>Purpose</th>
                <th>Status</th>
                <th>Applied</th>
                <th>Disbursed</th>
                <th>Details</th>
            </tr>
            <?php while ($loan = $otherLoans->fetch_assoc()): ?>
                <tr>
                    <td><?= $loan["LoanID"] ?></td>
                    <td><?= htmlspecialchars($loan["FirstName"] . " " . $loan["LastName"]) ?></td>
                    <td><?= $loan["PrincipalAmount"] ?></td>
                    <td><?= $loan["InterestRate"] ?></td>
                    <td><?= $loan["Tenure_Weeks"] ?></td>
                    <td><?= htmlspecialchars($loan["Purpose"]) ?></td>
                    <td><b><?= htmlspecialchars($loan["LoanStatus"]) ?></b></td>
                    <td><?= $loan["AppliedDate"] ?></td>
                    <td><?= $loan["DisbursedDate"] ?? "-" ?></td>
                    <td><a href="?view_loan=<?= $loan["LoanID"] ?>">View Schedule</a></td>
                </tr>
            <?php endwhile; ?>
        </table>
    <?php endif; ?>

    <?php if ($selectedLoan): ?>
        <hr>
        <h2>
            Details for Loan #<?= $selectedLoan["LoanID"] ?>
            (<?= htmlspecialchars($selectedLoan["FirstName"] . " " . $selectedLoan["LastName"]) ?>,
            Status: <?= htmlspecialchars($selectedLoan["LoanStatus"]) ?>)
        </h2>

        <h3>Co-Guarantors</h3>
        <?php if ($guarantors->num_rows == 0): ?>
            <p>No co-guarantors added yet.</p>
        <?php else: ?>
            <ul>
                <?php while ($g = $guarantors->fetch_assoc()): ?>
                    <li><?= htmlspecialchars($g["FirstName"] . " " . $g["LastName"]) ?></li>
                <?php endwhile; ?>
            </ul>
        <?php endif; ?>

        <h3>Installment Schedule</h3>
        <p><a href="installments.php?loan_id=<?= $selectedLoan["LoanID"] ?>">Record Payments for Loan #<?= $selectedLoan["LoanID"] ?></a></p>
        <?php if ($installments->num_rows == 0): ?>
            <p>No installments generated yet (loan is not disbursed).</p>
        <?php else: ?>
            <table border="1" cellpadding="6" cellspacing="0">
                <tr>
                    <th>No.</th>
                    <th>Due Date</th>
                    <th>Principal Due</th>
                    <th>Interest Due</th>
                    <th>Late Penalty</th>
                    <th>Total Due</th>
                    <th>Amount Paid</th>
                    <th>Status</th>
                    <th>Paid Date</th>
                </tr>
                <?php while ($row = $installments->fetch_assoc()): ?>
                    <tr>
                        <td><?= $row["InstallmentNo"] ?></td>
                        <td><?= $row["DueDate"] ?></td>
                        <td><?= $row["PrincipalDue"] ?></td>
                        <td><?= $row["InterestDue"] ?></td>
                        <td><?= $row["LatePenalty"] ?></td>
                        <td><?= $row["TotalDue"] ?></td>
                        <td><?= $row["AmountPaid"] ?></td>
                        <td><?= htmlspecialchars($row["Payment_Status"]) ?></td>
                        <td><?= $row["PaidDate"] ?? "-" ?></td>
                    </tr>
                <?php endwhile; ?>
            </table>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php render_app_end(); ?>
