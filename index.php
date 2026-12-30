<?php
require_once "config/db.php";

$branchesRes = $conn->query("SELECT * FROM v_branch_report");
$branches    = $branchesRes ? $branchesRes->fetch_all(MYSQLI_ASSOC) : [];

// Aggregate live portal stats for the interactive Bento Showcase
$totalFund      = 0.0;
$totalLoans     = 0;
$totalHired     = 0;
$totalExpenses  = 0.0;
foreach ($branches as $br) {
    $totalFund     += (float)$br["AvailableFund"];
    $totalLoans    += (int)$br["ActiveLoans"];
    $totalHired    += (int)$br["HiredBeneficiaries"];
    $totalExpenses += (float)$br["TotalExpenses"];
}

$counts = [
    "beneficiaries" => 0,
    "verified_kyc"  => 0,
    "open_jobs"     => 0,
    "verified_skills" => 0,
    "total_savings" => 0.0,
];
try {
    $counts["beneficiaries"]   = (int)$conn->query("SELECT COUNT(*) c FROM BENEFICIARY")->fetch_assoc()["c"];
    $counts["verified_kyc"]    = (int)$conn->query("SELECT COUNT(*) c FROM BENEFICIARY WHERE KYC_Status = 'Verified'")->fetch_assoc()["c"];
    $counts["open_jobs"]       = (int)$conn->query("SELECT COUNT(*) c FROM JOB_POSTING WHERE Status = 'Open'")->fetch_assoc()["c"];
    $counts["verified_skills"] = (int)$conn->query("SELECT COUNT(*) c FROM BENEFICIARY_SKILL WHERE VerificationStatus = 'Verified'")->fetch_assoc()["c"];
    $counts["total_savings"]   = (float)$conn->query("SELECT COALESCE(SUM(Current_Balance), 0) s FROM SAVINGS_ACCOUNT")->fetch_assoc()["s"];
} catch (Throwable $e) {}

$kycPct = $counts["beneficiaries"] > 0 ? round(($counts["verified_kyc"] / $counts["beneficiaries"]) * 100, 1) : 0;

