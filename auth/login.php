<?php
require_once "../config/db.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email    = trim($_POST["email"]);
    $password = $_POST["password"];

    $sql = "SELECT u.UserID, u.FirstName, u.Password,
                CASE
                    WHEN ba.UserID IS NOT NULL THEN 'admin'
                    WHEN fo.UserID IS NOT NULL THEN 'officer'
                    WHEN b.UserID  IS NOT NULL THEN 'beneficiary'
                    WHEN e.UserID  IS NOT NULL THEN 'employer'
                END AS role
            FROM `USER` u
            LEFT JOIN BRANCH_ADMIN ba  ON u.UserID = ba.UserID
            LEFT JOIN FIELD_OFFICER fo ON u.UserID = fo.UserID
            LEFT JOIN BENEFICIARY b    ON u.UserID = b.UserID
            LEFT JOIN EMPLOYER e       ON u.UserID = e.UserID
            WHERE u.Email = ?";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    // Verify hashed password
    if ($user && password_verify($password, $user["Password"])) {
        session_regenerate_id(true);
        $_SESSION["user_id"] = $user["UserID"];
        $_SESSION["name"]    = $user["FirstName"];
        $_SESSION["role"]    = $user["role"];

        header("Location: ../" . $user["role"] . "/dashboard.php");
        exit;
    } else {
        $error = "That email and password don't match. Check for typos or pick a demo account below.";
    }
}

