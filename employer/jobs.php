<?php
require_once "../includes/auth_check.php";
requireRole("employer");

$employerId = (int)$_SESSION["user_id"];
$error      = "";
$success    = "";

$allowedProficiencies = ["Beginner", "Intermediate", "Advanced"];

// Handle form submissions (Create Job, Add/Remove Required Skill, Close/Reopen Job)
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    // 1. Post a new job (with optional first required skill)
    if ($action === "create_job") {
        $title          = trim($_POST["title"] ?? "");
        $location       = trim($_POST["location"] ?? "");
        $salary         = (float)($_POST["salary"] ?? 0);
        $vacancies      = (int)($_POST["vacancies"] ?? 0);
        $firstSkillId   = (int)($_POST["first_skill_id"] ?? 0);
        $firstMinLevel  = $_POST["first_min_proficiency"] ?? "Beginner";

        if ($title === "" || $location === "" || $salary <= 0 || $vacancies < 1) {
            $error = "Please enter a job title, location, positive salary, and at least 1 vacancy.";
        } elseif ($firstSkillId > 0 && !in_array($firstMinLevel, $allowedProficiencies, true)) {
            $error = "Invalid minimum proficiency level.";
        } else {
            try {
                $conn->begin_transaction();

                $stmtInsert = $conn->prepare("
                    INSERT INTO JOB_POSTING
                        (EmployerUserID, Title, Salary, Vacancies, HiredCount, Location, Status, PostedDate)
                    VALUES
                        (?, ?, ?, ?, 0, ?, 'Open', CURDATE())
                ");
                $stmtInsert->bind_param("isdis", $employerId, $title, $salary, $vacancies, $location);
                if (!$stmtInsert->execute()) {
                    throw new mysqli_sql_exception($stmtInsert->error, $stmtInsert->errno);
                }

                $newJobId = (int)$conn->insert_id;

                // If the employer picked an initial required skill, attach it to JOB_SKILL
                if ($firstSkillId > 0) {
                    $stmtSkill = $conn->prepare("
                        INSERT INTO JOB_SKILL (JobID, SkillID, Min_Proficiency)
                        VALUES (?, ?, ?)
                    ");
                    $stmtSkill->bind_param("iis", $newJobId, $firstSkillId, $firstMinLevel);
                    if (!$stmtSkill->execute()) {
                        throw new mysqli_sql_exception($stmtSkill->error, $stmtSkill->errno);
                    }
                }

                $conn->commit();
                header("Location: jobs.php?msg=job_created");
                exit;
            } catch (mysqli_sql_exception $e) {
                $conn->rollback();
                $error = "Could not post job: " . $e->getMessage();
            }
        }
    }

    // 2. Add a required skill to an existing job owned by this employer
    if ($action === "add_skill") {
        $jobId    = (int)($_POST["job_id"] ?? 0);
        $skillId  = (int)($_POST["skill_id"] ?? 0);
        $minLevel = $_POST["min_proficiency"] ?? "";

        if ($jobId <= 0 || $skillId <= 0 || !in_array($minLevel, $allowedProficiencies, true)) {
            $error = "Please choose a valid skill and minimum proficiency.";
        } else {
            // Ownership check: make sure this job belongs to the logged-in employer
            $stmtOwn = $conn->prepare("SELECT JobID FROM JOB_POSTING WHERE JobID = ? AND EmployerUserID = ?");
            $stmtOwn->bind_param("ii", $jobId, $employerId);
            $stmtOwn->execute();

            if ($stmtOwn->get_result()->num_rows === 0) {
                $error = "You can only edit skills for your own job postings.";
            } else {
                try {
                    $stmtAdd = $conn->prepare("
                        INSERT INTO JOB_SKILL (JobID, SkillID, Min_Proficiency)
                        VALUES (?, ?, ?)
                    ");
                    $stmtAdd->bind_param("iis", $jobId, $skillId, $minLevel);
                    if (!$stmtAdd->execute()) {
                        throw new mysqli_sql_exception($stmtAdd->error, $stmtAdd->errno);
                    }
                    header("Location: jobs.php?msg=skill_added");
                    exit;
                } catch (mysqli_sql_exception $e) {
                    // Error 1062 = duplicate (JobID, SkillID) primary key
                    $error = ($e->getCode() === 1062)
                        ? "That skill is already required for this job."
                        : "Could not add skill: " . $e->getMessage();
                }
            }
        }
    }

    // 3. Remove a required skill from one of this employer's jobs
    if ($action === "remove_skill") {
        $jobId   = (int)($_POST["job_id"] ?? 0);
        $skillId = (int)($_POST["skill_id"] ?? 0);

        $stmtDel = $conn->prepare("
            DELETE js
            FROM JOB_SKILL js
            JOIN JOB_POSTING jp ON js.JobID = jp.JobID
            WHERE js.JobID = ? AND js.SkillID = ? AND jp.EmployerUserID = ?
        ");
        $stmtDel->bind_param("iii", $jobId, $skillId, $employerId);
        $stmtDel->execute();

        header("Location: jobs.php?msg=skill_removed");
        exit;
    }

    // 4. Manually Close or Reopen a job (cannot reopen if all seats are filled)
    if ($action === "toggle_status") {
        $jobId     = (int)($_POST["job_id"] ?? 0);
        $newStatus = ($_POST["new_status"] ?? "") === "Open" ? "Open" : "Closed";

        $stmtCheck = $conn->prepare("
            SELECT HiredCount, Vacancies
            FROM JOB_POSTING
            WHERE JobID = ? AND EmployerUserID = ?
        ");
        $stmtCheck->bind_param("ii", $jobId, $employerId);
        $stmtCheck->execute();
        $jobRow = $stmtCheck->get_result()->fetch_assoc();

        if (!$jobRow) {
            $error = "Job posting not found.";
        } elseif ($newStatus === "Open" && (int)$jobRow["HiredCount"] >= (int)$jobRow["Vacancies"]) {
            $error = "Cannot reopen this job because all seats are already filled.";
        } else {
            $stmtUpd = $conn->prepare("
                UPDATE JOB_POSTING
                SET Status = ?
                WHERE JobID = ? AND EmployerUserID = ?
            ");
            $stmtUpd->bind_param("sii", $newStatus, $jobId, $employerId);
            $stmtUpd->execute();

            header("Location: jobs.php?msg=status_updated");
            exit;
        }
    }
}

// Show friendly confirmation messages after redirect (PRG pattern)
$msg = $_GET["msg"] ?? "";
if ($msg === "job_created") {
    $success = "New job posting created! Qualified beneficiaries can now see and apply for it.";
} elseif ($msg === "skill_added") {
    $success = "Required skill added to the job posting.";
} elseif ($msg === "skill_removed") {
    $success = "Required skill removed from the job posting.";
} elseif ($msg === "status_updated") {
    $success = "Job status updated.";
}

// Load all skills from the SKILL table into an array for dropdowns
$allSkills = [];
$resSkills = $conn->query("SELECT SkillID, SkillName, Category FROM SKILL ORDER BY Category, SkillName");
while ($row = $resSkills->fetch_assoc()) {
    $allSkills[] = $row;
}

// Load all required skills for this employer's jobs, grouped by JobID
$skillsByJob = [];
$stmtJobSkills = $conn->prepare("
    SELECT js.JobID, js.SkillID, s.SkillName, js.Min_Proficiency
    FROM JOB_SKILL js
    JOIN JOB_POSTING jp ON js.JobID = jp.JobID
    JOIN SKILL s ON js.SkillID = s.SkillID
    WHERE jp.EmployerUserID = ?
    ORDER BY s.SkillName
");
$stmtJobSkills->bind_param("i", $employerId);
$stmtJobSkills->execute();
$resJobSkills = $stmtJobSkills->get_result();
while ($row = $resJobSkills->fetch_assoc()) {
    $skillsByJob[(int)$row["JobID"]][] = $row;
}

// Load all job postings for this employer
$stmtJobs = $conn->prepare("
    SELECT JobID, Title, Location, Salary, Vacancies, HiredCount, Status, PostedDate
    FROM JOB_POSTING
    WHERE EmployerUserID = ?
    ORDER BY JobID DESC
");
$stmtJobs->bind_param("i", $employerId);
$stmtJobs->execute();
$jobs = $stmtJobs->get_result();
?>
<!DOCTYPE html>
<html>
<head><title>Manage Job Postings</title></head>
<body>
    <h1>Post &amp; Manage Jobs</h1>
    <p>
        <a href="dashboard.php">&larr; Back to Dashboard</a> |
        <a href="applicants.php">Applicants &amp; Interviews</a> |
        <a href="payroll.php">Monthly Payroll</a> |
        <a href="../auth/logout.php">Logout</a>
    </p>

    <?php if ($error !== ""): ?>
        <p style="color: red;"><b><?= htmlspecialchars($error) ?></b></p>
    <?php endif; ?>
    <?php if ($success !== ""): ?>
        <p style="color: green;"><b><?= htmlspecialchars($success) ?></b></p>
    <?php endif; ?>

    <h2>Post a New Job</h2>
    <form method="POST">
        <input type="hidden" name="action" value="create_job">

        <label>Job Title:
            <input type="text" name="title" maxlength="120" required>
        </label><br><br>

        <label>Location:
            <input type="text" name="location" maxlength="120" required>
        </label><br><br>

        <label>Monthly Salary:
            <input type="number" name="salary" step="0.01" min="1" required>
        </label><br><br>

        <label>Total Vacancies (Seats):
            <input type="number" name="vacancies" min="1" value="1" required>
        </label><br><br>

        <label>First Required Skill (optional — you can add more below):
            <select name="first_skill_id">
                <option value="0">-- None / Add Later --</option>
                <?php foreach ($allSkills as $sk): ?>
                    <option value="<?= (int)$sk["SkillID"] ?>">
                        <?= htmlspecialchars($sk["SkillName"] . " (" . $sk["Category"] . ")") ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>Min Proficiency:
            <select name="first_min_proficiency">
                <option value="Beginner">Beginner</option>
                <option value="Intermediate">Intermediate</option>
                <option value="Advanced">Advanced</option>
            </select>
        </label><br><br>

        <button type="submit">Post Job</button>
    </form>

    <h2>My Job Postings &amp; Required Skills</h2>
    <p><i>Note: A job automatically closes as soon as HiredCount reaches Vacancies.</i></p>

    <?php if ($jobs->num_rows === 0): ?>
        <p>No job postings yet.</p>
    <?php else: ?>
        <table border="1" cellpadding="8">
            <tr>
                <th>Job ID</th>
                <th>Title &amp; Location</th>
                <th>Salary</th>
                <th>Seats Filled</th>
                <th>Status</th>
                <th>Required Skills</th>
                <th>Actions</th>
            </tr>
            <?php while ($job = $jobs->fetch_assoc()): ?>
                <?php
                    $jobId     = (int)$job["JobID"];
                    $jobSkills = $skillsByJob[$jobId] ?? [];
                    $seatsFull = ((int)$job["HiredCount"] >= (int)$job["Vacancies"]);
                ?>
                <tr>
                    <td><?= $jobId ?></td>
                    <td>
                        <b><?= htmlspecialchars($job["Title"]) ?></b><br>
                        <?= htmlspecialchars($job["Location"]) ?><br>
                        <small>Posted: <?= htmlspecialchars($job["PostedDate"]) ?></small>
                    </td>
                    <td><?= number_format((float)$job["Salary"], 2) ?></td>
                    <td><?= (int)$job["HiredCount"] ?> / <?= (int)$job["Vacancies"] ?></td>
                    <td><b><?= htmlspecialchars($job["Status"]) ?></b></td>
                    <td>
                        <?php if (empty($jobSkills)): ?>
                            <i>No specific skills required</i>
                        <?php else: ?>
                            <ul style="margin: 0 0 8px 18px; padding: 0;">
                                <?php foreach ($jobSkills as $req): ?>
                                    <li>
                                        <?= htmlspecialchars($req["SkillName"]) ?>
                                        (Min: <?= htmlspecialchars($req["Min_Proficiency"]) ?>)
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="action" value="remove_skill">
                                            <input type="hidden" name="job_id" value="<?= $jobId ?>">
                                            <input type="hidden" name="skill_id" value="<?= (int)$req["SkillID"] ?>">
                                            <button type="submit">Remove</button>
                                        </form>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>

                        <!-- Form to add another required skill to this job -->
                        <form method="POST" style="margin-top: 6px;">
                            <input type="hidden" name="action" value="add_skill">
                            <input type="hidden" name="job_id" value="<?= $jobId ?>">
                            <select name="skill_id" required>
                                <option value="">Add skill...</option>
                                <?php foreach ($allSkills as $sk): ?>
                                    <option value="<?= (int)$sk["SkillID"] ?>">
                                        <?= htmlspecialchars($sk["SkillName"]) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <select name="min_proficiency" required>
                                <option value="Beginner">Beginner</option>
                                <option value="Intermediate">Intermediate</option>
                                <option value="Advanced">Advanced</option>
                            </select>
                            <button type="submit">Add</button>
                        </form>
                    </td>
                    <td>
                        <a href="applicants.php?job_id=<?= $jobId ?>">View Applicants</a><br><br>
                        <?php if ($job["Status"] === "Open"): ?>
                            <form method="POST" style="margin: 0;">
                                <input type="hidden" name="action" value="toggle_status">
                                <input type="hidden" name="job_id" value="<?= $jobId ?>">
                                <input type="hidden" name="new_status" value="Closed">
                                <button type="submit">Close Job</button>
                            </form>
                        <?php elseif (!$seatsFull): ?>
                            <form method="POST" style="margin: 0;">
                                <input type="hidden" name="action" value="toggle_status">
                                <input type="hidden" name="job_id" value="<?= $jobId ?>">
                                <input type="hidden" name="new_status" value="Open">
                                <button type="submit">Reopen Job</button>
                            </form>
                        <?php else: ?>
                            <i>Seats Full</i>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endwhile; ?>
        </table>
    <?php endif; ?>
</body>
</html>
