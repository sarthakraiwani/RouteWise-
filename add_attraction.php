<?php
ini_set('session.gc_maxlifetime', '86400');
session_start();

require_once __DIR__ . "/db_connect.php";

// Check admin login
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.html");
    exit();
}

// Get destination ID
if (!isset($_GET['dest_id']) || !is_numeric($_GET['dest_id'])) {
    header("Location: manage_destinations.php");
    exit();
}

$dest_id = (int) $_GET['dest_id'];

// Fetch destination details
$stmt = $conn->prepare(
    "SELECT Name FROM destination WHERE Dest_Id = ?"
);
$stmt->bind_param("i", $dest_id);
$stmt->execute();

$result = $stmt->get_result();
$destination = $result->fetch_assoc();

$stmt->close();

if (!$destination) {
    header("Location: manage_destinations.php");
    exit();
}

$error = "";

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim($_POST['name']);
    $location = trim($_POST['location']);
    $ratings = $_POST['ratings'];
    $opening = $_POST['opening'];
    $closing = $_POST['closing'];
    $category = trim($_POST['category']);
    $latitude = trim($_POST['latitude'] ?? '');
    $longitude = trim($_POST['longitude'] ?? '');

    $imagePath = "";

    // Validate required fields
    if (
        empty($name) ||
        empty($location) ||
        $ratings === "" ||
        empty($opening) ||
        empty($closing) ||
        empty($category)
    ) {
        $error = "Please fill in all required fields.";
    } elseif (
        !is_numeric($ratings) ||
        (float)$ratings < 0 ||
        (float)$ratings > 5
    ) {
        $error = "Rating must be between 0 and 5.";
    } elseif (
        ($latitude === '') !== ($longitude === '')
    ) {
        $error = "Enter both latitude and longitude, or leave both empty.";
    } elseif (
        ($latitude !== '' && (!is_numeric($latitude) || (float)$latitude < -90 || (float)$latitude > 90)) ||
        ($longitude !== '' && (!is_numeric($longitude) || (float)$longitude < -180 || (float)$longitude > 180))
    ) {
        $error = "Invalid coordinates. Latitude must be -90 to 90 and longitude -180 to 180.";
    } else {

        // Handle image upload
        if (
            isset($_FILES['image']) &&
            $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE
        ) {

            if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) {
                $error = "Image upload failed.";
            } else {

                $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
                $extension = strtolower(
                    pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION)
                );

                if (!in_array($extension, $allowedExtensions)) {
                    $error = "Only JPG, JPEG, PNG and WEBP images are allowed.";
                } else {

                    // Save uploaded attraction images in Itinerary_Maker/images/places/
                    $uploadDirectory = __DIR__ . DIRECTORY_SEPARATOR
                        . "images" . DIRECTORY_SEPARATOR
                        . "places" . DIRECTORY_SEPARATOR;

                    // Create the folder if it does not exist.
                    if (!is_dir($uploadDirectory)) {
                        if (!mkdir($uploadDirectory, 0775, true) && !is_dir($uploadDirectory)) {
                            $error = "Unable to create images/places. Check folder permissions.";
                        }
                    }

                    if (empty($error)) {

                        $fileName = uniqid("attraction_", true) . "." . $extension;

                        $destination = $uploadDirectory . $fileName;

                        if (move_uploaded_file(
                            $_FILES['image']['tmp_name'],
                            $destination
                        )) {
                            $imagePath = "images/places/" . $fileName;
                        } else {
                            $error = "Unable to save the uploaded image.";
                        }
                    }
                }
            }
        }

        // Insert attraction into database
        if (empty($error)) {

            $stmt = $conn->prepare(
                "INSERT INTO places
                (Dest_Id, Name, Location, Ratings, Opening, Closing, Category, Images, Latitude, Longitude)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?, ''), NULLIF(?, ''))"
            );

            $stmt->bind_param(
                "issdssssss",
                $dest_id,
                $name,
                $location,
                $ratings,
                $opening,
                $closing,
                $category,
                $imagePath,
                $latitude,
                $longitude
            );

            if ($stmt->execute()) {
                $stmt->close();

                header(
                    "Location: manage_attractions.php?dest_id=" .
                    $dest_id . "&added=1"
                );
                exit();
            } else {
                $error = "Database error: Unable to add attraction.";
            }

            $stmt->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Add Attraction | RouteWise</title>

    <link rel="stylesheet" href="style.css">
</head>

<body>

    <h1>Add New Attraction</h1>

    <h3>
        Destination:
        <?php echo htmlspecialchars($destination['Name']); ?>
    </h3>

    <a href="manage_attractions.php?dest_id=<?php echo $dest_id; ?>"
       class="button">
        Back to Attractions
    </a>

    <?php if (!empty($error)): ?>
        <script>
            alert(<?php echo json_encode($error); ?>);
        </script>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">

        <label>Attraction Name</label>
        <input
            type="text"
            name="name"
            placeholder="Enter attraction name"
            required
        >

        <label>Location</label>
        <input
            type="text"
            name="location"
            placeholder="Enter attraction location"
            required
        >

        <label>Latitude (Optional)</label>
        <input
            type="number"
            name="latitude"
            min="-90"
            max="90"
            step="any"
            placeholder="Example: 26.9855"
            value="<?php echo htmlspecialchars($_POST['latitude'] ?? ''); ?>"
        >

        <label>Longitude (Optional)</label>
        <input
            type="number"
            name="longitude"
            min="-180"
            max="180"
            step="any"
            placeholder="Example: 75.8513"
            value="<?php echo htmlspecialchars($_POST['longitude'] ?? ''); ?>"
        >

        <p>Enter both coordinates to enable the attraction's map location. You can leave both empty and add them later.</p>

        <label>Rating</label>
        <input
            type="number"
            name="ratings"
            min="0"
            max="5"
            step="0.1"
            placeholder="Enter rating (0-5)"
            required
        >

        <label>Opening Time</label>
        <input
            type="time"
            name="opening"
            required
        >

        <label>Closing Time</label>
        <input
            type="time"
            name="closing"
            required
        >

        <label>Category</label>
        <select name="category" required>
            <option value="">Select Category</option>
            <option value="Historical">Historical</option>
            <option value="Religious">Religious</option>
            <option value="Nature">Nature</option>
            <option value="Adventure">Adventure</option>
            <option value="Entertainment">Entertainment</option>
            <option value="Shopping">Shopping</option>
            <option value="Other">Other</option>
        </select>

        <label>Attraction Image</label>
        <input
            type="file"
            name="image"
            accept=".jpg,.jpeg,.png,.webp"
        >

        <br><br>

        <button type="submit">Add Attraction</button>

    </form>

</body>
</html>