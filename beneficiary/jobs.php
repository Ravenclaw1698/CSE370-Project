<?php
require_once "../includes/auth_check.php";
requireRole("beneficiary");

$userId  = (int)$_SESSION["user_id"];
$error   = "";
$success = "";

// 1. Load beneficiary's KYC status
$stmtProfile = $conn->prepare("SELECT KYC_Status FROM BENEFICIARY WHERE UserID = ?");
$stmtProfile->bind_param("i", $userId);
$stmtProfile->execute();
$profile = $stmtProfile->get_result()->fetch_assoc();

if (!$profile) {
    die("Beneficiary profile not found.");
}

// 2. Handle "Apply for Job" form submission
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "apply_job") {
    $jobId = (int)($_POST["job_id"] ?? 0);

    if ($jobId <= 0) {
        $error = "Please select a valid job.";
    } else {
        // If KYC is Verified, confirm the beneficiary meets all required verified skills in v_skill_matched_jobs
        $canSubmit = true;
        if ($profile["KYC_Status"] === "Verified") {
            $stmtMatch = $conn->prepare("
                SELECT JobID
                FROM v_skill_matched_jobs
                WHERE BeneficiaryUserID = ? AND JobID = ?
            ");
            $stmtMatch->bind_param("ii", $userId, $jobId);
            $stmtMatch->execute();

            if ($stmtMatch->get_result()->num_rows === 0) {
                $canSubmit = false;
                $error = "You do not meet the verified skill requirements for this job, or it is no longer open.";
            }
        }

        if ($canSubmit) {
            try {
                // MySQL trigger trg_check_kyc_before_application also enforces Verified KYC & open seats
                $stmtApply = $conn->prepare("
                    INSERT INTO APPLICATION (BeneficiaryUserID, JobID, AppliedDate, StageStatus)
                    VALUES (?, ?, CURDATE(), 'Applied')
                ");
                $stmtApply->bind_param("ii", $userId, $jobId);
                if (!$stmtApply->execute()) {
                    throw new mysqli_sql_exception($stmtApply->error, $stmtApply->errno);
                }

                header("Location: jobs.php?msg=applied");
                exit;
            } catch (mysqli_sql_exception $e) {
                // Error 1062 = duplicate composite PK (BeneficiaryUserID, JobID)
                $error = ($e->getCode() === 1062)
                    ? "You have already applied for this job."
                    : "Application rejected: " . $e->getMessage();
            }
        }
    }
}

if (($_GET["msg"] ?? "") === "applied") {
    $success = "Application submitted! You can track your interview status below.";
}

// 3. Load open jobs matched to this beneficiary's verified skills (using SQL View v_skill_matched_jobs)
$stmtMatched = $conn->prepare("
    SELECT v.JobID,
           v.Title,
           v.CompanyName,
           v.Salary,
           v.Location,
           v.OpenSeats,
           a.StageStatus AS AppliedStage,
           GROUP_CONCAT(
               CONCAT(s.SkillName, ' (', js.Min_Proficiency, ')')
               ORDER BY s.SkillName
               SEPARATOR ', '
           ) AS RequiredSkills
    FROM v_skill_matched_jobs v
    LEFT JOIN APPLICATION a
        ON a.BeneficiaryUserID = v.BeneficiaryUserID AND a.JobID = v.JobID
    LEFT JOIN JOB_SKILL js ON v.JobID = js.JobID
    LEFT JOIN SKILL s ON js.SkillID = s.SkillID
    WHERE v.BeneficiaryUserID = ?
    GROUP BY v.JobID, v.Title, v.CompanyName, v.Salary, v.Location, v.OpenSeats, a.StageStatus
    ORDER BY v.JobID DESC
");
$stmtMatched->bind_param("i", $userId);
$stmtMatched->execute();
$matchedJobs = $stmtMatched->get_result();

// 4. Load all applications submitted by this beneficiary (Feature #8 status tracker)
$stmtApps = $conn->prepare("
    SELECT jp.JobID,
           jp.Title,
           e.CompanyName,
           jp.Location,
           jp.Salary,
           a.AppliedDate,
           a.StageStatus,
           a.Interview_Time,
           a.Interview_Score
    FROM APPLICATION a
    JOIN JOB_POSTING jp ON a.JobID = jp.JobID
    JOIN EMPLOYER e ON jp.EmployerUserID = e.UserID
    WHERE a.BeneficiaryUserID = ?
    ORDER BY a.AppliedDate DESC, a.JobID DESC
");
$stmtApps->bind_param("i", $userId);
$stmtApps->execute();
$myApplications = $stmtApps->get_result();
?>
<!DOCTYPE html>
<html>
<head><title>Skill-Matched Jobs &amp; Applications</title></head>
<body>
    <h1>Skill-Matched Jobs &amp; My Applications</h1>
    <p>
        Logged in as: <b><?= htmlspecialchars($_SESSION["name"]) ?></b>
        | KYC Status: <b><?= htmlspecialchars($profile["KYC_Status"]) ?></b>
    </p>
    <p>
        <a href="dashboard.php">&larr; Back to Dashboard</a> |
        <a href="skills.php">Manage My Skills</a> |
        <a href="payroll.php">My Salary &amp; Payroll</a> |
        <a href="../auth/logout.php">Logout</a>
    </p>

    <?php if ($profile["KYC_Status"] !== "Verified"): ?>
        <p style="color: red;">
            <b>Notice:</b> Your NID/KYC status is <b><?= htmlspecialchars($profile["KYC_Status"]) ?></b>.
            A Field Officer must verify your NID before you can see or apply for skill-matched jobs.
        </p>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <p style="color: red;"><b><?= htmlspecialchars($error) ?></b></p>
    <?php endif; ?>
    <?php if ($success !== ""): ?>
        <p style="color: green;"><b><?= htmlspecialchars($success) ?></b></p>
    <?php endif; ?>

    <h2>Open Jobs Matched to My Verified Skills</h2>
    <?php if ($matchedJobs->num_rows === 0): ?>
        <p>
            No matching open jobs right now.
            Make sure your NID is Verified and add/verify your skills on the
            <a href="skills.php">My Skills</a> page.
        </p>
    <?php else: ?>
        <table border="1" cellpadding="8">
            <tr>
                <th>Job Title</th>
                <th>Company</th>
                <th>Location</th>
                <th>Salary</th>
                <th>Open Seats</th>
                <th>Required Skills</th>
                <th>Action</th>
            </tr>
            <?php while ($job = $matchedJobs->fetch_assoc()): ?>
            <tr>
                <td><b><?= htmlspecialchars($job["Title"]) ?></b></td>
                <td><?= htmlspecialchars($job["CompanyName"]) ?></td>
                <td><?= htmlspecialchars($job["Location"]) ?></td>
                <td><?= number_format((float)$job["Salary"], 2) ?></td>
                <td><?= (int)$job["OpenSeats"] ?></td>
                <td><?= htmlspecialchars($job["RequiredSkills"] ?? "None specified") ?></td>
                <td>
                    <?php if (!empty($job["AppliedStage"])): ?>
                        <i>Already Applied (<?= htmlspecialchars($job["AppliedStage"]) ?>)</i>
                    <?php else: ?>
                        <form method="POST" style="margin: 0;">
                            <input type="hidden" name="action" value="apply_job">
                            <input type="hidden" name="job_id" value="<?= (int)$job["JobID"] ?>">
                            <button type="submit">Apply Now</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endwhile; ?>
        </table>
    <?php endif; ?>

    <h2>My Job Applications &amp; Interview Status</h2>
    <?php if ($myApplications->num_rows === 0): ?>
        <p>You have not applied to any jobs yet.</p>
    <?php else: ?>
        <table border="1" cellpadding="8">
            <tr>
                <th>Job Title</th>
                <th>Company</th>
                <th>Location</th>
                <th>Salary</th>
                <th>Applied Date</th>
                <th>Stage</th>
                <th>Interview Time</th>
                <th>Interview Score</th>
            </tr>
            <?php while ($app = $myApplications->fetch_assoc()): ?>
            <tr>
                <td><?= htmlspecialchars($app["Title"]) ?></td>
                <td><?= htmlspecialchars($app["CompanyName"]) ?></td>
                <td><?= htmlspecialchars($app["Location"]) ?></td>
                <td><?= number_format((float)$app["Salary"], 2) ?></td>
                <td><?= htmlspecialchars($app["AppliedDate"]) ?></td>
                <td><b><?= htmlspecialchars($app["StageStatus"]) ?></b></td>
                <td><?= htmlspecialchars($app["Interview_Time"] ?? "—") ?></td>
                <td><?= $app["Interview_Score"] !== null ? number_format((float)$app["Interview_Score"], 2) : "—" ?></td>
            </tr>
            <?php endwhile; ?>
        </table>
    <?php endif; ?>
</body>
</html>
