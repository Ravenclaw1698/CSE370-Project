<?php
require_once "config/db.php";
$result = $conn->query("SELECT * FROM v_branch_report");
?>
<!DOCTYPE html>
<html>
<head><title>NGO Microfinance Portal</title></head>
<body>
    <h1>NGO Microfinance & Employment Portal</h1>
    <p>
        <?php if (isset($_SESSION["user_id"])): ?>
            Logged in as <b><?= htmlspecialchars($_SESSION["name"]) ?></b> |
            <a href="<?= htmlspecialchars($_SESSION["role"]) ?>/dashboard.php">Go to My Dashboard</a> |
            <a href="auth/logout.php">Logout</a>
        <?php else: ?>
            <a href="auth/login.php">Login</a> |
            <a href="auth/register.php">Register</a>
        <?php endif; ?>
    </p>
    <h2>Live Branch Summary</h2>
    <table border="1" cellpadding="8">
        <tr>
            <th>Branch</th><th>District</th><th>Available Fund</th>
            <th>Active Loans</th><th>Hired Beneficiaries</th>
        </tr>
        <?php while ($row = $result->fetch_assoc()): ?>
        <tr>
            <td><?= htmlspecialchars($row['Branch_Name']) ?></td>
            <td><?= htmlspecialchars($row['District']) ?></td>
            <td><?= $row['AvailableFund'] ?></td>
            <td><?= $row['ActiveLoans'] ?></td>
            <td><?= $row['HiredBeneficiaries'] ?></td>
        </tr>
        <?php endwhile; ?>
    </table>
</body>
</html>