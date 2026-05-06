<?php
/**
 * Photo Evidence Module — PDF export
 * -----------------------------------
 * Generates a PDF report for a project (or a single folder within
 * a project) and streams it to the browser.
 *
 * Layout:
 *   1. Cover page-ish header — project name + reference, date range,
 *      exported by, total photo count.
 *   2. One block per photo: watermarked image (full width), then
 *      timestamp, GPS, operative, notes.
 *
 * Usage:
 *   export_pdf.php?project_id=123
 *   export_pdf.php?project_id=123&folder_id=4
 *   export_pdf.php?project_id=123&date_from=2026-01-01&date_to=2026-04-30
 *
 * INTEGRATION NOTES
 * -----------------
 *   - FPDF must be installed at /lib/fpdf/fpdf.php (relative to the
 *     web root). The require path below uses DOCUMENT_ROOT.
 *   - For very large projects, consider running this off the request
 *     thread (queue + email link) — this script generates synchronously.
 */

// IMS BOOTSTRAP (provided by host app, not this module).
// require_once __DIR__ . '/../../includes/auth.php';
// require_once __DIR__ . '/../../includes/db.php';

require_once __DIR__ . '/includes/db_schema.php';

if (session_status() === PHP_SESSION_NONE) { session_start(); }

if (!pe_current_user_id()) {
    http_response_code(401);
    echo 'Not authenticated.';
    exit;
}

$client_id = pe_current_client_id();
$user_id   = pe_current_user_id();
$user_name = pe_current_user_name();

$project_id = isset($_GET['project_id']) ? (int) $_GET['project_id'] : 0;
$folder_id  = isset($_GET['folder_id'])  ? (int) $_GET['folder_id']  : 0;
$date_from  = isset($_GET['date_from'])  ? trim((string) $_GET['date_from']) : '';
$date_to    = isset($_GET['date_to'])    ? trim((string) $_GET['date_to'])   : '';

if (!$project_id || !pe_user_can_access_project($user_id, $project_id)) {
    http_response_code(403);
    echo 'Not authorised for this project.';
    exit;
}

$project = pe_get_project($db, $project_id, $client_id);
if (!$project) {
    http_response_code(404);
    echo 'Project not found.';
    exit;
}

$filters = array();
if ($folder_id)        { $filters['folder_id'] = $folder_id; }
if ($date_from !== '') { $filters['date_from'] = $date_from; }
if ($date_to   !== '') { $filters['date_to']   = $date_to;   }

$photos = pe_list_photos($db, $client_id, $project_id, $filters);

// Pull in FPDF. Path is fixed per the spec.
$fpdfPath = $_SERVER['DOCUMENT_ROOT'] . '/lib/fpdf/fpdf.php';
if (!is_file($fpdfPath)) {
    http_response_code(500);
    echo 'PDF library not found at ' . htmlspecialchars($fpdfPath, ENT_QUOTES, 'UTF-8');
    exit;
}
require_once $fpdfPath;

// Photos are sorted oldest -> newest in the PDF for chronological flow.
usort($photos, function ($a, $b) {
    $av = !empty($a['captured_at']) ? $a['captured_at'] : $a['created_at'];
    $bv = !empty($b['captured_at']) ? $b['captured_at'] : $b['created_at'];
    return strcmp($av, $bv);
});

class PE_PDF extends FPDF {
    public $projectName    = '';
    public $projectRef     = '';
    public $exportedBy     = '';

    function Header() {
        $this->SetFont('Helvetica', 'B', 12);
        $this->Cell(0, 8, $this->safe('Photo Evidence — ' . $this->projectName), 0, 1, 'L');
        if ($this->projectRef !== '') {
            $this->SetFont('Helvetica', '', 9);
            $this->Cell(0, 5, $this->safe('Ref: ' . $this->projectRef), 0, 1, 'L');
        }
        $this->Ln(1);
        $this->SetDrawColor(180, 180, 180);
        $this->Line($this->lMargin, $this->GetY(), $this->w - $this->rMargin, $this->GetY());
        $this->Ln(3);
    }
    function Footer() {
        $this->SetY(-12);
        $this->SetFont('Helvetica', 'I', 8);
        $this->SetTextColor(120, 120, 120);
        $this->Cell(0, 6,
            $this->safe('Exported by ' . $this->exportedBy . ' — Page ' . $this->PageNo() . '/{nb}'),
            0, 0, 'C');
        $this->SetTextColor(0, 0, 0);
    }

    /**
     * FPDF only ships with cp1252 fonts. Down-convert UTF-8 input
     * so non-Latin strings don't fall through as garbled bytes.
     */
    function safe($txt) {
        if ($txt === null) { return ''; }
        return iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', (string) $txt);
    }
}

$pdf = new PE_PDF('P', 'mm', 'A4');
$pdf->projectName = (string) $project['name'];
$pdf->projectRef  = isset($project['reference']) ? (string) $project['reference'] : '';
$pdf->exportedBy  = $user_name;

$pdf->AliasNbPages();
$pdf->SetMargins(15, 18, 15);
$pdf->SetAutoPageBreak(true, 18);
$pdf->AddPage();

// ---- Cover/summary block --------------------------------------------
$pdf->SetFont('Helvetica', 'B', 18);
$pdf->Cell(0, 10, $pdf->safe('Photo Evidence Report'), 0, 1, 'L');
$pdf->Ln(2);

