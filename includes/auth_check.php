<?php
require_once __DIR__ . "/../config/db.php";

function requireRole($allowedRole) {
    if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== $allowedRole) {
        header("Location: ../auth/login.php");
        exit;
    }
}
?>