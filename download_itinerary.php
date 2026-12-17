<?php
ini_set('session.gc_maxlifetime', '86400');
session_start();
require_once __DIR__ . "/db_connect.php";
require_once __DIR__ . "/vendor/autoload.php";
require_once __DIR__ . "/routewise_trip_auth.php";

use Dompdf\Dompdf;
use Dompdf\Options;

$tripId = filter_input(INPUT_GET, 'trip_id', FILTER_VALIDATE_INT);
if (!$tripId || $tripId < 1) {
    http_response_code(400);
    exit("Invalid trip request.");
}

$trip = routewiseGetPublicTrip($conn, (int)$tripId);
if (!$trip) {
    http_response_code(403);
    exit("This temporary trip is unavailable or has expired. Please create a new trip.");
}

$tripSql = "
    SELECT t.*, d.Name AS Destination_Name, d.City AS Destination_City,
           d.State AS Destination_State, d.Images AS Destination_Image
    FROM trip t
    LEFT JOIN destination d ON t.Dest_Id = d.Dest_Id
    WHERE t.Trip_Id = ? AND t.Trip_Token = ?
      AND t.Expires_At > NOW() AND t.Is_Deleted = 0
    LIMIT 1
";
$tripStmt = mysqli_prepare($conn, $tripSql);
if (!$tripStmt) {
    http_response_code(500);
    exit("Unable to prepare the trip details.");
}
$tripToken = (string)$_SESSION['trip_token'];
mysqli_stmt_bind_param($tripStmt, "is", $tripId, $tripToken);
mysqli_stmt_execute($tripStmt);
$trip = mysqli_fetch_assoc(mysqli_stmt_get_result($tripStmt));
mysqli_stmt_close($tripStmt);
if (!$trip) {
    http_response_code(403);
    exit("This temporary trip is unavailable or has expired.");
}

function routewiseImageDataUri($storedPath, $folder)
{
    $storedPath = trim((string)$storedPath);
    if ($storedPath === '') return '';

    $storedPath = str_replace('\\', '/', $storedPath);
    $storedPath = ltrim($storedPath, '/');

    if (strpos($storedPath, 'images/') !== 0) {
        if ($folder === 'places' && strpos($storedPath, 'places/') === 0) {
            $storedPath = 'images/' . $storedPath;
        } else {
            $storedPath = 'images/' . $folder . '/' . basename($storedPath);
        }
    }

    $root = realpath(__DIR__);
    $fullPath = realpath(__DIR__ . DIRECTORY_SEPARATOR .
        str_replace('/', DIRECTORY_SEPARATOR, $storedPath));

    if ($root === false || $fullPath === false || !is_file($fullPath)) return '';

    $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (strpos($fullPath, $prefix) !== 0) return '';

    $extension = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
    $mimeTypes = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp'
    ];

    if (!isset($mimeTypes[$extension])) return '';

    $contents = @file_get_contents($fullPath);
    if ($contents === false) return '';

    return 'data:' . $mimeTypes[$extension] . ';base64,' . base64_encode($contents);
}

