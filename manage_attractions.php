<?php
ini_set('session.gc_maxlifetime', '86400');
session_start();

require_once __DIR__ . "/db_connect.php";

// Admin authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.html");
    exit();
}

// Validate destination ID
$dest_id = filter_input(INPUT_GET, 'dest_id', FILTER_VALIDATE_INT);

if (!$dest_id || $dest_id <= 0) {
    header("Location: manage_destinations.php?error=Invalid+destination");
    exit();
}

// Fetch destination details
$destQuery = $conn->prepare(
    "SELECT Dest_Id, Name, City, State
     FROM destination
     WHERE Dest_Id = ?"
);

$destQuery->bind_param("i", $dest_id);
$destQuery->execute();

$destination = $destQuery->get_result()->fetch_assoc();
$destQuery->close();

if (!$destination) {
    header("Location: manage_destinations.php?error=Destination+not+found");
    exit();
}

// Fetch attractions belonging to this destination
$placeQuery = $conn->prepare("
    SELECT Place_Id, Name, Location, Ratings,
           Opening, Closing, Category, Images
    FROM places
    WHERE Dest_Id = ?
    ORDER BY Place_Id DESC
");

$placeQuery->bind_param("i", $dest_id);
$placeQuery->execute();

$result = $placeQuery->get_result();

$totalAttractions = $result->num_rows;
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Attractions | RouteWise Admin</title>

    <link rel="stylesheet" href="style.css">
</head>

<body>

    <!-- Navigation -->
    <div class="navbar">

        <div class="logo">RouteWise Admin</div>

        <div class="nav-links">
            <a href="admin_dashboard.php">Dashboard</a>
            <a href="manage_destinations.php">Destinations</a>
            <a href="logout.php">Logout</a>
        </div>

    </div>

    <main>

        <h1>Manage Attractions</h1>

        <h2>
            <?php echo htmlspecialchars($destination['Name']); ?>
        </h2>

        <p>
            <?php echo htmlspecialchars($destination['City']); ?>,
            <?php echo htmlspecialchars($destination['State']); ?>
        </p>

        <p>
            Total Attractions: <?php echo $totalAttractions; ?>
        </p>

        <br>

        <a href="manage_destinations.php" class="button">
            Back to Destinations
        </a>

        <a href="add_attraction.php?dest_id=<?php echo $dest_id; ?>"
           class="button">
            + Add New Attraction
        </a>

        <br><br>

        <!-- Temporary notification popups -->
        <?php if (isset($_GET['added'])): ?>
            <script>
                alert("Attraction added successfully!");
            </script>
        <?php endif; ?>

        <?php if (isset($_GET['updated'])): ?>
            <script>
                alert("Attraction updated successfully!");
            </script>
        <?php endif; ?>

        <?php if (isset($_GET['deleted'])): ?>
            <script>
                alert("Attraction deleted successfully!");
            </script>
        <?php endif; ?>

        <?php if (isset($_GET['error'])): ?>
            <script>
                alert(<?php echo json_encode($_GET['error']); ?>);
            </script>
        <?php endif; ?>

        <!-- Attractions Grid -->
        <div class="attractions-grid">

            <?php if ($totalAttractions > 0): ?>

                <?php while ($row = $result->fetch_assoc()): ?>

                    <div class="attraction-card">

                        <!-- Attraction Image -->
                        <?php if (!empty($row['Images'])): ?>
                            <?php
                            $imagePath = trim($row['Images']);
                            $imagePath = str_replace('\\', '/', $imagePath);
                            $imagePath = ltrim($imagePath, '/');

                            // Support old filenames, old places/ paths,
                            // and new images/places/ paths.
                            if (strpos($imagePath, 'images/places/') === 0) {
                                // Correct path already stored.
                            } elseif (strpos($imagePath, 'places/') === 0) {
                                $imagePath = 'images/' . $imagePath;
                            } else {
                                $imagePath = 'images/places/' . $imagePath;
                            }

                            // Encode spaces and special characters.
                            $imagePath = implode(
                                '/',
                                array_map('rawurlencode', explode('/', $imagePath))
                            );
                            ?>
                            <img
                                src="<?php echo htmlspecialchars($imagePath, ENT_QUOTES, 'UTF-8'); ?>"
                                alt="<?php echo htmlspecialchars($row['Name'], ENT_QUOTES, 'UTF-8'); ?>"
                            >
                        <?php endif; ?>

                        <div class="attraction-card-content">

                            <h3>
                                <?php echo htmlspecialchars($row['Name']); ?>
                            </h3>

                            <p>
                                <strong>Place ID:</strong>
                                <?php echo (int)$row['Place_Id']; ?>
                            </p>

                            <p>
                                <strong>Location:</strong>
                                <?php echo htmlspecialchars($row['Location']); ?>
                            </p>

                            <p>
                                <strong>Category:</strong>
                                <?php echo htmlspecialchars($row['Category']); ?>
                            </p>

                            <p>
                                <strong>Rating:</strong>
                                <?php echo htmlspecialchars($row['Ratings']); ?>/5
                            </p>

                            <p>
                                <strong>Opening:</strong>
                                <?php echo htmlspecialchars($row['Opening']); ?>
                            </p>

                            <p>
                                <strong>Closing:</strong>
                                <?php echo htmlspecialchars($row['Closing']); ?>
                            </p>

                            <br>

                            <!-- Edit Attraction -->
                            <a
                                href="edit_attraction.php?place_id=<?php echo (int)$row['Place_Id']; ?>&dest_id=<?php echo $dest_id; ?>"
                                class="button">
                                Edit Attraction
                            </a>

                            <!-- Delete Attraction -->
                            <form
                                action="delete_attraction.php"
                                method="POST"
                                class="delete-attraction-form"
                                onsubmit="return confirm('Are you sure you want to delete this attraction?');">

                                <input
                                    type="hidden"
                                    name="place_id"
                                    value="<?php echo (int)$row['Place_Id']; ?>">

                                <input
                                    type="hidden"
                                    name="dest_id"
                                    value="<?php echo $dest_id; ?>">

                                <button type="submit">
                                    Delete Attraction
                                </button>

                            </form>

                        </div>

                    </div>

                <?php endwhile; ?>

            <?php else: ?>

                <p>No attractions have been added for this destination yet.</p>

            <?php endif; ?>

        </div>

    </main>

</body>
</html>

<?php
$placeQuery->close();
mysqli_close($conn);
?>