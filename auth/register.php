<?php
require_once "../config/db.php";

$error   = "";
$success = "";

// Load branches dynamically for the dropdown
$branches = $conn->query("SELECT BranchID, Branch_Name FROM BRANCH")->fetch_all(MYSQLI_ASSOC);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $role      = $_POST["role"];
    $firstName = trim($_POST["first_name"]);
    $lastName  = trim($_POST["last_name"]);
    $email     = trim($_POST["email"]);
    $phone     = trim($_POST["phone"]);
    $password  = password_hash($_POST["password"], PASSWORD_DEFAULT);

    try {
        $conn->begin_transaction();

        // 1. Insert into base USER table
        $stmt = $conn->prepare("INSERT INTO `USER` (FirstName, LastName, Email, Password) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $firstName, $lastName, $email, $password);
        $stmt->execute();
        $userId = $conn->insert_id;

        // 2. Insert phone into USER_PHONE
        $stmtPhone = $conn->prepare("INSERT INTO USER_PHONE (UserID, Phone) VALUES (?, ?)");
        $stmtPhone->bind_param("is", $userId, $phone);
        $stmtPhone->execute();

        // 3. Insert into the matching role subtype table
        if ($role === "beneficiary") {
            $branchId = (int)$_POST["branch_id"];
            $nid      = trim($_POST["nid"]);
            $dob      = $_POST["dob"];
            $income   = (float)$_POST["income"];

            $s = $conn->prepare("
                INSERT INTO BENEFICIARY (UserID, BranchID, NID, DateOfBirth, Household_Income, KYC_Status)
                VALUES (?, ?, ?, ?, ?, 'Pending')
            ");
            $s->bind_param("iissd", $userId, $branchId, $nid, $dob, $income);
            $s->execute();

            // 4. Open a 0-balance savings account automatically
            $sa = $conn->prepare("INSERT INTO SAVINGS_ACCOUNT (BeneficiaryUserID, Current_Balance, LockedAmount, OpenedDate) VALUES (?, 0.00, 0.00, CURDATE())");
            $sa->bind_param("i", $userId);
            $sa->execute();

        } elseif ($role === "employer") {
            $company = trim($_POST["company_name"]);
            $license = trim($_POST["trade_license"]);
            $sector  = trim($_POST["industry_sector"]);
            $address = trim($_POST["company_address"]);

            $s = $conn->prepare("INSERT INTO EMPLOYER (UserID, CompanyName, Trade_License, IndustrySector, Company_Address) VALUES (?, ?, ?, ?, ?)");
            $s->bind_param("issss", $userId, $company, $license, $sector, $address);
            $s->execute();

        } elseif ($role === "officer") {
            $branchId = (int)$_POST["branch_id"];
            $code     = trim($_POST["officer_code"]);
            $zone     = trim($_POST["assigned_zone"]);

            $s = $conn->prepare("INSERT INTO FIELD_OFFICER (UserID, BranchID, OfficerCode, AssignedZone) VALUES (?, ?, ?, ?)");
            $s->bind_param("iiss", $userId, $branchId, $code, $zone);
            $s->execute();

        } elseif ($role === "admin") {
            $branchId = (int)$_POST["branch_id"];
            $code     = trim($_POST["admin_code"]);

            $s = $conn->prepare("INSERT INTO BRANCH_ADMIN (UserID, BranchID, AdminCode, AppointedDate) VALUES (?, ?, ?, CURDATE())");
            $s->bind_param("iis", $userId, $branchId, $code);
            $s->execute();
        }

        $conn->commit();
        $success = "Account created successfully! You can now sign in with your email and password.";
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        $error = "Registration failed: " . $e->getMessage();
    }
}

// Live metrics for right panel
$panelStats = [
    "total_fund"   => 0.0,
    "active_loans" => 0,
    "hired_total"  => 0,
    "branches"     => count($branches),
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
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create account — Uddog Portal</title>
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
            <div class="auth-card wide animate-in">
                <div class="segmented-tabs" role="tablist" aria-label="Account mode">
                    <a href="login.php" class="segmented-tab" role="tab" aria-selected="false">Sign in</a>
                    <a href="register.php" class="segmented-tab active" role="tab" aria-selected="true">Create account</a>
                </div>

                <h1 class="auth-title">Start with Uddog</h1>
                <p class="auth-subtitle">
                    Register as a Beneficiary, Employer, Field Officer, or Branch Admin.
                </p>

                <?php if ($error): ?>
                    <div class="alert alert-error" role="alert" style="margin-top:16px;">
                        <svg viewBox="0 0 16 16" width="16" height="16" style="flex-shrink:0;margin-top:2px;" aria-hidden="true">
                            <path d="M8 1.75 15 14H1L8 1.75Z" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/>
                            <path d="M8 6.25v3.5M8 11.6v.1" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
                        </svg>
                        <span><?= htmlspecialchars($error) ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success" role="status" style="margin-top:16px;">
                        <span><?= htmlspecialchars($success) ?> <a href="login.php" style="font-weight:600;color:inherit;text-decoration:underline;">Sign in now &rarr;</a></span>
                    </div>
                <?php endif; ?>

                <form method="POST" class="auth-form">
                    <div class="field">
                        <label for="role">Account Role</label>
                        <div class="field-wrap">
                            <select name="role" id="role" onchange="toggleFields()">
                                <option value="beneficiary">Beneficiary (Loans, Savings &amp; Jobs)</option>
                                <option value="employer">Employer (Job Postings &amp; Payroll)</option>
                                <option value="officer">Field Officer (KYC &amp; Skill Verification)</option>
                                <option value="admin">Branch Admin (Fund, Approvals &amp; Reports)</option>
                            </select>
                        </div>
                    </div>

                    <div class="field-row">
                        <div class="field">
                            <label for="first_name">First Name</label>
                            <div class="field-wrap">
                                <input id="first_name" type="text" name="first_name" placeholder="Rahima" required>
                            </div>
                        </div>
                        <div class="field">
                            <label for="last_name">Last Name</label>
                            <div class="field-wrap">
                                <input id="last_name" type="text" name="last_name" placeholder="Begum" required>
                            </div>
                        </div>
                    </div>

                    <div class="field-row">
                        <div class="field">
                            <label for="reg-email">Email</label>
                            <div class="field-wrap">
                                <input id="reg-email" type="email" name="email" placeholder="you@example.com" required>
                            </div>
                        </div>
                        <div class="field">
                            <label for="phone">Phone</label>
                            <div class="field-wrap">
                                <input id="phone" type="text" name="phone" placeholder="017XXXXXXXX" required>
                            </div>
                        </div>
                    </div>

                    <div class="field">
                        <label for="reg-password">Password</label>
                        <div class="field-wrap has-trailing">
                            <input id="reg-password" type="password" name="password" placeholder="Choose a strong password" required>
                            <button
                                type="button"
                                class="icon-btn field-trailing"
                                data-pw-toggle="reg-password"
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
                        <div id="pw-meter" class="pw-meter" style="display:none;">
                            <div class="pw-bars">
                                <div class="pw-bars-track">
                                    <div class="pw-bar"><span></span></div>
                                    <div class="pw-bar"><span></span></div>
                                    <div class="pw-bar"><span></span></div>
                                    <div class="pw-bar"><span></span></div>
                                </div>
                                <span id="pw-strength-label" class="pw-strength-label"></span>
                            </div>
                            <ul class="pw-rules">
                                <li id="r-len">6+ characters</li>
                                <li id="r-case">Upper &amp; lower case</li>
                                <li id="r-num">A number</li>
                                <li id="r-sym">A symbol</li>
                            </ul>
                        </div>
                    </div>

                    <div id="branch_box" class="field">
                        <label for="branch_id">Assigned NGO Branch</label>
                        <div class="field-wrap">
                            <select id="branch_id" name="branch_id">
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?= $b['BranchID'] ?>"><?= htmlspecialchars($b['Branch_Name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Role-specific fields -->
                    <div id="beneficiary_fields" style="display:flex;flex-direction:column;gap:12px;">
                        <div class="field">
                            <label for="nid">National ID (NID)</label>
                            <div class="field-wrap">
                                <input id="nid" type="text" name="nid" placeholder="17-digit National ID">
                            </div>
                        </div>
                        <div class="field-row">
                            <div class="field">
                                <label for="dob">Date of Birth</label>
                                <div class="field-wrap">
                                    <input id="dob" type="date" name="dob">
                                </div>
                            </div>
                            <div class="field">
                                <label for="income">Household Income (৳)</label>
                                <div class="field-wrap">
                                    <input id="income" type="number" step="0.01" name="income" value="0">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="employer_fields" style="display:none;flex-direction:column;gap:12px;">
                        <div class="field-row">
                            <div class="field">
                                <label>Company Name</label>
                                <div class="field-wrap"><input type="text" name="company_name" placeholder="Desh Textiles Ltd."></div>
                            </div>
                            <div class="field">
                                <label>Trade License</label>
                                <div class="field-wrap"><input type="text" name="trade_license" placeholder="TL-DHK-2026-001"></div>
                            </div>
                        </div>
                        <div class="field-row">
                            <div class="field">
                                <label>Industry Sector</label>
                                <div class="field-wrap"><input type="text" name="industry_sector" placeholder="Garments & Apparel"></div>
                            </div>
                            <div class="field">
                                <label>Company Address</label>
                                <div class="field-wrap"><input type="text" name="company_address" placeholder="Mirpur, Dhaka"></div>
                            </div>
                        </div>
                    </div>

                    <div id="officer_fields" style="display:none;flex-direction:column;gap:12px;">
                        <div class="field-row">
                            <div class="field">
                                <label>Officer Code</label>
                                <div class="field-wrap"><input type="text" name="officer_code" placeholder="OFF-DHK-205"></div>
                            </div>
                            <div class="field">
                                <label>Assigned Zone</label>
                                <div class="field-wrap"><input type="text" name="assigned_zone" placeholder="Mirpur Section 10"></div>
                            </div>
                        </div>
                    </div>

                    <div id="admin_fields" style="display:none;flex-direction:column;gap:12px;">
                        <div class="field">
                            <label>Admin Code</label>
                            <div class="field-wrap"><input type="text" name="admin_code" placeholder="ADM-CTG-002"></div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-lg btn-block" style="margin-top:4px;">Create account</button>
                </form>
            </div>
        </div>

        <footer class="auth-footer">
            <span class="tabular">© 2026 Uddog NGO Microfinance · CSE370</span>
            <span>Atomic multi-table registration transaction</span>
        </footer>
    </main>

    <!-- Right Split-Screen Brand Panel -->
    <aside class="auth-aside" aria-label="Portal overview">
        <div class="brand-panel">
            <div class="dot-grid" aria-hidden="true"></div>
            <div class="panel-glow" aria-hidden="true"></div>

            <div class="status-pill">
                <span class="live-dot" aria-hidden="true"></span>
                <span>Instant savings account onboarding</span>
            </div>

            <div class="panel-preview-stack">
                <div class="preview-card">
                    <p class="preview-kicker">Portal Impact · Live DB</p>
                    <div class="preview-metric-row">
                        <span class="preview-metric-val">৳<?= number_format((float)$panelStats["total_fund"], 0) ?></span>
                        <span class="preview-metric-unit">branch cash</span>
                        <span class="preview-delta"><?= (int)$panelStats["branches"] ?> branches</span>
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:16px;">
                        <div style="padding:10px 12px;border-radius:10px;background:var(--muted);border:1px solid var(--border-soft);">
                            <div class="tabular" style="font-size:18px;font-weight:600;color:var(--text-strong);"><?= (int)$panelStats["active_loans"] ?></div>
                            <div style="font-size:11px;color:var(--text-muted);">Active Loans</div>
                        </div>
                        <div style="padding:10px 12px;border-radius:10px;background:var(--muted);border:1px solid var(--border-soft);">
                            <div class="tabular" style="font-size:18px;font-weight:600;color:var(--text-strong);"><?= (int)$panelStats["hired_total"] ?></div>
                            <div style="font-size:11px;color:var(--text-muted);">Hired Beneficiaries</div>
                        </div>
                    </div>
                </div>

                <div class="timeline-card">
                    <div class="timeline-head">
                        <span>What happens when you register</span>
                        <span class="badge badge-accent">ACID</span>
                    </div>
                    <ol class="timeline-list">
                        <li>
                            <span class="t-dot" style="background:var(--accent);"></span>
                            <span class="t-code">USER</span>
                            <span>Hashed credentials &amp; phone stored securely</span>
                        </li>
                        <li>
                            <span class="t-dot" style="background:var(--warning-dot);"></span>
                            <span class="t-code">ROLE</span>
                            <span>Linked to subtype table (KYC starts Pending)</span>
                        </li>
                        <li>
                            <span class="t-dot" style="background:var(--success-dot);"></span>
                            <span class="t-code">SAVINGS</span>
                            <span>Beneficiaries auto-receive a micro-savings account</span>
                        </li>
                    </ol>
                </div>
            </div>

            <figure class="quote-block">
                <svg viewBox="0 0 24 18" width="20" height="15" style="color:var(--accent);" aria-hidden="true">
                    <path d="M0 18V10.5C0 4.6 3.1 1.1 9.2 0l1 2.6C6.6 3.6 5 5.7 4.9 8.6H9.6V18H0Zm14.4 0V10.5C14.4 4.6 17.5 1.1 23.6 0l1 2.6c-3.6 1-5.2 3.1-5.3 6h4.7V18h-9.6Z" fill="currentColor"/>
                </svg>
                <blockquote>
                    Officer-verified skills give local employers confidence to hire directly from our lending groups, closing the loop on financial inclusion.
                </blockquote>
                <figcaption>
                    <span class="avatar-circle">NJ<span class="avatar-dot"></span></span>
                    <div>
                        <div style="font-size:13px;font-weight:600;color:var(--text-strong);">Nusrat Jahan</div>
                        <div style="font-size:12px;color:var(--text-muted);">Field Officer, Mirpur Section 10–12</div>
                    </div>
                </figcaption>
            </figure>
        </div>
    </aside>
</div>

<script>
function toggleFields() {
    const role = document.getElementById("role").value;
    document.getElementById("branch_box").style.display         = (role === "employer") ? "none" : "flex";
    document.getElementById("beneficiary_fields").style.display = (role === "beneficiary") ? "flex" : "none";
    document.getElementById("employer_fields").style.display    = (role === "employer") ? "flex" : "none";
    document.getElementById("officer_fields").style.display     = (role === "officer") ? "flex" : "none";
    document.getElementById("admin_fields").style.display       = (role === "admin") ? "flex" : "none";
}
</script>
<script src="../assets/app.js"></script>
</body>
</html>
