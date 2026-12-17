<?php
ini_set('session.gc_maxlifetime', '86400');
session_start();

require_once __DIR__ . "/db_connect.php";

if (isset($_SESSION['admin_id'])) {
    header("Location: admin_dashboard.php");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = mysqli_prepare(
        $conn,
        "SELECT Admin_Id, Username, Password, Role
         FROM admin
         WHERE Username = ?
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, "s", $username);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $admin = mysqli_fetch_assoc($result);

    if (
        $admin &&
        (int)$admin['Role'] === 1 &&
        password_verify($password, $admin['Password'])
    ) {
        session_regenerate_id(true);

        $_SESSION['admin_id'] = $admin['Admin_Id'];
        $_SESSION['admin_username'] = $admin['Username'];

        mysqli_stmt_close($stmt);

        header("Location: admin_dashboard.php");
        exit();

    } else {
        mysqli_stmt_close($stmt);

        header("Location: admin_login.html?error=1");
        exit();
    }
}

header("Location: admin_login.html");
exit();
?>
