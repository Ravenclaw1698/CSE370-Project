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
        $success = "Account created! You can now <a href='login.php'>Login</a>.";
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        $error = "Registration failed: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html>
<head><title>Register - NGO Portal</title></head>
<body>
    <h2>Create Account</h2>
    <?php if ($error): ?><p style="color:red;"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <?php if ($success): ?><p style="color:green;"><?= $success ?></p><?php endif; ?>

    <form method="POST">
        <label>Account Role:</label><br>
        <select name="role" id="role" onchange="toggleFields()">
            <option value="beneficiary">Beneficiary</option>
            <option value="employer">Employer</option>
            <option value="officer">Field Officer</option>
            <option value="admin">Branch Admin</option>
        </select><br><br>

        <!-- Common USER fields -->
        First Name: <input type="text" name="first_name" required><br>
        Last Name: <input type="text" name="last_name" required><br>
        Email: <input type="email" name="email" required><br>
        Phone: <input type="text" name="phone" required><br>
        Password: <input type="password" name="password" required><br><br>

        <!-- Branch dropdown (used by Beneficiary, Officer, Admin) -->
        <div id="branch_box">
            Branch:
            <select name="branch_id">
                <?php foreach ($branches as $b): ?>
                    <option value="<?= $b['BranchID'] ?>"><?= htmlspecialchars($b['Branch_Name']) ?></option>
                <?php endforeach; ?>
            </select><br><br>
        </div>

        <!-- Role-specific fields -->
        <div id="beneficiary_fields">
            NID: <input type="text" name="nid"><br>
            Date of Birth: <input type="date" name="dob"><br>
            Household Income: <input type="number" step="0.01" name="income" value="0"><br><br>
        </div>

        <div id="employer_fields" style="display:none;">
            Company Name: <input type="text" name="company_name"><br>
            Trade License: <input type="text" name="trade_license"><br>
            Industry Sector: <input type="text" name="industry_sector"><br>
            Company Address: <input type="text" name="company_address"><br><br>
        </div>

        <div id="officer_fields" style="display:none;">
            Officer Code: <input type="text" name="officer_code"><br>
            Assigned Zone: <input type="text" name="assigned_zone"><br><br>
        </div>

        <div id="admin_fields" style="display:none;">
            Admin Code: <input type="text" name="admin_code"><br><br>
        </div>

        <button type="submit">Register</button>
    </form>

    <p>Already have an account? <a href="login.php">Login</a></p>

    <script>
    function toggleFields() {
        const role = document.getElementById("role").value;
        document.getElementById("branch_box").style.display         = (role === "employer") ? "none" : "block";
        document.getElementById("beneficiary_fields").style.display = (role === "beneficiary") ? "block" : "none";
        document.getElementById("employer_fields").style.display    = (role === "employer") ? "block" : "none";
        document.getElementById("officer_fields").style.display     = (role === "officer") ? "block" : "none";
        document.getElementById("admin_fields").style.display       = (role === "admin") ? "block" : "none";
    }
    </script>
</body>
</html>