<?php
ini_set('session.gc_maxlifetime', '86400');
session_start();
require_once __DIR__ . "/db_connect.php";

// Check admin authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.html");
    exit();
}

$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim($_POST['name'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $state = trim($_POST['state'] ?? '');
    $rating = $_POST['rating'] ?? '';

    // Validate fields
    if ($name === '' || $city === '' || $state === '' || $rating === '') {
        $message = "Please fill in all fields.";
        $messageType = "error";

    } elseif (!is_numeric($rating) || $rating < 0 || $rating > 5) {
        $message = "Rating must be between 0 and 5.";
        $messageType = "error";

    } elseif (
        !isset($_FILES['image']) ||
        $_FILES['image']['error'] !== UPLOAD_ERR_OK
    ) {
        $message = "Please select a valid destination image.";
        $messageType = "error";

    } else {

        $uploadDir = __DIR__ . "/images/destinations/";

        // Check upload directory
        if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
            $message = "Destination image folder is missing or not writable.";
            $messageType = "error";

        } else {

            $image = $_FILES['image'];

            // Check file size (maximum 5 MB)
            if ($image['size'] > 5 * 1024 * 1024) {
                $message = "Image size must not exceed 5 MB.";
                $messageType = "error";

            } else {

                // Verify actual image type
                $imageInfo = getimagesize($image['tmp_name']);

                $allowedTypes = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp'
                ];

                $mimeType = $imageInfo['mime'] ?? '';

                if (!$imageInfo || !isset($allowedTypes[$mimeType])) {
                    $message = "Only JPG, PNG and WEBP images are allowed.";
                    $messageType = "error";

                } else {

                    // Generate a unique filename
                    $extension = $allowedTypes[$mimeType];
                    $fileName = bin2hex(random_bytes(12)) . "." . $extension;

                    $destination = $uploadDir . $fileName;
                    $imagePath = "images/destinations/" . $fileName;

                    if (move_uploaded_file($image['tmp_name'], $destination)) {

                        // Insert destination into database
                        $stmt = mysqli_prepare(
                            $conn,
                            "INSERT INTO destination
                            (Name, City, State, Ratings, Images)
                            VALUES (?, ?, ?, ?, ?)"
                        );

                        mysqli_stmt_bind_param(
                            $stmt,
                            "sssds",
                            $name,
                            $city,
                            $state,
                            $rating,
                            $imagePath
                        );

                        if (mysqli_stmt_execute($stmt)) {

                            mysqli_stmt_close($stmt);

                            header("Location: manage_destinations.php?added=1");
                            exit();

                        } else {

                            // Remove uploaded image if insertion fails
                            unlink($destination);

                            $message = "Database error: " . mysqli_error($conn);
                            $messageType = "error";

                            mysqli_stmt_close($stmt);
                        }

                    } else {
                        $message = "Unable to upload image.";
                        $messageType = "error";
                    }
                }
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

    <title>Add Destination | RouteWise Admin</title>

    <link rel="stylesheet" href="style.css">

    <style>
        .destination-form-container {
            max-width: 600px;
            margin: 50px auto;
            padding: 30px;
            background: white;
            border-radius: 12px;
        }

        .destination-form-container h1 {
            margin-bottom: 10px;
        }

        .destination-form {
            display: flex;
            flex-direction: column;
            gap: 15px;
            margin-top: 25px;
        }

        .destination-form input {
            padding: 12px;
            width: 100%;
            box-sizing: border-box;
        }

        .destination-form button {
            padding: 13px;
            cursor: pointer;
        }

        .form-message {
            padding: 12px;
            margin-top: 15px;
            border-radius: 6px;
        }

        .error {
            background: #ffe0e0;
            color: #b00020;
        }
    </style>
</head>

<body>

    <div class="navbar">
        <div class="logo">RouteWise Admin</div>

        <div class="nav-links">
            <a href="dashboard.php">Dashboard</a>
            <a href="manage_destinations.php">Destinations</a>
            <a href="logout.php">Logout</a>
        </div>
    </div>

    <div class="destination-form-container">

        <h1>Add New Destination</h1>

        <p>Enter destination details and upload a photograph.</p>

        <?php if ($message !== ''): ?>
            <div class="form-message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <form
            class="destination-form"
            method="POST"
            action="add_destination.php"
            enctype="multipart/form-data"
        >

            <label>Destination Name</label>
            <input
                type="text"
                name="name"
                placeholder="Example: Jaipur"
                required
            >

            <label>City</label>
            <input
                type="text"
                name="city"
                placeholder="Example: Jaipur"
                required
            >

            <label>State</label>
            <input
                type="text"
                name="state"
                placeholder="Example: Rajasthan"
                required
            >

            <label>Rating (0–5)</label>
            <input
                type="number"
                name="rating"
                min="0"
                max="5"
                step="0.1"
                placeholder="Example: 4.8"
                required
            >

            <label>Destination Image</label>
            <input
                type="file"
                name="image"
                accept=".jpg,.jpeg,.png,.webp"
                required
            >

            <button type="submit" class="button">
                Add Destination
            </button>

        </form>

    </div>

</body>
</html>