$recentMembers = [];
try {
    $resM = $conn->query("
        SELECT u.FirstName, u.LastName, b.KYC_Status, br.Branch_Name
        FROM BENEFICIARY b
        JOIN `USER` u ON b.UserID = u.UserID
        JOIN BRANCH br ON b.BranchID = br.BranchID
        ORDER BY b.UserID DESC
        LIMIT 3
    ");
    if ($resM) $recentMembers = $resM->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $e) {}

$openJobsPreview = [];
try {
    $resJ = $conn->query("
        SELECT jp.Title, e.CompanyName, jp.Salary, (jp.Vacancies - jp.HiredCount) AS OpenSeats
        FROM JOB_POSTING jp
        JOIN EMPLOYER e ON jp.EmployerUserID = e.UserID
        WHERE jp.Status = 'Open'
        ORDER BY jp.JobID DESC
        LIMIT 3
    ");
    if ($resJ) $openJobsPreview = $resJ->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Uddog Portal — NGO Microfinance &amp; Skill-Based Employment</title>
    <script>
        (function(){
            var t = localStorage.getItem("portal_theme");
            if (t === "dark" || t === "light") document.documentElement.setAttribute("data-theme", t);
        })();
    </script>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<nav class="landing-nav">
    <div class="landing-nav-inner">
        <a href="index.php" class="brand-link">
            <span class="brand-mark">
                <svg viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                    <path d="M2.5 11.5 8 3l2.2 3.6L13.5 5 10 12.5 7.6 9.4 2.5 11.5Z"/>
                </svg>
            </span>
            <span>Uddog Portal</span>
        </a>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <button type="button" class="btn btn-secondary btn-sm" data-theme-toggle>
                <span data-theme-label>Dark</span>
            </button>
            <?php if (isset($_SESSION["user_id"])): ?>
                <a href="<?= htmlspecialchars($_SESSION["role"]) ?>/dashboard.php" class="btn btn-sm">
                    Dashboard (<?= htmlspecialchars($_SESSION["name"]) ?>)
                </a>
                <a href="auth/logout.php" class="btn btn-secondary btn-sm">Logout</a>
            <?php else: ?>
                <a href="auth/login.php" class="btn btn-secondary btn-sm">Sign in</a>
                <a href="auth/register.php" class="btn btn-sm">Create account</a>
            <?php endif; ?>
        </div>
    </div>
</nav>

<div class="landing-container animate-in">
    <section class="hero-grid">
        <div>
            <div class="status-pill">
                <span class="live-dot" aria-hidden="true"></span>
                <span>Live RDBMS Platform</span>
                <span style="opacity:0.4;">·</span>
                <span class="tabular"><?= count($branches) ?> branches online</span>
            </div>
            <h1 class="hero-title">Microfinance &amp; skill-based employment, unified.</h1>
            <p class="hero-desc">
                Peer lending groups, locked micro-savings, officer-verified work skills, automated job seat limits, and salary-linked loan repayment — all backed by transactional MySQL triggers and stored procedures.
            </p>
            <div class="hero-actions">
                <?php if (isset($_SESSION["user_id"])): ?>
                    <a href="<?= htmlspecialchars($_SESSION["role"]) ?>/dashboard.php" class="btn btn-lg">Open My Workspace &rarr;</a>
                <?php else: ?>
                    <a href="auth/login.php" class="btn btn-lg">Sign in to Workspace &rarr;</a>
                    <a href="auth/register.php" class="btn btn-secondary btn-lg">Create an Account</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Interactive BentoCard Workspace Preview -->
        <div class="bento-showcase">
            <div class="bento-showcase-top">
                <p class="bento-showcase-kicker">Portal Workspace</p>
                <p class="bento-showcase-headline">
                    Live financial analytics, peer lending, and verified job placement in one place.
                </p>
            </div>

            <div class="bento-stage">
                <div class="bento-chrome">
                    <div class="window-dots" style="margin:0;" aria-hidden="true"><span></span><span></span><span></span></div>
                    <span class="bento-chrome-title">Live Workspace</span>
                    <span style="width:34px;"></span>
                </div>

                <div class="bento-inner">
                    <div class="bento-mini-sidebar" role="tablist" aria-label="Workspace preview tabs">
                        <button type="button" class="bento-tab-btn active" role="tab" aria-selected="true" data-bento-tab="overview">
                            <span>Overview</span>
                        </button>
                        <button type="button" class="bento-tab-btn" role="tab" aria-selected="false" data-bento-tab="members">
                            <span>Members</span>
                            <span class="nav-badge"><?= $counts["beneficiaries"] ?></span>
                        </button>
                        <button type="button" class="bento-tab-btn" role="tab" aria-selected="false" data-bento-tab="finance">
                            <span>Microfinance</span>
                            <span class="nav-badge"><?= $totalLoans ?></span>
                        </button>
                        <button type="button" class="bento-tab-btn" role="tab" aria-selected="false" data-bento-tab="jobs">
                            <span>Open Jobs</span>
                            <span class="nav-badge"><?= $counts["open_jobs"] ?></span>
                        </button>
                    </div>

                    <div class="bento-mini-main">
                        <!-- Tab 1: Overview -->
                        <div class="bento-panel active" data-bento-panel="overview">
                            <p class="preview-kicker" style="margin-bottom:2px;">Branch Performance</p>
                            <p style="margin:0 0 12px;font-size:11.5px;color:var(--text-muted);">Live snapshot from MySQL views.</p>
                            <div class="kpi-card featured" style="padding:14px 16px;">
                                <div class="kpi-label"><span>KYC Verification Rate</span></div>
                                <div class="kpi-value" style="font-size:22px;"><?= $kycPct ?>%</div>
                                <div class="progress-track">
                                    <div class="progress-fill" style="width:<?= min(100, max(0, $kycPct)) ?>%;"></div>
                                </div>
                                <div class="kpi-sub" style="margin-top:4px;"><?= $counts["verified_kyc"] ?> of <?= $counts["beneficiaries"] ?> beneficiaries NID-verified</div>
                            </div>
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:10px;">
                                <div class="kpi-card" style="padding:12px;">
                                    <div class="kpi-value" style="font-size:16px;">৳<?= number_format($totalFund, 0) ?></div>
                                    <div class="kpi-label" style="font-size:10px;">Branch Funds</div>
                                </div>
                                <div class="kpi-card" style="padding:12px;">
                                    <div class="kpi-value" style="font-size:16px;"><?= $counts["verified_skills"] ?></div>
                                    <div class="kpi-label" style="font-size:10px;">Verified Skills</div>
                                </div>
                            </div>
                        </div>

                        <!-- Tab 2: Members -->
                        <div class="bento-panel" data-bento-panel="members">
                            <p class="preview-kicker" style="margin-bottom:2px;">Beneficiary Directory</p>
                            <p style="margin:0 0 12px;font-size:11.5px;color:var(--text-muted);">Recent KYC &amp; branch registrations.</p>
                            <div class="item-list">
                                <?php foreach ($recentMembers as $m): ?>
                                    <?php
                                        $fullName = $m["FirstName"] . " " . $m["LastName"];
                                        $ini = strtoupper(substr($m["FirstName"], 0, 1) . substr($m["LastName"], 0, 1));
                                        $dotColor = $m["KYC_Status"] === "Verified" ? "var(--success-dot)" : ($m["KYC_Status"] === "Pending" ? "var(--warning-dot)" : "var(--error-dot)");
                                    ?>
                                    <div class="item-row" style="padding:9px 11px;">
                                        <div class="item-row-left">
                                            <span class="avatar-circle" style="width:28px;height:28px;font-size:10.5px;">
                                                <?= htmlspecialchars($ini) ?>
                                                <span class="avatar-dot" style="background:<?= $dotColor ?>;"></span>
                                            </span>
                                            <div>
                                                <div class="item-row-title" style="font-size:12px;"><?= htmlspecialchars($fullName) ?></div>
                                                <div class="item-row-meta" style="font-size:10.5px;"><?= htmlspecialchars($m["Branch_Name"]) ?></div>
                                            </div>
                                        </div>
                                        <span data-status-pill><?= htmlspecialchars($m["KYC_Status"]) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Tab 3: Microfinance -->
                        <div class="bento-panel" data-bento-panel="finance">
                            <p class="preview-kicker" style="margin-bottom:2px;">Peer Lending &amp; Savings</p>
                            <p style="margin:0 0 12px;font-size:11.5px;color:var(--text-muted);">Backed by 10% locked guarantor collateral.</p>
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                                <div class="kpi-card" style="padding:14px;">
                                    <div class="kpi-label" style="font-size:10px;">Micro-Savings Pool</div>
                                    <div class="kpi-value" style="font-size:17px;">৳<?= number_format($counts["total_savings"], 0) ?></div>
                                    <div class="kpi-sub">Total member savings</div>
                                </div>
                                <div class="kpi-card" style="padding:14px;">
                                    <div class="kpi-label" style="font-size:10px;">Active Loans</div>
                                    <div class="kpi-value" style="font-size:17px;"><?= $totalLoans ?></div>
                                    <div class="kpi-sub">Weekly schedules live</div>
                                </div>
                            </div>
                            <div class="item-row" style="margin-top:10px;padding:10px 12px;">
                                <span style="font-size:12px;color:var(--text-medium);">Branch expenses logged</span>
                                <strong class="tabular" style="font-size:12.5px;">৳<?= number_format($totalExpenses, 2) ?></strong>
                            </div>
                        </div>

                        <!-- Tab 4: Open Jobs -->
                        <div class="bento-panel" data-bento-panel="jobs">
                            <p class="preview-kicker" style="margin-bottom:2px;">Skill-Matched Openings</p>
                            <p style="margin:0 0 12px;font-size:11.5px;color:var(--text-muted);">Jobs auto-close once vacancies fill.</p>
                            <div class="item-list">
                                <?php if (empty($openJobsPreview)): ?>
                                    <div class="empty-state" style="padding:16px;">All open seats are currently filled.</div>
                                <?php else: ?>
                                    <?php foreach ($openJobsPreview as $j): ?>
                                        <div class="item-row" style="padding:9px 11px;">
                                            <div>
                                                <div class="item-row-title" style="font-size:12px;"><?= htmlspecialchars($j["Title"]) ?></div>
                                                <div class="item-row-meta" style="font-size:10.5px;"><?= htmlspecialchars($j["CompanyName"]) ?> · ৳<?= number_format((float)$j["Salary"], 0) ?>/mo</div>
                                            </div>
                                            <span class="badge badge-success"><?= (int)$j["OpenSeats"] ?> seats</span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Live Branch Summary Table Card -->
    <section class="bento-card" style="margin-top:40px;">
        <div class="bento-card-head">
            <div>
                <h2>Live Branch Financial &amp; Placement Summary</h2>
                <p class="bento-card-desc">Real-time aggregates queried directly from the <code>v_branch_report</code> SQL view.</p>
            </div>
            <span class="badge badge-accent"><?= count($branches) ?> Active Branches</span>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Branch</th>
                        <th>District</th>
                        <th>Available Fund</th>
                        <th>Total Expenses</th>
                        <th>Active Loans</th>
                        <th>Overdue Rate</th>
                        <th>Hired Beneficiaries</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($branches as $row): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($row["Branch_Name"]) ?></strong></td>
                        <td><?= htmlspecialchars($row["District"]) ?></td>
                        <td class="tabular">৳<?= number_format((float)$row["AvailableFund"], 2) ?></td>
                        <td class="tabular">৳<?= number_format((float)$row["TotalExpenses"], 2) ?></td>
                        <td class="tabular"><?= (int)$row["ActiveLoans"] ?></td>
                        <td class="tabular"><?= number_format((float)$row["OverdueInstallmentRatePct"], 2) ?>%</td>
                        <td><span class="badge badge-success"><?= (int)$row["HiredBeneficiaries"] ?> hired</span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- 4-Role Feature Strip -->
    <section class="feature-strip">
        <div class="feature-tile">
            <span class="feature-icon">01</span>
            <h3>Branch Admins</h3>
            <p>Approve peer-backed loans, manage installment fines, log expenses, and track live branch reports.</p>
        </div>
        <div class="feature-tile">
            <span class="feature-icon">02</span>
            <h3>Field Officers</h3>
            <p>Verify beneficiary National IDs (KYC) and assess real work skills before loans or job matching unlock.</p>
        </div>
        <div class="feature-tile">
            <span class="feature-icon">03</span>
            <h3>Beneficiaries</h3>
            <p>Form peer lending groups, build locked micro-savings, verify skills, apply to matched jobs, and track salary slips.</p>
        </div>
        <div class="feature-tile">
            <span class="feature-icon">04</span>
            <h3>Employers</h3>
            <p>Post skill-gated roles with automatic seat limits, run interviews, and disburse salary-linked loan repayments.</p>
        </div>
    </section>
</div>

<script src="assets/app.js"></script>
</body>
</html>
