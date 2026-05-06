<?php
/**
 * Photo Evidence Module — Watermark burner (PHP GD)
 * --------------------------------------------------
 * Burns a multi-line text overlay onto a JPEG/PNG/WEBP photo.
 *
 *   pe_burn_watermark(string $sourcePath, string $destPath, array $lines): bool
 *
 *   $sourcePath — path to the uploaded photo on disk
 *   $destPath   — path where the watermarked copy should be written
 *                 (extension determines output format: .jpg/.png)
 *   $lines      — array of strings to render, one per visual line
 *
 * The watermark sits in the bottom-left corner inside a translucent
 * black bar, scaled relative to the image width so it stays
 * legible on phones and tablets alike.
 *
 * Requires the GD extension. Returns false on failure.
 */

if (!function_exists('pe_burn_watermark')) {

function pe_burn_watermark($sourcePath, $destPath, array $lines) {
    if (!is_file($sourcePath)) { return false; }
    if (!extension_loaded('gd')) { return false; }

    $info = @getimagesize($sourcePath);
    if (!$info) { return false; }

    // Load the source according to its detected mime type.
    switch ($info['mime']) {
        case 'image/jpeg':
            $src = @imagecreatefromjpeg($sourcePath);
            break;
        case 'image/png':
            $src = @imagecreatefrompng($sourcePath);
            break;
        case 'image/webp':
            if (function_exists('imagecreatefromwebp')) {
                $src = @imagecreatefromwebp($sourcePath);
            } else { return false; }
            break;
        default:
            return false;
    }
    if (!$src) { return false; }

    // Honour EXIF orientation so the burned text isn't rotated.
    $src = pe_apply_exif_orientation($src, $sourcePath, $info['mime']);

    $width  = imagesx($src);
    $height = imagesy($src);

    // Scale font with image width. ~2% of width per line, with a floor.
    $fontSize = max(12, (int) round($width * 0.022));
    $fontPath = pe_resolve_font_path();

    // Compute the bar dimensions.
    $padding   = (int) round($fontSize * 0.6);
    $lineGap   = (int) round($fontSize * 0.45);
    $lineCount = count($lines);

    // Total bar height: padding + lines + gaps + padding.
    $barHeight = $padding * 2 + ($fontSize * $lineCount) + ($lineGap * max(0, $lineCount - 1));

    // Bar from left edge. Width is the longest line plus padding.
    $maxTextWidth = 0;
    foreach ($lines as $line) {
        $w = pe_text_width($line, $fontSize, $fontPath);
        if ($w > $maxTextWidth) { $maxTextWidth = $w; }
    }
    $barWidth = min($width, $maxTextWidth + $padding * 2);

    // Translucent black background.
    $bg = imagecolorallocatealpha($src, 0, 0, 0, 50); // ~60% opacity
    imagefilledrectangle(
        $src,
        0,
        $height - $barHeight,
        $barWidth,
        $height,
        $bg
    );

    // Text colour: white with full opacity.
    $fg = imagecolorallocate($src, 255, 255, 255);

    // Draw each line.
    $y = $height - $barHeight + $padding + $fontSize;
    foreach ($lines as $line) {
        if ($fontPath !== null && function_exists('imagettftext')) {
            imagettftext($src, $fontSize, 0, $padding, $y, $fg, $fontPath, $line);
        } else {
            // Bitmap fallback if no TTF is available.
            imagestring($src, 5, $padding, $y - 14, $line, $fg);
        }
        $y += $fontSize + $lineGap;
    }

    // Decide output format from destination extension.
    $ext = strtolower(pathinfo($destPath, PATHINFO_EXTENSION));
    $ok = false;
    switch ($ext) {
        case 'png':
            $ok = imagepng($src, $destPath, 6);
            break;
        case 'webp':
            if (function_exists('imagewebp')) {
                $ok = imagewebp($src, $destPath, 88);
            }
            break;
        case 'jpg':
        case 'jpeg':
        default:
            $ok = imagejpeg($src, $destPath, 88);
            break;
    }

    imagedestroy($src);
    return (bool) $ok;
}

/**
 * Returns the pixel width of $text rendered at $fontSize. Falls back
 * to a coarse estimate when imagettfbbox is not available.
 */
function pe_text_width($text, $fontSize, $fontPath) {
    if ($fontPath !== null && function_exists('imagettfbbox')) {
        $box = imagettfbbox($fontSize, 0, $fontPath, $text);
        if ($box !== false) {
            return abs($box[2] - $box[0]);
        }
    }
    // Bitmap font 5 is roughly 9px wide per char.
    return (int) (strlen($text) * 9);
}

/**
 * Hunt for a usable TrueType font on common Linux installs.
 * Returns null if none found, in which case GD's built-in
 * bitmap fonts will be used.
 */
function pe_resolve_font_path() {
    static $resolved = false;
    static $path     = null;
    if ($resolved) { return $path; }
    $resolved = true;

    $candidates = array(
        // Common Debian/Ubuntu paths
        '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
        '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
        '/usr/share/fonts/truetype/freefont/FreeSansBold.ttf',
        // Common RHEL/CentOS
        '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/liberation/LiberationSans-Bold.ttf',
        // macOS dev path
        '/Library/Fonts/Arial Bold.ttf',
    );
    foreach ($candidates as $c) {
        if (is_file($c)) { $path = $c; return $path; }
    }
    return null;
}

/**
 * Rotates/flips a GD image resource to match the EXIF orientation
 * stored in the source file. Returns the (possibly new) resource.
 */
function pe_apply_exif_orientation($img, $sourcePath, $mime) {
    if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
        return $img;
    }
    $exif = @exif_read_data($sourcePath);
    if (!$exif || empty($exif['Orientation'])) { return $img; }

    switch ((int) $exif['Orientation']) {
        case 3:
            $rot = imagerotate($img, 180, 0);
            if ($rot) { imagedestroy($img); return $rot; }
            break;
        case 6:
            $rot = imagerotate($img, -90, 0);
            if ($rot) { imagedestroy($img); return $rot; }
            break;
        case 8:
            $rot = imagerotate($img, 90, 0);
            if ($rot) { imagedestroy($img); return $rot; }
            break;
    }
    return $img;
}

