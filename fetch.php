<?php
// বার্তা পথ: খবরের লিংক থেকে হেডলাইন ও ছবি আনে
const KEY = 'CHANGE-ME';   // এখানে নিজের গোপন কোড দিন

function fail($msg, $code = 400) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

// শুধু পাবলিক ওয়েব ঠিকানা থেকে আনা হয়
function get($url, $max) {
    for ($i = 0; $i < 4; $i++) {
        $p = parse_url($url);
        if (!$p || !in_array($p['scheme'] ?? '', ['http', 'https']) || empty($p['host'])) fail('লিংকটি সঠিক নয়।');
        $port = $p['scheme'] === 'https' ? 443 : 80;
        if (isset($p['port']) && $p['port'] != $port) fail('লিংকটি গ্রহণযোগ্য নয়।');
        $ip = gethostbyname($p['host']);
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) fail('লিংকটি গ্রহণযোগ্য নয়।');
        $body = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RESOLVE => [$p['host'] . ':' . $port . ':' . $ip],
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; BartaPothCard/1.0)',
            CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$body, $max) {
                $body .= $d;
                return strlen($body) > $max ? 0 : strlen($d);
            },
        ]);
        $ok = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $next = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
        if ($status >= 300 && $status < 400 && $next) { $url = $next; continue; }
        if (!$ok || $status !== 200) fail('ওই সাইট থেকে আনা গেল না।', 502);
        return [$body, $type, $url];
    }
    fail('লিংকটি বারবার ঘুরছে।', 502);
}

if (KEY === 'CHANGE-ME') fail('fetch.php ফাইলে আগে গোপন কোড বদলান।', 403);
if (!hash_equals(KEY, (string) ($_POST['key'] ?? ''))) fail('গোপন কোড ভুল।', 403);

if (!empty($_POST['img'])) {
    [$body] = get($_POST['img'], 8000000);
    $info = @getimagesizefromstring($body);
    if (!$info || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp', 'image/gif'])) fail('ছবি পাওয়া যায়নি।');
    header('Content-Type: ' . $info['mime']);
    echo $body;
    exit;
}

[$html, , $final] = get((string) ($_POST['url'] ?? ''), 3000000);
libxml_use_internal_errors(true);
$doc = new DOMDocument();
$doc->loadHTML('<?xml encoding="utf-8">' . $html);
$meta = [];
foreach ($doc->getElementsByTagName('meta') as $m) {
    $k = $m->getAttribute('property') ?: $m->getAttribute('name');
    if ($k && !isset($meta[$k])) $meta[$k] = trim($m->getAttribute('content'));
}
$t = $doc->getElementsByTagName('title')->item(0);
$title = $meta['og:title'] ?? ($t ? trim($t->textContent) : '');
$image = $meta['og:image'] ?? ($meta['twitter:image'] ?? '');
if ($image && !preg_match('#^https?://#i', $image)) {
    $p = parse_url($final);
    if (substr($image, 0, 2) === '//') $image = $p['scheme'] . ':' . $image;
    else $image = $p['scheme'] . '://' . $p['host'] . '/' . ltrim($image, '/');
}
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['title' => $title, 'image' => $image], JSON_UNESCAPED_UNICODE);
