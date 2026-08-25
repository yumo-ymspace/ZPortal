<?php
// =========================================================================================
// ⚡ CRON JOB: BACKGROUND NEWS FETCHER
// Run this via aaPanel Cron every 5 minutes
// CLI invocation: php /www/wwwroot/zportal.zhonghuasec.school/cron_news.php
// HTTP invocation (if needed): /cron_news?key=<CRON_SECRET from .env>
// =========================================================================================

// --- ACCESS CONTROL ---
// When called over HTTP, require the secret key. CLI calls (no HTTP_HOST) bypass this.
if (isset($_SERVER['HTTP_HOST'])) {
    $env_path = '/www/private/zportal/.env';
    $cron_secret = '';
    if (file_exists($env_path)) {
        foreach (file($env_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            if (strpos(trim($line), '#') === 0 || strpos($line, '=') === false) continue;
            [$k, $v] = explode('=', $line, 2);
            if (trim($k) === 'CRON_SECRET') { $cron_secret = trim($v); break; }
        }
    }
    $provided_key = $_GET['key'] ?? '';
    if (empty($cron_secret) || !hash_equals($cron_secret, $provided_key)) {
        http_response_code(403);
        die('Forbidden');
    }
}

date_default_timezone_set('Asia/Singapore');

// Expanded, highly trusted fast-response XML feeds
$feeds = [
    'Singapore' => [
        'https://www.channelnewsasia.com/api/v1/rss-outbound-feed?expand=true',
        'https://www.straitstimes.com/news/singapore/rss.xml'
    ],
    'Americas' => [
        'https://rss.nytimes.com/services/xml/rss/nyt/World.xml',
        'http://feeds.bbci.co.uk/news/world/us_and_canada/rss.xml'
    ],
    'Asia' => [
        'https://www.scmp.com/rss/318208/feed',
        'http://feeds.bbci.co.uk/news/world/asia/rss.xml',
        'https://www.channelnewsasia.com/api/v1/rss-outbound-feed?expand=true&category=asia'
    ],
    'Middle East' => [
        'https://www.aljazeera.com/xml/rss/all.xml',
        'http://feeds.bbci.co.uk/news/world/middle_east/rss.xml'
    ],
    'Global' => [
        'http://feeds.bbci.co.uk/news/world/rss.xml',
        'https://news.un.org/feed/subscribe/en/news/all/rss.xml',
        'https://www.aljazeera.com/xml/rss/all.xml'
    ]
];

$cache_dir = __DIR__ . '/cache/';
if (!is_dir($cache_dir)) { mkdir($cache_dir, 0755, true); }

if (\PHP_VERSION_ID < 80000) {
    libxml_disable_entity_loader(true); 
}

foreach ($feeds as $region => $urls) {
    $multi = curl_multi_init();
    $channels = [];

    foreach ($urls as $url) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        // Generous 15s timeout since it runs hidden in the background
        curl_setopt($ch, CURLOPT_TIMEOUT, 15); 
        curl_multi_add_handle($multi, $ch);
        $channels[$url] = $ch;
    }

    $active = null;
    do { $mrc = curl_multi_exec($multi, $active); } while ($mrc == CURLM_CALL_MULTI_PERFORM);
    while ($active && $mrc == CURLM_OK) {
        if (curl_multi_select($multi) != -1) {
            do { $mrc = curl_multi_exec($multi, $active); } while ($mrc == CURLM_CALL_MULTI_PERFORM);
        }
    }

    $combined_items = [];

    foreach ($channels as $url => $ch) {
        $xml_content = curl_multi_getcontent($ch);
        curl_multi_remove_handle($multi, $ch);
        curl_close($ch);

        if ($xml_content) {
            $xml = @simplexml_load_string($xml_content, 'SimpleXMLElement', LIBXML_NOCDATA);
            if ($xml && isset($xml->channel->item)) {
                $sourceName = (string)$xml->channel->title;
                
                foreach ($xml->channel->item as $item) {
                    $img = '';
                    $namespaces = $item->getNamespaces(true);
                    if (isset($namespaces['media'])) {
                        $media = $item->children($namespaces['media']);
                        if (isset($media->content)) $img = (string)$media->content->attributes()->url;
                        elseif (isset($media->thumbnail)) $img = (string)$media->thumbnail->attributes()->url;
                    }
                    if (empty($img) && isset($item->enclosure)) $img = (string)$item->enclosure->attributes()->url;
                    if (empty($img) && isset($item->description)) {
                        if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', (string)$item->description, $matches)) {
                            $img = $matches[1];
                        }
                    }

                    $safe_link = filter_var((string)$item->link, FILTER_SANITIZE_URL);
                    $safe_img = filter_var($img, FILTER_SANITIZE_URL);
                    
                    if (strpos($safe_link, 'http') !== 0) $safe_link = '#';
                    if (!empty($safe_img) && strpos($safe_img, 'http') !== 0) $safe_img = '';

                    $combined_items[] = [
                        'title' => htmlspecialchars(strip_tags((string)$item->title), ENT_QUOTES, 'UTF-8'),
                        'link'  => $safe_link,
                        'date'  => date('Y-m-d H:i:s', strtotime((string)$item->pubDate)),
                        'source'=> htmlspecialchars(strip_tags($sourceName), ENT_QUOTES, 'UTF-8'),
                        'author'=> htmlspecialchars(strip_tags((string)($item->author ?? 'Editorial')), ENT_QUOTES, 'UTF-8'),
                        'image' => $safe_img
                    ];
                }
            }
        }
    }
    curl_multi_close($multi);

    usort($combined_items, function($a, $b) { return strtotime($b['date']) - strtotime($a['date']); });
    $combined_items = array_slice($combined_items, 0, 40);

    $json_output = json_encode(['status' => 'success', 'items' => $combined_items]);
    file_put_contents($cache_dir . 'news_' . md5($region) . '.json', $json_output);
}
echo "Success: Background cache updated at " . date('H:i:s');
?>