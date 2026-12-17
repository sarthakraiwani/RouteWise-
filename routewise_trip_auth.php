<?php
/** Validate that a trip belongs to the current anonymous PHP session and has not expired. */
function routewiseGetPublicTrip(mysqli $conn, int $tripId): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $sessionTripId = (int)($_SESSION['trip_id'] ?? 0);
    $token = (string)($_SESSION['trip_token'] ?? '');
    if ($tripId < 1 || $sessionTripId !== $tripId || !preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }

    $sql = "SELECT * FROM trip
            WHERE Trip_Id = ? AND Trip_Token = ?
              AND Expires_At IS NOT NULL AND Expires_At > NOW()
              AND Is_Deleted = 0 LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return null;
    mysqli_stmt_bind_param($stmt, 'is', $tripId, $token);
    if (!mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        return null;
    }
    $trip = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
    mysqli_stmt_close($stmt);
    return $trip;
}
