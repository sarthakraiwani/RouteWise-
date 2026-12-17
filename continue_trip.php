<?php
ini_set('session.gc_maxlifetime', '86400');
session_start();
include "db_connect.php";
require_once __DIR__ . "/itinerary_generator.php";
require_once __DIR__ . "/routewise_trip_auth.php";

$trip_id = filter_input(INPUT_GET, 'trip_id', FILTER_VALIDATE_INT);
if (!$trip_id || $trip_id < 1) {
    header("Location: destinations.php");
    exit();
}

$trip = routewiseGetPublicTrip($conn, (int)$trip_id);
if (!$trip) {
    http_response_code(403);
    exit("This temporary trip is unavailable or has expired. Please create a new trip.");
}
$trip_token = (string)$_SESSION['trip_token'];
$trip = array_merge($trip, []);
$dest_lookup = mysqli_prepare($conn, "SELECT Name AS Destination_Name, City AS Destination_City FROM destination WHERE Dest_Id = ? LIMIT 1");
if (!$dest_lookup) exit("Unable to load destination details.");
mysqli_stmt_bind_param($dest_lookup, 'i', $trip['Dest_Id']);
mysqli_stmt_execute($dest_lookup);
$destination_info = mysqli_fetch_assoc(mysqli_stmt_get_result($dest_lookup)) ?: [];
mysqli_stmt_close($dest_lookup);
$trip = array_merge($trip, $destination_info);

$dest_id = (int) $trip['Dest_Id'];
$message = "";

/* Add selected attractions and regenerate the day-wise schedule. */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selected_places = $_POST['place_ids'] ?? [];

    if (!is_array($selected_places)) {
        $selected_places = [];
    }

    $selected_ids = [];
    foreach ($selected_places as $place_id) {
        $validated_id = filter_var($place_id, FILTER_VALIDATE_INT);
        if ($validated_id && $validated_id > 0) {
            $selected_ids[] = (int) $validated_id;
        }
    }
    $selected_ids = array_values(array_unique($selected_ids));

    if (count($selected_ids) === 0) {
        $message = "Select at least one attraction before saving.";
    } else {
        mysqli_begin_transaction($conn);
        $success = true;

        /* Recheck active ownership inside the save operation. */
        $active_check = mysqli_prepare(
            $conn,
            "SELECT Trip_Id FROM trip
             WHERE Trip_Id = ? AND Trip_Token = ? AND Expires_At > NOW() AND Is_Deleted = 0
             LIMIT 1"
        );
        $check_place = mysqli_prepare(
            $conn,
            "SELECT Place_Id FROM places
             WHERE Place_Id = ? AND Dest_Id = ? LIMIT 1"
        );
        $insert_place = mysqli_prepare(
            $conn,
            "INSERT IGNORE INTO trip_places (Trip_Id, Place_Id)
             VALUES (?, ?)"
        );

        if (!$active_check || !$check_place || !$insert_place) {
            $success = false;
        } else {
            mysqli_stmt_bind_param($active_check, "is", $trip_id, $trip_token);
            if (!mysqli_stmt_execute($active_check) ||
                !mysqli_fetch_assoc(mysqli_stmt_get_result($active_check))) {
                $success = false;
            }

            if ($success) {
                foreach ($selected_ids as $place_id) {
                    mysqli_stmt_bind_param($check_place, "ii", $place_id, $dest_id);
                    if (!mysqli_stmt_execute($check_place)) {
                        $success = false;
                        break;
                    }

                    $place_result = mysqli_stmt_get_result($check_place);
                    if (!mysqli_fetch_assoc($place_result)) {
                        $success = false;
                        break;
                    }

                    mysqli_stmt_bind_param($insert_place, "ii", $trip_id, $place_id);
                    if (!mysqli_stmt_execute($insert_place)) {
                        $success = false;
                        break;
                    }
                }
            }
        }

        if ($active_check) mysqli_stmt_close($active_check);
        if ($check_place) mysqli_stmt_close($check_place);
        if ($insert_place) mysqli_stmt_close($insert_place);

        if ($success) {
            $success = routewiseGenerateItinerary($conn, $trip_id, $trip_token);
        }

        if ($success) {
            mysqli_commit($conn);
            header("Location: continue_trip.php?trip_id=" . $trip_id . "&saved=1&generated=1");
            exit();
        } else {
            mysqli_rollback($conn);
            $message = "This trip or its attractions could not be saved, or the itinerary schedule could not be generated. Please check the itinerary table setup.";
        }
    }
}

