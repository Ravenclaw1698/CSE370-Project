<?php
require_once "../includes/auth_check.php";
requireRole("employer");

$employerId    = (int)$_SESSION["user_id"];
$filterJobId   = isset($_GET["job_id"]) ? (int)$_GET["job_id"] : 0;
$error         = "";
$success       = "";
$allowedStages = ["Applied", "Shortlisted", "Interviewed", "Hired", "Rejected"];

// 1. Handle stage / interview update submission
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "update_application") {
    $jobId             = (int)($_POST["job_id"] ?? 0);
    $beneficiaryId     = (int)($_POST["beneficiary_id"] ?? 0);
    $newStage          = $_POST["stage_status"] ?? "";
    $interviewTimeRaw  = trim($_POST["interview_time"] ?? "");
    $interviewScoreRaw = trim($_POST["interview_score"] ?? "");
    $redirectJobId     = (int)($_POST["filter_job_id"] ?? 0);

    if ($redirectJobId > 0) {
        $filterJobId = $redirectJobId;
    }

    if (!in_array($newStage, $allowedStages, true)) {
        $error = "Invalid application stage selected.";
    } else {
        // Ownership & current status check
        $stmtCheck = $conn->prepare("
            SELECT a.StageStatus, jp.Status AS JobStatus, jp.HiredCount, jp.Vacancies
            FROM APPLICATION a
            JOIN JOB_POSTING jp ON a.JobID = jp.JobID
            WHERE a.JobID = ? AND a.BeneficiaryUserID = ? AND jp.EmployerUserID = ?
        ");
        $stmtCheck->bind_param("iii", $jobId, $beneficiaryId, $employerId);
        $stmtCheck->execute();
        $current = $stmtCheck->get_result()->fetch_assoc();

        if (!$current) {
            $error = "Application not found or does not belong to your job postings.";
        } elseif ($current["StageStatus"] === "Hired" || $current["StageStatus"] === "Rejected") {
            // Once Hired or Rejected, lock the row so HiredCount stays accurate with the MySQL trigger
            $error = "This application is already finalized (" . $current["StageStatus"] . ") and cannot be changed.";
        } elseif ($newStage === "Hired" && ($current["JobStatus"] !== "Open" || (int)$current["HiredCount"] >= (int)$current["Vacancies"])) {
            $error = "Cannot hire this applicant because the job is closed or all seats are filled.";
        } else {
            // Parse optional interview time (HTML datetime-local gives YYYY-MM-DDTHH:MM)
            $interviewTime = null;
            if ($interviewTimeRaw !== "") {
                if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/', $interviewTimeRaw)) {
                    $interviewTime = str_replace("T", " ", $interviewTimeRaw);
                    if (strlen($interviewTime) === 16) {
                        $interviewTime .= ":00";
                    }
                } else {
                    $error = "Please enter a valid interview date and time.";
                }
            }

            // Parse optional interview score (0 to 100)
            $interviewScoreStr = null;
            if ($error === "" && $interviewScoreRaw !== "") {
                if (!is_numeric($interviewScoreRaw) || (float)$interviewScoreRaw < 0 || (float)$interviewScoreRaw > 100) {
                    $error = "Interview score must be a number between 0 and 100.";
                } else {
                    $interviewScoreStr = number_format((float)$interviewScoreRaw, 2, ".", "");
                }
            }

            if ($error === "") {
                try {
                    // When StageStatus becomes 'Hired', MySQL trigger trg_auto_close_job_on_hire
                    // automatically increments HiredCount and closes the job if all seats are filled.
                    $stmtUpd = $conn->prepare("
                        UPDATE APPLICATION
                        SET StageStatus = ?,
                            Interview_Time = ?,
                            Interview_Score = ?
                        WHERE BeneficiaryUserID = ? AND JobID = ?
                    ");
                    $stmtUpd->bind_param("sssii", $newStage, $interviewTime, $interviewScoreStr, $beneficiaryId, $jobId);
                    if (!$stmtUpd->execute()) {
                        throw new mysqli_sql_exception($stmtUpd->error, $stmtUpd->errno);
                    }

                    $msgCode = "updated";
                    if ($newStage === "Hired") {
                        $willClose = ((int)$current["HiredCount"] + 1) >= (int)$current["Vacancies"];
                        $msgCode   = $willClose ? "hired_closed" : "hired";
                    }

                    $redirectUrl = "applicants.php?msg=" . $msgCode;
                    if ($redirectJobId > 0) {
                        $redirectUrl .= "&job_id=" . $redirectJobId;
                    }
                    header("Location: " . $redirectUrl);
                    exit;
                } catch (mysqli_sql_exception $e) {
                    $error = "Update rejected by database: " . $e->getMessage();
                }
            }
        }
    }
}

// Show confirmation message after redirect
$msg = $_GET["msg"] ?? "";
if ($msg === "updated") {
    $success = "Applicant stage / interview details updated!";
} elseif ($msg === "hired") {
    $success = "Applicant hired! Seat count incremented automatically. You can now run payroll for them.";
} elseif ($msg === "hired_closed") {
    $success = "Applicant hired! All seats are now filled, so the job posting has automatically closed.";
}

// 2. Load this employer's jobs for the filter dropdown
$stmtMyJobs = $conn->prepare("
    SELECT JobID, Title, HiredCount, Vacancies, Status
    FROM JOB_POSTING
    WHERE EmployerUserID = ?
    ORDER BY JobID DESC
");
$stmtMyJobs->bind_param("i", $employerId);
$stmtMyJobs->execute();
$myJobs = $stmtMyJobs->get_result();

// 3. Load applicants (optionally filtered by a single job)
$sqlApps = "
    SELECT a.JobID,
           a.BeneficiaryUserID,
           a.AppliedDate,
           a.StageStatus,
           a.Interview_Time,
           a.Interview_Score,
           jp.Title AS JobTitle,
           jp.HiredCount,
           jp.Vacancies,
           jp.Status AS JobStatus,
           CONCAT(u.FirstName, ' ', u.LastName) AS ApplicantName,
           u.Email AS ApplicantEmail,
           GROUP_CONCAT(
               CONCAT(s.SkillName, ' (', bs.Proficiency_Level, ')')
               ORDER BY s.SkillName
               SEPARATOR ', '
           ) AS VerifiedSkills
    FROM APPLICATION a
    JOIN JOB_POSTING jp ON a.JobID = jp.JobID
    JOIN `USER` u ON a.BeneficiaryUserID = u.UserID
    LEFT JOIN BENEFICIARY_SKILL bs
        ON bs.BeneficiaryUserID = a.BeneficiaryUserID
       AND bs.VerificationStatus = 'Verified'
    LEFT JOIN SKILL s ON bs.SkillID = s.SkillID
    WHERE jp.EmployerUserID = ?
";

if ($filterJobId > 0) {
    $sqlApps .= " AND a.JobID = ? ";
}

$sqlApps .= "
    GROUP BY a.JobID, a.BeneficiaryUserID, a.AppliedDate, a.StageStatus,
             a.Interview_Time, a.Interview_Score, jp.Title, jp.HiredCount,
             jp.Vacancies, jp.Status, u.FirstName, u.LastName, u.Email
    ORDER BY a.AppliedDate DESC, a.JobID DESC
";

$stmtApps = $conn->prepare($sqlApps);
if ($filterJobId > 0) {
    $stmtApps->bind_param("ii", $employerId, $filterJobId);
} else {
    $stmtApps->bind_param("i", $employerId);
}
$stmtApps->execute();
$applicants = $stmtApps->get_result();
?>
<!DOCTYPE html>
<html>
<head><title>Applicants &amp; Interview Pipeline</title></head>
<body>
    <h1>Applicants &amp; Interview Pipeline</h1>
    <p>
        <a href="dashboard.php">&larr; Back to Dashboard</a> |
        <a href="jobs.php">Post &amp; Manage Jobs</a> |
        <a href="payroll.php">Monthly Payroll</a> |
        <a href="../auth/logout.php">Logout</a>
    </p>

    <?php if ($error !== ""): ?>
        <p style="color: red;"><b><?= htmlspecialchars($error) ?></b></p>
    <?php endif; ?>
    <?php if ($success !== ""): ?>
        <p style="color: green;"><b><?= htmlspecialchars($success) ?></b></p>
    <?php endif; ?>

    <!-- Filter applicants by job -->
    <form method="GET" style="margin-bottom: 16px;">
        <label>Filter by Job:
            <select name="job_id">
                <option value="0">-- All My Jobs --</option>
                <?php while ($j = $myJobs->fetch_assoc()): ?>
                    <option value="<?= (int)$j["JobID"] ?>" <?= ($filterJobId === (int)$j["JobID"]) ? "selected" : "" ?>>
                        <?= htmlspecialchars($j["Title"]) ?>
                        (Seats: <?= (int)$j["HiredCount"] ?>/<?= (int)$j["Vacancies"] ?>, <?= htmlspecialchars($j["Status"]) ?>)
                    </option>
                <?php endwhile; ?>
            </select>
        </label>
        <button type="submit">Filter</button>
    </form>

    <?php if ($applicants->num_rows === 0): ?>
        <p>No applicants found for the selected job.</p>
    <?php else: ?>
        <table border="1" cellpadding="8">
            <tr>
                <th>Job &amp; Seats</th>
                <th>Applicant</th>
                <th>Verified Skills</th>
                <th>Applied Date</th>
                <th>Current Stage</th>
                <th>Update Stage / Interview</th>
            </tr>
            <?php while ($row = $applicants->fetch_assoc()): ?>
                <?php
                    $isFinalized = ($row["StageStatus"] === "Hired" || $row["StageStatus"] === "Rejected");
                    $dtValue     = "";
                    if (!empty($row["Interview_Time"])) {
                        // Convert "YYYY-MM-DD HH:MM:SS" to "YYYY-MM-DDTHH:MM" for datetime-local input
                        $dtValue = substr(str_replace(" ", "T", $row["Interview_Time"]), 0, 16);
                    }
                ?>
                <tr>
                    <td>
                        <b><?= htmlspecialchars($row["JobTitle"]) ?></b><br>
                        Seats: <?= (int)$row["HiredCount"] ?> / <?= (int)$row["Vacancies"] ?>
                        (<b><?= htmlspecialchars($row["JobStatus"]) ?></b>)
                    </td>
                    <td>
                        <b><?= htmlspecialchars($row["ApplicantName"]) ?></b><br>
                        <small><?= htmlspecialchars($row["ApplicantEmail"]) ?></small>
                    </td>
                    <td><?= htmlspecialchars($row["VerifiedSkills"] ?? "None") ?></td>
                    <td><?= htmlspecialchars($row["AppliedDate"]) ?></td>
                    <td>
                        <b><?= htmlspecialchars($row["StageStatus"]) ?></b><br>
                        <small>Time: <?= htmlspecialchars($row["Interview_Time"] ?? "—") ?></small><br>
                        <small>Score: <?= $row["Interview_Score"] !== null ? number_format((float)$row["Interview_Score"], 2) : "—" ?></small>
                    </td>
                    <td>
                        <?php if ($isFinalized): ?>
                            <i>Finalized (<?= htmlspecialchars($row["StageStatus"]) ?>)</i>
                        <?php else: ?>
                            <form method="POST" style="margin: 0;">
                                <input type="hidden" name="action" value="update_application">
                                <input type="hidden" name="job_id" value="<?= (int)$row["JobID"] ?>">
                                <input type="hidden" name="beneficiary_id" value="<?= (int)$row["BeneficiaryUserID"] ?>">
                                <input type="hidden" name="filter_job_id" value="<?= $filterJobId ?>">

                                <label>Stage:
                                    <select name="stage_status" required>
                                        <?php foreach ($allowedStages as $stage): ?>
                                            <option value="<?= $stage ?>" <?= ($row["StageStatus"] === $stage) ? "selected" : "" ?>>
                                                <?= $stage ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </label><br>

                                <label>Interview Time:
                                    <input type="datetime-local" name="interview_time" value="<?= htmlspecialchars($dtValue) ?>">
                                </label><br>

                                <label>Score (0-100):
                                    <input type="number" name="interview_score" step="0.01" min="0" max="100"
                                           value="<?= $row["Interview_Score"] !== null ? htmlspecialchars($row["Interview_Score"]) : "" ?>">
                                </label><br>

                                <button type="submit">Save Update</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endwhile; ?>
        </table>
    <?php endif; ?>
</body>
</html>
