<?php
require_once __DIR__ . '/../includes/helpers.php';
session_write_close();
require_once __DIR__ . '/../includes/town-centres.php';

// Every place that somebody can choose on Find experts, and where it is. The browser looks for
// the one that is typed, and for the one next to it. So nobody has to send us their position.
//
// Response: [["Kuala Lumpur", 3.14, 101.69], ["George Town, Penang", 5.41, 100.34], ...]
header('Content-Type: application/json');
header('Cache-Control: private, max-age=86400');
header_remove('Pragma');
header_remove('Expires');

echo json_encode(array_map(fn(string $name, array $at): array => [$name, ...$at], array_keys(knownPlaces()), knownPlaces()));
