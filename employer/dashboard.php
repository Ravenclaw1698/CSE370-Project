<?php
require_once "../includes/auth_check.php";
requireRole("employer");

$employerId = (int)$_SESSION["user_id"];

// Load employer company info
$stmt = $conn->prepare("
    SELECT CompanyName, IndustrySector, Company_Address
    FROM EMPLOYER
    WHERE UserID = ?
");
$stmt->bind_param("i", $employerId);
$stmt->execute();
$company = $stmt->get_result()->fetch_assoc();

// Load jobs posted by this employer
$stmt2 = $conn->prepare("
    SELECT JobID, Title, Location, Salary, Vacancies, HiredCount, Status, PostedDate
    FROM JOB_POSTING
    WHERE EmployerUserID = ?
    ORDER BY JobID DESC
");
$stmt2->bind_param("i", $employerId);
$stmt2->execute();
$jobs = $stmt2->get_result();
?>
<!DOCTYPE html>
<html>
<head><title>Employer Dashboard</title></head>
<body>
    <h1>Welcome, <?= htmlspecialchars($_SESSION["name"]) ?> (Employer)</h1>
    <p>
        <b><?= htmlspecialchars($company["CompanyName"]) ?></b>
        — <?= htmlspecialchars($company["IndustrySector"]) ?>
        (<?= htmlspecialchars($company["Company_Address"]) ?>)
    </p>

    <p>
        <a href="jobs.php">Post &amp; Manage Jobs</a> |
        <a href="applicants.php">Applicants &amp; Interviews</a> |
        <a href="payroll.php">Monthly Payroll</a> |
        <a href="../auth/logout.php">Logout</a>
    </p>

    <h2>My Job Postings</h2>
    <?php if ($jobs->num_rows === 0): ?>
        <p>You have not posted any jobs yet. <a href="jobs.php">Post your first job</a>.</p>
    <?php else: ?>
        <table border="1" cellpadding="8">
            <tr>
                <th>Job ID</th>
                <th>Title</th>
                <th>Location</th>
                <th>Salary</th>
                <th>Seats Filled</th>
                <th>Status</th>
                <th>Posted Date</th>
                <th>Applicants</th>
            </tr>
            <?php while ($job = $jobs->fetch_assoc()): ?>
            <tr>
                <td><?= (int)$job["JobID"] ?></td>
                <td><?= htmlspecialchars($job["Title"]) ?></td>
                <td><?= htmlspecialchars($job["Location"]) ?></td>
                <td><?= number_format((float)$job["Salary"], 2) ?></td>
                <td><?= (int)$job["HiredCount"] ?> / <?= (int)$job["Vacancies"] ?></td>
                <td><b><?= htmlspecialchars($job["Status"]) ?></b></td>
                <td><?= htmlspecialchars($job["PostedDate"]) ?></td>
                <td><a href="applicants.php?job_id=<?= (int)$job["JobID"] ?>">View Applicants</a></td>
            </tr>
            <?php endwhile; ?>
        </table>
    <?php endif; ?>
</body>
</html>
