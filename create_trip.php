<?php
session_start();
include "db_connect.php";

$message = "";
$today = date("Y-m-d");
$destinations = [];
$dest_result = mysqli_query($conn, "SELECT Dest_Id, Name, City, State FROM destination ORDER BY Name");
if ($dest_result) {
    while ($row = mysqli_fetch_assoc($dest_result)) {
        $destinations[] = $row;
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $category = trim($_POST['category'] ?? "");
    $start_date = $_POST['start_date'] ?? "";
    $end_date = $_POST['end_date'] ?? "";
    $start_location = trim($_POST['start_location'] ?? "");
    $dest_id = filter_input(INPUT_POST, 'dest_id', FILTER_VALIDATE_INT);
    $people = (int) ($_POST['number_of_people'] ?? 0);

    if (!$category || !$start_date || !$end_date || !$start_location || !$dest_id || $people < 1) {
        $message = "Please complete all fields correctly.";
    } elseif ($start_date < $today) {
        $message = "The trip start date cannot be in the past.";
    } elseif ($end_date < $start_date) {
        $message = "The end date cannot be before the start date.";
    } else {
        $find = mysqli_prepare($conn, "SELECT Dest_Id, Name, City FROM destination WHERE Dest_Id = ? LIMIT 1");
        mysqli_stmt_bind_param($find, "i", $dest_id);
        mysqli_stmt_execute($find);
        $dest = mysqli_fetch_assoc(mysqli_stmt_get_result($find));
        mysqli_stmt_close($find);

        if (!$dest) {
            $message = "Please choose a destination from the list.";
        } else {
            $destination_text = $dest['City'] ?: $dest['Name'];
            // Each anonymous trip receives an unguessable token stored in this visitor's PHP session.
            $trip_token = bin2hex(random_bytes(32));
            $expires_at = date('Y-m-d H:i:s', time() + 86400); // 24-hour expiry

            $sql = "INSERT INTO trip
                (User_Id, Dest_Id, Category, Date_Of_Trip, End_Date_Of_Trip,
                 Start_Location, End_Location, Number_Of_People, Trip_Token, Expires_At)
                VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = mysqli_prepare($conn, $sql);
            if (!$stmt) {
                $message = "Could not prepare your trip. Please try again.";
            } else {
                mysqli_stmt_bind_param($stmt, "isssssiss", $dest_id, $category,
                    $start_date, $end_date, $start_location, $destination_text, $people, $trip_token, $expires_at);
                if (mysqli_stmt_execute($stmt)) {
                    $trip_id = (int) mysqli_insert_id($conn);
                    $_SESSION['trip_id'] = $trip_id;
                    $_SESSION['trip_token'] = $trip_token;
                    mysqli_stmt_close($stmt);
                    header("Location: places.php?dest_id=" . $dest_id . "&trip_id=" . $trip_id);
                    exit();
                }
                $message = "Could not save your trip. Please try again.";
                mysqli_stmt_close($stmt);
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Your Trip | RouteWise</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="navbar">
        <div class="logo">RouteWise, Where to go next...</div>
        <div class="nav-links">
            <a href="index.html">Home</a>
            <a href="about.html">About</a>
            <a href="destinations.php">Destinations</a>
        </div>
    </div>

    <div class="trip-form">
        <h1>Plan Your Trip ✈️</h1>
        <?php if ($message !== "") { ?>
            <p class="error-message"><?php echo htmlspecialchars($message); ?></p>
        <?php } ?>

        <form method="POST" action="create_trip.php">
            <label for="category">Trip Category</label>
            <select id="category" name="category" required>
                <option value="">Choose a category</option>
                <option value="Solo">Solo</option>
                <option value="Family">Family</option>
                <option value="Friends">Friends</option>
                <option value="Couple">Couple</option>
            </select>

            <label for="start_date">Start Date</label>
            <input type="date" id="start_date" name="start_date" min="<?php echo htmlspecialchars($today); ?>" required>

            <label for="end_date">End Date</label>
            <input type="date" id="end_date" name="end_date" min="<?php echo htmlspecialchars($today); ?>" required>

            <label for="start_location">Starting Location</label>
            <input type="text" id="start_location" name="start_location" placeholder="e.g. Delhi" required>

            <label for="dest_id">Destination</label>
            <select id="dest_id" name="dest_id" required>
                <option value="">Choose a destination</option>
                <?php foreach ($destinations as $d) {
                    $label = $d['Name'];
                    if (!empty($d['City']) && $d['City'] !== $d['Name']) $label .= " — " . $d['City'];
                    if (!empty($d['State'])) $label .= ", " . $d['State'];
                ?>
                    <option value="<?php echo (int)$d['Dest_Id']; ?>" <?php echo ((int)($_GET['dest_id'] ?? 0) === (int)$d['Dest_Id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                <?php } ?>
            </select>

            <label for="number_of_people">Number of People</label>
            <input type="number" id="number_of_people" name="number_of_people" min="1" max="100" value="1" required>

            <button type="submit">Create My Trip</button>
        </form>
    </div>
</body>
</html>
