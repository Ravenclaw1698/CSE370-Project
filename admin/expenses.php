<?php
require_once "../includes/auth_check.php";
require_once "../includes/layout.php";
requireRole("admin");

$adminId = $_SESSION["user_id"];
$error   = "";
$success = "";

// Find this admin's branch
$stmt = $conn->prepare("
    SELECT ba.BranchID, b.Branch_Name, b.AvailableFund
    FROM BRANCH_ADMIN ba
    JOIN BRANCH b ON ba.BranchID = b.BranchID
    WHERE ba.UserID = ?
");
$stmt->bind_param("i", $adminId);
$stmt->execute();
$branch   = $stmt->get_result()->fetch_assoc();
$branchId = (int)$branch["BranchID"];

// Handle "Record Expense" form (Transaction: deduct fund + insert expense)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["category"], $_POST["amount"], $_POST["expense_date"])) {
    $category    = trim($_POST["category"]);
    $amount      = (float)$_POST["amount"];
    $expenseDate = $_POST["expense_date"];
    $description = trim($_POST["description"] ?? "");

    if ($amount <= 0) {
        $error = "Expense amount must be greater than 0.";
    } else {
        try {
            $conn->begin_transaction();

            // 1. Deduct from BRANCH.AvailableFund ONLY if enough cash exists
            $deduct = $conn->prepare("
                UPDATE BRANCH
                SET AvailableFund = AvailableFund - ?
                WHERE BranchID = ? AND AvailableFund >= ?
            ");
            $deduct->bind_param("did", $amount, $branchId, $amount);
            $deduct->execute();

            if ($deduct->affected_rows === 0) {
                throw new Exception("Insufficient branch available fund for this expense.");
            }

            // 2. Insert into BRANCH_EXPENSE
            $ins = $conn->prepare("
                INSERT INTO BRANCH_EXPENSE (BranchID, RecordedBy_AdminID, Category, Amount, ExpenseDate, Description)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $ins->bind_param("iisdss", $branchId, $adminId, $category, $amount, $expenseDate, $description);
            $ins->execute();

            $conn->commit();
            header("Location: expenses.php?saved=1");
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
    }
}

if (isset($_GET["saved"])) {
    $success = "Expense recorded and deducted from branch cash balance!";
}

// Summary grouped by Category (GROUP BY + SUM + COUNT)
$stmtCat = $conn->prepare("
    SELECT Category, COUNT(*) AS Entries, SUM(Amount) AS TotalSpent
    FROM BRANCH_EXPENSE
    WHERE BranchID = ?
    GROUP BY Category
    ORDER BY TotalSpent DESC
");
$stmtCat->bind_param("i", $branchId);
$stmtCat->execute();
$byCategory = $stmtCat->get_result();

// Full Expense Ledger
$stmtList = $conn->prepare("
    SELECT ExpenseDate, Category, Amount, Description
    FROM BRANCH_EXPENSE
    WHERE BranchID = ?
    ORDER BY ExpenseDate DESC, ExpenseID DESC
");
$stmtList->bind_param("i", $branchId);
$stmtList->execute();
$expenses = $stmtList->get_result();
render_app_start(
    "Branch Expenses",
    $branch["Branch_Name"] . " · Cash balance: ৳" . number_format((float)$branch["AvailableFund"], 2),
    "expenses",
    $conn
);
?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

    <section class="two-col-grid">
        <div class="bento-card">
            <div class="bento-card-head">
                <div>
                    <h2>Record New Expense</h2>
                    <p class="bento-card-desc">Atomically deducts from branch cash and logs into <code>BRANCH_EXPENSE</code>.</p>
                </div>
            </div>
            <form method="POST" class="form-stack">
                <div class="field">
                    <label>Category</label>
                    <select name="category" required>
                        <option value="Office Rent">Office Rent</option>
                        <option value="Field Transport">Field Transport</option>
                        <option value="Utilities">Utilities</option>
                        <option value="Training & Supplies">Training &amp; Supplies</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="field-row">
                    <div class="field">
                        <label>Amount (৳)</label>
                        <input type="number" step="0.01" min="0.01" name="amount" required>
                    </div>
                    <div class="field">
                        <label>Date</label>
                        <input type="date" name="expense_date" value="<?= date('Y-m-d') ?>" required>
                    </div>
                </div>
                <div class="field">
                    <label>Description</label>
                    <input type="text" name="description" placeholder="Optional note">
                </div>
                <button type="submit" class="btn">Record Expense</button>
            </form>
        </div>

        <div class="bento-card">
            <div class="bento-card-head">
                <div>
                    <h2>Spending by Category</h2>
                    <p class="bento-card-desc">Aggregated branch spend (<code>GROUP BY Category</code>).</p>
                </div>
            </div>
            <div class="table-wrap">
                <table>
                    <tr><th>Category</th><th>Entries</th><th>Total Spent</th></tr>
                    <?php while ($row = $byCategory->fetch_assoc()): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($row["Category"]) ?></strong></td>
                        <td><?= $row["Entries"] ?></td>
                        <td class="tabular">৳<?= number_format((float)$row["TotalSpent"], 2) ?></td>
                    </tr>
                    <?php endwhile; ?>
                </table>
            </div>
        </div>
    </section>

    <section class="bento-card">
        <div class="bento-card-head">
            <div>
                <h2>Expense Ledger</h2>
                <p class="bento-card-desc">Complete history of recorded disbursements for <?= htmlspecialchars($branch["Branch_Name"]) ?>.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <tr><th>Date</th><th>Category</th><th>Amount</th><th>Description</th></tr>
                <?php while ($row = $expenses->fetch_assoc()): ?>
                <tr>
                    <td class="tabular"><?= htmlspecialchars($row["ExpenseDate"]) ?></td>
                    <td><span class="badge badge-neutral"><?= htmlspecialchars($row["Category"]) ?></span></td>
                    <td class="tabular"><strong>৳<?= number_format((float)$row["Amount"], 2) ?></strong></td>
                    <td><?= htmlspecialchars($row["Description"] ?? "—") ?></td>
                </tr>
                <?php endwhile; ?>
            </table>
        </div>
    </section>
<?php render_app_end(); ?>