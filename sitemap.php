<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/config.php';

header('Content-Type: application/xml; charset=utf-8');
header('X-Robots-Tag: index, follow');
http_response_code(200);

$baseUrl = app_origin_url() . app_base_url();
$urls = [
    [
        'loc' => $baseUrl . '/index.php',
        'changefreq' => 'daily',
        'priority' => '1.0',
    ],
    [
        'loc' => $baseUrl . '/suivi.php',
        'changefreq' => 'daily',
        'priority' => '0.8',
    ],
];

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $item) {
    echo "  <url>\n";
    echo '    <loc>' . htmlspecialchars($item['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
    echo '    <changefreq>' . $item['changefreq'] . "</changefreq>\n";
    echo '    <priority>' . $item['priority'] . "</priority>\n";
    echo "  </url>\n";
}
echo "</urlset>\n";
