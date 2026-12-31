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

    if ($action == "create_group") {
        $groupName = trim($_POST["group_name"] ?? "");

        if ($profile["KYC_Status"] !== "Verified") {
            $error = "Your National ID (KYC) must be Verified by a Field Officer before creating a lending group.";
        } elseif (!empty($profile["GroupID"])) {
            $error = "You already belong to a lending group.";
        } elseif ($groupName === "") {
            $error = "Please enter a valid lending group name.";
        } else {
            try {
                $conn->begin_transaction();

                $stmtNewG = $conn->prepare("
                    INSERT INTO LENDING_GROUP (BranchID, GroupName, FormedDate, Group_Status)
                    VALUES (?, ?, CURDATE(), 'Active')
                ");
                $stmtNewG->bind_param("is", $profile["BranchID"], $groupName);
                $stmtNewG->execute();
                $newGroupId = $conn->insert_id;

                $stmtJoin = $conn->prepare("
                    UPDATE BENEFICIARY
                    SET GroupID = ?, JoinedDate = CURDATE()
                    WHERE UserID = ?
                ");
                $stmtJoin->bind_param("ii", $newGroupId, $userId);
                $stmtJoin->execute();

                $conn->commit();
                header("Location: loans.php?msg=group_created");
                exit;
            } catch (mysqli_sql_exception $e) {
                $conn->rollback();
                $error = "Could not create lending group: " . $e->getMessage();
            }
        }
    }

    if ($action == "join_group") {
        $joinGroupId = (int)($_POST["group_id"] ?? 0);

        if ($profile["KYC_Status"] !== "Verified") {
            $error = "Your National ID (KYC) must be Verified by a Field Officer before joining a lending group.";
        } elseif (!empty($profile["GroupID"])) {
            $error = "You already belong to a lending group.";
        } elseif ($joinGroupId <= 0) {
            $error = "Please select an active lending group to join.";
        } else {
            $stmtChkG = $conn->prepare("
                SELECT GroupID
                FROM LENDING_GROUP
                WHERE GroupID = ? AND BranchID = ? AND Group_Status = 'Active'
            ");
            $stmtChkG->bind_param("ii", $joinGroupId, $profile["BranchID"]);
            $stmtChkG->execute();

            if ($stmtChkG->get_result()->num_rows === 0) {
                $error = "Selected lending group is not active in your branch.";
            } else {
                $stmtJoin = $conn->prepare("
                    UPDATE BENEFICIARY
                    SET GroupID = ?, JoinedDate = CURDATE()
                    WHERE UserID = ?
                ");
                $stmtJoin->bind_param("ii", $joinGroupId, $userId);
                $stmtJoin->execute();

                header("Location: loans.php?msg=group_joined");
                exit;
            }
        }
    }

    if ($action == "leave_group") {
        if (empty($profile["GroupID"])) {
            $error = "You are not currently in any lending group.";
        } else {
            // Check if user has any active or pending loan
            $stmtOwn = $conn->prepare("
                SELECT COUNT(*) AS cnt
                FROM LOAN
                WHERE BeneficiaryUserID = ? AND LoanStatus IN ('Pending', 'Approved', 'Disbursed')
            ");
            $stmtOwn->bind_param("i", $userId);
            $stmtOwn->execute();
            $ownActive = (int)$stmtOwn->get_result()->fetch_assoc()["cnt"];

            // Check if user is co-guaranteeing any active or pending peer loan
            $stmtGuar = $conn->prepare("
                SELECT COUNT(*) AS cnt
                FROM LOAN_GUARANTOR lg
                JOIN LOAN l ON lg.LoanID = l.LoanID
                WHERE lg.Guarantor_BeneficiaryID = ?
                  AND l.LoanStatus IN ('Pending', 'Approved', 'Disbursed')
            ");
            $stmtGuar->bind_param("i", $userId);
            $stmtGuar->execute();
            $guarActive = (int)$stmtGuar->get_result()->fetch_assoc()["cnt"];

            if ($ownActive > 0) {
                $error = "You cannot leave your lending group while you have a Pending or Disbursed loan.";
            } elseif ($guarActive > 0) {
                $error = "You cannot leave your lending group while co-guaranteeing an active or pending peer loan.";
            } else {
                $stmtLeave = $conn->prepare("
                    UPDATE BENEFICIARY
                    SET GroupID = NULL, JoinedDate = NULL
                    WHERE UserID = ?
                ");
                $stmtLeave->bind_param("i", $userId);
                $stmtLeave->execute();

                header("Location: loans.php?msg=group_left");
                exit;
            }
        }
    }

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

if (($_GET["msg"] ?? "") === "group_created") {
    $success = "Lending group created and you have been added as its first member!";
} elseif (($_GET["msg"] ?? "") === "group_joined") {
    $success = "You have successfully joined the lending group!";
} elseif (($_GET["msg"] ?? "") === "group_left") {
    $success = "You have left your lending group. You can now create or join another group.";
}

$branchGroups = [];
if (empty($profile["GroupID"])) {
    $stmtBranchGroups = $conn->prepare("
        SELECT g.GroupID, g.GroupName, COUNT(b.UserID) AS MemberCount
        FROM LENDING_GROUP g
        LEFT JOIN BENEFICIARY b ON g.GroupID = b.GroupID
        WHERE g.BranchID = ? AND g.Group_Status = 'Active'
        GROUP BY g.GroupID, g.GroupName
        ORDER BY g.GroupName ASC
    ");
    $stmtBranchGroups->bind_param("i", $profile["BranchID"]);
    $stmtBranchGroups->execute();
    $branchGroups = $stmtBranchGroups->get_result()->fetch_all(MYSQLI_ASSOC);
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
           (SELECT COUNT(*) FROM LOAN_GUARANTOR lg WHERE lg.LoanID = l.LoanID) AS GuarantorCount,
           (SELECT COALESCE(SUM(i.PrincipalDue + i.InterestDue + i.LatePenalty), 0) FROM INSTALLMENT i WHERE i.LoanID = l.LoanID) AS TotalPayable,
           (SELECT COALESCE(SUM(i.AmountPaid), 0) FROM INSTALLMENT i WHERE i.LoanID = l.LoanID) AS TotalPaid,
           (SELECT COALESCE(SUM(GREATEST(0, (i.PrincipalDue + i.InterestDue + i.LatePenalty) - i.AmountPaid)), 0) FROM INSTALLMENT i WHERE i.LoanID = l.LoanID) AS RemainingBalance
    FROM LOAN l
    WHERE l.BeneficiaryUserID = ?
    ORDER BY l.LoanID DESC
");
$stmtLoans->bind_param("i", $userId);
$stmtLoans->execute();
$loanRows = $stmtLoans->get_result()->fetch_all(MYSQLI_ASSOC);

$totalRemainingLoan = 0.0;
foreach ($loanRows as $lr) {
    if ($lr["LoanStatus"] === "Disbursed") {
        $totalRemainingLoan += (float)$lr["RemainingBalance"];
    }
}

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
        <div class="kpi-card loan-balance">
            <div class="kpi-label"><span>Remaining Loan Balance</span></div>
            <div class="kpi-value">৳<?= number_format($totalRemainingLoan, 2) ?></div>
            <div class="kpi-sub">Total unpaid across active loans</div>
        </div>
    </section>

    <h2>My Lending Group</h2>
    <?php if (empty($profile["GroupID"])): ?>
        <?php if ($profile["KYC_Status"] !== "Verified"): ?>
            <div class="alert alert-error">
                <span>You are not in a lending group yet. Your National ID (KYC) must be <b>Verified</b> by a Field Officer before you can create or join a lending group.</span>
            </div>
        <?php else: ?>
            <section class="two-col-grid">
                <div class="bento-card">
                    <div class="bento-card-head">
                        <div>
                            <h3>Create a New Lending Group</h3>
                            <p class="bento-card-desc">Start a new local peer lending group in your branch.</p>
                        </div>
                    </div>
                    <form method="POST" class="form-inline">
                        <input type="hidden" name="action" value="create_group">
                        <label>Group Name
                            <input type="text" name="group_name" maxlength="100" placeholder="e.g., Uttara Ekota Samity" required>
                        </label>
                        <button type="submit" class="btn">Create Group</button>
                    </form>
                </div>

                <div class="bento-card">
                    <div class="bento-card-head">
                        <div>
                            <h3>Join an Existing Group</h3>
                            <p class="bento-card-desc">Join an active lending group in your branch to share peer guarantees.</p>
                        </div>
                    </div>
                    <?php if (empty($branchGroups)): ?>
                        <p>No active groups in your branch yet — create the first one on the left!</p>
                    <?php else: ?>
                        <form method="POST" class="form-inline">
                            <input type="hidden" name="action" value="join_group">
                            <label>Active Branch Groups
                                <select name="group_id" required>
                                    <option value="">-- Select group --</option>
                                    <?php foreach ($branchGroups as $bg): ?>
                                        <option value="<?= (int)$bg["GroupID"] ?>">
                                            <?= htmlspecialchars($bg["GroupName"]) ?> (<?= (int)$bg["MemberCount"] ?> members)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <button type="submit" class="btn btn-secondary">Join Group</button>
                        </form>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>
    <?php else: ?>
        <div class="item-row" style="padding:12px 16px;">
            <div>
                Group: <b><?= htmlspecialchars($profile["GroupName"]) ?></b>
                &nbsp;|&nbsp; Status: <span data-status-pill><?= htmlspecialchars($profile["Group_Status"]) ?></span>
            </div>
            <form method="POST" style="margin:0;" onsubmit="return confirm('Are you sure you want to leave this lending group?');">
                <input type="hidden" name="action" value="leave_group">
                <button type="submit" class="btn btn-danger btn-sm">Leave Group</button>
            </form>
        </div>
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
            <th>Paid / Total</th>
            <th>Remaining Balance</th>
            <th>Applied Date</th>
            <th>Guarantors (Min 2 for Approval)</th>
            <th>Add Co-Guarantor</th>
        </tr>
        <?php foreach ($loanRows as $loan): ?>
            <tr>
                <td><?= $loan["LoanID"] ?></td>
                <td><?= number_format((float)$loan["PrincipalAmount"], 2) ?></td>
                <td><?= $loan["InterestRate"] ?></td>
                <td><?= $loan["Tenure_Weeks"] ?></td>
                <td><?= htmlspecialchars($loan["Purpose"]) ?></td>
                <td><b><?= htmlspecialchars($loan["LoanStatus"]) ?></b></td>
                <td class="tabular">
                    <?php if ((float)$loan["TotalPayable"] > 0): ?>
                        ৳<?= number_format((float)$loan["TotalPaid"], 2) ?> / ৳<?= number_format((float)$loan["TotalPayable"], 2) ?>
                    <?php else: ?>
                        —
                    <?php endif; ?>
                </td>
                <td class="tabular">
                    <?php if ((float)$loan["TotalPayable"] > 0): ?>
                        <strong>৳<?= number_format((float)$loan["RemainingBalance"], 2) ?></strong>
                    <?php else: ?>
                        —
                    <?php endif; ?>
                </td>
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
        <?php endforeach; ?>
    </table>
</div>
<?php render_app_end(); ?>
