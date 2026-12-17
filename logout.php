
<?php
ini_set('session.gc_maxlifetime', '86400');
session_start();

unset($_SESSION['admin_id']);
unset($_SESSION['admin_username']);

session_regenerate_id(true);

header("Location: admin_login.html");
exit();
?>
