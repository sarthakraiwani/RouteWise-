<?php
ini_set('session.gc_maxlifetime', '86400');
session_start();

require_once __DIR__ . "/db_connect.php";

// Admin authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.html");
    exit();
}

// Get IDs from GET or POST
$place_id = filter_input(
    $_SERVER['REQUEST_METHOD'] === 'POST' ? INPUT_POST : INPUT_GET,
    'place_id',
    FILTER_VALIDATE_INT
);

$dest_id = filter_input(
    $_SERVER['REQUEST_METHOD'] === 'POST' ? INPUT_POST : INPUT_GET,
    'dest_id',
    FILTER_VALIDATE_INT
);

if (!$place_id || !$dest_id || $place_id <= 0 || $dest_id <= 0) {
    header("Location: manage_destinations.php");
    exit();
}

// Fetch attraction and verify its destination
$stmt = $conn->prepare("
    SELECT p.*, d.Name AS Destination_Name
    FROM places p
    JOIN destination d ON p.Dest_Id = d.Dest_Id
    WHERE p.Place_Id = ? AND p.Dest_Id = ?
");

$stmt->bind_param("ii", $place_id, $dest_id);
$stmt->execute();

$place = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$place) {
    header("Location: manage_destinations.php");
    exit();
}

$error = "";

// Existing image path
$existingImage = $place['Images'];

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim($_POST['name'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $ratings = $_POST['ratings'] ?? '';
    $opening = $_POST['opening'] ?? '';
    $closing = $_POST['closing'] ?? '';
    $category = trim($_POST['category'] ?? '');
    $latitude = trim($_POST['latitude'] ?? '');
    $longitude = trim($_POST['longitude'] ?? '');

    // Keep existing image unless a new image is uploaded
    $imagePath = $existingImage;

    // Validate fields
    if (
        $name === '' ||
        $location === '' ||
        $ratings === '' ||
        $opening === '' ||
        $closing === '' ||
        $category === ''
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

        // Handle optional image replacement
        if (
            isset($_FILES['image']) &&
            $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE
        ) {

            if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) {
                $error = "Image upload failed. Please try again.";

            } else {

                $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];

                $extension = strtolower(
                    pathinfo(
                        $_FILES['image']['name'],
                        PATHINFO_EXTENSION
                    )
                );

                if (!in_array($extension, $allowedExtensions, true)) {
                    $error = "Only JPG, JPEG, PNG and WEBP images are allowed.";

                } else {

                    $uploadDirectory = __DIR__ . "/images/places/";

                    // Create folder if it does not exist
                    if (
                        !is_dir($uploadDirectory) &&
                        !mkdir($uploadDirectory, 0777, true)
                    ) {
                        $error = "Unable to create the images/places folder.";
                    }

                    if (empty($error)) {

                        $fileName = uniqid("attraction_", true) . "." . $extension;

                        $destination = $uploadDirectory . $fileName;

                        if (
                            move_uploaded_file(
                                $_FILES['image']['tmp_name'],
                                $destination
                            )
                        ) {
                            $imagePath = "images/places/" . $fileName;

                        } else {
                            $error = "Unable to save the new image.";
                        }
                    }
                }
            }
        }
    }

    // Update database
    if (empty($error)) {

        $stmt = $conn->prepare("
            UPDATE places
            SET
                Name = ?,
                Location = ?,
                Ratings = ?,
                Opening = ?,
                Closing = ?,
                Category = ?,
                Images = ?,
                Latitude = NULLIF(?, ''),
                Longitude = NULLIF(?, '')
            WHERE Place_Id = ? AND Dest_Id = ?
        ");

        $ratingValue = (float)$ratings;

        $stmt->bind_param(
            "ssdssssssii",
            $name,
            $location,
            $ratingValue,
            $opening,
            $closing,
            $category,
            $imagePath,
            $latitude,
            $longitude,
            $place_id,
            $dest_id
        );

        if ($stmt->execute()) {

            $stmt->close();

            header(
                "Location: manage_attractions.php?dest_id=" .
                $dest_id . "&updated=1"
            );
            exit();

        } else {
            $error = "Database error: Unable to update attraction.";
            $stmt->close();
        }
    }

    // Preserve submitted values if validation or update fails
    $place['Name'] = $name;
    $place['Location'] = $location;
    $place['Ratings'] = $ratings;
    $place['Opening'] = $opening;
    $place['Closing'] = $closing;
    $place['Category'] = $category;
    $place['Images'] = $imagePath;
    $place['Latitude'] = $latitude;
    $place['Longitude'] = $longitude;
}

