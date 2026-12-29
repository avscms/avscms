<?php
defined('_VALID') or exit;

final class SiteCanonical
{
    private static function baseUrl(): string
    {
        global $config;
        return rtrim($config['BASE_URL'], '/');
    }

    private static ?string $path = null;

    public static function missing(): never
    {
        http_response_code(404);
        exit('Not Found');
    }

    private static function watch(array $row): string
    {
        require_once __DIR__ . '/smarty/libs/plugins/modifier.clean.php';
        $slug = smarty_modifier_clean($row['title']);
        return '/video/' . (int)$row['VID'] . '/' . rawurlencode($slug === '' ? 'video' : $slug);
    }

    public static function video(array $row, $db, bool $redirect = false): void
    {
        $own = self::watch($row);
        self::$path = $own;
        // Keep both watch pages; prefer the original while it remains available.
        global $seo;
        $preferred = (int)($seo['canonical_video_ids'][(int)$row['VID']] ?? 0);
        if ($preferred > 0 && $preferred !== (int)$row['VID']) {
            $original = $db->execute("SELECT VID,title FROM video WHERE VID = ? AND active = '1' LIMIT 1", [$preferred]);
            if ($original && !$original->EOF) {
                self::$path = self::watch($original->fields);
            }
        }
        if (!$redirect || !in_array($_SERVER['REQUEST_METHOD'], ['GET','HEAD'], true)) {
            return;
        }
        $actual = explode('?', $_SERVER['REQUEST_URI'], 2)[0];
        if ($actual !== $own && rawurldecode($actual) !== rawurldecode($own)) {
            header('Location: ' . self::baseUrl() . $own, true, 301);
            exit;
        }
    }

    public static function category(string $slug): void
    {
        self::$path = '/videos' . ($slug === '' ? '' : '/' . rawurlencode($slug));
    }

    private static function requestPath(): string
    {
        $path = trim(explode('?', $_SERVER['REQUEST_URI'], 2)[0], '/');
        if (in_array($path, ['', 'index', 'index.php'], true)) {
            return '/';
        }
        $parts = explode('/', $path);
        if ($parts[0] === 'search' && isset($parts[2])) {
            // Match the CMS path decoding and its hyphenated search links.
            $term = mb_strtolower(trim(urldecode($parts[2])), 'UTF-8');
            if ($parts[1] === 'videos') {
                $term = preg_replace('/\s+/', '-', $term);
            }
            return rtrim('/search/' . rawurlencode($parts[1]) . '/' . rawurlencode($term), '/');
        }
        return '/' . implode('/', array_map(static fn($s) => rawurlencode(rawurldecode($s)), $parts));
    }

    public static function link($params, $template): string
    {
        global $pagination;
        if (http_response_code() !== 200) {
            return '';
        }
        $path = self::$path ?? self::requestPath();
        if ($path !== '/' && $pagination instanceof Pagination && $pagination->getPage() > 1) {
            $path .= '?page=' . (int)$pagination->getPage();
        }
        return '<link rel="canonical" href="' .
            htmlspecialchars(self::baseUrl() . $path, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
    }
}
