<?php
ini_set('session.gc_maxlifetime', '86400');
session_start();

require_once __DIR__ . "/db_connect.php";

// Check admin authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.html");
    exit();
}

// Allow POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: manage_destinations.php");
    exit();
}

// Get submitted IDs
$place_id = filter_input(INPUT_POST, 'place_id', FILTER_VALIDATE_INT);
$dest_id = filter_input(INPUT_POST, 'dest_id', FILTER_VALIDATE_INT);

// Validate IDs
if (!$place_id || !$dest_id || $place_id <= 0 || $dest_id <= 0) {
    header("Location: manage_destinations.php?error=Invalid+attraction+details");
    exit();
}

// Verify attraction belongs to the selected destination
$stmt = $conn->prepare("
    SELECT Place_Id
    FROM places
    WHERE Place_Id = ? AND Dest_Id = ?
");

$stmt->bind_param("ii", $place_id, $dest_id);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();

    header(
        "Location: manage_destinations.php?error=Attraction+not+found"
    );
    exit();
}

$stmt->close();

// Delete selected attraction
$stmt = $conn->prepare("
    DELETE FROM places
    WHERE Place_Id = ? AND Dest_Id = ?
");

$stmt->bind_param("ii", $place_id, $dest_id);

if ($stmt->execute() && $stmt->affected_rows === 1) {

    $stmt->close();
    $conn->close();

    header(
        "Location: manage_attractions.php?dest_id=" .
        $dest_id . "&deleted=1"
    );

    exit();

} else {

    $stmt->close();
    $conn->close();

    header(
        "Location: manage_attractions.php?dest_id=" .
        $dest_id . "&error=Unable+to+delete+attraction"
    );

    exit();
}
?>