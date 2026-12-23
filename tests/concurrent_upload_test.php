<?php
declare(strict_types=1);

/*
 * Concurrency test: fires N uploads at the SAME moment against a running server
 * and checks every one succeeded with no lost or mixed-up photos.
 *
 *   C:\xampp\php\php.exe tests\concurrent_upload_test.php http://localhost/visitor-slideshow/public 10
 *
 * Half the requests reuse one email to also test the "same person, two devices"
 * race on the visitors table. Afterwards, verify in phpMyAdmin (queries printed at the end).
 */

$base = rtrim($argv[1] ?? 'http://localhost/visitor-slideshow/public', '/');
$n    = max(2, (int) ($argv[2] ?? 10));
$tmp  = sys_get_temp_dir() . '/vs_concurrency';
@mkdir($tmp);
$run  = substr(bin2hex(random_bytes(4)), 0, 8);

echo "Preparing $n sessions against $base ...\n";

// 1) Each simulated visitor gets its own session + CSRF token (sequential, cheap).
$jobs = [];
for ($i = 0; $i < $n; $i++) {
    $cookie = "$tmp/cookie_$i.txt";
    @unlink($cookie);
    $ch = curl_init("$base/index.php");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $cookie, CURLOPT_COOKIEFILE => $cookie]);
    $html = curl_exec($ch);
    curl_close($ch);
    if (!preg_match('/name="csrf" value="([a-f0-9]+)"/', (string) $html, $m)) {
        exit("Could not get CSRF token from $base/index.php - is the server running and .env configured?\n");
    }
    $img = imagecreatetruecolor(800, 600);
    imagefill($img, 0, 0, imagecolorallocate($img, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
    imagestring($img, 5, 20, 20, "Concurrent upload #$i", imagecolorallocate($img, 255, 255, 255));
    imagejpeg($img, "$tmp/photo_$i.jpg");

    $email = $i % 2 === 0 ? "shared-$run@example.com" : "visitor$i-$run@example.com";
    $jobs[$i] = ['cookie' => $cookie, 'csrf' => $m[1], 'email' => $email];
}

// 2) Fire all uploads simultaneously.
$mh = curl_multi_init();
$handles = [];
foreach ($jobs as $i => $job) {
    $ch = curl_init("$base/upload.php");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEFILE => $job['cookie'],
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => [
            'csrf' => $job['csrf'], 'name' => "Tester $i", 'email' => $job['email'], 'consent' => 'yes',
            'photos[0]' => new CURLFile("$tmp/photo_$i.jpg", 'image/jpeg', "photo_$i.jpg"),
        ],
    ]);
    curl_multi_add_handle($mh, $ch);
    $handles[$i] = $ch;
}
$start = microtime(true);
do {
    $status = curl_multi_exec($mh, $active);
    if ($active) {
        curl_multi_select($mh);
    }
} while ($active && $status === CURLM_OK);
$elapsed = microtime(true) - $start;

// 3) Report.
$ok = 0;
foreach ($handles as $i => $ch) {
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $body = (string) curl_multi_getcontent($ch);
    $success = $code === 200 && str_contains($body, 'private delete code');
    $ok += $success ? 1 : 0;
    printf("  #%-2d %-36s HTTP %d  %s\n", $i, $jobs[$i]['email'], $code, $success ? 'OK' : 'FAILED');
    curl_multi_remove_handle($mh, $ch);
    curl_close($ch);
}
curl_multi_close($mh);
array_map('unlink', glob("$tmp/*"));
@rmdir($tmp);

printf("\n%d/%d uploads succeeded in %.2fs\n", $ok, $n, $elapsed);
$shared = (int) ceil($n / 2);
echo "\nVerify in phpMyAdmin (SQL tab):\n";
echo "  SELECT display_name, visit_count FROM visitors ORDER BY id DESC LIMIT $n;\n";
echo "    -> exactly one row has visit_count = $shared (the shared email), no duplicate visitor rows\n";
echo "  SELECT COUNT(*) FROM photos WHERE created_at >= NOW() - INTERVAL 5 MINUTE;\n";
echo "    -> at least $n\n";
exit($ok === $n ? 0 : 1);
