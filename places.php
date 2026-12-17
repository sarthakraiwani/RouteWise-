<?php
ini_set('session.gc_maxlifetime', '86400');
session_start();
include "db_connect.php";
require_once __DIR__ . "/itinerary_generator.php";
require_once __DIR__ . "/routewise_trip_auth.php";

$dest_id = filter_input(INPUT_GET, 'dest_id', FILTER_VALIDATE_INT);
$trip_id = filter_input(INPUT_GET, 'trip_id', FILTER_VALIDATE_INT);

if (!$dest_id || $dest_id < 1 || !$trip_id || $trip_id < 1) {
    header("Location: destinations.php");
    exit();
}

$trip = routewiseGetPublicTrip($conn, (int)$trip_id);
if (!$trip || (int)$trip['Dest_Id'] !== (int)$dest_id) {
    http_response_code(403);
    exit("This temporary trip is unavailable. Please start a new trip.");
}
$trip_token = (string)$_SESSION['trip_token'];

/* Fetch destination. */
$stmt = mysqli_prepare(
    $conn,
    "SELECT Name FROM destination WHERE Dest_Id = ?"
);

if (!$stmt) {
    exit("Unable to load destination.");
}

mysqli_stmt_bind_param($stmt, "i", $dest_id);
mysqli_stmt_execute($stmt);
$destination = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$destination) {
    header("Location: destinations.php");
    exit();
}

/* Save selected attractions and regenerate the schedule atomically. */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $selected_places = $_POST['places'] ?? [];

    if (!is_array($selected_places)) {
        $selected_places = [];
    }

    mysqli_begin_transaction($conn);
    $success = true;

    $insert = mysqli_prepare(
        $conn,
        "INSERT IGNORE INTO trip_places (Trip_Id, Place_Id)
         SELECT ?, Place_Id
         FROM places
         WHERE Place_Id = ?
           AND Dest_Id = ?
           AND EXISTS (
               SELECT 1 FROM trip
               WHERE Trip_Id = ?
                 AND Trip_Token = ?
                 AND Expires_At > NOW()
                 AND Is_Deleted = 0
           )"
    );

    if (!$insert) {
        $success = false;
    } else {
        foreach ($selected_places as $place_id) {
            $place_id = filter_var($place_id, FILTER_VALIDATE_INT);

            if ($place_id && $place_id > 0) {
                mysqli_stmt_bind_param(
                    $insert,
                    "iiiis",
                    $trip_id,
                    $place_id,
                    $dest_id,
                    $trip_id,
                    $trip_token
                );

                if (!mysqli_stmt_execute($insert)) {
                    $success = false;
                    break;
                }
            }
        }

        mysqli_stmt_close($insert);
    }

    if ($success) {
        $success = routewiseGenerateItinerary($conn, $trip_id, $trip_token);
    }

    if ($success) {
        mysqli_commit($conn);
        header("Location: continue_trip.php?trip_id=" . $trip_id . "&generated=1");
        exit();
    }

    mysqli_rollback($conn);
    exit("We couldn't save your attractions and generate the itinerary. Please check the itinerary table setup and try again.");
}

/* Fetch attractions. */
$stmt = mysqli_prepare(
    $conn,
    "SELECT * FROM places WHERE Dest_Id = ?"
);

if (!$stmt) {
    exit("Unable to load attractions.");
}

mysqli_stmt_bind_param($stmt, "i", $dest_id);
mysqli_stmt_execute($stmt);
$places_result = mysqli_stmt_get_result($stmt);

/* Fetch previously selected attractions. */
$saved = [];

$saved_stmt = mysqli_prepare(
    $conn,
    "SELECT Place_Id FROM trip_places WHERE Trip_Id = ?"
);

if (!$saved_stmt) {
    mysqli_stmt_close($stmt);
    exit("Unable to load saved attractions.");
}

mysqli_stmt_bind_param($saved_stmt, "i", $trip_id);
mysqli_stmt_execute($saved_stmt);
$saved_result = mysqli_stmt_get_result($saved_stmt);

while ($row = mysqli_fetch_assoc($saved_result)) {
    $saved[] = (int) $row['Place_Id'];
}

mysqli_stmt_close($saved_stmt);

/* Prepare attraction data for cards and the interactive map. */
$places = [];
$map_places = [];

