<?php
define('_VALID', true);
define('_ADMIN', true);
require 'include/config.php';
require 'include/function_admin.php';
require_once 'include/smarty/libs/plugins/modifier.clean.php';

header("Content-type: text/xml");

function sitemap_xml($value)
{
    return htmlspecialchars((string)$value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function sitemap_clean_text($value)
{
    $value = html_entity_decode(strip_tags((string)$value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = preg_replace('/\s+/u', ' ', $value);
    return trim($value);
}

$base = rtrim($config['BASE_URL'], '/');
$siteName = $config['site_name'];

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">' . "\n";

$sql = "SELECT v.VID, v.title, v.description, v.thumb, v.duration, v.addtime, v.vkey, c.name AS channel_name
        FROM video AS v
        LEFT JOIN channel AS c ON c.CHID = v.channel
        WHERE v.active = '1'
        ORDER BY v.addtime DESC
        LIMIT 20000";
$rs = $conn->execute($sql);
$videos = $rs->getrows();

$activeIds = array();
foreach ($videos as $video) {
    $activeIds[(int)$video['VID']] = true;
}

foreach ($videos as $video) {
    $VID = (int)$video['VID'];

    // Videos mapped to another canonical video (duplicate uploads) are represented by their canonical page.
    $preferred = (int)($seo['canonical_video_ids'][$VID] ?? 0);
    if ($preferred > 0 && $preferred !== $VID && isset($activeIds[$preferred])) {
        continue;
    }

    $rawTitle = (string)$video['title'];
    $title = sitemap_clean_text($rawTitle);
    if ($title === '') {
        $title = 'Video ' . $VID;
    }
    $channelName = trim((string)($video['channel_name'] ?? ''));

    $description = sitemap_clean_text($video['description']);
    if ($description === '' || mb_strlen($description) < 25 || $description === $title || stripos($description, 'KYNORA') !== false) {
        $description = 'Watch ' . $title . ($channelName !== '' ? ' – ' . $channelName : '') . ' animal porn video in HD on ' . $siteName . '.';
    }

    $slug = smarty_modifier_clean($rawTitle);
    if ($slug === '') {
        $slug = 'video';
    }
    $loc = $base . '/video/' . $VID . '/' . rawurlencode($slug);
    $lastmod = gmdate('Y-m-d\TH:i:s+00:00', (int)$video['addtime']);
    $thumbnail = get_thumb_url($VID) . '/' . $video['thumb'] . '.jpg';
    $duration = (int)round($video['duration']);
    $playerLoc = $base . '/embed/' . $video['vkey'];

    echo "<url>\n";
    echo '    <loc>' . sitemap_xml($loc) . "</loc>\n";
    echo '    <lastmod>' . sitemap_xml($lastmod) . "</lastmod>\n";
    echo "    <video:video>\n";
    echo '        <video:thumbnail_loc>' . sitemap_xml($thumbnail) . "</video:thumbnail_loc>\n";
    echo '        <video:title>' . sitemap_xml($title) . "</video:title>\n";
    echo '        <video:description>' . sitemap_xml($description) . "</video:description>\n";
    echo '        <video:player_loc>' . sitemap_xml($playerLoc) . "</video:player_loc>\n";
    echo '        <video:duration>' . $duration . "</video:duration>\n";
    echo '        <video:publication_date>' . sitemap_xml($lastmod) . "</video:publication_date>\n";
    echo "        <video:family_friendly>no</video:family_friendly>\n";
    echo "    </video:video>\n";
    echo "</url>\n";
}

echo '</urlset>' . "\n";