// Live metrics for the split-screen brand panel
$panelStats = [
    "total_fund"   => 0.0,
    "active_loans" => 0,
    "hired_total"  => 0,
    "branches"     => 0,
];
try {
    $resStats = $conn->query("
        SELECT COUNT(*) AS branches,
               COALESCE(SUM(AvailableFund), 0) AS total_fund,
               COALESCE(SUM(ActiveLoans), 0) AS active_loans,
               COALESCE(SUM(HiredBeneficiaries), 0) AS hired_total
        FROM v_branch_report
    ");
    if ($resStats && ($row = $resStats->fetch_assoc())) {
        $panelStats = $row;
    }
} catch (Throwable $e) {
    // Fallback to zeroed defaults if view unavailable
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign in — Uddog Portal</title>
    <script>
        (function(){
            var t = localStorage.getItem("portal_theme");
            if (t === "dark" || t === "light") document.documentElement.setAttribute("data-theme", t);
        })();
    </script>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<div class="auth-shell">
    <!-- Left Auth Column -->
    <main class="auth-main">
        <header class="auth-header">
            <a href="../index.php" class="brand-link">
                <span class="brand-mark">
                    <svg viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                        <path d="M2.5 11.5 8 3l2.2 3.6L13.5 5 10 12.5 7.6 9.4 2.5 11.5Z"/>
                    </svg>
                </span>
                <span>Uddog Portal</span>
            </a>
            <div class="auth-header-actions">
                <a href="../index.php" class="btn btn-ghost btn-sm">Public Overview</a>
                <button type="button" class="btn btn-secondary btn-sm" data-theme-toggle>
                    <span data-theme-label>Dark</span>
                </button>
            </div>
        </header>

        <div class="auth-center">
            <div class="auth-card animate-in">
                <div class="segmented-tabs" role="tablist" aria-label="Account mode">
                    <a href="login.php" class="segmented-tab active" role="tab" aria-selected="true">Sign in</a>
                    <a href="register.php" class="segmented-tab" role="tab" aria-selected="false">Create account</a>
                </div>

                <h1 class="auth-title">Welcome back</h1>
                <p class="auth-subtitle">
                    Peer microfinance, officer-verified skills, and salary-linked repayment in one portal.
                </p>

                <?php if ($error): ?>
                    <div class="alert alert-error" role="alert" style="margin-top:18px;">
                        <svg viewBox="0 0 16 16" width="16" height="16" style="flex-shrink:0;margin-top:2px;" aria-hidden="true">
                            <path d="M8 1.75 15 14H1L8 1.75Z" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/>
                            <path d="M8 6.25v3.5M8 11.6v.1" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
                        </svg>
                        <span><?= htmlspecialchars($error) ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" class="auth-form">
                    <div class="field">
                        <label for="login-email">Email address</label>
                        <div class="field-wrap">
                            <input
                                id="login-email"
                                type="email"
                                name="email"
                                placeholder="admin@ngo.org"
                                value="<?= htmlspecialchars($_POST["email"] ?? "") ?>"
                                autocomplete="email"
                                required
                            >
                        </div>
                    </div>

                    <div class="field">
                        <div class="field-head">
                            <label for="login-password">Password</label>
                        </div>
                        <div class="field-wrap has-trailing">
                            <input
                                id="login-password"
                                type="password"
                                name="password"
                                placeholder="Your password"
                                autocomplete="current-password"
                                required
                            >
                            <button
                                type="button"
                                class="icon-btn field-trailing"
                                data-pw-toggle="login-password"
                                aria-label="Show password"
                                aria-pressed="false"
                            >
                                <svg data-eye-open viewBox="0 0 16 16" width="16" height="16" aria-hidden="true">
                                    <path d="M1.5 8S4 3.5 8 3.5 14.5 8 14.5 8 12 12.5 8 12.5 1.5 8 1.5 8Z" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linejoin="round"/>
                                    <circle cx="8" cy="8" r="2" fill="none" stroke="currentColor" stroke-width="1.3"/>
                                    <path d="M2.5 2.5 13.5 13.5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/>
                                </svg>
                                <svg data-eye-closed style="display:none;" viewBox="0 0 16 16" width="16" height="16" aria-hidden="true">
                                    <path d="M1.5 8S4 3.5 8 3.5 14.5 8 14.5 8 12 12.5 8 12.5 1.5 8 1.5 8Z" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linejoin="round"/>
                                    <circle cx="8" cy="8" r="2" fill="none" stroke="currentColor" stroke-width="1.3"/>
                                </svg>
                            </button>
                        </div>
                        <div class="field-hint warning" data-caps-for="login-password" style="display:none;">
                            Caps Lock is on
                        </div>
                    </div>

                    <button type="submit" class="btn btn-lg btn-block" style="margin-top:4px;">Sign in</button>
                </form>

                <div class="divider-label"><span>Quick-fill demo roles (pw: password)</span></div>
                <div class="demo-grid">
                    <button type="button" class="demo-chip" data-demo-email="admin@ngo.org">
                        <strong>Branch Admin</strong>
                        <span>admin@ngo.org</span>
                    </button>
                    <button type="button" class="demo-chip" data-demo-email="officer@ngo.org">
                        <strong>Field Officer</strong>
                        <span>officer@ngo.org</span>
                    </button>
                    <button type="button" class="demo-chip" data-demo-email="rahima@mail.com">
                        <strong>Beneficiary</strong>
                        <span>rahima@mail.com</span>
                    </button>
                    <button type="button" class="demo-chip" data-demo-email="hr@deshtextiles.com">
                        <strong>Employer</strong>
                        <span>hr@deshtextiles.com</span>
                    </button>
                </div>
            </div>
        </div>

        <footer class="auth-footer">
            <span class="tabular">© 2026 Uddog NGO Microfinance · CSE370</span>
            <span>Role-based access · Transactional MySQL RDBMS</span>
        </footer>
    </main>

    <!-- Right Split-Screen Brand Panel -->
    <aside class="auth-aside" aria-label="Portal live summary">
        <div class="brand-panel">
            <div class="dot-grid" aria-hidden="true"></div>
            <div class="panel-glow" aria-hidden="true"></div>

            <div class="status-pill">
                <span class="live-dot" aria-hidden="true"></span>
                <span>All branches active</span>
                <span style="opacity:0.4;">·</span>
                <span class="tabular"><?= (int)$panelStats["branches"] ?> live branches</span>
            </div>

            <div class="panel-preview-stack">
                <div class="preview-card">
                    <p class="preview-kicker">NGO Branch Liquidity · Live</p>
                    <div class="preview-metric-row">
                        <span class="preview-metric-val">৳<?= number_format((float)$panelStats["total_fund"], 0) ?></span>
                        <span class="preview-metric-unit">available</span>
                        <span class="preview-delta"><?= (int)$panelStats["active_loans"] ?> active loans</span>
                    </div>
                    <svg viewBox="-4 -6 308 96" style="margin-top:14px;width:100%;height:88px;overflow:visible;" aria-hidden="true">
                        <defs>
                            <linearGradient id="auth-area-grad" x1="0" x2="0" y1="0" y2="1">
                                <stop offset="0%" stop-color="var(--accent)" stop-opacity="0.24"/>
                                <stop offset="100%" stop-color="var(--accent)" stop-opacity="0"/>
                            </linearGradient>
                        </defs>
                        <line x1="0" x2="300" y1="22" y2="22" stroke="var(--border)" stroke-width="1"/>
                        <line x1="0" x2="300" y1="45" y2="45" stroke="var(--border)" stroke-width="1"/>
                        <line x1="0" x2="300" y1="68" y2="68" stroke="var(--border)" stroke-width="1"/>
                        <path d="M0,70 L30,66 L60,64 L90,59 L120,61 L150,52 L180,46 L210,42 L240,34 L270,29 L300,20" fill="none" stroke="var(--border-strong)" stroke-width="1.25" stroke-dasharray="3 3"/>
                        <path d="M0,74 L30,71 L60,62 L90,56 L120,49 L150,45 L180,35 L210,31 L240,22 L270,17 L300,12 L300,84 L0,84 Z" fill="url(#auth-area-grad)"/>
                        <path d="M0,74 L30,71 L60,62 L90,56 L120,49 L150,45 L180,35 L210,31 L240,22 L270,17 L300,12" fill="none" stroke="var(--accent)" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"/>
                        <circle cx="300" cy="12" r="4" fill="var(--surface)" stroke="var(--accent)" stroke-width="2"/>
                    </svg>
                </div>

                <div class="timeline-card">
                    <div class="timeline-head">
                        <span>Automated RDBMS Lifecycle</span>
                        <span class="badge badge-success"><?= (int)$panelStats["hired_total"] ?> hired</span>
                    </div>
                    <ol class="timeline-list">
                        <li>
                            <span class="t-dot" style="background:var(--accent);"></span>
                            <span class="t-code">STEP 01</span>
                            <span>Field officer verifies NID &amp; work skills</span>
                        </li>
                        <li>
                            <span class="t-dot" style="background:var(--warning-dot);"></span>
                            <span class="t-code">STEP 02</span>
                            <span>2 peer guarantors lock 10% micro-savings</span>
                        </li>
                        <li>
                            <span class="t-dot" style="background:var(--accent);"></span>
                            <span class="t-code">STEP 03</span>
                            <span>Admin disburses loan &amp; installment schedule</span>
                        </li>
                        <li>
                            <span class="t-dot" style="background:var(--success-dot);"></span>
                            <span class="t-code">STEP 04</span>
                            <span>Employer hires &amp; payroll auto-repays loan</span>
                        </li>
                    </ol>
                </div>
            </div>

            <figure class="quote-block">
                <svg viewBox="0 0 24 18" width="20" height="15" style="color:var(--accent);" aria-hidden="true">
                    <path d="M0 18V10.5C0 4.6 3.1 1.1 9.2 0l1 2.6C6.6 3.6 5 5.7 4.9 8.6H9.6V18H0Zm14.4 0V10.5C14.4 4.6 17.5 1.1 23.6 0l1 2.6c-3.6 1-5.2 3.1-5.3 6h4.7V18h-9.6Z" fill="currentColor"/>
                </svg>
                <blockquote>
                    When microfinance connects directly to verified skills and fair employment, families build both savings and lasting careers.
                </blockquote>
                <figcaption>
                    <span class="avatar-circle">TI<span class="avatar-dot"></span></span>
                    <div>
                        <div style="font-size:13px;font-weight:600;color:var(--text-strong);">Tariqul Islam</div>
                        <div style="font-size:12px;color:var(--text-muted);">Branch Admin, Mirpur Central Branch</div>
                    </div>
                </figcaption>
            </figure>
        </div>
    </aside>
</div>
<script src="../assets/app.js"></script>
</body>
</html>
