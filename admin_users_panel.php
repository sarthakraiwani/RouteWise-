<?php
ini_set('session.gc_maxlifetime', '86400');
session_start();
require_once __DIR__ . "/db_connect.php";

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../admin_dashboard.php");
    exit();
}

$search = trim($_GET['search'] ?? '');

if ($search !== '') {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT User_Id, Name, Phone, Email
         FROM user
         WHERE Name LIKE ?
            OR Email LIKE ?
            OR Phone LIKE ?
         ORDER BY User_Id DESC"
    );

    $term = "%" . $search . "%";

    mysqli_stmt_bind_param(
        $stmt, "sss", $term, $term, $term
    );
} else {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT User_Id, Name, Phone, Email
         FROM user
         ORDER BY User_Id DESC"
    );
}

mysqli_stmt_execute($stmt);
$users = mysqli_stmt_get_result($stmt);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users | RouteWise</title>
    <link rel="stylesheet" href="style.css">

    <style>
        .users-container {
            max-width: 1100px;
            margin: 35px auto;
            padding: 20px;
        }

        .user-search {
            display: flex;
            gap: 10px;
            margin: 20px 0;
        }

        .user-search input {
            flex: 1;
            min-width: 0;
        }

        .users-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            color: #263238;
        }

        .users-table th,
        .users-table td {
            padding: 14px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }

        .users-table th {
            background: #e9f2f1;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        @media(max-width:600px) {
            .user-search {
                flex-direction: column;
            }
        }
    </style>
</head>

<body>

<div class="navbar">
    <div class="logo">RouteWise Admin</div>
    <div class="nav-links">
        <a href="admin_dashboard.php">Dashboard</a>
        <a href="logout.php">Logout</a>
    </div>
</div>

<div class="users-container">

    <h1>Manage Registered Users</h1>

    <p>View and search users registered on RouteWise.</p>

    <form method="GET" class="user-search">
        <input
            type="text"
            name="search"
            placeholder="Search by name, email or phone..."
            value="<?php echo htmlspecialchars($search); ?>"
        >

        <button type="submit">Search</button>

        
    </form>

    <div class="table-wrapper">

        <table class="users-table">
            <thead>
                <tr>
                    <th>User ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                </tr>
            </thead>

            <tbody>

            <?php if (mysqli_num_rows($users) > 0) { ?>

                <?php while ($user = mysqli_fetch_assoc($users)) { ?>

                    <tr>
                        <td><?php echo (int)$user['User_Id']; ?></td>

                        <td>
                            <?php echo htmlspecialchars($user['Name']); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($user['Email']); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($user['Phone']); ?>
                        </td>
                    </tr>

                <?php } ?>

            <?php } else { ?>

                <tr>
                    <td colspan="4">No users found.</td>
                </tr>

            <?php } ?>

            </tbody>
        </table>

    </div>

</div>

</body>
</html>

<?php
mysqli_stmt_close($stmt);
?>
