<?php
ini_set('session.gc_maxlifetime', '86400');
session_start();
require_once __DIR__ . "/db_connect.php";

// Admin authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.html");
    exit();
}

// Validate Trip ID
$trip_id = filter_input(INPUT_GET, 'trip_id', FILTER_VALIDATE_INT);

if (!$trip_id || $trip_id <= 0) {
    header("Location: view_trips.php");
    exit();
}

// Fetch complete trip and user information
$query = "
    SELECT
        t.Trip_Id,
        t.User_Id,
        t.Dest_Id,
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
        d.State AS Destination_State,
        d.Ratings AS Destination_Rating,
        d.Images AS Destination_Image

    FROM trip t

    LEFT JOIN user u
        ON t.User_Id = u.User_Id

    LEFT JOIN destination d
        ON t.Dest_Id = d.Dest_Id

    WHERE t.Trip_Id = ?

    LIMIT 1
";

$stmt = mysqli_prepare($conn, $query);

if (!$stmt) {
    die("Unable to prepare trip details query: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($stmt, "i", $trip_id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$trip = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

// Redirect if trip does not exist
if (!$trip) {
    header("Location: view_trips.php");
    exit();
}

// Fetch selected attractions
$placesQuery = "
    SELECT
        p.Place_Id,
        p.Name,
        p.Location,
        p.Category,
        p.Ratings,
        p.Opening,
        p.Closing,
        p.Images

    FROM trip_places tp

    INNER JOIN places p
        ON tp.Place_Id = p.Place_Id

    WHERE tp.Trip_Id = ?

    ORDER BY p.Name
";

$placesStmt = mysqli_prepare($conn, $placesQuery);

if (!$placesStmt) {
    die("Unable to load selected attractions.");
}

mysqli_stmt_bind_param($placesStmt, "i", $trip_id);
mysqli_stmt_execute($placesStmt);

$placesResult = mysqli_stmt_get_result($placesStmt);

$places = [];

while ($row = mysqli_fetch_assoc($placesResult)) {
    $places[] = $row;
}

mysqli_stmt_close($placesStmt);

// Fetch itinerary schedule
// Fetch itinerary schedule
$itineraryQuery = "
    SELECT
        Itineary_Id,
        Trip_Id,
        Day_Number,
        Start_Time,
        End_Time,
        Sequence_Number
    FROM itineary_items
    WHERE Trip_Id = ?
    ORDER BY Day_Number, Sequence_Number, Start_Time
";

$itineraryStmt = mysqli_prepare($conn, $itineraryQuery);

if (!$itineraryStmt) {
    die("Itinerary SQL Error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($itineraryStmt, "i", $trip_id);
mysqli_stmt_execute($itineraryStmt);

$itineraryResult = mysqli_stmt_get_result($itineraryStmt);

$itinerary = [];

while ($row = mysqli_fetch_assoc($itineraryResult)) {
    $itinerary[] = $row;
}

mysqli_stmt_close($itineraryStmt);

// Format time
function formatTripTime($time) {
    if (empty($time)) {
        return "Not specified";
    }

    return date("h:i A", strtotime($time));
}

// Destination image path
$destinationImage = "";

if (!empty($trip['Destination_Image'])) {

    $destinationImage = trim($trip['Destination_Image']);
    $destinationImage = str_replace('\\', '/', $destinationImage);
    $destinationImage = ltrim($destinationImage, '/');

    if (strpos($destinationImage, 'images/destinations/') !== 0) {
        $destinationImage = "images/destinations/" . $destinationImage;
    }

    $destinationImage = implode(
        '/',
        array_map('rawurlencode', explode('/', $destinationImage))
    );
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Trip Details | RouteWise Admin</title>

    <link rel="stylesheet" href="style.css">

    <style>

        .details-container {
            width: 90%;
            max-width: 1100px;
            margin: 35px auto;
            color: #29243d;
        }

        .details-container h1 {
            color: #35215f;
            margin-bottom: 10px;
        }

        .details-container h2 {
            color: #49327c;
            margin-bottom: 18px;
        }

        .details-container p {
            color: #444;
        }

        .details-card {
            background: #fff;
            padding: 25px;
            border-radius: 12px;
            margin: 25px 0;
            box-shadow: 0 3px 12px rgba(0,0,0,0.08);
        }

        .details-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
        }

        .detail-item {
            padding: 12px;
            background: #f7f5ff;
            border-radius: 8px;
        }

        .detail-item strong {
            display: block;
            color: #6546c7;
            margin-bottom: 6px;
        }

        .detail-item span {
            color: #29243d;
            overflow-wrap: anywhere;
        }

        .trip-status {
            display: inline-block;
            padding: 7px 15px;
            border-radius: 20px;
            font-weight: bold;
            font-size: 13px;
        }

        .active-status {
            background: #d9f8e5;
            color: #137333;
        }

        .deleted-status {
            background: #ffe0e0;
            color: #b42318;
        }

        .destination-image {
            width: 100%;
            max-width: 350px;
            height: 210px;
            object-fit: cover;
            border-radius: 10px;
            margin-bottom: 15px;
        }

        .places-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 18px;
        }

        .place-card {
            background: #f8f6ff;
            padding: 18px;
            border-radius: 10px;
            color: #333;
        }

        .place-card h3 {
            color: #49327c;
            margin-bottom: 10px;
        }

        .place-card p {
            margin: 7px 0;
        }

        .schedule-table-wrapper {
            overflow-x: auto;
        }

        .schedule-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            min-width: 500px;
        }

        .schedule-table th,
        .schedule-table td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid #eee;
            color: #333;
        }

        .schedule-table th {
            background: #eee9ff;
            color: #35215f;
        }

        .empty-message {
            padding: 20px;
            text-align: center;
            color: #777;
            background: #f8f6ff;
            border-radius: 8px;
        }

        .deleted-notice {
            background: #fff0f0;
            border-left: 5px solid #d93025;
            padding: 15px;
            border-radius: 6px;
            color: #a32222;
            margin: 20px 0;
        }

        .deleted-notice strong {
            color: #a32222;
        }

        .back-button {
            display: inline-block;
            margin-bottom: 15px;
            text-decoration: none;
        }

        @media(max-width: 650px) {
            .details-grid {
                grid-template-columns: 1fr;
            }

            .details-container {
                width: 94%;
            }
        }

    </style>

</head>

<body>

    <!-- Navigation -->

    <div class="navbar">

        <div class="logo">
            RouteWise Admin
        </div>

        <div class="nav-links">
            <a href="admin_dashboard.php">Dashboard</a>
            <a href="view_trips.php">All Trips</a>
            <a href="logout.php">Logout</a>
        </div>

    </div>


    <main class="details-container">

        <a href="view_trips.php" class="button back-button">
            ← Back to All Trips
        </a>

        <h1>Trip Details</h1>

        <p>
            Complete information about this user's trip.
        </p>


        <!-- Trip Status -->

        <div class="details-card">

            <h2>Trip #<?php echo (int)$trip['Trip_Id']; ?></h2>

            <?php if ((int)$trip['Is_Deleted'] === 1): ?>

                <span class="trip-status deleted-status">
                    Deleted Trip
                </span>

                <div class="deleted-notice">

                    <strong>This trip has been deleted by the user.</strong>

                    <br><br>

                    Deletion Date:

                    <?php
                    echo !empty($trip['Deleted_At'])
                        ? htmlspecialchars($trip['Deleted_At'])
                        : "Not recorded";
                    ?>

                </div>

            <?php else: ?>

                <span class="trip-status active-status">
                    Active Trip
                </span>

            <?php endif; ?>

        </div>


        <!-- User Information -->

        <div class="details-card">

            <h2>User Information</h2>

            <div class="details-grid">

                <div class="detail-item">
                    <strong>User ID</strong>
                    <span>
                        <?php echo (int)$trip['User_Id']; ?>
                    </span>
                </div>

                <div class="detail-item">
                    <strong>Name</strong>
                    <span>
                        <?php echo htmlspecialchars($trip['User_Name'] ?? 'Unknown'); ?>
                    </span>
                </div>

                <div class="detail-item">
                    <strong>Email</strong>
                    <span>
                        <?php echo htmlspecialchars($trip['User_Email'] ?? 'Not available'); ?>
                    </span>
                </div>

                <div class="detail-item">
                    <strong>Phone</strong>
                    <span>
                        <?php echo htmlspecialchars($trip['User_Phone'] ?? 'Not available'); ?>
                    </span>
                </div>

            </div>

        </div>


        <!-- Destination Information -->

        <div class="details-card">

            <h2>Destination Information</h2>

            <?php if ($destinationImage !== ""): ?>

                <img
                    src="<?php echo htmlspecialchars($destinationImage); ?>"
                    alt="Destination"
                    class="destination-image"
                >

            <?php endif; ?>

            <div class="details-grid">

                <div class="detail-item">
                    <strong>Destination</strong>
                    <span>
                        <?php echo htmlspecialchars($trip['Destination_Name'] ?? 'Unknown'); ?>
                    </span>
                </div>

                <div class="detail-item">
                    <strong>City</strong>
                    <span>
                        <?php echo htmlspecialchars($trip['Destination_City'] ?? 'Not available'); ?>
                    </span>
                </div>

                <div class="detail-item">
                    <strong>State</strong>
                    <span>
                        <?php echo htmlspecialchars($trip['Destination_State'] ?? 'Not available'); ?>
                    </span>
                </div>

                <div class="detail-item">
                    <strong>Destination Rating</strong>
                    <span>
                        <?php echo htmlspecialchars($trip['Destination_Rating'] ?? 'Not available'); ?>
                    </span>
                </div>

            </div>

        </div>


        <!-- Trip Information -->

        <div class="details-card">

            <h2>Travel Information</h2>

            <div class="details-grid">

                <div class="detail-item">
                    <strong>Trip Category</strong>
                    <span>
                        <?php echo htmlspecialchars($trip['Category']); ?>
                    </span>
                </div>

                <div class="detail-item">
                    <strong>Number of People</strong>
                    <span>
                        <?php echo (int)$trip['Number_Of_People']; ?>
                    </span>
                </div>

                <div class="detail-item">
                    <strong>Starting Location</strong>
                    <span>
                        <?php echo htmlspecialchars($trip['Start_Location']); ?>
                    </span>
                </div>

                <div class="detail-item">
                    <strong>Ending Location</strong>
                    <span>
                        <?php echo htmlspecialchars($trip['End_Location']); ?>
                    </span>
                </div>

                <div class="detail-item">
                    <strong>Start Date</strong>
                    <span>
                        <?php echo htmlspecialchars($trip['Date_Of_Trip']); ?>
                    </span>
                </div>

                <div class="detail-item">
                    <strong>End Date</strong>
                    <span>
                        <?php echo htmlspecialchars($trip['End_Date_Of_Trip']); ?>
                    </span>
                </div>

            </div>

        </div>


        <!-- Selected Attractions -->

        <div class="details-card">

            <h2>Selected Tourist Attractions</h2>

            <?php if (count($places) > 0): ?>

                <div class="places-grid">

                    <?php foreach ($places as $place): ?>

                        <div class="place-card">

                            <h3>
                                <?php echo htmlspecialchars($place['Name']); ?>
                            </h3>

                            <p>
                                <strong>Place ID:</strong>
                                <?php echo (int)$place['Place_Id']; ?>
                            </p>

                            <p>
                                <strong>Location:</strong>
                                <?php echo htmlspecialchars($place['Location'] ?? 'Not available'); ?>
                            </p>

                            <p>
                                <strong>Category:</strong>
                                <?php echo htmlspecialchars($place['Category'] ?? 'Not available'); ?>
                            </p>

                            <p>
                                <strong>Rating:</strong>
                                <?php echo htmlspecialchars($place['Ratings'] ?? 'Not available'); ?>
                            </p>

                            <p>
                                <strong>Opening:</strong>
                                <?php echo htmlspecialchars($place['Opening'] ?? 'Not available'); ?>
                            </p>

                            <p>
                                <strong>Closing:</strong>
                                <?php echo htmlspecialchars($place['Closing'] ?? 'Not available'); ?>
                            </p>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="empty-message">
                    No attractions were selected for this trip.
                </div>

            <?php endif; ?>

        </div>


        <!-- Itinerary Information -->

        <div class="details-card">

            <h2>Itinerary Schedule</h2>

            <?php if (count($itinerary) > 0): ?>

                <div class="schedule-table-wrapper">

                    <table class="schedule-table">

                        <thead>

                            <tr>
                                <th>Itinerary ID</th>
                                <th>Day</th>
                                <th>Sequence</th>
                                <th>Start Time</th>
                                <th>End Time</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($itinerary as $item): ?>

                                <tr>

                                    <td>
                                        <?php echo (int)$item['Itineary_Id']; ?>
                                    </td>

                                    <td>
                                        Day <?php echo (int)$item['Day_Number']; ?>
                                    </td>

                                    <td>
                                        <?php echo (int)$item['Sequence_Number']; ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars(formatTripTime($item['Start_Time'])); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars(formatTripTime($item['End_Time'])); ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="empty-message">
                    No itinerary schedule has been created for this trip.
                </div>

            <?php endif; ?>

        </div>


        <a href="view_trips.php" class="button">
            ← Back to All Trips
        </a>

    </main>

</body>
</html>