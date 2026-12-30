<?php
require_once "../includes/auth_check.php";
require_once "../includes/layout.php";
requireRole("beneficiary");

$userId  = $_SESSION["user_id"];
$error   = "";
$success = "";

// Handle "Add Skill" form submission
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["skill_id"], $_POST["proficiency"])) {
    $skillId     = (int)$_POST["skill_id"];
    $proficiency = $_POST["proficiency"];
    $allowed     = ["Beginner", "Intermediate", "Advanced"];

    if (!in_array($proficiency, $allowed, true)) {
        $error = "Invalid proficiency level.";
    } else {
        try {
            $ins = $conn->prepare("
                INSERT INTO BENEFICIARY_SKILL (BeneficiaryUserID, SkillID, Proficiency_Level, VerificationStatus)
                VALUES (?, ?, ?, 'Pending')
            ");
            $ins->bind_param("iis", $userId, $skillId, $proficiency);
            $ins->execute();
            $success = "Skill added! Waiting for a Field Officer to verify it.";
        } catch (mysqli_sql_exception $e) {
            // Error 1062 = Composite PK (BeneficiaryUserID, SkillID) blocked a duplicate
            $error = ($e->getCode() === 1062)
                ? "You already added this skill to your profile."
                : "Error: " . $e->getMessage();
        }
    }
}

// Load all available skills for the dropdown
$allSkills = $conn->query("SELECT SkillID, SkillName, Category FROM SKILL ORDER BY Category, SkillName");

// Load this beneficiary's current skills
$stmt = $conn->prepare("
    SELECT s.SkillName, s.Category, bs.Proficiency_Level, bs.VerificationStatus, bs.AssessedDate
    FROM BENEFICIARY_SKILL bs
    JOIN SKILL s ON bs.SkillID = s.SkillID
    WHERE bs.BeneficiaryUserID = ?
    ORDER BY bs.VerificationStatus, s.SkillName
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$mySkills = $stmt->get_result();
render_app_start(
    "My Work Skills",
    "Add qualifications for Field Officer verification and employer matching",
    "skills",
    $conn
);
?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

    <section class="bento-card">
        <div class="bento-card-head">
            <div>
                <h2>Add a New Skill</h2>
                <p class="bento-card-desc">Your Field Officer will assess your level and mark it Verified.</p>
            </div>
        </div>
        <form method="POST" class="form-inline">
            <label>Skill
                <select name="skill_id" required>
                    <?php while ($sk = $allSkills->fetch_assoc()): ?>
                        <option value="<?= $sk["SkillID"] ?>">
                            <?= htmlspecialchars($sk["SkillName"] . " (" . $sk["Category"] . ")") ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </label>

            <label>Proficiency
                <select name="proficiency" required>
                    <option value="Beginner">Beginner</option>
                    <option value="Intermediate">Intermediate</option>
                    <option value="Advanced">Advanced</option>
                </select>
            </label>

            <button type="submit" class="btn">Add Skill</button>
        </form>
    </section>

    <section class="bento-card">
        <div class="bento-card-head">
            <div>
                <h2>My Profile Skills</h2>
                <p class="bento-card-desc">Verified skills automatically unlock matching open jobs.</p>
            </div>
        </div>
        <?php if ($mySkills->num_rows === 0): ?>
            <div class="empty-state">You haven't added any skills yet.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <tr><th>Skill</th><th>Category</th><th>Proficiency</th><th>Status</th><th>Verified On</th></tr>
                    <?php while ($row = $mySkills->fetch_assoc()): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($row["SkillName"]) ?></strong></td>
                        <td><span class="badge badge-neutral"><?= htmlspecialchars($row["Category"]) ?></span></td>
                        <td><?= htmlspecialchars($row["Proficiency_Level"]) ?></td>
                        <td><b><?= htmlspecialchars($row["VerificationStatus"]) ?></b></td>
                        <td class="tabular"><?= htmlspecialchars($row["AssessedDate"] ?? "—") ?></td>
                    </tr>
                    <?php endwhile; ?>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php render_app_end(); ?>