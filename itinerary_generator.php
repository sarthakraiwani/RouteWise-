<?php
/*
 * RouteWise automatic itinerary generator.
 * Call this function while the caller's MySQL transaction is still open.
 * Requires itineary_items.Place_Id to exist.
 */
function routewiseGenerateItinerary(mysqli $conn, int $tripId, $visitorCredential): bool
{
    // Existing accounts can still pass an integer user ID. Public trips pass their
    // 64-character random session token, which is never exposed as a Trip ID alone.
    if (is_int($visitorCredential)) {
        $tripSql = "SELECT Date_Of_Trip, End_Date_Of_Trip FROM trip
                    WHERE Trip_Id = ? AND User_Id = ? AND Is_Deleted = 0 LIMIT 1";
        $credentialType = "i";
    } else {
        $tripSql = "SELECT Date_Of_Trip, End_Date_Of_Trip FROM trip
                    WHERE Trip_Id = ? AND Trip_Token = ? AND Expires_At > NOW()
                      AND Is_Deleted = 0 LIMIT 1";
        $visitorCredential = (string)$visitorCredential;
        $credentialType = "s";
    }

    $tripStmt = mysqli_prepare($conn, $tripSql);
    if (!$tripStmt) {
        return false;
    }

    mysqli_stmt_bind_param($tripStmt, "i" . $credentialType, $tripId, $visitorCredential);

    if (!mysqli_stmt_execute($tripStmt)) {
        mysqli_stmt_close($tripStmt);
        return false;
    }

    $trip = mysqli_fetch_assoc(mysqli_stmt_get_result($tripStmt));
    mysqli_stmt_close($tripStmt);

    if (!$trip || empty($trip['Date_Of_Trip']) || empty($trip['End_Date_Of_Trip'])) {
        return false;
    }

    try {
        $startDate = new DateTimeImmutable($trip['Date_Of_Trip']);
        $endDate = new DateTimeImmutable($trip['End_Date_Of_Trip']);
    } catch (Throwable $e) {
        return false;
    }

    if ($endDate < $startDate) {
        return false;
    }

    // Include both the arrival date and departure date.
    $totalDays = (int)$startDate->diff($endDate)->days + 1;

    if ($totalDays < 1 || $totalDays > 365) {
        return false;
    }

    // Fetch every attraction currently saved for this trip.
    $placesSql = "
        SELECT p.Place_Id
        FROM trip_places tp
        INNER JOIN places p ON p.Place_Id = tp.Place_Id
        WHERE tp.Trip_Id = ?
        ORDER BY p.Place_Id
    ";

    $placesStmt = mysqli_prepare($conn, $placesSql);
    if (!$placesStmt) {
        return false;
    }

    mysqli_stmt_bind_param($placesStmt, "i", $tripId);

    if (!mysqli_stmt_execute($placesStmt)) {
        mysqli_stmt_close($placesStmt);
        return false;
    }

    $placesResult = mysqli_stmt_get_result($placesStmt);
    $placeIds = [];

    while ($row = mysqli_fetch_assoc($placesResult)) {
        $placeIds[] = (int)$row['Place_Id'];
    }

    mysqli_stmt_close($placesStmt);

    // Remove this trip's old generated schedule before rebuilding it.
    $deleteStmt = mysqli_prepare(
        $conn,
        "DELETE FROM itineary_items WHERE Trip_Id = ?"
    );

    if (!$deleteStmt) {
        return false;
    }

    mysqli_stmt_bind_param($deleteStmt, "i", $tripId);
    $deleted = mysqli_stmt_execute($deleteStmt);
    mysqli_stmt_close($deleteStmt);

    if (!$deleted) {
        return false;
    }

    // No selected attractions means there is no activity schedule to insert.
    $totalPlaces = count($placeIds);
    if ($totalPlaces === 0) {
        return true;
    }

    $insertSql = "
        INSERT INTO itineary_items
            (Trip_Id, Place_Id, Day_Number, Start_Time, End_Time, Sequence_Number)
        VALUES (?, ?, ?, ?, ?, ?)
    ";

    $insertStmt = mysqli_prepare($conn, $insertSql);
    if (!$insertStmt) {
        return false;
    }

    /*
     * Distribute attractions as evenly as possible.
     * Any remainder is assigned one-by-one to the earliest days.
     * Example: 10 attractions / 4 days = 3, 3, 2, 2.
     */
    $basePerDay = intdiv($totalPlaces, $totalDays);
    $extraPlaces = $totalPlaces % $totalDays;
    $placeIndex = 0;

    for ($day = 1; $day <= $totalDays && $placeIndex < $totalPlaces; $day++) {
        $placesForThisDay = $basePerDay + ($day <= $extraPlaces ? 1 : 0);

        for ($sequence = 1; $sequence <= $placesForThisDay; $sequence++) {
            $placeId = $placeIds[$placeIndex];

            // Suggested slots: 09:00–10:30, 11:00–12:30, 13:00–14:30, etc.
            // These are planning estimates, not verified opening-hour or travel-time data.
            $start = (new DateTimeImmutable('09:00:00'))
                ->modify('+' . (($sequence - 1) * 2) . ' hours');
            $end = $start->modify('+90 minutes');

            $startTime = $start->format('H:i:s');
            $endTime = $end->format('H:i:s');

            mysqli_stmt_bind_param(
                $insertStmt,
                "iiissi",
                $tripId,
                $placeId,
                $day,
                $startTime,
                $endTime,
                $sequence
            );

            if (!mysqli_stmt_execute($insertStmt)) {
                mysqli_stmt_close($insertStmt);
                return false;
            }

            $placeIndex++;
        }
    }

    mysqli_stmt_close($insertStmt);
    return true;
}
