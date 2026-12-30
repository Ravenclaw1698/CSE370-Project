<?php
/**
 * Shared Workspace Layout Shell (Bento Sidebar + Topbar + Theme System)
 * Keeps every role's pages visually unified without altering backend SQL/PHP logic.
 */

function portal_initials(string $name): string {
    $parts = preg_split('/\s+/', trim($name));
    $out = "";
    foreach ($parts as $p) {
        if ($p !== "") {
            $out .= strtoupper(substr($p, 0, 1));
        }
        if (strlen($out) >= 2) break;
    }
    return $out !== "" ? $out : "U";
}

function portal_svg_icon(string $name): string {
    $icons = [
        "dashboard" => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="3" width="6" height="6" rx="1.8"/><rect x="11" y="3" width="6" height="6" rx="1.8"/><rect x="3" y="11" width="6" height="6" rx="1.8"/><rect x="11" y="11" width="6" height="6" rx="1.8"/></svg>',
        "loans" => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="2.5" y="4.5" width="15" height="11" rx="2.2"/><path d="M2.5 8.5h15"/><circle cx="6.5" cy="12" r="1"/></svg>',
        "installments" => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="4" width="14" height="13" rx="2"/><path d="M7 2.5v3M13 2.5v3M3 8.5h14"/><path d="M7 12.5l2 2 4-4"/></svg>',
        "reports" => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 16V9M10 16V4M16 16v-5"/><path d="M2.5 16h15" stroke-linecap="round"/></svg>',
        "expenses" => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 3h12v14l-2.5-1.6L11 17l-2-1.6L6.5 17 4 15.4V3z"/><path d="M7 7.5h6M7 11h4" stroke-linecap="round"/></svg>',
        "savings" => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M10 2.5L3.5 6v4.5c0 4 2.8 6.4 6.5 7 3.7-.6 6.5-3 6.5-7V6L10 2.5z"/><path d="M7.5 10l1.8 1.8 3.5-3.6" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        "skills" => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M10 2.8l2.2 4.4 4.8.7-3.5 3.4.8 4.8L10 13.8l-4.3 2.3.8-4.8L3 7.9l4.8-.7L10 2.8z" stroke-linejoin="round"/></svg>',
        "jobs" => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="6.5" width="14" height="10" rx="2"/><path d="M7 6.5V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v1.5M3 10.5h14"/></svg>',
        "applicants" => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="7.5" cy="7" r="2.8"/><path d="M2.8 16a4.7 4.7 0 0 1 9.4 0"/><circle cx="14" cy="7.5" r="2.1"/><path d="M13.5 15.8a3.7 3.7 0 0 1 4-2.5"/></svg>',
        "payroll" => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="10" cy="10" r="7"/><path d="M10 6v8M12.3 8c0-1-1-1.6-2.3-1.6S7.7 7 7.7 8s.8 1.5 2.3 1.9 2.3.9 2.3 2-1 1.7-2.3 1.7-2.3-.7-2.3-1.7" stroke-linecap="round"/></svg>',
        "home" => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 9.5L10 3.5l7 6V16a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 3 16V9.5z"/></svg>',
        "logout" => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M7.5 16.5H4.8A1.8 1.8 0 0 1 3 14.7V5.3A1.8 1.8 0 0 1 4.8 3.5h2.7M13 13.5L16.5 10 13 6.5M16.5 10H8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        "sunmoon" => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M15.8 12.2A6.5 6.5 0 0 1 7.8 4.2a6.5 6.5 0 1 0 8 8z" stroke-linejoin="round"/></svg>',
        "menu" => '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M3.5 6h13M3.5 10h13M3.5 14h13" stroke-linecap="round"/></svg>',
        "brand" => '<svg viewBox="0 0 16 16" fill="currentColor"><path d="M2.5 11.5 8 3l2.2 3.6L13.5 5 10 12.5 7.6 9.4 2.5 11.5Z"/></svg>'
    ];
    return $icons[$name] ?? $icons["dashboard"];
}

