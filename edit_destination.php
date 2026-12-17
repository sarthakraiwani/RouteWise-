<?php
ini_set('session.gc_maxlifetime', '86400');
session_start();
require_once __DIR__ . "/db_connect.php";

// Admin authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.html");
    exit();
}

// Get destination ID
$dest_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$dest_id) {
    die("Invalid destination ID.");
}

// Fetch existing destination
$stmt = mysqli_prepare(
    $conn,
    "SELECT Dest_Id, Name, City, State, Ratings, Images
     FROM destination
     WHERE Dest_Id = ?"
);

mysqli_stmt_bind_param($stmt, "i", $dest_id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$destination = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

if (!$destination) {
    die("Destination not found.");
}

$message = "";

// Update destination
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim($_POST['name'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $state = trim($_POST['state'] ?? '');
    $rating = $_POST['rating'] ?? '';

    $imagePath = $destination['Images'];

    if ($name === '' || $city === '' || $state === '' || $rating === '') {
        $message = "Please fill in all fields.";

    } elseif (!is_numeric($rating) || $rating < 0 || $rating > 5) {
        $message = "Rating must be between 0 and 5.";

    } else {

        // Process new image only if selected
        if (
            isset($_FILES['image']) &&
            $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE
        ) {

            if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) {
                $message = "Image upload failed.";

            } elseif ($_FILES['image']['size'] > 5 * 1024 * 1024) {
                $message = "Image must be smaller than 5 MB.";

            } else {

                $imageInfo = getimagesize($_FILES['image']['tmp_name']);

                $allowedTypes = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp'
                ];

                $mimeType = $imageInfo['mime'] ?? '';

                if (!$imageInfo || !isset($allowedTypes[$mimeType])) {
                    $message = "Only JPG, PNG and WEBP images are allowed.";

                } else {

                    $uploadDir = __DIR__ . "/images/destinations/";

                    if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
                        $message = "Destination image folder is missing or not writable.";

                    } else {

                        $extension = $allowedTypes[$mimeType];

                        $fileName = bin2hex(random_bytes(12)) . "." . $extension;

                        $destinationPath = $uploadDir . $fileName;

                        if (move_uploaded_file(
                            $_FILES['image']['tmp_name'],
                            $destinationPath
                        )) {

                            $imagePath = "images/destinations/" . $fileName;

                        } else {
                            $message = "Unable to save the new image.";
                        }
                    }
                }
            }
        }

        // Update database if no error occurred
        if ($message === "") {

            $updateStmt = mysqli_prepare(
                $conn,
                "UPDATE destination
                 SET Name = ?, City = ?, State = ?, Ratings = ?, Images = ?
                 WHERE Dest_Id = ?"
            );

            mysqli_stmt_bind_param(
                $updateStmt,
                "sssdsi",
                $name,
                $city,
                $state,
                $rating,
                $imagePath,
                $dest_id
            );

            if (mysqli_stmt_execute($updateStmt)) {

                mysqli_stmt_close($updateStmt);

                header("Location: manage_destinations.php?updated=1");
                exit();

            } else {

                $message = "Database error: " . mysqli_error($conn);
                mysqli_stmt_close($updateStmt);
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

    <title>Edit Destination | RouteWise Admin</title>

    <link rel="stylesheet" href="style.css">

    <style>

        .edit-container {
            max-width: 600px;
            margin: 50px auto;
            padding: 30px;
            background: white;
            border-radius: 12px;
        }

        .edit-form {
            display: flex;
            flex-direction: column;
            gap: 15px;
            margin-top: 25px;
        }

        .edit-form input {
            width: 100%;
            padding: 12px;
            box-sizing: border-box;
        }

        .edit-form button {
            padding: 13px;
            cursor: pointer;
        }

        .current-image {
            width: 100%;
            max-height: 250px;
            object-fit: cover;
            border-radius: 8px;
        }

        .error-message {
            background: #ffe0e0;
            color: #b00020;
            padding: 12px;
            border-radius: 6px;
        }

    </style>

</head>

<body>

    <div class="navbar">

        <div class="logo">RouteWise Admin</div>

        <div class="nav-links">

            <a href="admin_dashboard.php">Dashboard</a>

            <a href="manage_destinations.php">Destinations</a>

            <a href="logout.php">Logout</a>

        </div>

    </div>


    <div class="edit-container">

        <h1>Edit Destination</h1>

        <p>Update destination information below.</p>

        <?php if ($message !== ''): ?>

            <div class="error-message">
                <?php echo htmlspecialchars($message); ?>
            </div>

        <?php endif; ?>


        <form
            class="edit-form"
            method="POST"
            action="edit_destination.php?id=<?php echo (int)$dest_id; ?>"
            enctype="multipart/form-data"
        >

            <label>Destination Name</label>

            <input
                type="text"
                name="name"
                value="<?php echo htmlspecialchars($_POST['name'] ?? $destination['Name']); ?>"
                required
            >


            <label>City</label>

            <input
                type="text"
                name="city"
                value="<?php echo htmlspecialchars($_POST['city'] ?? $destination['City']); ?>"
                required
            >


            <label>State</label>

            <input
                type="text"
                name="state"
                value="<?php echo htmlspecialchars($_POST['state'] ?? $destination['State']); ?>"
                required
            >


            <label>Rating (0–5)</label>

            <input
                type="number"
                name="rating"
                min="0"
                max="5"
                step="0.1"
                value="<?php echo htmlspecialchars($_POST['rating'] ?? $destination['Ratings']); ?>"
                required
            >


            <label>Current Destination Image</label>

            <?php if (!empty($destination['Images'])): ?>

                <?php
                    $currentImage = $destination['Images'];

                    if (strpos($currentImage, '/') === false) {
                        $currentImage = "images/destinations/" . $currentImage;
                    }
                ?>

                <img
                    src="<?php echo htmlspecialchars($currentImage); ?>"
                    class="current-image"
                    alt="Current destination image"
                >

            <?php else: ?>

                <p>No image available.</p>

            <?php endif; ?>


            <label>Upload New Image (Optional)</label>

            <input
                type="file"
                name="image"
                accept=".jpg,.jpeg,.png,.webp"
            >


            <button type="submit" class="button">
                Update destination
            </button>

            <a href="manage_destinations.php" class="button">
                Cancel
            </a>

        </form>

    </div>

</body>

</html>