function routewiseH($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/* Selected attractions. */
$places = [];
$placesSql = "
    SELECT p.Place_Id, p.Name, p.Location, p.Ratings, p.Opening,
           p.Closing, p.Category, p.Images, p.Latitude, p.Longitude
    FROM trip_places tp
    INNER JOIN places p ON tp.Place_Id = p.Place_Id
    WHERE tp.Trip_Id = ?
    ORDER BY p.Place_Id
";
$placesStmt = mysqli_prepare($conn, $placesSql);
if ($placesStmt) {
    mysqli_stmt_bind_param($placesStmt, "i", $tripId);
    mysqli_stmt_execute($placesStmt);
    $placesResult = mysqli_stmt_get_result($placesStmt);
    while ($row = mysqli_fetch_assoc($placesResult)) $places[] = $row;
    mysqli_stmt_close($placesStmt);
}

/* Generated schedule, including the attraction attached to each schedule row. */
$schedule = [];
$scheduleSql = "
    SELECT ii.Itineary_Id, ii.Place_Id, ii.Day_Number, ii.Start_Time,
           ii.End_Time, ii.Sequence_Number, p.Name AS Place_Name,
           p.Location AS Place_Location
    FROM itineary_items ii
    LEFT JOIN places p ON p.Place_Id = ii.Place_Id
    WHERE ii.Trip_Id = ?
    ORDER BY ii.Day_Number, ii.Sequence_Number, ii.Start_Time
";
$scheduleStmt = mysqli_prepare($conn, $scheduleSql);
if ($scheduleStmt) {
    mysqli_stmt_bind_param($scheduleStmt, "i", $tripId);
    mysqli_stmt_execute($scheduleStmt);
    $scheduleResult = mysqli_stmt_get_result($scheduleStmt);
    while ($row = mysqli_fetch_assoc($scheduleResult)) $schedule[] = $row;
    mysqli_stmt_close($scheduleStmt);
}

try {
    $startDate = new DateTimeImmutable($trip['Date_Of_Trip']);
    $endDate = new DateTimeImmutable($trip['End_Date_Of_Trip']);
    $totalDays = ($endDate >= $startDate) ? ((int)$startDate->diff($endDate)->days + 1) : 0;
} catch (Throwable $e) {
    $startDate = null;
    $totalDays = 0;
}

$scheduleByDay = [];
foreach ($schedule as $item) {
    $day = (int)$item['Day_Number'];
    $scheduleByDay[$day][] = $item;
}


/* Build a self-contained SVG location overview for Dompdf.
   This is a geographic overview only, not an optimized travel route. */
$mappedPlaces = [];
foreach ($places as $place) {
    if ($place['Latitude'] !== null && $place['Longitude'] !== null &&
        is_numeric($place['Latitude']) && is_numeric($place['Longitude'])) {
        $lat = (float)$place['Latitude'];
        $lng = (float)$place['Longitude'];
        if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) {
            $place['Map_Latitude'] = $lat;
            $place['Map_Longitude'] = $lng;
            $mappedPlaces[] = $place;
        }
    }
}

$mapSvg = '';
if (count($mappedPlaces) > 0) {
    $svgWidth = 720;
    $svgHeight = 300;
    $pad = 42;
    $lats = array_column($mappedPlaces, 'Map_Latitude');
    $lngs = array_column($mappedPlaces, 'Map_Longitude');
    $minLat = min($lats); $maxLat = max($lats);
    $minLng = min($lngs); $maxLng = max($lngs);
    $latSpan = max($maxLat - $minLat, 0.002);
    $lngSpan = max($maxLng - $minLng, 0.002);
    $mapSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="720" height="300" viewBox="0 0 720 300">';
    $mapSvg .= '<rect x="0" y="0" width="720" height="300" rx="12" fill="#f1f4fa"/>';
    for ($gx = 1; $gx < 8; $gx++) {
        $x = $gx * 90;
        $mapSvg .= '<line x1="'.$x.'" y1="0" x2="'.$x.'" y2="300" stroke="#dfe5ef" stroke-width="1"/>';
    }
    for ($gy = 1; $gy < 4; $gy++) {
        $y = $gy * 60;
        $mapSvg .= '<line x1="0" y1="'.$y.'" x2="720" y2="'.$y.'" stroke="#dfe5ef" stroke-width="1"/>';
    }
    foreach ($mappedPlaces as $index => $place) {
        $x = $pad + (($place['Map_Longitude'] - $minLng) / $lngSpan) * ($svgWidth - 2*$pad);
        $y = $svgHeight - $pad - (($place['Map_Latitude'] - $minLat) / $latSpan) * ($svgHeight - 2*$pad);
        $num = $index + 1;
        $mapSvg .= '<circle cx="'.round($x,1).'" cy="'.round($y,1).'" r="13" fill="#4f46e5" stroke="#ffffff" stroke-width="3"/>';
        $mapSvg .= '<text x="'.round($x,1).'" y="'.round($y+4,1).'" text-anchor="middle" font-family="DejaVu Sans" font-size="11" font-weight="bold" fill="#ffffff">'.$num.'</text>';
    }
    $mapSvg .= '</svg>';
}

$destinationImage = routewiseImageDataUri($trip['Destination_Image'] ?? '', 'destinations');
$destinationName = $trip['Destination_Name'] ?: $trip['End_Location'];
$destinationPlace = trim(($trip['Destination_City'] ?? '') .
    (!empty($trip['Destination_State']) ? ', ' . $trip['Destination_State'] : ''), ', ');

