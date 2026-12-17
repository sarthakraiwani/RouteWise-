<?php
ini_set('session.gc_maxlifetime', '86400');
session_start();
require_once __DIR__ . "/db_connect.php";

// Admin authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.html");
    exit();
}

// Fetch destinations and count their attractions
$query = "
    SELECT
        d.Dest_Id,
        d.Name,
        d.City,
        d.State,
        d.Ratings,
        d.Images,
        COUNT(p.Place_Id) AS Total_Attractions
    FROM destination d
    LEFT JOIN places p ON d.Dest_Id = p.Dest_Id
    GROUP BY
        d.Dest_Id,
        d.Name,
        d.City,
        d.State,
        d.Ratings,
        d.Images
    ORDER BY d.Dest_Id DESC
";

$result = mysqli_query($conn, $query);

if (!$result) {
    die("Database error: " . mysqli_error($conn));
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Destinations | RouteWise Admin</title>

    <link rel="stylesheet" href="style.css">
</head>

<body>
    <?php if (isset($_GET['error'])): ?>
     <script>
        alert(<?php echo json_encode($_GET['error']); ?>);
     </script>
     <?php endif; ?>

      <?php if (isset($_GET['deleted'])): ?>
      <script>
        alert("Destination deleted successfully!");
      </script>
    <?php endif; ?>

    <!-- Navigation -->
    <div class="navbar">

        <div class="logo">RouteWise Admin</div>

        <div class="nav-links">
            <a href="admin_dashboard.php">Dashboard</a>
            <a href="logout.php">Logout</a>
        </div>

    </div>

    <main>

        <h1>Manage Destinations</h1>

        <p>View, edit and manage destinations available on RouteWise.</p>

        <br>

        <a href="add_destination.php" class="button">
            + Add New Destination
        </a>

        <br><br>
           
        <div class="attractions-grid">
         
            <?php if (mysqli_num_rows($result) > 0): ?>

                <?php while ($row = mysqli_fetch_assoc($result)): ?>

                    <div class="attraction-card">

                        <!-- Destination Image -->
                        <?php if (!empty($row['Images'])): ?>

                            <?php
                                $imagePath = $row['Images'];

                                // Support old filenames and new relative paths
                                if (strpos($imagePath, '/') === false) {
                                    $imagePath = "images/destinations/" . $imagePath;
                                }
                            ?>

                            <img
                                src="<?php echo htmlspecialchars($imagePath); ?>"
                                alt="<?php echo htmlspecialchars($row['Name']); ?>"
                                style="width:100%; height:200px; object-fit:cover;"
                            >

                        <?php endif; ?>

                        

                        <div class="attraction-card-content">

                            <h3>
                                <?php echo htmlspecialchars($row['Name']); ?>
                            </h3>

                            <p>
                                <?php echo htmlspecialchars($row['City']); ?>,
                                <?php echo htmlspecialchars($row['State']); ?>
                            </p>

                            <p>
                                Rating:
                                <?php echo htmlspecialchars($row['Ratings']); ?>/5
                            </p>

                            <p>
                                Destination ID:
                                <?php echo htmlspecialchars($row['Dest_Id']); ?>
                            </p>

                            <p>
                                <strong>
                                    Total Attractions:
                                    <?php echo (int)$row['Total_Attractions']; ?>
                                </strong>
                            </p>

                            <br>

                            <!-- Edit Destination -->
                            <a
                                href="edit_destination.php?id=<?php echo (int)$row['Dest_Id']; ?>"
                                class="button"
                            >
                                Edit Destination
                            </a>

                            <br><br>

                            <!-- Manage Attractions -->
                            <a
                                href="manage_attractions.php?dest_id=<?php echo (int)$row['Dest_Id']; ?>"
                                class="button"
                            >
                                Manage Attractions
                            </a>
                           
                          <form action="delete_destination.php" method="POST"
                          class="delete-destination-form"
                          onsubmit="return confirm('Are you sure you want to delete this destination and all its attractions? This action cannot be undone.');">

                          <input type="hidden" name="dest_id"
                         value="<?php echo (int)$row['Dest_Id']; ?>">

                         <button type="submit">
                             Delete Destination
                            </button>

                           </form>
                         
                        </div>

                    </div>

                <?php endwhile; ?>

            <?php else: ?>

                <p>No destinations have been added yet.</p>

            <?php endif; ?>

        </div>

    </main>

</body>
</html>

<?php
mysqli_free_result($result);
?>