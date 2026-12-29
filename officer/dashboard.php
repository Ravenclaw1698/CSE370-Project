<?php
require_once "../includes/auth_check.php";
requireRole("officer");

$officerId = $_SESSION["user_id"];

// Get this officer's branch
$stmt = $conn->prepare("SELECT BranchID, AssignedZone FROM FIELD_OFFICER WHERE UserID = ?");
$stmt->bind_param("i", $officerId);
$stmt->execute();
$officer = $stmt->get_result()->fetch_assoc();

// Handle NID Verify / Reject
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["beneficiary_id"], $_POST["decision"])) {
    $beneficiaryId = (int)$_POST["beneficiary_id"];
    $decision      = $_POST["decision"] === "Verified" ? "Verified" : "Rejected";

    $upd = $conn->prepare("
        UPDATE BENEFICIARY
        SET KYC_Status = ?,
            VerifiedBy_OfficerID = ?,
            KYC_Verified_Date = CURDATE()
        WHERE UserID = ? AND BranchID = ?
    ");
    $upd->bind_param("siii", $decision, $officerId, $beneficiaryId, $officer["BranchID"]);
    $upd->execute();

    header("Location: dashboard.php");
    exit;
}

// ===== NEW: Handle Skill Assessment & Verify / Reject =====
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["skill_beneficiary_id"], $_POST["skill_id"], $_POST["skill_decision"])) {
    $bId        = (int)$_POST["skill_beneficiary_id"];
    $skillId    = (int)$_POST["skill_id"];
    $decision   = $_POST["skill_decision"] === "Verified" ? "Verified" : "Rejected";
    $assessed   = in_array($_POST["assessed_level"] ?? "", ["Beginner", "Intermediate", "Advanced"], true)
                    ? $_POST["assessed_level"]
                    : "Beginner";

    $updSkill = $conn->prepare("
        UPDATE BENEFICIARY_SKILL bs
        JOIN BENEFICIARY b ON bs.BeneficiaryUserID = b.UserID
        SET bs.Proficiency_Level = ?,
            bs.VerificationStatus = ?,
            bs.AssessedBy_OfficerID = ?,
            bs.AssessedDate = CURDATE()
        WHERE bs.BeneficiaryUserID = ? AND bs.SkillID = ? AND b.BranchID = ?
    ");
    $updSkill->bind_param("ssiiii", $assessed, $decision, $officerId, $bId, $skillId, $officer["BranchID"]);
    $updSkill->execute();

    header("Location: dashboard.php");
    exit;
}
// ===== END NEW =====

// Pending NID verifications in this branch
$stmt2 = $conn->prepare("
    SELECT b.UserID, u.FirstName, u.LastName, b.NID
    FROM BENEFICIARY b
    JOIN `USER` u ON b.UserID = u.UserID
    WHERE b.BranchID = ? AND b.KYC_Status = 'Pending'
");
$stmt2->bind_param("i", $officer["BranchID"]);
$stmt2->execute();
$pendingKyc = $stmt2->get_result();

// UPDATED: now also selects bs.BeneficiaryUserID and bs.SkillID (Composite PK)
$stmt3 = $conn->prepare("
    SELECT bs.BeneficiaryUserID, bs.SkillID, u.FirstName, u.LastName, s.SkillName, bs.Proficiency_Level
    FROM BENEFICIARY_SKILL bs
    JOIN BENEFICIARY b ON bs.BeneficiaryUserID = b.UserID
    JOIN `USER` u ON b.UserID = u.UserID
    JOIN SKILL s ON bs.SkillID = s.SkillID
    WHERE b.BranchID = ? AND bs.VerificationStatus = 'Pending'
");
$stmt3->bind_param("i", $officer["BranchID"]);
$stmt3->execute();
$pendingSkills = $stmt3->get_result();
?>
<!DOCTYPE html>
<html>
<head><title>Field Officer Dashboard</title></head>
<body>
    <h1>Welcome, <?= htmlspecialchars($_SESSION["name"]) ?> (Field Officer)</h1>
    <p>Zone: <?= htmlspecialchars($officer["AssignedZone"]) ?></p>
    <a href="../auth/logout.php">Logout</a>

    <h2>Pending NID Verifications</h2>
    <ul>
        <?php while ($row = $pendingKyc->fetch_assoc()): ?>
            <li>
                <?= htmlspecialchars($row["FirstName"] . " " . $row["LastName"]) ?>
                — NID: <?= htmlspecialchars($row["NID"]) ?>

                <form method="POST" style="display:inline;">
                    <input type="hidden" name="beneficiary_id" value="<?= $row["UserID"] ?>">
                    <button type="submit" name="decision" value="Verified">Verify</button>
                    <button type="submit" name="decision" value="Rejected">Reject</button>
                </form>
            </li>
        <?php endwhile; ?>
    </ul>

    <h2>Pending Skill Verifications</h2>
    <ul>
        <?php while ($row = $pendingSkills->fetch_assoc()): ?>
            <!-- ===== NEW: Officer assesses proficiency + Verifies/Rejects ===== -->
            <li>
                <?= htmlspecialchars($row["FirstName"] . " " . $row["LastName"]) ?>
                — <b><?= htmlspecialchars($row["SkillName"]) ?></b>

                <form method="POST" style="display:inline;">
                    <input type="hidden" name="skill_beneficiary_id" value="<?= $row["BeneficiaryUserID"] ?>">
                    <input type="hidden" name="skill_id" value="<?= $row["SkillID"] ?>">

                    <select name="assessed_level">
                        <?php foreach (["Beginner", "Intermediate", "Advanced"] as $lvl): ?>
                            <option value="<?= $lvl ?>" <?= $row["Proficiency_Level"] === $lvl ? "selected" : "" ?>>
                                <?= $lvl ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <button type="submit" name="skill_decision" value="Verified">Verify</button>
                    <button type="submit" name="skill_decision" value="Rejected">Reject</button>
                </form>
            </li>
            <!-- ===== END NEW ===== -->
        <?php endwhile; ?>
    </ul>
</body>
</html>