/**
 * Reads GPS + capture timestamp from EXIF data when present.
 * Used by the gallery-upload (unverified) path.
 *
 * Returns array with keys: latitude, longitude, captured_at — values
 * may be null if not present in the file's EXIF.
 */
function pe_extract_exif_metadata($sourcePath) {
    $out = array('latitude' => null, 'longitude' => null, 'captured_at' => null);
    if (!function_exists('exif_read_data')) { return $out; }

    $exif = @exif_read_data($sourcePath);
    if (!$exif) { return $out; }

    if (!empty($exif['DateTimeOriginal'])) {
        // EXIF format is "YYYY:MM:DD HH:MM:SS".
        $ts = strtotime(str_replace(':', '-', substr($exif['DateTimeOriginal'], 0, 10))
                        . ' ' . substr($exif['DateTimeOriginal'], 11));
        if ($ts) {
            $out['captured_at'] = gmdate('Y-m-d H:i:s', $ts);
        }
    }

    if (!empty($exif['GPSLatitude']) && !empty($exif['GPSLongitude'])) {
        $lat = pe_exif_gps_to_decimal($exif['GPSLatitude'],
                                      isset($exif['GPSLatitudeRef'])  ? $exif['GPSLatitudeRef']  : 'N');
        $lng = pe_exif_gps_to_decimal($exif['GPSLongitude'],
                                      isset($exif['GPSLongitudeRef']) ? $exif['GPSLongitudeRef'] : 'E');
        if ($lat !== null && $lng !== null) {
            $out['latitude']  = $lat;
            $out['longitude'] = $lng;
        }
    }
    return $out;
}

function pe_exif_gps_to_decimal($coords, $hemi) {
    if (!is_array($coords) || count($coords) < 3) { return null; }
    $deg = pe_exif_rational_to_float($coords[0]);
    $min = pe_exif_rational_to_float($coords[1]);
    $sec = pe_exif_rational_to_float($coords[2]);
    if ($deg === null) { return null; }
    $val = $deg + ($min / 60) + ($sec / 3600);
    $hemi = strtoupper((string) $hemi);
    if ($hemi === 'S' || $hemi === 'W') { $val = -$val; }
    return round($val, 7);
}

function pe_exif_rational_to_float($r) {
    if (is_numeric($r)) { return (float) $r; }
    if (is_string($r) && strpos($r, '/') !== false) {
        list($n, $d) = array_map('floatval', explode('/', $r, 2));
        if ($d == 0) { return null; }
        return $n / $d;
    }
    return null;
}

} // end function_exists guard
