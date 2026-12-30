<?php
require_once "../includes/auth_check.php";
require_once "../includes/layout.php";
requireRole("admin");

$adminId = $_SESSION["user_id"];
$success = "";
$error = "";

$stmtBranch = $conn->prepare("SELECT BranchID FROM BRANCH_ADMIN WHERE UserID = ?");
$stmtBranch->bind_param("i", $adminId);
$stmtBranch->execute();
$adminRow = $stmtBranch->get_result()->fetch_assoc();

if (!$adminRow) {
    die("No branch is assigned to this admin account.");
}
$branchId = $adminRow["BranchID"];

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action = $_POST["action"] ?? "";

    if ($action == "record_payment") {
        $loanId = (int)($_POST["loan_id"] ?? 0);
        $instNo = (int)($_POST["installment_no"] ?? 0);
        $officerId = (int)($_POST["officer_id"] ?? 0);
        $amount = (float)($_POST["amount"] ?? 0);

        $stmtCheck = $conn->prepare("
            SELECT i.Payment_Status
            FROM INSTALLMENT i
            INNER JOIN LOAN l ON i.LoanID = l.LoanID
            WHERE i.LoanID = ? AND i.InstallmentNo = ? AND l.BranchID = ?
        ");
        $stmtCheck->bind_param("iii", $loanId, $instNo, $branchId);
        $stmtCheck->execute();
        $instRow = $stmtCheck->get_result()->fetch_assoc();

        if (!$instRow) {
            $error = "Installment not found in your branch.";
        } elseif ($instRow["Payment_Status"] == "Paid") {
            $error = "This installment is already fully paid.";
        } elseif ($officerId <= 0) {
            $error = "Please select the Field Officer who collected this payment.";
        } else {
            try {
                $stmtPay = $conn->prepare("CALL sp_record_installment_payment(?, ?, ?, ?)");
                $stmtPay->bind_param("iiid", $loanId, $instNo, $officerId, $amount);
                $stmtPay->execute();
                $stmtPay->close();

                while ($conn->more_results() && $conn->next_result()) {
                    $extra = $conn->store_result();
                    if ($extra) {
                        $extra->free();
                    }
                }

                $stmtLoanStatus = $conn->prepare("SELECT LoanStatus FROM LOAN WHERE LoanID = ?");
                $stmtLoanStatus->bind_param("i", $loanId);
                $stmtLoanStatus->execute();
                $loanAfter = $stmtLoanStatus->get_result()->fetch_assoc();

                $success = "Payment of $amount recorded for Loan #$loanId, Installment #$instNo.";
                if ($loanAfter && $loanAfter["LoanStatus"] == "Completed") {
                    $success = $success . " Loan #$loanId is now Completed and guarantor locked savings have been released!";
                }
            } catch (mysqli_sql_exception $e) {
                $error = "Payment rejected by database: " . $e->getMessage();
            }
        }
    }

    if ($action == "apply_fines") {
        $fineRate = (float)($_POST["fine_rate"] ?? 0);

        if ($fineRate <= 0 || $fineRate > 100) {
            $error = "Please enter a fine rate between 0.01 and 100.";
        } else {
            try {
                $stmtFine = $conn->prepare("CALL sp_apply_late_fines(?)");
                $stmtFine->bind_param("d", $fineRate);
                $stmtFine->execute();
                $stmtFine->close();

                while ($conn->more_results() && $conn->next_result()) {
                    $extra = $conn->store_result();
                    if ($extra) {
                        $extra->free();
                    }
                }

                $success = "Late fines applied at $fineRate% on overdue Pending and Partial installments.";
            } catch (mysqli_sql_exception $e) {
                $error = "Could not apply late fines: " . $e->getMessage();
            }
        }
    }
}

