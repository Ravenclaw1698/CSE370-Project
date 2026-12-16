<?php
require_once "../config/db.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "employer") {
    header("Location: ../auth/login.php");
    exit;
}

$employerId = $_SESSION["user_id"];

// Company info
$stmt = $conn->prepare("SELECT CompanyName, IndustrySector FROM EMPLOYER WHERE UserID = ?");
$stmt->bind_param("i", $employerId);
$stmt->execute();
$company = $stmt->get_result()->fetch_assoc();

// Posted jobs
$stmt2 = $conn->prepare("SELECT JobID, Title, Salary, Vacancies, HiredCount, Status FROM JOB_POSTING WHERE EmployerUserID = ?");
$stmt2->bind_param("i", $employerId);
$stmt2->execute();
$jobs = $stmt2->get_result();
?>
<!DOCTYPE html>
<html>
<head><title>Employer Dashboard</title></head>
<body>
    <h1>Welcome, <?= htmlspecialchars($_SESSION["name"]) ?> (Employer)</h1>
    <p><?= htmlspecialchars($company["CompanyName"]) ?> — <?= htmlspecialchars($company["IndustrySector"]) ?></p>
    <a href="../auth/logout.php">Logout</a>

    <h2>My Job Postings</h2>
    <table border="1" cellpadding="8">
        <tr><th>Title</th><th>Salary</th><th>Seats Filled</th><th>Status</th></tr>
        <?php while ($job = $jobs->fetch_assoc()): ?>
        <tr>
            <td><?= htmlspecialchars($job["Title"]) ?></td>
            <td><?= $job["Salary"] ?></td>
            <td><?= $job["HiredCount"] ?> / <?= $job["Vacancies"] ?></td>
            <td><?= htmlspecialchars($job["Status"]) ?></td>
        </tr>
        <?php endwhile; ?>
    </table>
</body>
</html>