// Prepare existing image URL for preview
$previewImage = '';

if (!empty($place['Images'])) {

    $previewImage = trim($place['Images']);
    $previewImage = str_replace('\\', '/', $previewImage);
    $previewImage = ltrim($previewImage, '/');

    if (strpos($previewImage, 'images/places/') !== 0) {

        if (strpos($previewImage, 'places/') === 0) {
            $previewImage = 'images/' . $previewImage;
        } else {
            $previewImage = 'images/places/' . $previewImage;
        }
    }

    $previewImage = implode(
        '/',
        array_map('rawurlencode', explode('/', $previewImage))
    );
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Attraction | RouteWise</title>

    <link rel="stylesheet" href="style.css">
</head>

<body>

    <h1>Edit Attraction</h1>

    <h3>
        Destination:
        <?php echo htmlspecialchars($place['Destination_Name']); ?>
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

    <form method="POST"
          enctype="multipart/form-data">

        <input type="hidden"
               name="place_id"
               value="<?php echo $place_id; ?>">

        <input type="hidden"
               name="dest_id"
               value="<?php echo $dest_id; ?>">

        <label>Attraction Name</label>
        <input
            type="text"
            name="name"
            value="<?php echo htmlspecialchars($place['Name']); ?>"
            required
        >

        <label>Location</label>
        <input
            type="text"
            name="location"
            value="<?php echo htmlspecialchars($place['Location']); ?>"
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
            value="<?php echo htmlspecialchars((string)($place['Latitude'] ?? '')); ?>"
        >

        <label>Longitude (Optional)</label>
        <input
            type="number"
            name="longitude"
            min="-180"
            max="180"
            step="any"
            placeholder="Example: 75.8513"
            value="<?php echo htmlspecialchars((string)($place['Longitude'] ?? '')); ?>"
        >

        <p>Enter both coordinates to enable the attraction's map location. Leave both empty if the location is not verified yet.</p>

        <label>Rating</label>
        <input
            type="number"
            name="ratings"
            min="0"
            max="5"
            step="0.1"
            value="<?php echo htmlspecialchars($place['Ratings']); ?>"
            required
        >

        <label>Opening Time</label>
        <input
            type="time"
            name="opening"
            value="<?php echo htmlspecialchars(substr($place['Opening'], 0, 5)); ?>"
            required
        >

        <label>Closing Time</label>
        <input
            type="time"
            name="closing"
            value="<?php echo htmlspecialchars(substr($place['Closing'], 0, 5)); ?>"
            required
        >

        <label>Category</label>

        <select name="category" required>

            <option value="">Select Category</option>

            <?php
            $categories = [
                'Historical',
                'Religious',
                'Nature',
                'Adventure',
                'Entertainment',
                'Shopping',
                'Other'
            ];

            foreach ($categories as $cat):
            ?>

                <option
                    value="<?php echo htmlspecialchars($cat); ?>"
                    <?php echo ($place['Category'] === $cat) ? 'selected' : ''; ?>
                >
                    <?php echo htmlspecialchars($cat); ?>
                </option>

            <?php endforeach; ?>

        </select>

        <br><br>

        <label>Current Attraction Image</label>

        <?php if (!empty($previewImage)): ?>

            <br>

            <img
                src="<?php echo htmlspecialchars($previewImage); ?>"
                alt="Current Attraction Image"
                style="width:200px; height:130px; object-fit:cover; border-radius:8px;"
            >

        <?php else: ?>

            <p>No image currently available.</p>

        <?php endif; ?>

        <br><br>

        <label>Replace Attraction Image (Optional)</label>

        <input
            type="file"
            name="image"
            accept=".jpg,.jpeg,.png,.webp"
        >

        <p>
            Leave this field empty to keep the existing image.
        </p>

        <br>

        <button type="submit">
            Update Attraction
        </button>

    </form>

</body>
</html>