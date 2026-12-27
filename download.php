<?php
require __DIR__ . '/inc/export.php';
$r = find_review($_GET['id'] ?? ''); if (!$r || $r['status'] !== 'done') { http_response_code(404); exit('Report not found.'); }
$pdf = ($_GET['as'] ?? '') === 'pdf'; $body = $pdf ? pdf_report($r) : static_report($r, false);
header('Content-Type: ' . ($pdf ? 'application/pdf' : 'text/html; charset=utf-8'));
header('Content-Disposition: attachment; filename="' . file_name($r) . ($pdf ? '.pdf' : '.html') . '"');
header('Content-Length: ' . strlen($body)); echo $body;
