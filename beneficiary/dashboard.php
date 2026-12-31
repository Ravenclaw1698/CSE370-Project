<?php
require_once "../includes/auth_check.php";
require_once "../includes/layout.php";
requireRole("beneficiary");

$userId = $_SESSION["user_id"];

// KYC status
$stmt = $conn->prepare("SELECT NID, KYC_Status FROM BENEFICIARY WHERE UserID = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc();

// Savings summary (from your SQL View)
$stmt2 = $conn->prepare("SELECT Current_Balance, LockedAmount, Available_Balance FROM v_savings_overview WHERE BeneficiaryUserID = ?");
$stmt2->bind_param("i", $userId);
$stmt2->execute();
$savings = $stmt2->get_result()->fetch_assoc();

// Skill-matched open jobs (from your SQL View)
$stmt3 = $conn->prepare("SELECT Title, CompanyName, Salary, Location, OpenSeats FROM v_skill_matched_jobs WHERE BeneficiaryUserID = ?");
$stmt3->bind_param("i", $userId);
$stmt3->execute();
$jobs = $stmt3->get_result();

// Active loan balance summary
$stmtLoan = $conn->prepare("
    SELECT
        COUNT(DISTINCT l.LoanID) AS ActiveLoanCount,
        COALESCE(SUM(i.PrincipalDue + i.InterestDue + i.LatePenalty), 0) AS TotalPayable,
        COALESCE(SUM(i.AmountPaid), 0) AS TotalPaid,
        COALESCE(SUM(GREATEST(0, (i.PrincipalDue + i.InterestDue + i.LatePenalty) - i.AmountPaid)), 0) AS RemainingBalance,
        COALESCE(SUM(CASE WHEN i.Payment_Status = 'Paid' THEN 1 ELSE 0 END), 0) AS PaidInstallments,
        COUNT(i.InstallmentNo) AS TotalInstallments
    FROM LOAN l
    LEFT JOIN INSTALLMENT i ON l.LoanID = i.LoanID
    WHERE l.BeneficiaryUserID = ? AND l.LoanStatus = 'Disbursed'
");
$stmtLoan->bind_param("i", $userId);
$stmtLoan->execute();
$loanSummary = $stmtLoan->get_result()->fetch_assoc();

$loanPayable   = (float)($loanSummary["TotalPayable"] ?? 0);
$loanPaid      = (float)($loanSummary["TotalPaid"] ?? 0);
$loanRemaining = (float)($loanSummary["RemainingBalance"] ?? 0);
$loanRepaidPct = $loanPayable > 0 ? round(($loanPaid / $loanPayable) * 100, 1) : 0;

$totalBal = (float)($savings["Current_Balance"] ?? 0);
$lockedBal = (float)($savings["LockedAmount"] ?? 0);
$availBal = (float)($savings["Available_Balance"] ?? 0);
$availPct = $totalBal > 0 ? round(($availBal / $totalBal) * 100, 1) : 0;

render_app_start(
    "Beneficiary Overview",
    "NID: " . $profile["NID"] . " · KYC Status: " . $profile["KYC_Status"],
    "dashboard",
    $conn
);
?>
<?php if ($profile["KYC_Status"] !== "Verified"): ?>
    <div class="alert alert-error">
        <span><b>NID Verification Pending:</b> Your KYC status is <b><?= htmlspecialchars($profile["KYC_Status"]) ?></b>. A Field Officer must verify your NID before you can borrow loans or apply for jobs.</span>
    </div>
<?php endif; ?>

<section class="kpi-grid">
    <div class="kpi-card featured">
        <div class="kpi-label"><span>Total Savings</span><span data-status-pill><?= htmlspecialchars($profile["KYC_Status"]) ?></span></div>
        <div class="kpi-value">৳<?= number_format($totalBal, 2) ?></div>
        <div class="progress-track">
            <div class="progress-fill" style="width:<?= min(100, max(0, $availPct)) ?>%;"></div>
        </div>
        <div class="kpi-sub"><?= $availPct ?>% available for withdrawal</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label"><span>Locked Collateral</span></div>
        <div class="kpi-value">৳<?= number_format($lockedBal, 2) ?></div>
        <div class="kpi-sub">10% guarantor balance lock</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label"><span>Available Balance</span></div>
        <div class="kpi-value">৳<?= number_format($availBal, 2) ?></div>
        <div class="kpi-sub">Ready for withdrawal or peer lock</div>
    </div>
    <div class="kpi-card loan-balance">
        <div class="kpi-label"><span>Remaining Loan Balance</span></div>
        <div class="kpi-value">৳<?= number_format($loanRemaining, 2) ?></div>
        <?php if ((int)($loanSummary["ActiveLoanCount"] ?? 0) > 0): ?>
            <div class="progress-track">
                <div class="progress-fill" style="width:<?= min(100, max(0, $loanRepaidPct)) ?>%;background:var(--success-dot);"></div>
            </div>
            <div class="kpi-sub">৳<?= number_format($loanPaid, 2) ?> paid · <?= (int)$loanSummary["PaidInstallments"] ?>/<?= (int)$loanSummary["TotalInstallments"] ?> installments</div>
        <?php else: ?>
            <div class="kpi-sub">No active disbursed loans</div>
        <?php endif; ?>
    </div>
    <div class="kpi-card">
        <div class="kpi-label"><span>Matched Open Jobs</span></div>
        <div class="kpi-value"><?= (int)$jobs->num_rows ?></div>
        <div class="kpi-sub">Based on verified work skills</div>
    </div>
</section>

<section class="bento-card">
    <div class="bento-card-head">
        <div>
            <h2>Jobs Matched to My Verified Skills</h2>
            <p class="bento-card-desc">Automatically matched via <code>v_skill_matched_jobs</code>.</p>
        </div>
        <a href="jobs.php" class="btn btn-sm">Browse &amp; Apply &rarr;</a>
    </div>
    <?php if ($jobs->num_rows === 0): ?>
        <div class="empty-state">
            No matching open jobs right now. Add and verify your skills under <a href="skills.php">My Skills</a>.
        </div>
    <?php else: ?>
        <div class="item-list">
            <?php while ($job = $jobs->fetch_assoc()): ?>
                <div class="item-row">
                    <div>
                        <div class="item-row-title"><?= htmlspecialchars($job["Title"]) ?></div>
                        <div class="item-row-meta"><?= htmlspecialchars($job["CompanyName"]) ?> · <?= htmlspecialchars($job["Location"]) ?></div>
                    </div>
                    <div style="display:flex;align-items:center;gap:10px;">
                        <strong class="tabular">৳<?= number_format((float)$job["Salary"], 2) ?>/mo</strong>
                        <span class="badge badge-success"><?= (int)$job["OpenSeats"] ?> open seats</span>
                    </div>
                </div>
            <?php endwhile; ?>
        </div>
    <?php endif; ?>
</section>

<section class="bento-card">
    <div class="bento-card-head">
        <div>
            <h2>Quick Actions</h2>
            <p class="bento-card-desc">Navigate your peer lending, micro-savings, skills, and payroll history.</p>
        </div>
    </div>
    <div class="two-col-grid">
        <div class="item-row">
            <div>
                <div class="item-row-title">Lending Group &amp; Loans</div>
                <div class="item-row-meta">View peers, apply for loans &amp; add co-guarantors</div>
            </div>
            <a href="loans.php" class="btn btn-secondary btn-sm">Open &rarr;</a>
        </div>
        <div class="item-row">
            <div>
                <div class="item-row-title">Micro-Savings &amp; Locks</div>
                <div class="item-row-meta">Deposit, withdraw &amp; track transaction history</div>
            </div>
            <a href="savings.php" class="btn btn-secondary btn-sm">Open &rarr;</a>
        </div>
        <div class="item-row">
            <div>
                <div class="item-row-title">Manage My Work Skills</div>
                <div class="item-row-meta">Add skills for Field Officer proficiency verification</div>
            </div>
            <a href="skills.php" class="btn btn-secondary btn-sm">Open &rarr;</a>
        </div>
        <div class="item-row">
            <div>
                <div class="item-row-title">Salary &amp; Payroll Slips</div>
                <div class="item-row-meta">Track auto loan repayments &amp; savings credits</div>
            </div>
            <a href="payroll.php" class="btn btn-secondary btn-sm">Open &rarr;</a>
        </div>
    </div>
</section>
<?php render_app_end(); ?>