$stmtReport = $conn->prepare("
    SELECT Branch_Name, AvailableFund, ActiveLoans, OverdueInstallmentRatePct
    FROM v_branch_report
    WHERE BranchID = ?
");
$stmtReport->bind_param("i", $branchId);
$stmtReport->execute();
$report = $stmtReport->get_result()->fetch_assoc();

$officerList = [];
$resOfficers = $conn->query("
    SELECT fo.UserID, u.FirstName, u.LastName
    FROM FIELD_OFFICER fo
    INNER JOIN USER u ON fo.UserID = u.UserID
    ORDER BY u.FirstName ASC
");
while ($row = $resOfficers->fetch_assoc()) {
    $officerList[] = $row;
}

$stmtSummary = $conn->prepare("
    SELECT i.Payment_Status,
           COUNT(*) AS TotalCount,
           ROUND(SUM(i.PrincipalDue + i.InterestDue + i.LatePenalty), 2) AS TotalDue,
           ROUND(SUM(i.AmountPaid), 2) AS TotalPaid,
           ROUND(SUM(i.LatePenalty), 2) AS TotalFines
    FROM INSTALLMENT i
    INNER JOIN LOAN l ON i.LoanID = l.LoanID
    WHERE l.BranchID = ?
    GROUP BY i.Payment_Status
    ORDER BY i.Payment_Status ASC
");
$stmtSummary->bind_param("i", $branchId);
$stmtSummary->execute();
$summary = $stmtSummary->get_result();

$search = trim($_GET["search"] ?? "");
$like = "%" . $search . "%";
$status = $_GET["status"] ?? "All";
$loanFilter = (int)($_GET["loan_id"] ?? 0);

if ($status == "Unpaid") {
    $statusSql = "AND i.Payment_Status IN ('Pending', 'Partial', 'Overdue')";
} elseif ($status == "Pending") {
    $statusSql = "AND i.Payment_Status = 'Pending'";
} elseif ($status == "Partial") {
    $statusSql = "AND i.Payment_Status = 'Partial'";
} elseif ($status == "Overdue") {
    $statusSql = "AND i.Payment_Status = 'Overdue'";
} elseif ($status == "Paid") {
    $statusSql = "AND i.Payment_Status = 'Paid'";
} else {
    $status = "All";
    $statusSql = "";
}

$sqlInst = "
    SELECT i.LoanID, i.InstallmentNo, u.FirstName, u.LastName,
           i.DueDate, i.PrincipalDue, i.InterestDue, i.LatePenalty,
           (i.PrincipalDue + i.InterestDue + i.LatePenalty) AS TotalDue,
           i.AmountPaid,
           (i.PrincipalDue + i.InterestDue + i.LatePenalty - i.AmountPaid) AS Remaining,
           i.Payment_Status, i.PaidDate,
           ou.FirstName AS OfficerFirst, ou.LastName AS OfficerLast
    FROM INSTALLMENT i
    INNER JOIN LOAN l ON i.LoanID = l.LoanID
    INNER JOIN USER u ON l.BeneficiaryUserID = u.UserID
    LEFT JOIN USER ou ON i.CollectedBy_OfficerID = ou.UserID
    WHERE l.BranchID = ?
      AND (u.FirstName LIKE ? OR u.LastName LIKE ?)
      $statusSql
";

if ($loanFilter > 0) {
    $sqlInst = $sqlInst . " AND i.LoanID = ?";
}

$sqlInst = $sqlInst . " ORDER BY i.DueDate ASC, i.LoanID ASC, i.InstallmentNo ASC";

$stmtInst = $conn->prepare($sqlInst);
if ($loanFilter > 0) {
    $stmtInst->bind_param("issi", $branchId, $like, $like, $loanFilter);
} else {
    $stmtInst->bind_param("iss", $branchId, $like, $like);
}
$stmtInst->execute();
$installments = $stmtInst->get_result();

$stmtGoodBorrowers = $conn->prepare("
    SELECT DISTINCT u.UserID, u.FirstName, u.LastName
    FROM LOAN l
    INNER JOIN USER u ON l.BeneficiaryUserID = u.UserID
    WHERE l.BranchID = ?
      AND l.LoanStatus = 'Disbursed'
      AND NOT EXISTS (
          SELECT *
          FROM INSTALLMENT i
          INNER JOIN LOAN l2 ON i.LoanID = l2.LoanID
          WHERE l2.BeneficiaryUserID = l.BeneficiaryUserID
            AND i.Payment_Status = 'Overdue'
      )
    ORDER BY u.FirstName ASC
");
$stmtGoodBorrowers->bind_param("i", $branchId);
$stmtGoodBorrowers->execute();
$goodBorrowers = $stmtGoodBorrowers->get_result();
render_app_start(
    "Installment Payments & Late Fines",
    $report["Branch_Name"] . " · Record full/partial repayments and assess overdue penalties",
    "installments",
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

    <section class="bento-card">
        <div class="bento-card-head">
            <div>
                <h2>Apply Late Fines to Overdue Installments</h2>
                <p class="bento-card-desc">Runs <code>sp_apply_late_fines</code> across missed due dates.</p>
            </div>
        </div>
        <form method="POST" class="form-inline">
            <input type="hidden" name="action" value="apply_fines">
            <label>Fine Rate (%)
                <input type="number" name="fine_rate" step="0.01" min="0.01" max="100" value="5.00" required>
            </label>
            <button type="submit" class="btn btn-danger">Apply Late Fines</button>
        </form>
    </section>

    <h2>Branch Installment Summary</h2>
    <?php if ($summary->num_rows == 0): ?>
        <p>No installments found for this branch yet.</p>
    <?php else: ?>
        <table border="1" cellpadding="6" cellspacing="0">
            <tr>
                <th>Status</th>
                <th>Count</th>
                <th>Total Due</th>
                <th>Total Paid</th>
                <th>Total Late Fines</th>
            </tr>
            <?php while ($s = $summary->fetch_assoc()): ?>
                <tr>
                    <td><?= htmlspecialchars($s["Payment_Status"]) ?></td>
                    <td><?= $s["TotalCount"] ?></td>
                    <td><?= $s["TotalDue"] ?></td>
                    <td><?= $s["TotalPaid"] ?></td>
                    <td><?= $s["TotalFines"] ?></td>
                </tr>
            <?php endwhile; ?>
        </table>
    <?php endif; ?>

    <h2>Installments</h2>
    <form method="GET">
        <label>Borrower Name:
            <input type="text" name="search" value="<?= htmlspecialchars($search) ?>">
        </label>
        <label>Loan ID:
            <input type="number" name="loan_id" value="<?= $loanFilter > 0 ? $loanFilter : "" ?>">
        </label>
        <label>Status:
            <select name="status">
                <option value="All" <?= $status == "All" ? "selected" : "" ?>>All</option>
                <option value="Unpaid" <?= $status == "Unpaid" ? "selected" : "" ?>>Unpaid (Pending/Partial/Overdue)</option>
                <option value="Pending" <?= $status == "Pending" ? "selected" : "" ?>>Pending</option>
                <option value="Partial" <?= $status == "Partial" ? "selected" : "" ?>>Partial</option>
                <option value="Overdue" <?= $status == "Overdue" ? "selected" : "" ?>>Overdue</option>
                <option value="Paid" <?= $status == "Paid" ? "selected" : "" ?>>Paid</option>
            </select>
        </label>
        <button type="submit">Filter</button>
        <a href="installments.php">Clear</a>
    </form>
    <br>

    <?php if ($installments->num_rows == 0): ?>
        <p>No matching installments found.</p>
    <?php else: ?>
        <table border="1" cellpadding="6" cellspacing="0">
            <tr>
                <th>Loan ID</th>
                <th>No.</th>
                <th>Borrower</th>
                <th>Due Date</th>
                <th>Principal Due</th>
                <th>Interest Due</th>
                <th>Late Penalty</th>
                <th>Total Due</th>
                <th>Amount Paid</th>
                <th>Remaining</th>
                <th>Status</th>
                <th>Paid Date</th>
                <th>Collected By</th>
                <th>Record Payment</th>
            </tr>
            <?php while ($row = $installments->fetch_assoc()): ?>
                <tr>
                    <td><?= $row["LoanID"] ?></td>
                    <td><?= $row["InstallmentNo"] ?></td>
                    <td><?= htmlspecialchars($row["FirstName"] . " " . $row["LastName"]) ?></td>
                    <td><?= $row["DueDate"] ?></td>
                    <td><?= $row["PrincipalDue"] ?></td>
                    <td><?= $row["InterestDue"] ?></td>
                    <td><?= $row["LatePenalty"] ?></td>
                    <td><?= $row["TotalDue"] ?></td>
                    <td><?= $row["AmountPaid"] ?></td>
                    <td><?= $row["Remaining"] ?></td>
                    <td><b><?= htmlspecialchars($row["Payment_Status"]) ?></b></td>
                    <td><?= $row["PaidDate"] ?? "-" ?></td>
                    <td>
                        <?php if ($row["OfficerFirst"]): ?>
                            <?= htmlspecialchars($row["OfficerFirst"] . " " . $row["OfficerLast"]) ?>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($row["Payment_Status"] == "Paid"): ?>
                            Completed
                        <?php elseif (empty($officerList)): ?>
                            No field officer
                        <?php else: ?>
                            <form method="POST" style="margin: 0;">
                                <input type="hidden" name="action" value="record_payment">
                                <input type="hidden" name="loan_id" value="<?= $row["LoanID"] ?>">
                                <input type="hidden" name="installment_no" value="<?= $row["InstallmentNo"] ?>">
                                <select name="officer_id" required>
                                    <option value="">Officer...</option>
                                    <?php foreach ($officerList as $off): ?>
                                        <option value="<?= $off["UserID"] ?>">
                                            <?= htmlspecialchars($off["FirstName"] . " " . $off["LastName"]) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="number" name="amount" step="0.01" value="<?= $row["Remaining"] ?>" required style="width: 90px;">
                                <button type="submit">Pay</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endwhile; ?>
        </table>
    <?php endif; ?>

    <h2>Active Borrowers With No Overdue Installments</h2>
    <?php if ($goodBorrowers->num_rows == 0): ?>
        <p>No active borrowers without overdue installments right now.</p>
    <?php else: ?>
        <ul>
            <?php while ($b = $goodBorrowers->fetch_assoc()): ?>
                <li><?= htmlspecialchars($b["FirstName"] . " " . $b["LastName"]) ?> (ID: <?= $b["UserID"] ?>)</li>
            <?php endwhile; ?>
        </ul>
    <?php endif; ?>
</div>
<?php render_app_end(); ?>
