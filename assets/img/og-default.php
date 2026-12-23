<?php
/**
 * assets/img/og-default.php
 * ---------------------------------------------------------
 * Dynamically generates a simple 1200x630 Open Graph banner
 * (PNG) using PHP's GD library, so social platforms (which
 * generally don't render SVG for og:image) get a real raster
 * image without needing a pre-made asset file.
 * ---------------------------------------------------------
 */
require_once __DIR__ . '/../../config/config.php';

header('Content-Type: image/png');

$width = 1200;
$height = 630;
$img = imagecreatetruecolor($width, $height);

// Gradient background (navy -> blue)
$navyR = 16; $navyG = 24; $navyB = 40;
$blueR = 29; $blueG = 95; $blueB = 214;
for ($y = 0; $y < $height; $y++) {
    $ratio = $y / $height;
    $r = (int)($navyR + ($blueR - $navyR) * $ratio);
    $g = (int)($navyG + ($blueG - $navyG) * $ratio);
    $b = (int)($navyB + ($blueB - $navyB) * $ratio);
    $color = imagecolorallocate($img, $r, $g, $b);
    imageline($img, 0, $y, $width, $y, $color);
}

$white = imagecolorallocate($img, 255, 255, 255);
$accent = imagecolorallocate($img, 255, 209, 102);

// Simple shuttlecock icon (circle + triangle "skirt")
$cx = 150; $cy = $height / 2;
imagefilledellipse($img, $cx, $cy - 40, 70, 70, $white);
$skirt = [$cx - 55, $cy + 90, $cx + 55, $cy + 90, $cx, $cy - 10];
imagefilledpolygon($img, $skirt, 3, $white);

// Title text (uses GD built-in font, no external font file needed)
$title = APP_NAME;
$fontSize = 5; // built-in font 1-5
$textX = 280;
imagestring($img, $fontSize, $textX, $cy - 30, $title, $white);
imagestring($img, 3, $textX, $cy + 10, 'Clubs - Players - Articles', $accent);

imagepng($img);
imagedestroy($img);