$pdf->SetFont('Helvetica', '', 11);
$pdf->Cell(40, 7, $pdf->safe('Project:'), 0, 0);
$pdf->Cell(0,  7, $pdf->safe($project['name']), 0, 1);

if (!empty($project['reference'])) {
    $pdf->Cell(40, 7, $pdf->safe('Reference:'), 0, 0);
    $pdf->Cell(0,  7, $pdf->safe($project['reference']), 0, 1);
}

if ($folder_id) {
    $folder = pe_get_folder($db, $folder_id, $client_id);
    if ($folder) {
        $pdf->Cell(40, 7, $pdf->safe('Folder:'), 0, 0);
        $pdf->Cell(0,  7, $pdf->safe($folder['label']), 0, 1);
    }
}

$rangeText = '—';
if ($date_from !== '' && $date_to !== '') { $rangeText = $date_from . ' to ' . $date_to; }
elseif ($date_from !== '')                { $rangeText = 'From ' . $date_from; }
elseif ($date_to   !== '')                { $rangeText = 'Until ' . $date_to; }
elseif (count($photos))                   {
    $first = end($photos);   reset($photos);
    $last  = reset($photos);
    $a = !empty($first['captured_at']) ? $first['captured_at'] : $first['created_at'];
    $b = !empty($last['captured_at'])  ? $last['captured_at']  : $last['created_at'];
    // Photos were sorted oldest->newest above.
    $rangeText = substr($photos[0]['captured_at'] ?: $photos[0]['created_at'], 0, 10)
                 . ' to '
                 . substr($photos[count($photos)-1]['captured_at'] ?: $photos[count($photos)-1]['created_at'], 0, 10);
}
$pdf->Cell(40, 7, $pdf->safe('Date range:'), 0, 0);
$pdf->Cell(0,  7, $pdf->safe($rangeText), 0, 1);

$pdf->Cell(40, 7, $pdf->safe('Exported by:'), 0, 0);
$pdf->Cell(0,  7, $pdf->safe($user_name . ' on ' . gmdate('Y-m-d H:i') . ' UTC'), 0, 1);

$pdf->Cell(40, 7, $pdf->safe('Photos:'), 0, 0);
$pdf->Cell(0,  7, (string) count($photos), 0, 1);

$pdf->Ln(4);

// ---- Per-photo blocks -----------------------------------------------
$contentWidth = $pdf->w - $pdf->lMargin - $pdf->rMargin;

foreach ($photos as $i => $photo) {

    // Approximate the space we're going to need so a photo block isn't
    // split across pages. Image area + ~28mm of metadata.
    $needed = 90 + 28;
    if ($pdf->GetY() + $needed > $pdf->h - 18) {
        $pdf->AddPage();
    }

    $imgPath = pe_storage_path(
        $photo['client_id'], $photo['project_id'], $photo['folder_id'], false
    ) . '/' . $photo['filename_watermarked'];

    if (is_file($imgPath)) {
        $info = @getimagesize($imgPath);
        $maxImgH = 100;
        if ($info && $info[0] > 0 && $info[1] > 0) {
            $ratio = $info[1] / $info[0];
            $imgW  = $contentWidth;
            $imgH  = $imgW * $ratio;
            if ($imgH > $maxImgH) {
                $imgH = $maxImgH;
                $imgW = $imgH / $ratio;
            }
            $type = ($info['mime'] === 'image/png') ? 'PNG' :
                    (($info['mime'] === 'image/jpeg') ? 'JPG' : '');
            if ($type) {
                $pdf->Image($imgPath, $pdf->lMargin, $pdf->GetY(), $imgW, $imgH, $type);
                $pdf->SetY($pdf->GetY() + $imgH + 2);
            }
        }
    } else {
        $pdf->SetFont('Helvetica', 'I', 9);
        $pdf->Cell(0, 5, $pdf->safe('[image missing on disk]'), 0, 1);
    }

    // Metadata block.
    $pdf->SetFont('Helvetica', 'B', 10);
    $idx = $i + 1;
    $cap = !empty($photo['captured_at']) ? $photo['captured_at'] : $photo['created_at'];
    $verified = !empty($photo['is_verified']) ? 'Verified' : 'Unverified';
    $pdf->Cell(0, 5, $pdf->safe('Photo ' . $idx . ' — ' . $cap . ' UTC  (' . $verified . ')'), 0, 1);

    $pdf->SetFont('Helvetica', '', 9);
    $gps = '—';
    if ($photo['latitude'] !== null && $photo['longitude'] !== null) {
        $gps = $photo['latitude'] . ', ' . $photo['longitude'];
    }
    $pdf->Cell(0, 4, $pdf->safe('GPS: ' . $gps), 0, 1);
    $pdf->Cell(0, 4, $pdf->safe('Operative: ' . $photo['user_name']), 0, 1);

    if (!empty($photo['notes'])) {
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->MultiCell(0, 4.2, $pdf->safe('Notes: ' . $photo['notes']));
    }

    $pdf->Ln(4);
}

// ---- Stream to browser ----------------------------------------------
$filename = 'photo-evidence_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $project['name']);
if ($folder_id) { $filename .= '_folder' . $folder_id; }
$filename .= '_' . gmdate('Ymd_His') . '.pdf';

$pdf->Output('I', $filename);
exit;
