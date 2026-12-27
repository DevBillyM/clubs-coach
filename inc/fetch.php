<?php
// Brings in a video from a YouTube or PlayStation link. Returns its length in seconds.
function fetch_video(string $link, string $dest): float {
    str_starts_with($link, 'https://www.youtube.com/') ? fetch_youtube($link, $dest) : fetch_playstation($link, $dest);
    $s = is_file($dest) ? video_seconds($dest) : 0;
    if ($s < 3) { @unlink($dest); throw new RuntimeException("That link didn't give us a video we can read. Upload the file instead."); }
    if ($s > MAX_MINUTES * 60) { @unlink($dest); throw new RuntimeException('That video is longer than ' . MAX_MINUTES . ' minutes. Trim it, or upload one match at a time.'); }
    return $s;
}
function fetch_youtube(string $link, string $dest): void {
    if (!tool('yt-dlp')) throw new RuntimeException('YouTube links need yt-dlp. Install it with "brew install yt-dlp", then press Carry on.');
    try {
        run(escapeshellarg(tool('yt-dlp')) . ' --ignore-config --no-playlist --no-part --no-progress --force-overwrites --socket-timeout 30 --match-filters ' . escapeshellarg('duration<=' . MAX_MINUTES * 60)
            . ' -f ' . escapeshellarg('bv*[height<=1080][ext=mp4]/bv*[height<=1080]/b[height<=1080]') . ' -o ' . escapeshellarg($dest) . ' -- ' . escapeshellarg($link));
    } catch (RuntimeException $e) {
        if (preg_match('/private|sign in|login/i', $e->getMessage())) throw new RuntimeException('YouTube says that video is private. Set it to Unlisted, or upload the file instead.');
        throw new RuntimeException("Couldn't get that YouTube video. " . $e->getMessage());
    }
    if (!is_file($dest)) throw new RuntimeException('YouTube gave us nothing back. The video may be longer than ' . MAX_MINUTES . ' minutes.');
}
// Follows redirects by hand so we never leave Sony's own sites.
function fetch_playstation(string $link, string $dest): void {
    $sorry = "That PlayStation link can't be opened without signing in. Save the clip from the PS App and upload it, or share it to YouTube as Unlisted.";
    $url = $link; $looked = false;
    for ($i = 0; $i < 8; $i++) {
        if (!sony_host($url)) throw new RuntimeException($sorry);
        $f = fopen($dest, 'wb'); $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_FILE => $f, CURLOPT_TIMEOUT => 900, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'Mozilla/5.0']);
        curl_exec($ch); fclose($f);
        $next = curl_getinfo($ch, CURLINFO_REDIRECT_URL); $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        if ($next) { $url = $next; continue; }
        if ($code === 200 && preg_match('~^(video/|application/octet-stream|binary/)~i', $type)) return;
        $page = file_get_contents($dest, false, null, 0, 3000000); @unlink($dest);
        if (!$looked && $code === 200 && preg_match('~https:[^"\'\s<>]+?\.mp4[^"\'\s<>]*~i', str_replace('\\/', '/', $page), $m)) { $url = html_entity_decode($m[0]); $looked = true; continue; }
        throw new RuntimeException($sorry);
    }
    @unlink($dest);
    throw new RuntimeException($sorry);
}
