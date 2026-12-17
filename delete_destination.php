<?php
ini_set('session.gc_maxlifetime', '86400');
session_start();

require_once __DIR__ . "/db_connect.php";

// Check admin login
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.html");
    exit();
}

// Allow deletion only through POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: manage_destinations.php");
    exit();
}

// Validate destination ID
$dest_id = filter_input(INPUT_POST, 'dest_id', FILTER_VALIDATE_INT);

if (!$dest_id || $dest_id <= 0) {
    header("Location: manage_destinations.php?error=invalid");
    exit();
}

try {
    $conn->begin_transaction();

    // Check whether destination exists
    $check = $conn->prepare(
        "SELECT Dest_Id FROM destination WHERE Dest_Id = ?"
    );
    $check->bind_param("i", $dest_id);
    $check->execute();

    $destination = $check->get_result()->fetch_assoc();
    $check->close();

    if (!$destination) {
        throw new Exception("Destination not found.");
    }

    // Check whether any trips use this destination
    $tripCheck = $conn->prepare(
        "SELECT COUNT(*) AS total FROM trip WHERE Dest_Id = ?"
    );
    $tripCheck->bind_param("i", $dest_id);
    $tripCheck->execute();

    $tripCount = $tripCheck->get_result()->fetch_assoc()['total'];
    $tripCheck->close();

    if ($tripCount > 0) {
        throw new Exception(
            "This destination cannot be deleted because users have created trips for it."
        );
    }

    // Check whether any saved trip attractions reference its places
    $placeCheck = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM trip_places tp
        INNER JOIN places p ON tp.Place_Id = p.Place_Id
        WHERE p.Dest_Id = ?
    ");

    $placeCheck->bind_param("i", $dest_id);
    $placeCheck->execute();

    $savedCount = $placeCheck->get_result()->fetch_assoc()['total'];
    $placeCheck->close();

    if ($savedCount > 0) {
        throw new Exception(
            "This destination has attractions saved in user trips and cannot be deleted."
        );
    }

    // Delete attractions belonging to this destination
    $deletePlaces = $conn->prepare(
        "DELETE FROM places WHERE Dest_Id = ?"
    );
    $deletePlaces->bind_param("i", $dest_id);
    $deletePlaces->execute();
    $deletePlaces->close();

    // Delete destination
    $deleteDestination = $conn->prepare(
        "DELETE FROM destination WHERE Dest_Id = ?"
    );
    $deleteDestination->bind_param("i", $dest_id);
    $deleteDestination->execute();

    if ($deleteDestination->affected_rows !== 1) {
        throw new Exception("Destination could not be deleted.");
    }

    $deleteDestination->close();

    $conn->commit();

    header("Location: manage_destinations.php?deleted=1");
    exit();

} catch (Exception $e) {

    $conn->rollback();

    header(
        "Location: manage_destinations.php?error=" .
        urlencode($e->getMessage())
    );
    exit();
}
?>