function portal_sidebar_counts(mysqli $conn, string $role, int $userId): array {
    $counts = [];
    try {
        if ($role === "admin") {
            $s = $conn->prepare("SELECT BranchID FROM BRANCH_ADMIN WHERE UserID = ?");
            $s->bind_param("i", $userId);
            $s->execute();
            $br = $s->get_result()->fetch_assoc();
            if ($br) {
                $bid = (int)$br["BranchID"];
                $q1 = $conn->prepare("SELECT COUNT(*) c FROM LOAN WHERE BranchID = ? AND LoanStatus = 'Pending'");
                $q1->bind_param("i", $bid);
                $q1->execute();
                $counts["loans"] = (int)$q1->get_result()->fetch_assoc()["c"];

                $q2 = $conn->prepare("SELECT COUNT(*) c FROM INSTALLMENT i JOIN LOAN l ON i.LoanID = l.LoanID WHERE l.BranchID = ? AND i.Payment_Status IN ('Overdue','Partial')");
                $q2->bind_param("i", $bid);
                $q2->execute();
                $counts["installments"] = (int)$q2->get_result()->fetch_assoc()["c"];
            }
        } elseif ($role === "officer") {
            $s = $conn->prepare("SELECT BranchID FROM FIELD_OFFICER WHERE UserID = ?");
            $s->bind_param("i", $userId);
            $s->execute();
            $br = $s->get_result()->fetch_assoc();
            if ($br) {
                $bid = (int)$br["BranchID"];
                $q1 = $conn->prepare("SELECT COUNT(*) c FROM BENEFICIARY WHERE BranchID = ? AND KYC_Status = 'Pending'");
                $q1->bind_param("i", $bid);
                $q1->execute();
                $kycC = (int)$q1->get_result()->fetch_assoc()["c"];

                $q2 = $conn->prepare("SELECT COUNT(*) c FROM BENEFICIARY_SKILL bs JOIN BENEFICIARY b ON bs.BeneficiaryUserID = b.UserID WHERE b.BranchID = ? AND bs.VerificationStatus = 'Pending'");
                $q2->bind_param("i", $bid);
                $q2->execute();
                $skillC = (int)$q2->get_result()->fetch_assoc()["c"];
                $counts["dashboard"] = $kycC + $skillC;
            }
        } elseif ($role === "beneficiary") {
            $q1 = $conn->prepare("SELECT COUNT(*) c FROM v_skill_matched_jobs WHERE BeneficiaryUserID = ?");
            $q1->bind_param("i", $userId);
            $q1->execute();
            $counts["jobs"] = (int)$q1->get_result()->fetch_assoc()["c"];

            $q2 = $conn->prepare("SELECT COUNT(*) c FROM LOAN WHERE BeneficiaryUserID = ? AND LoanStatus IN ('Pending','Disbursed')");
            $q2->bind_param("i", $userId);
            $q2->execute();
            $counts["loans"] = (int)$q2->get_result()->fetch_assoc()["c"];
        } elseif ($role === "employer") {
            $q1 = $conn->prepare("SELECT COUNT(*) c FROM JOB_POSTING WHERE EmployerUserID = ? AND Status = 'Open'");
            $q1->bind_param("i", $userId);
            $q1->execute();
            $counts["jobs"] = (int)$q1->get_result()->fetch_assoc()["c"];

            $q2 = $conn->prepare("SELECT COUNT(*) c FROM APPLICATION a JOIN JOB_POSTING jp ON a.JobID = jp.JobID WHERE jp.EmployerUserID = ? AND a.StageStatus NOT IN ('Hired','Rejected')");
            $q2->bind_param("i", $userId);
            $q2->execute();
            $counts["applicants"] = (int)$q2->get_result()->fetch_assoc()["c"];
        }
    } catch (Throwable $e) {
        // Non-blocking: sidebar still renders cleanly even if counts fail
    }
    return $counts;
}

