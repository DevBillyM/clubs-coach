<?php
// Takes the video in small pieces, so big files work without touching php.ini.
require __DIR__ . '/inc/auth.php';
$id = $_GET['id'] ?? ''; $offset = filter_var($_GET['offset'] ?? null, FILTER_VALIDATE_INT);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_token($id) || $offset === false || $offset < 0) json_out(['error' => 'Bad upload.'], 400);
$f = UPLOADS . "/$id.video"; clearstatcache(); $have = is_file($f) ? filesize($f) : 0;
if ($offset === 0 && $have === 0) foreach (glob(UPLOADS . '/*.video') ?: [] as $old) // abandoned uploads
    if (filemtime($old) < time() - 172800) @unlink($old);
if ($offset !== $have) json_out(['size' => $have]); // tell the page where to carry on from
if ($have > 8 * 1024 ** 3) json_out(['error' => 'That file is over 8GB. Trim it or record at 1080p.'], 413);
if (@file_put_contents($f, fopen('php://input', 'rb'), FILE_APPEND | LOCK_EX) === false) json_out(['error' => "Can't save the video. Check the storage folder is writable."], 500);
clearstatcache(); json_out(['size' => filesize($f)]);
