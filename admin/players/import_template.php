<?php
/**
 * admin/players/import_template.php
 * Downloads a ready-to-fill CSV template for the bulk player import.
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/auth.php';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="template_import_pemain.csv"');

echo "\xEF\xBB\xBF"; // UTF-8 BOM so Excel shows accents correctly
$out = fopen('php://output', 'w');
fputcsv($out, ['nama', 'gender', 'tanggal_lahir', 'klub', 'grade', 'telepon', 'alamat']);
fputcsv($out, ['Budi Santoso', 'L', '1990-05-17', 'PB KUDA TERBANG', 'B', '081234567890', 'Blok J']);
fputcsv($out, ['Siti Aminah', 'P', '17/08/2002', 'PB GARUDA MUDA', 'C', '', '']);
fputcsv($out, ['Andi Pratama', 'Male', '2010-01-01', '', '', '', '']);
fclose($out);
exit;