/* Load attractions for this trip's destination. */
$places_sql = "SELECT p.Place_Id, p.Name, p.Location, p.Ratings, p.Opening,
                      p.Closing, p.Category, p.Images, p.Latitude, p.Longitude,
                      IF(tp.Place_Id IS NULL, 0, 1) AS Is_Selected
               FROM places p
               LEFT JOIN trip_places tp
                 ON tp.Place_Id = p.Place_Id AND tp.Trip_Id = ?
               WHERE p.Dest_Id = ?
               ORDER BY p.Name";

$places_stmt = mysqli_prepare($conn, $places_sql);
if (!$places_stmt) {
    exit("Unable to load attractions right now.");
}

mysqli_stmt_bind_param($places_stmt, "ii", $trip_id, $dest_id);
mysqli_stmt_execute($places_stmt);
$places_result = mysqli_stmt_get_result($places_stmt);

$places = [];
$map_places = [];

while ($row = mysqli_fetch_assoc($places_result)) {
    $places[] = $row;

    if (
        $row['Latitude'] !== null &&
        $row['Longitude'] !== null &&
        is_numeric($row['Latitude']) &&
        is_numeric($row['Longitude'])
    ) {
        $lat = (float)$row['Latitude'];
        $lng = (float)$row['Longitude'];

        if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) {
            $image = trim((string)($row['Images'] ?? ''));
            $image = str_replace('\\\\', '/', $image);
            $image = ltrim($image, '/');

            if (strpos($image, 'images/places/') !== 0) {
                $image = (strpos($image, 'places/') === 0)
                    ? 'images/' . $image
                    : 'images/places/' . basename($image);
            }

            $map_places[] = [
                'name' => (string)$row['Name'],
                'location' => (string)($row['Location'] ?? ''),
                'latitude' => $lat,
                'longitude' => $lng,
                'image' => $image
            ];
        }
    }
}
mysqli_stmt_close($places_stmt);

