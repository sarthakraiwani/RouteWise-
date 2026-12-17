<?php
ini_set('session.gc_maxlifetime', '86400');
session_start();
require_once __DIR__ . "/db_connect.php";

// Admin authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.html");
    exit();
}

// Search and filter
$search = trim($_GET['search'] ?? "");
$status = $_GET['status'] ?? "all";

if (!in_array($status, ["all", "active", "deleted"], true)) {
    $status = "all";
}

// Build query
$query = "
    SELECT
        t.Trip_Id,
        t.User_Id,
        t.Category,
        t.Date_Of_Trip,
        t.End_Date_Of_Trip,
        t.Start_Location,
        t.End_Location,
        t.Number_Of_People,
        t.Is_Deleted,
        t.Deleted_At,
        u.Name AS User_Name,
        u.Email AS User_Email,
        u.Phone AS User_Phone,
        d.Name AS Destination_Name,
        d.City AS Destination_City,
        d.State AS Destination_State
    FROM trip t
    LEFT JOIN user u ON t.User_Id = u.User_Id
    LEFT JOIN destination d ON t.Dest_Id = d.Dest_Id
    WHERE 1 = 1
";

$params = [];
$types = "";

// Search condition
if ($search !== "") {
    $query .= "
        AND (
            u.Name LIKE ?
            OR u.Email LIKE ?
            OR d.Name LIKE ?
            OR d.City LIKE ?
            OR CAST(t.Trip_Id AS CHAR) LIKE ?
        )
    ";

    $keyword = "%" . $search . "%";

    $params = array_merge(
        $params,
        [$keyword, $keyword, $keyword, $keyword, $keyword]
    );

    $types .= "sssss";
}

// Status filter
if ($status === "active") {
    $query .= " AND t.Is_Deleted = 0";
} elseif ($status === "deleted") {
    $query .= " AND t.Is_Deleted = 1";
}

$query .= " ORDER BY t.Trip_Id DESC";

$stmt = mysqli_prepare($conn, $query);

if (!$stmt) {
    die("Unable to load trips: " . mysqli_error($conn));
}

if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

// Statistics
$statsQuery = "
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN Is_Deleted = 0 THEN 1 ELSE 0 END) AS active,
        SUM(CASE WHEN Is_Deleted = 1 THEN 1 ELSE 0 END) AS deleted
    FROM trip
";

$statsResult = mysqli_query($conn, $statsQuery);
$stats = mysqli_fetch_assoc($statsResult);

$totalTrips = (int)$stats['total'];
$activeTrips = (int)$stats['active'];
$deletedTrips = (int)$stats['deleted'];
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>View All Trips | RouteWise Admin</title>

    <link rel="stylesheet" href="style.css">

    <style>
        .trip-admin-container {
            width: 92%;
            max-width: 1200px;
            margin: 35px auto;
        }

        .trip-statistics {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin: 25px 0;
        }

        .trip-stat-card {
            padding: 22px;
            border-radius: 12px;
            background: #ffffff;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.08);
        }

        .trip-stat-card h2 {
            margin: 10px 0 0;
        }

        .trip-filters {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin: 25px 0;
            align-items: center;
        }

        .trip-filters input,
        .trip-filters select {
            padding: 11px;
            border: 1px solid #ccc;
            border-radius: 6px;
        }

        .trip-table-wrapper {
            overflow-x: auto;
            background: white;
            border-radius: 10px;
            padding: 15px;
        }

        .trip-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        .trip-table th,
        .trip-table td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        .trip-table th {
            background: #f4f1ff;
        }

        .trip-status {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: bold;
        }

        .active-status {
            background: #d9f8e5;
            color: #137333;
        }

        .deleted-status {
            background: #ffe0e0;
            color: #b42318;
        }

        .details-button {
            display: inline-block;
            padding: 7px 12px;
            background: #6546c7;
            color: white;
            border-radius: 5px;
            text-decoration: none;
        }

        .empty-message {
            text-align: center;
            padding: 30px;
        }

        @media (max-width: 700px) {
            .trip-statistics {
                grid-template-columns: 1fr;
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

    <main class="trip-admin-container">

        <h1>All User Trips</h1>

        <p>View and monitor all trips created by RouteWise users.</p>

        <!-- Statistics -->

        <div class="trip-statistics">

            <div class="trip-stat-card">
                Total Trips
                <h2><?php echo $totalTrips; ?></h2>
            </div>

            <div class="trip-stat-card">
                Active Trips
                <h2><?php echo $activeTrips; ?></h2>
            </div>

            <div class="trip-stat-card">
                Deleted Trips
                <h2><?php echo $deletedTrips; ?></h2>
            </div>

        </div>

        <!-- Search and Filter -->

        <form method="GET" class="trip-filters">

            <input
                type="text"
                name="search"
                placeholder="Search user, destination or trip ID"
                value="<?php echo htmlspecialchars($search); ?>"
            >

            <select name="status">

                <option value="all"
                    <?php echo $status === "all" ? "selected" : ""; ?>>
                    All Trips
                </option>

                <option value="active"
                    <?php echo $status === "active" ? "selected" : ""; ?>>
                    Active Trips
                </option>

                <option value="deleted"
                    <?php echo $status === "deleted" ? "selected" : ""; ?>>
                    Deleted Trips
                </option>

            </select>

            <button type="submit">Apply Filter</button>

            <a href="view_trips.php" class="button">Reset</a>

        </form>

        <!-- Trips Table -->

        <div class="trip-table-wrapper">

            <table class="trip-table">

                <thead>

                    <tr>
                        <th>Trip ID</th>
                        <th>User</th>
                        <th>Destination</th>
                        <th>Category</th>
                        <th>Start Date</th>
                        <th>End Date</th>
                        <th>People</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                    <?php if (mysqli_num_rows($result) > 0): ?>

                        <?php while ($row = mysqli_fetch_assoc($result)): ?>

                            <tr>

                                <td>
                                    #<?php echo (int)$row['Trip_Id']; ?>
                                </td>

                                <td>
                                    <strong>
                                        <?php echo htmlspecialchars($row['User_Name'] ?? 'Unknown'); ?>
                                    </strong>
                                    <br>
                                    <small>
                                        <?php echo htmlspecialchars($row['User_Email'] ?? ''); ?>
                                    </small>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($row['Destination_Name'] ?? 'Unknown'); ?>

                                    <br>

                                    <small>
                                        <?php echo htmlspecialchars($row['Destination_City'] ?? ''); ?>
                                    </small>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($row['Category']); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($row['Date_Of_Trip']); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($row['End_Date_Of_Trip']); ?>
                                </td>

                                <td>
                                    <?php echo (int)$row['Number_Of_People']; ?>
                                </td>

                                <td>

                                    <?php if ((int)$row['Is_Deleted'] === 1): ?>

                                        <span class="trip-status deleted-status">
                                            Deleted
                                        </span>

                                    <?php else: ?>

                                        <span class="trip-status active-status">
                                            Active
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <a
                                        class="details-button"
                                        href="view_trip_details.php?trip_id=<?php echo (int)$row['Trip_Id']; ?>"
                                    >
                                        View Details
                                    </a>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="9" class="empty-message">
                                No trips found.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </main>

</body>
</html>

<?php
mysqli_stmt_close($stmt);
?>