$html = '<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<style>
    @page { margin: 32px 38px; }
    body { font-family: DejaVu Sans, sans-serif; color: #25233a; font-size: 10px; line-height: 1.5; }
    .header { background: #30245f; color: #ffffff; padding: 18px 20px; }
    .brand { font-size: 23px; font-weight: bold; }
    .tagline { color: #e7e1ff; font-size: 10px; }
    h2 { color: #30245f; font-size: 16px; border-bottom: 1px solid #ded9ef; padding-bottom: 5px; margin-top: 22px; }
    h3 { color: #30245f; font-size: 12px; margin-bottom: 4px; }
    .hero { margin-top: 14px; }
    .hero img { width: 100%; max-height: 210px; }
    .summary { width: 100%; border-collapse: collapse; margin-top: 12px; }
    .summary td { width: 50%; padding: 7px 9px; border: 1px solid #e5e1ef; vertical-align: top; }
    .label { color: #77718b; font-size: 8px; text-transform: uppercase; }
    .value { font-weight: bold; font-size: 10px; }
    .place { border: 1px solid #e5e1ef; padding: 9px; margin: 9px 0; page-break-inside: avoid; }
    .place img { width: 115px; height: 82px; float: right; margin-left: 12px; }
    .muted { color: #6f6a7e; }
    .day-card { border: 1px solid #ded9ef; margin: 10px 0; padding: 10px; page-break-inside: avoid; }
    .day-title { color: #30245f; font-size: 12px; font-weight: bold; }
    table.schedule { width: 100%; border-collapse: collapse; margin-top: 7px; }
    .schedule th { background: #eeeaf8; color: #30245f; text-align: left; }
    .schedule th, .schedule td { border: 1px solid #ded9ef; padding: 6px; }
    .empty { color: #77718b; font-style: italic; padding: 8px 0; }
    .footer { margin-top: 25px; padding-top: 8px; border-top: 1px solid #ded9ef; color: #77718b; font-size: 8px; text-align: center; }
    .clear { clear: both; }
    .map-overview { border: 1px solid #ded9ef; padding: 10px; margin: 10px 0; page-break-inside: avoid; }
    .map-overview svg { width: 100%; height: auto; }
    .map-legend { width: 100%; border-collapse: collapse; margin-top: 8px; }
    .map-legend td { padding: 4px 6px; border-bottom: 1px solid #eeeaf8; }
    .map-number { color: #4f46e5; font-weight: bold; }
    a { color: #4338ca; text-decoration: underline; }
</style>
</head>
<body>
<div class="header">
    <div class="brand">RouteWise</div>
    <div class="tagline">Where to go next...</div>
    <div style="font-size:17px; margin-top:12px;">Your Travel Itinerary</div>
</div>';

if ($destinationImage !== '') {
    $html .= '<div class="hero"><img src="' . $destinationImage . '" alt="Destination"></div>';
}

$html .= '<h2>Trip Overview</h2>
<table class="summary">
<tr>
<td><div class="label">Destination</div><div class="value">' . routewiseH($destinationName) . '</div>' .
    ($destinationPlace !== '' ? '<div class="muted">' . routewiseH($destinationPlace) . '</div>' : '') . '</td>
<td><div class="label">Travel Category</div><div class="value">' . routewiseH($trip['Category']) . '</div></td>
</tr>
<tr>
<td><div class="label">Starting Location</div><div class="value">' . routewiseH($trip['Start_Location']) . '</div></td>
<td><div class="label">Travelers</div><div class="value">' . (int)$trip['Number_Of_People'] . '</div></td>
</tr>
<tr>
<td><div class="label">Start Date</div><div class="value">' . routewiseH($trip['Date_Of_Trip']) . '</div></td>
<td><div class="label">End Date</div><div class="value">' . routewiseH($trip['End_Date_Of_Trip']) . '</div></td>
</tr>
</table>

<h2>Selected Attractions</h2>';

if (count($places) > 0) {
    foreach ($places as $place) {
        $placeImage = routewiseImageDataUri($place['Images'] ?? '', 'places');
        $html .= '<div class="place">';
        if ($placeImage !== '') {
            $html .= '<img src="' . $placeImage . '" alt="Attraction">';
        }
        $html .= '<h3>' . routewiseH($place['Name']) . '</h3>
            <div class="muted">' . routewiseH($place['Location']) . '</div>
            <div>Category: ' . routewiseH($place['Category']) . '</div>
            <div>Rating: ' . routewiseH($place['Ratings']) . '</div>
            <div>Opening: ' . routewiseH($place['Opening']) . ' &nbsp; | &nbsp; Closing: ' . routewiseH($place['Closing']) . '</div>
            <div class="clear"></div>
        </div>';
    }
} else {
    $html .= '<p class="empty">No attractions have been selected for this trip yet.</p>';
}


$html .= '<h2>Attraction Location Map</h2>';
if (count($mappedPlaces) > 0) {
    $html .= '<div class="map-overview">' . $mapSvg .
        '<p class="muted">Numbered markers identify attraction locations. This is a location overview, not a road route or travel-time estimate.</p>';
    $html .= '<table class="map-legend">';
    foreach ($mappedPlaces as $index => $place) {
        $googleUrl = 'https://www.google.com/maps/search/?api=1&query=' .
            rawurlencode($place['Map_Latitude'] . ',' . $place['Map_Longitude']);
        $html .= '<tr><td width="8%"><span class="map-number">'.($index + 1).'</span></td><td>' .
            routewiseH($place['Name']) . ' — ' . routewiseH($place['Location']) .
            '</td><td width="25%"><a href="'.routewiseH($googleUrl).'">Open in Google Maps</a></td></tr>';
    }
    $html .= '</table></div>';
} else {
    $html .= '<p class="empty">No map locations are available yet. Add valid latitude and longitude coordinates to the selected attractions in the admin panel to display them here.</p>';
}

$html .= '<h2>Automatically Generated Day-wise Itinerary</h2>';

if ($totalDays > 0) {
    for ($day = 1; $day <= $totalDays; $day++) {
        $dayDate = $startDate->modify('+' . ($day - 1) . ' days')->format('d M Y');
        $html .= '<div class="day-card">
            <div class="day-title">Day ' . $day . ' — ' . routewiseH($dayDate) . '</div>';

        if (!empty($scheduleByDay[$day])) {
            $html .= '<table class="schedule">
                <thead><tr><th>Time</th><th>Attraction</th><th>Location</th></tr></thead><tbody>';

            foreach ($scheduleByDay[$day] as $item) {
                $time = routewiseH($item['Start_Time']) . ' - ' . routewiseH($item['End_Time']);
                $name = $item['Place_Name'] ?: 'Scheduled activity';
                $location = $item['Place_Location'] ?: '—';
                $html .= '<tr>
                    <td>' . $time . '</td>
                    <td>' . routewiseH($name) . '</td>
                    <td>' . routewiseH($location) . '</td>
                </tr>';
            }

            $html .= '</tbody></table>';
        } else {
            $html .= '<p class="empty">Free day — no attractions have been assigned to this day.</p>';
        }

        $html .= '</div>';
    }
} elseif (count($schedule) > 0) {
    $html .= '<p class="empty">The trip dates could not be used to display day labels, but schedule entries are available.</p>';
} else {
    $html .= '<p class="empty">No schedule is available yet. Save your selected attractions again to generate it.</p>';
}

$html .= '<div class="footer">Generated by RouteWise on ' . date('d M Y, h:i A') .
    ' &nbsp; | &nbsp; Suggested times are estimates; check local opening hours and travel times before your visit.</div>
</body>
</html>';

$options = new Options();
$options->set('isRemoteEnabled', false);
$options->set('isHtml5ParserEnabled', true);
$options->set('defaultFont', 'DejaVu Sans');
$options->setChroot(__DIR__);

$pdf = new Dompdf($options);
$pdf->loadHtml($html, 'UTF-8');
$pdf->setPaper('A4', 'portrait');
$pdf->render();

$safeDestination = preg_replace('/[^A-Za-z0-9_-]+/', '_', $destinationName);
$filename = 'RouteWise_Itinerary_' . trim($safeDestination, '_') . '_Trip_' . $tripId . '.pdf';

$pdf->stream($filename, ['Attachment' => true]);
exit;
