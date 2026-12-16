<?php
require_once "../config/db.php";

$error = "";

if($_SERVER["REQUEST_METHOD"] === "POST"){
$email = trim($_POST["email"]);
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
    $stmt->bind_param("s", $email); // "s" = string
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    // 2. Verify hashed password
    if ($user && password_verify($password, $user["Password"])) {
        session_regenerate_id(true); // security best practice
        $_SESSION["user_id"] = $user["UserID"];
        $_SESSION["name"]    = $user["FirstName"];
        $_SESSION["role"]    = $user["role"];

        // 3. Redirect to the matching role dashboard
        header("Location: ../" . $user["role"] . "/dashboard.php");
        exit;
    } else {
        $error = "Invalid email or password.";
    }
}
?>
<!DOCTYPE html>
<html>
<head><title>Login - NGO Portal</title></head>
<body>
    <h2>Login</h2>
    <?php if ($error): ?>
        <p style="color:red;"><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <form method="POST">
        <label>Email:</label><br>
        <input type="email" name="email" required><br><br>

        <label>Password:</label><br>
        <input type="password" name="password" required><br><br>

        <button type="submit">Login</button>
    </form>
</body>
</html>