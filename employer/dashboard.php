<?php
require_once "../includes/auth_check.php";
require_once "../includes/layout.php";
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
$jobRows = $jobs->fetch_all(MYSQLI_ASSOC);
$openJobsCount = 0;
$totalHired    = 0;
$totalSeats    = 0;
foreach ($jobRows as $jr) {
    if ($jr["Status"] === "Open") $openJobsCount++;
    $totalHired += (int)$jr["HiredCount"];
    $totalSeats += (int)$jr["Vacancies"];
}
$fillPct = $totalSeats > 0 ? round(($totalHired / $totalSeats) * 100, 1) : 0;

render_app_start(
    "Employer Overview",
    $company["CompanyName"] . " · " . $company["IndustrySector"],
    "dashboard",
    $conn
);
?>
    <section class="kpi-grid">
        <div class="kpi-card featured">
            <div class="kpi-label"><span>Hiring Fill Rate</span></div>
            <div class="kpi-value"><?= $fillPct ?>%</div>
            <div class="progress-track">
                <div class="progress-fill" style="width:<?= min(100, max(0, $fillPct)) ?>%;"></div>
            </div>
            <div class="kpi-sub"><?= $totalHired ?> of <?= $totalSeats ?> total vacancies filled</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label"><span>Open Job Postings</span></div>
            <div class="kpi-value"><?= $openJobsCount ?></div>
            <div class="kpi-sub"><?= count($jobRows) ?> total posted roles</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label"><span>Hired Beneficiaries</span></div>
            <div class="kpi-value"><?= $totalHired ?></div>
            <div class="kpi-sub"><?= htmlspecialchars($company["Company_Address"]) ?></div>
        </div>
    </section>

    <section class="bento-card">
        <div class="bento-card-head">
            <div>
                <h2>My Job Postings</h2>
                <p class="bento-card-desc">Postings automatically close as soon as hired seats reach vacancies.</p>
            </div>
            <div style="display:flex;gap:8px;">
                <a href="jobs.php" class="btn btn-sm">+ Post New Job</a>
                <a href="payroll.php" class="btn btn-secondary btn-sm">Run Payroll</a>
            </div>
        </div>

        <?php if (empty($jobRows)): ?>
            <div class="empty-state">You have not posted any jobs yet. <a href="jobs.php">Post your first job</a>.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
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
                    <?php foreach ($jobRows as $job): ?>
                    <tr>
                        <td class="tabular">#<?= (int)$job["JobID"] ?></td>
                        <td><strong><?= htmlspecialchars($job["Title"]) ?></strong></td>
                        <td><?= htmlspecialchars($job["Location"]) ?></td>
                        <td class="tabular">৳<?= number_format((float)$job["Salary"], 2) ?></td>
                        <td class="tabular"><?= (int)$job["HiredCount"] ?> / <?= (int)$job["Vacancies"] ?></td>
                        <td><b><?= htmlspecialchars($job["Status"]) ?></b></td>
                        <td class="tabular"><?= htmlspecialchars($job["PostedDate"]) ?></td>
                        <td><a href="applicants.php?job_id=<?= (int)$job["JobID"] ?>" class="btn btn-secondary btn-sm">View Applicants</a></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php render_app_end(); ?>
