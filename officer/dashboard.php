<?php
require_once "../includes/auth_check.php";
require_once "../includes/layout.php";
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
render_app_start(
    "Field Officer Verifications",
    "Assigned Zone: " . $officer["AssignedZone"],
    "dashboard",
    $conn
);
?>
    <section class="kpi-grid">
        <div class="kpi-card featured">
            <div class="kpi-label"><span>Pending NID Verifications</span></div>
            <div class="kpi-value"><?= (int)$pendingKyc->num_rows ?></div>
            <div class="kpi-sub">Beneficiaries awaiting KYC approval</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label"><span>Pending Skill Assessments</span></div>
            <div class="kpi-value"><?= (int)$pendingSkills->num_rows ?></div>
            <div class="kpi-sub">Skills awaiting proficiency review</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label"><span>Assigned Zone</span></div>
            <div class="kpi-value" style="font-size:18px;"><?= htmlspecialchars($officer["AssignedZone"]) ?></div>
            <div class="kpi-sub">Branch #<?= (int)$officer["BranchID"] ?></div>
        </div>
    </section>

    <section class="bento-card">
        <div class="bento-card-head">
            <div>
                <h2>Pending NID Verifications</h2>
                <p class="bento-card-desc">Verify National IDs so beneficiaries can unlock peer loans and job applications.</p>
            </div>
            <span class="badge badge-warning"><?= (int)$pendingKyc->num_rows ?> pending</span>
        </div>
        <?php if ($pendingKyc->num_rows === 0): ?>
            <div class="empty-state">All beneficiaries in your branch are verified!</div>
        <?php else: ?>
            <div class="item-list">
                <?php while ($row = $pendingKyc->fetch_assoc()): ?>
                    <?php $full = $row["FirstName"] . " " . $row["LastName"]; ?>
                    <div class="item-row">
                        <div class="item-row-left">
                            <span class="avatar-circle">
                                <?= htmlspecialchars(portal_initials($full)) ?>
                                <span class="avatar-dot" style="background:var(--warning-dot);"></span>
                            </span>
                            <div>
                                <div class="item-row-title"><?= htmlspecialchars($full) ?></div>
                                <div class="item-row-meta mono">NID: <?= htmlspecialchars($row["NID"]) ?></div>
                            </div>
                        </div>
                        <form method="POST" style="display:flex;gap:8px;margin:0;">
                            <input type="hidden" name="beneficiary_id" value="<?= $row["UserID"] ?>">
                            <button type="submit" name="decision" value="Verified" class="btn btn-success btn-sm">Verify NID</button>
                            <button type="submit" name="decision" value="Rejected" class="btn btn-danger btn-sm">Reject</button>
                        </form>
                    </div>
                <?php endwhile; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="bento-card">
        <div class="bento-card-head">
            <div>
                <h2>Pending Skill Verifications</h2>
                <p class="bento-card-desc">Assess proficiency level and certify qualifications for employers.</p>
            </div>
            <span class="badge badge-warning"><?= (int)$pendingSkills->num_rows ?> pending</span>
        </div>
        <?php if ($pendingSkills->num_rows === 0): ?>
            <div class="empty-state">No pending skills to review right now.</div>
        <?php else: ?>
            <div class="item-list">
                <?php while ($row = $pendingSkills->fetch_assoc()): ?>
                    <?php $full = $row["FirstName"] . " " . $row["LastName"]; ?>
                    <div class="item-row">
                        <div class="item-row-left">
                            <span class="avatar-circle">
                                <?= htmlspecialchars(portal_initials($full)) ?>
                                <span class="avatar-dot" style="background:var(--accent);"></span>
                            </span>
                            <div>
                                <div class="item-row-title"><?= htmlspecialchars($full) ?></div>
                                <div class="item-row-meta">Claimed skill: <b><?= htmlspecialchars($row["SkillName"]) ?></b></div>
                            </div>
                        </div>
                        <form method="POST" style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:0;">
                            <input type="hidden" name="skill_beneficiary_id" value="<?= $row["BeneficiaryUserID"] ?>">
                            <input type="hidden" name="skill_id" value="<?= $row["SkillID"] ?>">

                            <select name="assessed_level" style="height:31px;font-size:12px;">
                                <?php foreach (["Beginner", "Intermediate", "Advanced"] as $lvl): ?>
                                    <option value="<?= $lvl ?>" <?= $row["Proficiency_Level"] === $lvl ? "selected" : "" ?>>
                                        <?= $lvl ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <button type="submit" name="skill_decision" value="Verified" class="btn btn-success btn-sm">Verify</button>
                            <button type="submit" name="skill_decision" value="Rejected" class="btn btn-danger btn-sm">Reject</button>
                        </form>
                    </div>
                <?php endwhile; ?>
            </div>
        <?php endif; ?>
    </section>
<?php render_app_end(); ?>