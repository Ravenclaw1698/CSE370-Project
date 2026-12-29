<?php
require_once "../config/db.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "beneficiary") {
    header("Location: ../auth/login.php");
    exit;
}

$userId = $_SESSION["user_id"];

// KYC status
$stmt = $conn->prepare("SELECT NID, KYC_Status FROM BENEFICIARY WHERE UserID = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc();

// Savings summary (from your SQL View)
$stmt2 = $conn->prepare("SELECT Current_Balance, LockedAmount, Available_Balance FROM v_savings_overview WHERE BeneficiaryUserID = ?");
$stmt2->bind_param("i", $userId);
$stmt2->execute();
$savings = $stmt2->get_result()->fetch_assoc();

// Skill-matched open jobs (from your SQL View)
$stmt3 = $conn->prepare("SELECT Title, CompanyName, Salary, Location, OpenSeats FROM v_skill_matched_jobs WHERE BeneficiaryUserID = ?");
$stmt3->bind_param("i", $userId);
$stmt3->execute();
$jobs = $stmt3->get_result();
?>
<!DOCTYPE html>
<html>
<head><title>Beneficiary Dashboard</title></head>
<body>
    <h1>Welcome, <?= htmlspecialchars($_SESSION["name"]) ?> (Beneficiary)</h1>
    <p>NID: <?= htmlspecialchars($profile["NID"]) ?> | KYC Status: <b><?= htmlspecialchars($profile["KYC_Status"]) ?></b></p>

    <!-- NEW: Link to My Skills page -->
    <a href="skills.php">Manage My Skills</a> |
    <a href="../auth/logout.php">Logout</a>
    <p>
        <a href="loans.php">My Lending Group, Loans &amp; Co-Guarantors</a> |
        <a href="savings.php">My Savings &amp; Balance Locks</a> |
        <a href="jobs.php">Browse &amp; Apply for Jobs</a> |
        <a href="payroll.php">My Salary &amp; Payroll History</a>
    </p>


    <h2>My Savings</h2>
    <ul>
        <li>Total Balance: <?= $savings["Current_Balance"] ?? 0 ?></li>
        <li>Locked (Guarantor): <?= $savings["LockedAmount"] ?? 0 ?></li>
        <li>Available Balance: <?= $savings["Available_Balance"] ?? 0 ?></li>
    </ul>

    <h2>Jobs Matched to My Verified Skills</h2>
    <ul>
        <?php while ($job = $jobs->fetch_assoc()): ?>
            <li>
                <b><?= htmlspecialchars($job["Title"]) ?></b> at <?= htmlspecialchars($job["CompanyName"]) ?>
                — Salary: <?= $job["Salary"] ?> | Open Seats: <?= $job["OpenSeats"] ?>
            </li>
        <?php endwhile; ?>
    </ul>
</body>
</html>