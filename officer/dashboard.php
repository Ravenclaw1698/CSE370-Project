<?php
require_once "../config/db.php";

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "officer") {
    header("Location: ../auth/login.php");
    exit;
}

$officerId = $_SESSION["user_id"];

// Get this officer's branch
$stmt = $conn->prepare("SELECT BranchID, AssignedZone FROM FIELD_OFFICER WHERE UserID = ?");
$stmt->bind_param("i", $officerId);
$stmt->execute();
$officer = $stmt->get_result()->fetch_assoc();

// ===== NEW PART 1: Handle Verify / Reject button click =====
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
// ===== END NEW PART 1 =====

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

// Pending skill verifications in this branch
$stmt3 = $conn->prepare("
    SELECT u.FirstName, u.LastName, s.SkillName, bs.Proficiency_Level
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
            <!-- ===== NEW PART 2: Inline form with Verify & Reject buttons ===== -->
            <li>
                <?= htmlspecialchars($row["FirstName"] . " " . $row["LastName"]) ?>
                — NID: <?= htmlspecialchars($row["NID"]) ?>

                <form method="POST" style="display:inline;">
                    <input type="hidden" name="beneficiary_id" value="<?= $row["UserID"] ?>">
                    <button type="submit" name="decision" value="Verified">Verify</button>
                    <button type="submit" name="decision" value="Rejected">Reject</button>
                </form>
            </li>
            <!-- ===== END NEW PART 2 ===== -->
        <?php endwhile; ?>
    </ul>

    <h2>Pending Skill Verifications</h2>
    <ul>
        <?php while ($row = $pendingSkills->fetch_assoc()): ?>
            <li><?= htmlspecialchars($row["FirstName"] . " " . $row["LastName"]) ?> — <?= htmlspecialchars($row["SkillName"]) ?> (<?= htmlspecialchars($row["Proficiency_Level"]) ?>)</li>
        <?php endwhile; ?>
    </ul>
</body>
</html>