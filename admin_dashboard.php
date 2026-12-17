<?php
ini_set('session.gc_maxlifetime', '86400');
session_start();
require_once __DIR__ . "/db_connect.php";

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

// Get dashboard statistics
$users = mysqli_fetch_assoc(
    mysqli_query($conn, "SELECT COUNT(*) AS total FROM user")
)['total'];

$destinations = mysqli_fetch_assoc(
    mysqli_query($conn, "SELECT COUNT(*) AS total FROM destination")
)['total'];

$places = mysqli_fetch_assoc(
    mysqli_query($conn, "SELECT COUNT(*) AS total FROM places")
)['total'];

$trips = mysqli_fetch_assoc(
    mysqli_query($conn, "SELECT COUNT(*) AS total FROM trip")
)['total'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | RouteWise</title>
   <link rel="stylesheet" href="style.css">

   
</head>

<body>

<div class="navbar">
    <div class="logo">RouteWise Admin</div>
    <div class="nav-links">
        <a href="logout.php">Logout</a>
    </div>
</div>

<div class="admin-content">

    <h1>Welcome, <?php echo htmlspecialchars(
        $_SESSION['admin_username']
    ); ?>!</h1>

    <p>Manage your RouteWise travel-planning platform.</p>

    <div class="admin-stats">

        <div class="admin-stat">
            Registered Users
            <h2><?php echo $users; ?></h2>
        </div>

        <div class="admin-stat">
            Destinations
            <h2><?php echo $destinations; ?></h2>
        </div>

        <div class="admin-stat">
            Tourist Attractions
            <h2><?php echo $places; ?></h2>
        </div>

        <div class="admin-stat">
            Total Trips
            <h2><?php echo $trips; ?></h2>
        </div>

    </div>

    <div class="admin-links">
        <a class="button" href="admin_users_panel.php">Manage Users</a>
        <a class="button" href="manage_destinations.php">
            Manage Destinations
        </a>
       
        <a class="button" href="view_trips.php">
            View All Trips
        </a>
    </div>

</div>

</body>
</html>