$destination_label = $trip['Destination_City'] ?: $trip['Destination_Name'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Continue Planning | RouteWise</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
          integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <style>
        .rw-map-section {
            margin: 22px 0 28px;
            padding: 20px;
            background: #fff;
            border: 1px solid #e5e9f2;
            border-radius: 18px;
            box-shadow: 0 12px 32px rgba(23,36,59,.08);
        }
        .rw-map-heading { margin: 0 0 6px; color: #17243b; }
        .rw-map-help { margin: 0 0 15px; color: #64748b; }
        #routewise-attractions-map {
            width: 100%;
            height: 390px;
            border-radius: 13px;
            z-index: 1;
            background: #edf1f7;
        }
        .rw-map-empty {
            padding: 18px;
            border-radius: 12px;
            color: #475569;
            background: #f5f7ff;
        }
        .rw-map-popup { min-width: 160px; }
        .rw-map-popup img {
            width: 100%; height: 90px; object-fit: cover;
            border-radius: 8px; margin-bottom: 7px;
        }
        .rw-map-popup strong { display:block; margin-bottom:4px; }
        .rw-map-popup a { display:inline-block; margin-top:7px; color:#4f46e5; font-weight:700; }
        @media(max-width:600px) {
            #routewise-attractions-map { height: 300px; }
            .rw-map-section { padding: 13px; }
        }
    </style>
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

    <main class="attractions-page">
        <h1>Choose Attractions in <?php echo htmlspecialchars($destination_label); ?> ✨</h1>
        <p class="attractions-intro">
            Select the places you want to visit. Your existing selections stay checked.
            RouteWise will distribute the saved attractions across your trip days.
        </p>

        <section class="rw-map-section" aria-labelledby="rw-map-title">
            <h2 class="rw-map-heading" id="rw-map-title">Explore attractions on the map 📍</h2>
            <p class="rw-map-help">Select a marker to view the attraction and open directions.</p>
            <?php if (!empty($map_places)) { ?>
                <div id="routewise-attractions-map" role="application" aria-label="Map of attractions"></div>
            <?php } else { ?>
                <div class="rw-map-empty">
                    Map locations are not available yet. Attractions will appear here once valid latitude and longitude coordinates have been added by the admin.
                </div>
            <?php } ?>
        </section>

        <?php if (isset($_GET['saved']) && $_GET['saved'] === '1') { ?>
            <p class="success-message">Your selected attractions have been saved and your day-wise itinerary has been generated!</p>
        <?php } ?>
        <p style="text-align:center; margin:18px 0;">
            <a class="create-trip-button" href="download_itinerary.php?trip_id=<?php echo (int)$trip_id; ?>">Download Your Itinerary PDF</a>
        </p>

        <?php if ($message !== "") { ?>
            <p class="error-message"><?php echo htmlspecialchars($message); ?></p>
        <?php } ?>

        <?php if (count($places) === 0) { ?>
            <div class="empty-trip">
                <h2>No attractions added yet</h2>
                <p>There are currently no attractions in the database for this destination.</p>
                <a class="create-trip-button" href="destinations.php">Explore Destinations</a>
            </div>
        <?php } else { ?>
            <form method="POST" action="continue_trip.php?trip_id=<?php echo (int)$trip_id; ?>">
                <div class="attractions-grid">
                    <?php foreach ($places as $place) { ?>
                        <label class="attraction-card">
                            <input type="checkbox" name="place_ids[]"
                                   value="<?php echo (int)$place['Place_Id']; ?>"
                                   <?php echo ((int)$place['Is_Selected'] === 1) ? "checked" : ""; ?>>
                            <?php if (!empty($place['Images'])) { ?>
                                <img src="images/places/<?php echo rawurlencode(basename($place['Images'])); ?>"
                                     alt="<?php echo htmlspecialchars($place['Name']); ?>">
                            <?php } ?>
                            <span class="attraction-card-content">
                                <strong><?php echo htmlspecialchars($place['Name']); ?></strong>
                                <span><?php echo htmlspecialchars($place['Location'] ?? ""); ?></span>
                                <span>Category: <?php echo htmlspecialchars($place['Category'] ?? ""); ?></span>
                                <span>Rating: <?php echo htmlspecialchars((string)($place['Ratings'] ?? "N/A")); ?></span>
                                <span>Opening: <?php echo htmlspecialchars((string)($place['Opening'] ?? "N/A")); ?></span>
                                <span>Closing: <?php echo htmlspecialchars((string)($place['Closing'] ?? "N/A")); ?></span>
                            </span>
                        </label>
                    <?php } ?>
                </div>
                <button type="submit">Save Selected Attractions & Generate Itinerary</button>
            </form>
        <?php } ?>

        <p class="attractions-footer">
            <a href="destinations.php">Explore More Destinations</a>
        </p>
    </main>

    <?php if (!empty($map_places)) { ?>
        <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
                integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
        <script>
            const routeWiseMapPlaces = <?php
                echo json_encode(
                    $map_places,
                    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
                );
            ?>;

            const routeWiseMap = L.map('routewise-attractions-map');
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors'
            }).addTo(routeWiseMap);

            const routeWiseBounds = [];
            routeWiseMapPlaces.forEach(function(place) {
                const marker = L.marker([place.latitude, place.longitude]).addTo(routeWiseMap);
                const popup = document.createElement('div');
                popup.className = 'rw-map-popup';

                if (place.image) {
                    const image = document.createElement('img');
                    image.src = place.image;
                    image.alt = place.name;
                    image.onerror = function() { this.style.display = 'none'; };
                    popup.appendChild(image);
                }

                const title = document.createElement('strong');
                title.textContent = place.name;
                popup.appendChild(title);

                const location = document.createElement('div');
                location.textContent = place.location;
                popup.appendChild(location);

                const directions = document.createElement('a');
                directions.href = 'https://www.google.com/maps/dir/?api=1&destination='
                    + encodeURIComponent(place.latitude + ',' + place.longitude);
                directions.target = '_blank';
                directions.rel = 'noopener noreferrer';
                directions.textContent = 'Get Directions ↗';
                popup.appendChild(directions);

                marker.bindPopup(popup);
                routeWiseBounds.push([place.latitude, place.longitude]);
            });

            if (routeWiseBounds.length === 1) {
                routeWiseMap.setView(routeWiseBounds[0], 15);
            } else if (routeWiseBounds.length > 1) {
                routeWiseMap.fitBounds(routeWiseBounds, { padding: [35, 35], maxZoom: 14 });
            }
        </script>
    <?php } ?>
</body>
</html>
