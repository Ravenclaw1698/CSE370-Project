<?php
require_once "../includes/auth_check.php";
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
?>
<!DOCTYPE html>
<html>
<head><title>Branch Expenses</title></head>
<body>
    <h1><?= htmlspecialchars($branch["Branch_Name"]) ?> — Expenses</h1>
    <p>Current Available Fund: <b><?= number_format((float)$branch["AvailableFund"], 2) ?></b></p>
    <a href="dashboard.php">← Back to Dashboard</a> |
    <a href="reports.php">View Reports</a> |
    <a href="../auth/logout.php">Logout</a>

    <?php if ($error): ?><p style="color:red;"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <?php if ($success): ?><p style="color:green;"><?= htmlspecialchars($success) ?></p><?php endif; ?>

    <h2>Record New Expense</h2>
    <form method="POST">
        Category:
        <select name="category" required>
            <option value="Office Rent">Office Rent</option>
            <option value="Field Transport">Field Transport</option>
            <option value="Utilities">Utilities</option>
            <option value="Training & Supplies">Training &amp; Supplies</option>
            <option value="Other">Other</option>
        </select><br><br>
        Amount: <input type="number" step="0.01" min="0.01" name="amount" required><br><br>
        Date: <input type="date" name="expense_date" value="<?= date('Y-m-d') ?>" required><br><br>
        Description: <input type="text" name="description" placeholder="Optional note"><br><br>
        <button type="submit">Record Expense</button>
    </form>

    <h2>Spending by Category</h2>
    <table border="1" cellpadding="8">
        <tr><th>Category</th><th>Entries</th><th>Total Spent</th></tr>
        <?php while ($row = $byCategory->fetch_assoc()): ?>
        <tr>
            <td><?= htmlspecialchars($row["Category"]) ?></td>
            <td><?= $row["Entries"] ?></td>
            <td><?= number_format((float)$row["TotalSpent"], 2) ?></td>
        </tr>
        <?php endwhile; ?>
    </table>

    <h2>Expense Ledger</h2>
    <table border="1" cellpadding="8">
        <tr><th>Date</th><th>Category</th><th>Amount</th><th>Description</th></tr>
        <?php while ($row = $expenses->fetch_assoc()): ?>
        <tr>
            <td><?= htmlspecialchars($row["ExpenseDate"]) ?></td>
            <td><?= htmlspecialchars($row["Category"]) ?></td>
            <td><?= number_format((float)$row["Amount"], 2) ?></td>
            <td><?= htmlspecialchars($row["Description"] ?? "—") ?></td>
        </tr>
        <?php endwhile; ?>
    </table>
</body>
</html>