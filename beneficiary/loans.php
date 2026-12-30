<?php
require_once "../includes/auth_check.php";
require_once "../includes/layout.php";
requireRole("beneficiary");

$userId = $_SESSION["user_id"];
$success = "";
$error = "";

$stmtProfile = $conn->prepare("
    SELECT b.BranchID, b.GroupID, b.KYC_Status, g.GroupName, g.Group_Status
    FROM BENEFICIARY b
    LEFT JOIN LENDING_GROUP g ON b.GroupID = g.GroupID
    WHERE b.UserID = ?
");
$stmtProfile->bind_param("i", $userId);
$stmtProfile->execute();
$profile = $stmtProfile->get_result()->fetch_assoc();

if (!$profile) {
    die("Beneficiary profile not found.");
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action = $_POST["action"] ?? "";

    if ($action == "apply_loan") {
        $branchId = $profile["BranchID"];
        $principal = (float)($_POST["principal_amount"] ?? 0);
        $interestRate = 10.00;
        $tenureWeeks = (int)($_POST["tenure_weeks"] ?? 0);
        $purpose = trim($_POST["purpose"] ?? "");

        if ($principal <= 0 || $tenureWeeks <= 0 || $purpose == "") {
            $error = "Please enter a positive loan amount, valid tenure in weeks, and a purpose.";
        } else {
            try {
                $stmtApply = $conn->prepare("
                    INSERT INTO LOAN
                        (BeneficiaryUserID, BranchID, ApprovedBy_AdminID, PrincipalAmount, InterestRate, Tenure_Weeks, Purpose, LoanStatus, AppliedDate, DisbursedDate)
                    VALUES
                        (?, ?, NULL, ?, ?, ?, ?, 'Pending', CURDATE(), NULL)
                ");
                $stmtApply->bind_param(
                    "iiddis",
                    $userId,
                    $branchId,
                    $principal,
                    $interestRate,
                    $tenureWeeks,
                    $purpose
                );
                $stmtApply->execute();
                $success = "Loan application #" . $conn->insert_id . " submitted with status Pending.";
            } catch (mysqli_sql_exception $e) {
                $error = "Loan rejected by database: " . $e->getMessage();
            }
        }
    }

    if ($action == "add_guarantor") {
        $loanId = (int)($_POST["loan_id"] ?? 0);
        $guarantorId = (int)($_POST["guarantor_id"] ?? 0);

        $stmtCheck = $conn->prepare("
            SELECT LoanID
            FROM LOAN
            WHERE LoanID = ? AND BeneficiaryUserID = ? AND LoanStatus = 'Pending'
        ");
        $stmtCheck->bind_param("ii", $loanId, $userId);
        $stmtCheck->execute();

        if ($stmtCheck->get_result()->num_rows == 0) {
            $error = "You can only add co-guarantors to your own Pending loans.";
        } elseif ($guarantorId <= 0) {
            $error = "Please select a valid group member.";
        } else {
            try {
                $stmtAddG = $conn->prepare("
                    INSERT INTO LOAN_GUARANTOR (LoanID, Guarantor_BeneficiaryID)
                    VALUES (?, ?)
                ");
                $stmtAddG->bind_param("ii", $loanId, $guarantorId);
                $stmtAddG->execute();
                $success = "Co-guarantor added! 10% of the loan principal has been locked in their savings.";
            } catch (mysqli_sql_exception $e) {
                $error = "Guarantor rejected by database: " . $e->getMessage();
            }
        }
    }
}

$stmtSavings = $conn->prepare("
    SELECT Current_Balance, LockedAmount, Available_Balance
    FROM v_savings_overview
    WHERE BeneficiaryUserID = ?
");
$stmtSavings->bind_param("i", $userId);
$stmtSavings->execute();
$savings = $stmtSavings->get_result()->fetch_assoc();

$groupMembers = [];
$eligiblePeers = [];

if (!empty($profile["GroupID"])) {
    $groupId = $profile["GroupID"];
    $stmtPeers = $conn->prepare("
        SELECT b.UserID, u.FirstName, u.LastName, b.KYC_Status, s.Available_Balance
        FROM BENEFICIARY b
        INNER JOIN USER u ON b.UserID = u.UserID
        LEFT JOIN v_savings_overview s ON b.UserID = s.BeneficiaryUserID
        WHERE b.GroupID = ?
        ORDER BY b.UserID
    ");
    $stmtPeers->bind_param("i", $groupId);
    $stmtPeers->execute();
    $resPeers = $stmtPeers->get_result();

    while ($row = $resPeers->fetch_assoc()) {
        $groupMembers[] = $row;
        if ($row["UserID"] != $userId) {
            $eligiblePeers[] = $row;
        }
    }
}

$stmtLoans = $conn->prepare("
    SELECT l.LoanID, l.PrincipalAmount, l.InterestRate, l.Tenure_Weeks,
           l.Purpose, l.LoanStatus, l.AppliedDate,
           COUNT(lg.Guarantor_BeneficiaryID) AS GuarantorCount
    FROM LOAN l
    LEFT JOIN LOAN_GUARANTOR lg ON l.LoanID = lg.LoanID
    WHERE l.BeneficiaryUserID = ?
    GROUP BY l.LoanID, l.PrincipalAmount, l.InterestRate, l.Tenure_Weeks,
             l.Purpose, l.LoanStatus, l.AppliedDate
    ORDER BY l.LoanID DESC
");
$stmtLoans->bind_param("i", $userId);
$stmtLoans->execute();
$loans = $stmtLoans->get_result();

$stmtGuarantors = $conn->prepare("
    SELECT u.FirstName, u.LastName
    FROM LOAN_GUARANTOR lg
    INNER JOIN USER u ON lg.Guarantor_BeneficiaryID = u.UserID
    WHERE lg.LoanID = ?
");
render_app_start(
    "Lending Group & Loans",
    "KYC Status: " . $profile["KYC_Status"] . (!empty($profile["GroupName"]) ? " · Group: " . $profile["GroupName"] : ""),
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
            <div class="kpi-label"><span>Total Savings</span></div>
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

    <h2>My Lending Group</h2>
    <?php if (empty($profile["GroupID"])): ?>
        <p>You are not assigned to a lending group yet.</p>
    <?php else: ?>
        <p>
            Group: <b><?= htmlspecialchars($profile["GroupName"]) ?></b>
            | Status: <b><?= htmlspecialchars($profile["Group_Status"]) ?></b>
        </p>
        <table border="1" cellpadding="6" cellspacing="0">
            <tr>
                <th>User ID</th>
                <th>Member Name</th>
                <th>KYC Status</th>
                <th>Available Savings</th>
            </tr>
            <?php foreach ($groupMembers as $m): ?>
                <tr>
                    <td><?= $m["UserID"] ?></td>
                    <td>
                        <?= htmlspecialchars($m["FirstName"] . " " . $m["LastName"]) ?>
                        <?php if ($m["UserID"] == $userId): ?>
                            (You)
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($m["KYC_Status"]) ?></td>
                    <td><?= $m["Available_Balance"] ?? 0 ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>

    <h2>Apply for a New Loan</h2>
    <form method="POST">
        <input type="hidden" name="action" value="apply_loan">
        <label>Principal Amount:
            <input type="number" name="principal_amount" step="0.01" min="1" required>
        </label><br><br>
        <label>Tenure (Weeks):
            <input type="number" name="tenure_weeks" min="1" value="24" required>
        </label><br><br>
        <label>Purpose:
            <input type="text" name="purpose" maxlength="255" required>
        </label><br><br>
        <button type="submit">Submit Loan Application</button>
    </form>

    <h2>My Loans &amp; Co-Guarantors</h2>
    <table border="1" cellpadding="6" cellspacing="0">
        <tr>
            <th>Loan ID</th>
            <th>Principal</th>
            <th>Rate (%)</th>
            <th>Weeks</th>
            <th>Purpose</th>
            <th>Status</th>
            <th>Applied Date</th>
            <th>Guarantors (Min 2 for Approval)</th>
            <th>Add Co-Guarantor</th>
        </tr>
        <?php while ($loan = $loans->fetch_assoc()): ?>
            <tr>
                <td><?= $loan["LoanID"] ?></td>
                <td><?= $loan["PrincipalAmount"] ?></td>
                <td><?= $loan["InterestRate"] ?></td>
                <td><?= $loan["Tenure_Weeks"] ?></td>
                <td><?= htmlspecialchars($loan["Purpose"]) ?></td>
                <td><b><?= htmlspecialchars($loan["LoanStatus"]) ?></b></td>
                <td><?= htmlspecialchars($loan["AppliedDate"]) ?></td>
                <td>
                    <?= $loan["GuarantorCount"] ?>
                    <?php if ($loan["GuarantorCount"] == 0): ?>
                        <br>None yet
                    <?php else: ?>
                        <?php
                        $currentLoanId = $loan["LoanID"];
                        $stmtGuarantors->bind_param("i", $currentLoanId);
                        $stmtGuarantors->execute();
                        $guarantorList = $stmtGuarantors->get_result();
                        ?>
                        <?php while ($g = $guarantorList->fetch_assoc()): ?>
                            <br><?= htmlspecialchars($g["FirstName"] . " " . $g["LastName"]) ?>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($loan["LoanStatus"] == "Pending" && !empty($eligiblePeers)): ?>
                        <form method="POST" style="margin: 0;">
                            <input type="hidden" name="action" value="add_guarantor">
                            <input type="hidden" name="loan_id" value="<?= $loan["LoanID"] ?>">
                            <select name="guarantor_id" required>
                                <option value="">Select peer...</option>
                                <?php foreach ($eligiblePeers as $peer): ?>
                                    <option value="<?= $peer["UserID"] ?>">
                                        <?= htmlspecialchars($peer["FirstName"] . " " . $peer["LastName"]) ?>
                                        (Avail: <?= $peer["Available_Balance"] ?? 0 ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit">Add</button>
                        </form>
                    <?php elseif ($loan["LoanStatus"] == "Pending"): ?>
                        No eligible peers
                    <?php else: ?>
                        -
                    <?php endif; ?>
                </td>
            </tr>
        <?php endwhile; ?>
    </table>
</div>
<?php render_app_end(); ?>
