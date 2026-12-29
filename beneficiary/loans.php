<?php
require_once "../includes/auth_check.php";
requireRole("beneficiary");

$userId  = (int)$_SESSION["user_id"];
$success = "";
$error   = "";

// 1. Load beneficiary profile + lending group info (LEFT JOIN in case GroupID is NULL)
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

// 2. Handle form submissions (Apply for Loan / Add Co-Guarantor)
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if ($action === "apply_loan") {
        $branchId     = (int)$profile["BranchID"];
        $principal    = (float)($_POST["principal_amount"] ?? 0);
        $interestRate = 10.00; // Default rate; adjust if schema.sql requires a different value
        $tenureWeeks  = (int)($_POST["tenure_weeks"] ?? 0);
        $purpose      = trim($_POST["purpose"] ?? "");

        if ($principal <= 0 || $tenureWeeks <= 0 || $purpose === "") {
            $error = "Please enter a positive loan amount, valid tenure in weeks, and a purpose.";
        } else {
            try {
                // Intentionally let MySQL trigger trg_check_kyc_before_loan enforce KYC status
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
                if (!$stmtApply->execute()) {
                    throw new mysqli_sql_exception($stmtApply->error);
                }
                $success = "Loan application #" . $conn->insert_id . " submitted with status Pending.";
            } catch (mysqli_sql_exception $e) {
                $error = "Loan rejected by database: " . $e->getMessage();
            }
        }
    }

    if ($action === "add_guarantor") {
        $loanId      = (int)($_POST["loan_id"] ?? 0);
        $guarantorId = (int)($_POST["guarantor_id"] ?? 0);

        // Ownership check: ensure this Pending loan belongs to the logged-in beneficiary
        $stmtCheck = $conn->prepare("
            SELECT LoanID FROM LOAN
            WHERE LoanID = ? AND BeneficiaryUserID = ? AND LoanStatus = 'Pending'
        ");
        $stmtCheck->bind_param("ii", $loanId, $userId);
        $stmtCheck->execute();

        if ($stmtCheck->get_result()->num_rows === 0) {
            $error = "You can only add co-guarantors to your own Pending loans.";
        } elseif ($guarantorId <= 0) {
            $error = "Please select a valid group member.";
        } else {
            try {
                // MySQL trigger trg_validate_guarantor_and_lock validates group, overdue loans,
                // available savings, locks 10% of PrincipalAmount, and logs SAVINGS_TRANSACTION
                $stmtAddG = $conn->prepare("
                    INSERT INTO LOAN_GUARANTOR (LoanID, Guarantor_BeneficiaryID)
                    VALUES (?, ?)
                ");
                $stmtAddG->bind_param("ii", $loanId, $guarantorId);
                if (!$stmtAddG->execute()) {
                    throw new mysqli_sql_exception($stmtAddG->error);
                }
                $success = "Co-guarantor added! 10% of the loan principal has been locked in their savings.";
            } catch (mysqli_sql_exception $e) {
                $error = "Guarantor rejected by database: " . $e->getMessage();
            }
        }
    }
}

// 3. Load logged-in beneficiary's savings summary (from SQL View)
$stmtSavings = $conn->prepare("
    SELECT Current_Balance, LockedAmount, Available_Balance
    FROM v_savings_overview
    WHERE BeneficiaryUserID = ?
");
$stmtSavings->bind_param("i", $userId);
$stmtSavings->execute();
$savings = $stmtSavings->get_result()->fetch_assoc();

// 4. Load lending group members + their available savings
$groupMembers  = [];
$eligiblePeers = [];

if (!empty($profile["GroupID"])) {
    $groupId   = (int)$profile["GroupID"];
    $stmtPeers = $conn->prepare("
        SELECT b.UserID, u.FirstName, u.LastName, b.KYC_Status,
               COALESCE(s.Available_Balance, 0) AS Available_Balance
        FROM BENEFICIARY b
        JOIN USER u ON b.UserID = u.UserID
        LEFT JOIN v_savings_overview s ON b.UserID = s.BeneficiaryUserID
        WHERE b.GroupID = ?
        ORDER BY b.UserID
    ");
    $stmtPeers->bind_param("i", $groupId);
    $stmtPeers->execute();
    $resPeers = $stmtPeers->get_result();

    while ($row = $resPeers->fetch_assoc()) {
        $groupMembers[] = $row;
        if ((int)$row["UserID"] !== $userId) {
            $eligiblePeers[] = $row;
        }
    }
}

// 5. Load my loans with guarantor count and names
$stmtLoans = $conn->prepare("
    SELECT l.LoanID, l.PrincipalAmount, l.InterestRate, l.Tenure_Weeks,
           l.Purpose, l.LoanStatus, l.AppliedDate,
           COUNT(lg.Guarantor_BeneficiaryID) AS GuarantorCount,
           GROUP_CONCAT(CONCAT(u.FirstName, ' ', u.LastName) SEPARATOR ', ') AS GuarantorNames
    FROM LOAN l
    LEFT JOIN LOAN_GUARANTOR lg ON l.LoanID = lg.LoanID
    LEFT JOIN USER u ON lg.Guarantor_BeneficiaryID = u.UserID
    WHERE l.BeneficiaryUserID = ?
    GROUP BY l.LoanID, l.PrincipalAmount, l.InterestRate, l.Tenure_Weeks,
             l.Purpose, l.LoanStatus, l.AppliedDate
    ORDER BY l.LoanID DESC
");
$stmtLoans->bind_param("i", $userId);
$stmtLoans->execute();
$loans = $stmtLoans->get_result();
?>
<!DOCTYPE html>
<html>
<head>
    <title>My Group &amp; Loans</title>
</head>
<body>
    <h1>My Lending Group &amp; Loans</h1>
    <p>
        Logged in as: <b><?= htmlspecialchars($_SESSION["name"]) ?></b>
        | KYC Status: <b><?= htmlspecialchars($profile["KYC_Status"]) ?></b>
        | <a href="dashboard.php">Back to Dashboard</a> <!-- Replace with your dashboard filename if different -->
        | <a href="../auth/logout.php">Logout</a>
    </p>

    <?php if ($success !== ""): ?>
        <p style="color: green;"><b><?= htmlspecialchars($success) ?></b></p>
    <?php endif; ?>
    <?php if ($error !== ""): ?>
        <p style="color: red;"><b><?= htmlspecialchars($error) ?></b></p>
    <?php endif; ?>

    <h2>My Savings</h2>
    <ul>
        <li>Total Balance: <?= number_format((float)($savings["Current_Balance"] ?? 0), 2) ?></li>
        <li>Locked (Guarantor): <?= number_format((float)($savings["LockedAmount"] ?? 0), 2) ?></li>
        <li>Available Balance: <?= number_format((float)($savings["Available_Balance"] ?? 0), 2) ?></li>
    </ul>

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
                    <td><?= (int)$m["UserID"] ?></td>
                    <td>
                        <?= htmlspecialchars($m["FirstName"] . " " . $m["LastName"]) ?>
                        <?= ((int)$m["UserID"] === $userId) ? "(You)" : "" ?>
                    </td>
                    <td><?= htmlspecialchars($m["KYC_Status"]) ?></td>
                    <td><?= number_format((float)$m["Available_Balance"], 2) ?></td>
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
                <td><?= (int)$loan["LoanID"] ?></td>
                <td><?= number_format((float)$loan["PrincipalAmount"], 2) ?></td>
                <td><?= number_format((float)$loan["InterestRate"], 2) ?></td>
                <td><?= (int)$loan["Tenure_Weeks"] ?></td>
                <td><?= htmlspecialchars($loan["Purpose"]) ?></td>
                <td><b><?= htmlspecialchars($loan["LoanStatus"]) ?></b></td>
                <td><?= htmlspecialchars($loan["AppliedDate"]) ?></td>
                <td>
                    <?= (int)$loan["GuarantorCount"] ?>:
                    <?= htmlspecialchars($loan["GuarantorNames"] ?? "None yet") ?>
                </td>
                <td>
                    <?php if ($loan["LoanStatus"] === "Pending" && !empty($eligiblePeers)): ?>
                        <form method="POST" style="margin: 0;">
                            <input type="hidden" name="action" value="add_guarantor">
                            <input type="hidden" name="loan_id" value="<?= (int)$loan["LoanID"] ?>">
                            <select name="guarantor_id" required>
                                <option value="">Select peer...</option>
                                <?php foreach ($eligiblePeers as $peer): ?>
                                    <option value="<?= (int)$peer["UserID"] ?>">
                                        <?= htmlspecialchars($peer["FirstName"] . " " . $peer["LastName"]) ?>
                                        (Avail: <?= number_format((float)$peer["Available_Balance"], 2) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit">Add</button>
                        </form>
                    <?php elseif ($loan["LoanStatus"] === "Pending"): ?>
                        No eligible peers
                    <?php else: ?>
                        —
                    <?php endif; ?>
                </td>
            </tr>
        <?php endwhile; ?>
    </table>
</body>
</html>
