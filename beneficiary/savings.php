<?php
require_once "../includes/auth_check.php";
require_once "../includes/layout.php";
requireRole("beneficiary");

$userId = $_SESSION["user_id"];
$success = "";
$error = "";

$stmtAccount = $conn->prepare("
    SELECT AccountID, Current_Balance, LockedAmount, Available_Balance, OpenedDate
    FROM v_savings_overview
    WHERE BeneficiaryUserID = ?
");
$stmtAccount->bind_param("i", $userId);
$stmtAccount->execute();
$account = $stmtAccount->get_result()->fetch_assoc();

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action = $_POST["action"] ?? "";

    if ($action == "open_account" && !$account) {
        try {
            $stmtOpen = $conn->prepare("
                INSERT INTO SAVINGS_ACCOUNT (BeneficiaryUserID, Current_Balance, LockedAmount, OpenedDate)
                VALUES (?, 0.00, 0.00, CURDATE())
            ");
            $stmtOpen->bind_param("i", $userId);
            $stmtOpen->execute();
            $success = "Savings account opened successfully!";
        } catch (mysqli_sql_exception $e) {
            $error = "Could not open account: " . $e->getMessage();
        }
    } elseif ($action == "deposit" && $account) {
        $accountId = $account["AccountID"];
        $amount = (float)($_POST["amount"] ?? 0);

        if ($amount <= 0) {
            $error = "Deposit amount must be greater than 0.";
        } else {
            try {
                $conn->begin_transaction();

                $stmtMax = $conn->prepare("
                    SELECT MAX(TXN_No) AS LastTxn
                    FROM SAVINGS_TRANSACTION
                    WHERE AccountID = ?
                ");
                $stmtMax->bind_param("i", $accountId);
                $stmtMax->execute();
                $maxRow = $stmtMax->get_result()->fetch_assoc();
                $nextTxnNo = ($maxRow["LastTxn"] ?? 0) + 1;

                $stmtUpdate = $conn->prepare("
                    UPDATE SAVINGS_ACCOUNT
                    SET Current_Balance = Current_Balance + ?
                    WHERE AccountID = ?
                ");
                $stmtUpdate->bind_param("di", $amount, $accountId);
                $stmtUpdate->execute();

                $stmtTxn = $conn->prepare("
                    INSERT INTO SAVINGS_TRANSACTION (AccountID, TXN_No, TXN_Type, Amount)
                    VALUES (?, ?, 'Deposit', ?)
                ");
                $stmtTxn->bind_param("iid", $accountId, $nextTxnNo, $amount);
                $stmtTxn->execute();

                $conn->commit();
                $success = "Deposited $amount successfully (Transaction #$nextTxnNo).";
            } catch (mysqli_sql_exception $e) {
                $conn->rollback();
                $error = "Deposit rejected by database: " . $e->getMessage();
            }
        }
    } elseif ($action == "withdraw" && $account) {
        $accountId = $account["AccountID"];
        $amount = (float)($_POST["amount"] ?? 0);

        if ($amount <= 0) {
            $error = "Withdrawal amount must be greater than 0.";
        } else {
            try {
                $conn->begin_transaction();

                $stmtMax = $conn->prepare("
                    SELECT MAX(TXN_No) AS LastTxn
                    FROM SAVINGS_TRANSACTION
                    WHERE AccountID = ?
                ");
                $stmtMax->bind_param("i", $accountId);
                $stmtMax->execute();
                $maxRow = $stmtMax->get_result()->fetch_assoc();
                $nextTxnNo = ($maxRow["LastTxn"] ?? 0) + 1;

                $stmtUpdate = $conn->prepare("
                    UPDATE SAVINGS_ACCOUNT
                    SET Current_Balance = Current_Balance - ?
                    WHERE AccountID = ?
                ");
                $stmtUpdate->bind_param("di", $amount, $accountId);
                $stmtUpdate->execute();

                $stmtTxn = $conn->prepare("
                    INSERT INTO SAVINGS_TRANSACTION (AccountID, TXN_No, TXN_Type, Amount)
                    VALUES (?, ?, 'Withdrawal', ?)
                ");
                $stmtTxn->bind_param("iid", $accountId, $nextTxnNo, $amount);
                $stmtTxn->execute();

                $conn->commit();
                $success = "Withdrew $amount successfully (Transaction #$nextTxnNo).";
            } catch (mysqli_sql_exception $e) {
                $conn->rollback();
                $error = "Withdrawal blocked by database: " . $e->getMessage();
            }
        }
    }

    if ($success != "") {
        $stmtAccount->execute();
        $account = $stmtAccount->get_result()->fetch_assoc();
    }
}

$txnType = $_GET["txn_type"] ?? "All";
$fromDate = trim($_GET["from_date"] ?? "");
$toDate = trim($_GET["to_date"] ?? "");

if ($txnType == "Deposit") {
    $typeSql = "AND TXN_Type = 'Deposit'";
} elseif ($txnType == "Withdrawal") {
    $typeSql = "AND TXN_Type = 'Withdrawal'";
} elseif ($txnType == "Salary_Credit") {
    $typeSql = "AND TXN_Type = 'Salary_Credit'";
} elseif ($txnType == "Loan_Lock") {
    $typeSql = "AND TXN_Type = 'Loan_Lock'";
} elseif ($txnType == "Loan_Unlock") {
    $typeSql = "AND TXN_Type = 'Loan_Unlock'";
} else {
    $txnType = "All";
    $typeSql = "";
}

$lockedLoans = null;
$summary = null;
$transactions = null;

if ($account) {
    $accountId = $account["AccountID"];

    $stmtLocked = $conn->prepare("
        SELECT l.LoanID, u.FirstName, u.LastName, l.PrincipalAmount,
               ROUND(l.PrincipalAmount * 0.10, 2) AS LockedShare,
               l.LoanStatus
        FROM LOAN_GUARANTOR lg
        INNER JOIN LOAN l ON lg.LoanID = l.LoanID
        INNER JOIN USER u ON l.BeneficiaryUserID = u.UserID
        WHERE lg.Guarantor_BeneficiaryID = ?
          AND l.LoanStatus IN ('Pending', 'Disbursed', 'Defaulted')
        ORDER BY l.LoanID DESC
    ");
    $stmtLocked->bind_param("i", $userId);
    $stmtLocked->execute();
    $lockedLoans = $stmtLocked->get_result();

    $stmtSummary = $conn->prepare("
        SELECT TXN_Type, COUNT(*) AS TxnCount, ROUND(SUM(Amount), 2) AS TotalAmount
        FROM SAVINGS_TRANSACTION
        WHERE AccountID = ?
        GROUP BY TXN_Type
        ORDER BY TXN_Type ASC
    ");
    $stmtSummary->bind_param("i", $accountId);
    $stmtSummary->execute();
    $summary = $stmtSummary->get_result();

    $sqlTxns = "
        SELECT TXN_No, TXN_Type, Amount, TXN_Timestamp
        FROM SAVINGS_TRANSACTION
        WHERE AccountID = ?
          $typeSql
    ";

    if ($fromDate != "" && $toDate != "") {
        $sqlTxns = $sqlTxns . " AND DATE(TXN_Timestamp) BETWEEN ? AND ? ORDER BY TXN_No DESC";
        $stmtTxns = $conn->prepare($sqlTxns);
        $stmtTxns->bind_param("iss", $accountId, $fromDate, $toDate);
    } elseif ($fromDate != "") {
        $sqlTxns = $sqlTxns . " AND DATE(TXN_Timestamp) >= ? ORDER BY TXN_No DESC";
        $stmtTxns = $conn->prepare($sqlTxns);
        $stmtTxns->bind_param("is", $accountId, $fromDate);
    } elseif ($toDate != "") {
        $sqlTxns = $sqlTxns . " AND DATE(TXN_Timestamp) <= ? ORDER BY TXN_No DESC";
        $stmtTxns = $conn->prepare($sqlTxns);
        $stmtTxns->bind_param("is", $accountId, $toDate);
    } else {
        $sqlTxns = $sqlTxns . " ORDER BY TXN_No DESC";
        $stmtTxns = $conn->prepare($sqlTxns);
        $stmtTxns->bind_param("i", $accountId);
    }

    $stmtTxns->execute();
    $transactions = $stmtTxns->get_result();
}
render_app_start(
    "Micro-Savings & Balance Locks",
    "Manage deposits, withdrawals, and 10% co-guarantor collateral locks",
    "savings",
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

    <?php if (!$account): ?>
        <div class="bento-card">
            <p>You do not have a savings account yet.</p>
            <form method="POST">
                <input type="hidden" name="action" value="open_account">
                <button type="submit" class="btn">Open Savings Account</button>
            </form>
        </div>
    <?php else: ?>
        <section class="kpi-grid">
            <div class="kpi-card featured">
                <div class="kpi-label"><span>Total Balance</span><span class="badge badge-neutral">Acct #<?= $account["AccountID"] ?></span></div>
                <div class="kpi-value">৳<?= number_format((float)$account["Current_Balance"], 2) ?></div>
                <div class="kpi-sub">Opened <?= htmlspecialchars($account["OpenedDate"]) ?></div>
            </div>
            <div class="kpi-card">
                <div class="kpi-label"><span>Locked Collateral</span></div>
                <div class="kpi-value">৳<?= number_format((float)$account["LockedAmount"], 2) ?></div>
                <div class="kpi-sub">Co-guarantor 10% hold</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-label"><span>Available (Withdrawable)</span></div>
                <div class="kpi-value">৳<?= number_format((float)$account["Available_Balance"], 2) ?></div>
                <div class="kpi-sub">Protected by DB check constraint</div>
            </div>
        </section>

        <section class="two-col-grid">
            <div class="bento-card">
                <div class="bento-card-head"><h2>Deposit Money</h2></div>
                <form method="POST" class="form-inline">
                    <input type="hidden" name="action" value="deposit">
                    <label>Amount (৳)
                        <input type="number" name="amount" step="0.01" min="0.01" required>
                    </label>
                    <button type="submit" class="btn btn-success">Deposit</button>
                </form>
            </div>

            <div class="bento-card">
                <div class="bento-card-head">
                    <div>
                        <h2>Withdraw Money</h2>
                        <p class="bento-card-desc">Cannot exceed available balance (locked collateral stays protected).</p>
                    </div>
                </div>
                <form method="POST" class="form-inline">
                    <input type="hidden" name="action" value="withdraw">
                    <label>Amount (৳)
                        <input type="number" name="amount" step="0.01" min="0.01" required>
                    </label>
                    <button type="submit" class="btn btn-secondary">Withdraw</button>
                </form>
            </div>
        </section>

        <h2>Active Loans Locking My Savings (10% Per Co-Guaranteed Loan)</h2>
        <?php if ($lockedLoans->num_rows == 0): ?>
            <p>None of your savings are currently locked for any active or pending loan.</p>
        <?php else: ?>
            <table border="1" cellpadding="6" cellspacing="0">
                <tr>
                    <th>Loan ID</th>
                    <th>Borrower</th>
                    <th>Loan Principal</th>
                    <th>Locked Share (10%)</th>
                    <th>Loan Status</th>
                </tr>
                <?php while ($lock = $lockedLoans->fetch_assoc()): ?>
                    <tr>
                        <td><?= $lock["LoanID"] ?></td>
                        <td><?= htmlspecialchars($lock["FirstName"] . " " . $lock["LastName"]) ?></td>
                        <td><?= $lock["PrincipalAmount"] ?></td>
                        <td><?= $lock["LockedShare"] ?></td>
                        <td><?= htmlspecialchars($lock["LoanStatus"]) ?></td>
                    </tr>
                <?php endwhile; ?>
            </table>
        <?php endif; ?>

        <h2>Transaction Summary by Type</h2>
        <?php if ($summary->num_rows == 0): ?>
            <p>No savings transactions recorded yet.</p>
        <?php else: ?>
            <table border="1" cellpadding="6" cellspacing="0">
                <tr>
                    <th>Transaction Type</th>
                    <th>Count</th>
                    <th>Total Amount</th>
                </tr>
                <?php while ($s = $summary->fetch_assoc()): ?>
                    <tr>
                        <td><?= htmlspecialchars($s["TXN_Type"]) ?></td>
                        <td><?= $s["TxnCount"] ?></td>
                        <td><?= $s["TotalAmount"] ?></td>
                    </tr>
                <?php endwhile; ?>
            </table>
        <?php endif; ?>

        <h2>Transaction History</h2>
        <form method="GET">
            <label>Type:
                <select name="txn_type">
                    <option value="All" <?= $txnType == "All" ? "selected" : "" ?>>All</option>
                    <option value="Deposit" <?= $txnType == "Deposit" ? "selected" : "" ?>>Deposit</option>
                    <option value="Withdrawal" <?= $txnType == "Withdrawal" ? "selected" : "" ?>>Withdrawal</option>
                    <option value="Salary_Credit" <?= $txnType == "Salary_Credit" ? "selected" : "" ?>>Salary_Credit</option>
                    <option value="Loan_Lock" <?= $txnType == "Loan_Lock" ? "selected" : "" ?>>Loan_Lock</option>
                    <option value="Loan_Unlock" <?= $txnType == "Loan_Unlock" ? "selected" : "" ?>>Loan_Unlock</option>
                </select>
            </label>
            <label>From Date:
                <input type="date" name="from_date" value="<?= htmlspecialchars($fromDate) ?>">
            </label>
            <label>To Date:
                <input type="date" name="to_date" value="<?= htmlspecialchars($toDate) ?>">
            </label>
            <button type="submit">Filter</button>
            <a href="savings.php">Clear</a>
        </form>
        <br>

        <?php if ($transactions->num_rows == 0): ?>
            <p>No transactions match this filter.</p>
        <?php else: ?>
            <table border="1" cellpadding="6" cellspacing="0">
                <tr>
                    <th>TXN No.</th>
                    <th>Type</th>
                    <th>Amount</th>
                    <th>Timestamp</th>
                </tr>
                <?php while ($txn = $transactions->fetch_assoc()): ?>
                    <tr>
                        <td><?= $txn["TXN_No"] ?></td>
                        <td><?= htmlspecialchars($txn["TXN_Type"]) ?></td>
                        <td><?= $txn["Amount"] ?></td>
                        <td><?= htmlspecialchars($txn["TXN_Timestamp"]) ?></td>
                    </tr>
                <?php endwhile; ?>
            </table>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php render_app_end(); ?>