function render_app_start(string $title, string $subtitle = "", string $activeKey = "dashboard", ?mysqli $conn = null): void {
    $role   = $_SESSION["role"] ?? "user";
    $name   = $_SESSION["name"] ?? "User";
    $userId = (int)($_SESSION["user_id"] ?? 0);

    $counts = ($conn instanceof mysqli && $userId > 0)
        ? portal_sidebar_counts($conn, $role, $userId)
        : [];

    $roleLabels = [
        "admin"       => "Branch Admin",
        "officer"     => "Field Officer",
        "beneficiary" => "Beneficiary",
        "employer"    => "Employer",
    ];
    $roleLabel = $roleLabels[$role] ?? ucfirst($role);

    $navMap = [
        "admin" => [
            ["key" => "dashboard",    "label" => "Overview",       "href" => "dashboard.php",    "icon" => "dashboard"],
            ["key" => "loans",        "label" => "Loan Approvals", "href" => "loans.php",        "icon" => "loans",        "badge" => $counts["loans"] ?? 0],
            ["key" => "installments", "label" => "Installments",   "href" => "installments.php", "icon" => "installments", "badge" => $counts["installments"] ?? 0],
            ["key" => "expenses",     "label" => "Expenses",       "href" => "expenses.php",     "icon" => "expenses"],
            ["key" => "reports",      "label" => "Live Reports",   "href" => "reports.php",      "icon" => "reports"],
        ],
        "officer" => [
            ["key" => "dashboard",    "label" => "Verifications",  "href" => "dashboard.php",    "icon" => "dashboard",    "badge" => $counts["dashboard"] ?? 0],
        ],
        "beneficiary" => [
            ["key" => "dashboard",    "label" => "Overview",       "href" => "dashboard.php",    "icon" => "dashboard"],
            ["key" => "loans",        "label" => "Group & Loans",  "href" => "loans.php",        "icon" => "loans",        "badge" => $counts["loans"] ?? 0],
            ["key" => "savings",      "label" => "Micro-Savings",  "href" => "savings.php",      "icon" => "savings"],
            ["key" => "skills",       "label" => "My Skills",      "href" => "skills.php",       "icon" => "skills"],
            ["key" => "jobs",         "label" => "Matched Jobs",   "href" => "jobs.php",         "icon" => "jobs",         "badge" => $counts["jobs"] ?? 0],
            ["key" => "payroll",      "label" => "Salary & Pay",   "href" => "payroll.php",      "icon" => "payroll"],
        ],
        "employer" => [
            ["key" => "dashboard",    "label" => "Overview",       "href" => "dashboard.php",    "icon" => "dashboard"],
            ["key" => "jobs",         "label" => "Job Postings",   "href" => "jobs.php",         "icon" => "jobs",         "badge" => $counts["jobs"] ?? 0],
            ["key" => "applicants",   "label" => "Applicants",     "href" => "applicants.php",   "icon" => "applicants",   "badge" => $counts["applicants"] ?? 0],
            ["key" => "payroll",      "label" => "Monthly Payroll","href" => "payroll.php",      "icon" => "payroll"],
        ],
    ];
    $navItems = $navMap[$role] ?? [];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?> — Uddog Portal</title>
    <script>
        (function(){
            var t = localStorage.getItem("portal_theme");
            if (t === "dark" || t === "light") document.documentElement.setAttribute("data-theme", t);
        })();
    </script>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<div class="app-shell">
    <div id="sidebar-backdrop" class="sidebar-backdrop"></div>

    <aside id="app-sidebar" class="sidebar">
        <div class="sidebar-top">
            <div>
                <div class="window-dots" aria-hidden="true"><span></span><span></span><span></span></div>
                <a href="../index.php" class="brand-link">
                    <span class="brand-mark"><?= portal_svg_icon("brand") ?></span>
                    <span>Uddog Portal</span>
                </a>
            </div>
        </div>

        <div class="sidebar-section-label"><?= htmlspecialchars($roleLabel) ?> Workspace</div>
        <nav class="sidebar-nav" aria-label="Workspace navigation">
            <?php foreach ($navItems as $item): ?>
                <?php $isActive = ($item["key"] === $activeKey); ?>
                <a href="<?= htmlspecialchars($item["href"]) ?>" class="nav-item<?= $isActive ? " active" : "" ?>">
                    <?= portal_svg_icon($item["icon"]) ?>
                    <span><?= htmlspecialchars($item["label"]) ?></span>
                    <?php if (!empty($item["badge"])): ?>
                        <span class="nav-badge"><?= (int)$item["badge"] ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>

            <div class="sidebar-section-label" style="padding-left:6px;margin-top:10px;">Portal</div>
            <a href="../index.php" class="nav-item">
                <?= portal_svg_icon("home") ?>
                <span>Public Overview</span>
            </a>
        </nav>

        <div class="sidebar-footer">
            <div class="user-chip">
                <span class="avatar-circle">
                    <?= htmlspecialchars(portal_initials($name)) ?>
                    <span class="avatar-dot" aria-hidden="true"></span>
                </span>
                <div class="user-chip-info">
                    <span class="user-chip-name"><?= htmlspecialchars($name) ?></span>
                    <span class="user-chip-role"><?= htmlspecialchars($roleLabel) ?></span>
                </div>
            </div>
            <div class="sidebar-footer-actions">
                <button type="button" class="btn btn-secondary btn-sm" style="flex:1;" data-theme-toggle>
                    <?= portal_svg_icon("sunmoon") ?>
                    <span data-theme-label>Dark</span>
                </button>
                <a href="../auth/logout.php" class="btn btn-secondary btn-sm" style="flex:1;">
                    <?= portal_svg_icon("logout") ?>
                    <span>Logout</span>
                </a>
            </div>
        </div>
    </aside>

    <div class="workspace-main">
        <header class="workspace-topbar">
            <div class="topbar-left">
                <button type="button" id="mobile-menu-btn" class="icon-btn mobile-menu-btn" aria-label="Toggle menu">
                    <?= portal_svg_icon("menu") ?>
                </button>
                <div class="topbar-title-group">
                    <h1 class="topbar-title"><?= htmlspecialchars($title) ?></h1>
                    <?php if ($subtitle !== ""): ?>
                        <p class="topbar-subtitle"><?= htmlspecialchars($subtitle) ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <div style="display:flex;align-items:center;gap:10px;">
                <span class="status-pill" style="font-size:11.5px;">
                    <span class="live-dot" aria-hidden="true"></span>
                    <span><?= htmlspecialchars($roleLabel) ?></span>
                </span>
            </div>
        </header>

        <main class="workspace-body animate-in">
<?php
}

function render_app_end(): void {
    ?>
        </main>
    </div>
</div>
<script src="../assets/app.js"></script>
</body>
</html>
<?php
}
