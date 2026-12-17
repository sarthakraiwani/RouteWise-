<?php
require_once __DIR__ . "/db_connect.php";

$sql = "SELECT * FROM destination";
$result = mysqli_query($conn, $sql);

/**
 * Supports both legacy image values (e.g. jaipur.jpg) and values that
 * already include the folder prefix (e.g. images/destinations/photo.jpg).
 */
function destinationImageUrl($imageValue): string
{
    $imageValue = trim((string)$imageValue);
    $imageValue = str_replace('\\', '/', $imageValue);

    // Keep only the filename because this page supplies the folder prefix.
    $filename = basename($imageValue);

    // Encode spaces and special characters without changing directory structure.
    return 'images/destinations/' . rawurlencode($filename);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Explore Destinations | RouteWise</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="navbar">
        <div class="logo">RouteWise, Where to go next...</div>
        <div class="nav-links">
            <a href="index.html">Home</a>
            <a href="about.html">About</a>
            <a href="destinations.php" class="active">Destinations</a>
        </div>
    </div>

    <h1 style="text-align:center; margin-top:35px;">Explore Destinations</h1>
    <p style="text-align:center;">Discover places and plan your next adventure.</p>

    <div class="destinations-container">
        <?php if ($result && mysqli_num_rows($result) > 0) { ?>
            <?php while ($destination = mysqli_fetch_assoc($result)) {
                $imageUrl = destinationImageUrl($destination['Images'] ?? '');
            ?>
                <div class="destination-card">
                    <img
                        src="<?php echo htmlspecialchars($imageUrl, ENT_QUOTES, 'UTF-8'); ?>"
                        alt="<?php echo htmlspecialchars($destination['Name'], ENT_QUOTES, 'UTF-8'); ?>"
                        onerror="this.onerror=null; this.src='images/destinations/default.jpg';"
                    >
                    <h2 style="color: #172b4d;">
                        <?php echo htmlspecialchars($destination['Name']); ?>
                    </h2>
                    <p style="color: #555;">
                        📍 <?php echo htmlspecialchars($destination['City'] . ', ' . $destination['State']); ?>
                    </p>
                    <p style="color: #555;">
                        ⭐ Rating: <?php echo htmlspecialchars($destination['Ratings']); ?>/5
                    </p>
                    <a href="create_trip.php?dest_id=<?php echo (int)$destination['Dest_Id']; ?>" class="button">
                        Plan This Trip
                    </a>
                </div>
            <?php } ?>
        <?php } else { ?>
            <p>No destinations available yet.</p>
        <?php } ?>
    </div>
</body>
</html>