while ($place = mysqli_fetch_assoc($places_result)) {
    $places[] = $place;

    $lat = isset($place['Latitude']) ? (float)$place['Latitude'] : null;
    $lng = isset($place['Longitude']) ? (float)$place['Longitude'] : null;

    if (
        $place['Latitude'] !== null &&
        $place['Longitude'] !== null &&
        is_numeric($place['Latitude']) &&
        is_numeric($place['Longitude']) &&
        $lat >= -90 && $lat <= 90 &&
        $lng >= -180 && $lng <= 180
    ) {
        $image = trim((string)($place['Images'] ?? ''));
        $image = str_replace('\\', '/', $image);
        $image = ltrim($image, '/');
        if (strpos($image, 'images/places/') !== 0) {
            $image = (strpos($image, 'places/') === 0)
                ? 'images/' . $image
                : 'images/places/' . basename($image);
        }

        $map_places[] = [
            'id' => (int)$place['Place_Id'],
            'name' => (string)$place['Name'],
            'location' => (string)$place['Location'],
            'latitude' => $lat,
            'longitude' => $lng,
            'image' => $image
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Select Attractions | RouteWise</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
          integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <style>
        .rw-map-section {
            margin: 24px 0 30px;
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
            width: 100%;
            height: 90px;
            object-fit: cover;
            border-radius: 8px;
            margin-bottom: 7px;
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
        <h1>
            Choose Attractions in
            <?php echo htmlspecialchars($destination['Name']); ?> ✨
        </h1>

        <p class="attractions-intro">
            Select the places you want to visit. RouteWise will distribute your saved attractions across your trip days.
        </p>

        <form method="POST" action="places.php?dest_id=<?php echo (int)$dest_id; ?>&trip_id=<?php echo (int)$trip_id; ?>">
            <section class="rw-map-section" aria-labelledby="rw-map-title">
                <h2 class="rw-map-heading" id="rw-map-title">Explore attractions on the map 📍</h2>
                <p class="rw-map-help">Select a marker to view the attraction and open directions.</p>
                <?php if (!empty($map_places)): ?>
                    <div id="routewise-attractions-map" role="application" aria-label="Map of attractions"></div>
                <?php else: ?>
                    <div class="rw-map-empty">
                        Map locations are not available yet. Attractions will appear here once the admin adds valid latitude and longitude coordinates.
                    </div>
                <?php endif; ?>
            </section>

            <div class="attractions-grid">

                <?php if (count($places) > 0) { ?>

                    <?php foreach ($places as $place) { ?>

                        <div class="attraction-card">
                            <label>
                                <input
                                    type="checkbox"
                                    name="places[]"
                                    value="<?php echo (int)$place['Place_Id']; ?>"
                                    <?php
                                    echo in_array(
                                        (int)$place['Place_Id'],
                                        $saved,
                                        true
                                    ) ? 'checked' : '';
                                    ?>
                                >
                                Select this place
                            </label>

                            <img
                                src="images/places/<?php echo rawurlencode(basename($place['Images'])); ?>"
                                alt="<?php echo htmlspecialchars($place['Name']); ?>"
                                onerror="this.onerror=null;this.src='images/places/default.jpg';"
                            >

                            <div class="attraction-card-content">
                                <strong><?php echo htmlspecialchars($place['Name']); ?></strong>
                                <span>📍 <?php echo htmlspecialchars($place['Location']); ?></span>
                                <span>Category: <?php echo htmlspecialchars($place['Category']); ?></span>
                                <span>⭐ Rating: <?php echo htmlspecialchars($place['Ratings']); ?></span>
                                <span>🕒 Opens: <?php echo htmlspecialchars($place['Opening']); ?></span>
                                <span>🕒 Closes: <?php echo htmlspecialchars($place['Closing']); ?></span>
                            </div>
                        </div>

                    <?php } ?>

                <?php } else { ?>

                    <p>No attractions available for this destination.</p>

                <?php } ?>

            </div>

            <div class="attractions-footer">
                <button type="submit">Save My Attractions & Generate Itinerary</button>
            </div>
        </form>
    </main>

    <?php if (!empty($map_places)): ?>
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
    <?php endif; ?>

</body>
</html>

<?php
mysqli_stmt_close($stmt);
?>
