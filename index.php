<?php
/*
 *  Wren CMS — a whole website in one small file.
 *  Version 1.16.0 "Nigricapillus"
 *
 *  Requirements: PHP 8.1+ with PDO SQLite (standard on almost every host).
 *  Install: upload this file. Visit it in a browser. That's it.
 *
 *  In the spirit of sNews (Luka Cvrk / Solucija, 2004–2016), rebuilt from
 *  scratch for the modern web: SQLite by default, hashed passwords, CSRF
 *  protection, prepared statements throughout, markdown editing.
 *
 *  Licence: MIT · Copyright (c) 2026 Forty Nine Systems Ltd · Developed by Alan Paynter, 49 Systems
 */

declare(strict_types=1);

const WREN_VERSION = '1.17.0';
const WREN_REPO = 'Wren-CMS/wren-cms';

/* Public keys of shops that sell licensed Wren themes. A licence is only
   believed if one of these signed it (the private halves never leave the shops). */
const WREN_THEME_KEYS = [
    'w8LmrIIhDJEv2eoiHGEjXxRy8Gp0QwB1+RobE4D0sxk=',   // Forty Nine Systems Ltd: wrencms.com/shop
];
define('WREN_DIR', __DIR__);
define('WREN_DB', WREN_DIR . '/wren.db');

/* ---------------------------------------------------------------- sessions */

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

/* ---------------------------------------------------------------- database */

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $fresh = !file_exists(WREN_DB);
        $pdo = new PDO('sqlite:' . WREN_DB, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA foreign_keys = ON');
        if ($fresh) {
            wren_schema($pdo);
        } else {
            wren_migrate($pdo);
        }
    }
    return $pdo;
}

function wren_migrate(PDO $pdo): void
{
    // Tiny forward-only migrations so upgrades are just "replace index.php".
    $cols = array_column($pdo->query('PRAGMA table_info(posts)')->fetchAll(), 'name');
    if ($cols && !in_array('show_title', $cols, true)) {
        $pdo->exec('ALTER TABLE posts ADD COLUMN show_title INTEGER NOT NULL DEFAULT 1');
    }
    if ($cols && !in_array('description', $cols, true)) {
        $pdo->exec('ALTER TABLE posts ADD COLUMN description TEXT NOT NULL DEFAULT ""');
    }
    if ($cols && !in_array('parent', $cols, true)) {
        $pdo->exec('ALTER TABLE posts ADD COLUMN parent INTEGER NOT NULL DEFAULT 0');
    }
    if ($cols && !in_array('newtab', $cols, true)) {
        $pdo->exec('ALTER TABLE posts ADD COLUMN newtab INTEGER NOT NULL DEFAULT 0');
    }
    if ($cols && !in_array('allow_comments', $cols, true)) {
        $pdo->exec('ALTER TABLE posts ADD COLUMN allow_comments INTEGER NOT NULL DEFAULT 1');
        $pdo->exec('UPDATE posts SET allow_comments = 0 WHERE type = "page"');
    }
    if ($cols && !in_array('publish_at', $cols, true)) {
        // UTC 'Y-m-d H:i:s' when an article is scheduled; "" means not scheduled
        $pdo->exec('ALTER TABLE posts ADD COLUMN publish_at TEXT NOT NULL DEFAULT ""');
    }
    if ($cols && !in_array('noindex', $cols, true)) {
        // 1 = hidden from search engines (robots noindex, no sitemap, no IndexNow)
        $pdo->exec('ALTER TABLE posts ADD COLUMN noindex INTEGER NOT NULL DEFAULT 0');
    }
    if ($cols && !in_array('seo_title', $cols, true)) {
        // 1.12.0: search title, share image, per-article author, show in menu
        $pdo->exec('ALTER TABLE posts ADD COLUMN seo_title TEXT NOT NULL DEFAULT ""');
    }
    if ($cols && !in_array('share_image', $cols, true)) {
        $pdo->exec('ALTER TABLE posts ADD COLUMN share_image TEXT NOT NULL DEFAULT ""');
    }
    if ($cols && !in_array('author', $cols, true)) {
        $pdo->exec('ALTER TABLE posts ADD COLUMN author TEXT NOT NULL DEFAULT ""');
    }
    if ($cols && !in_array('in_menu', $cols, true)) {
        $pdo->exec('ALTER TABLE posts ADD COLUMN in_menu INTEGER NOT NULL DEFAULT 1');
    }
    if ($cols && !in_array('pinned', $cols, true)) {
        // 1.13.0: pin an article to the top of lists; a summary for lists
        $pdo->exec('ALTER TABLE posts ADD COLUMN pinned INTEGER NOT NULL DEFAULT 0');
    }
    if ($cols && !in_array('summary', $cols, true)) {
        $pdo->exec('ALTER TABLE posts ADD COLUMN summary TEXT NOT NULL DEFAULT ""');
    }
    if ($cols && !in_array('lists_articles', $cols, true)) {
        // 1.16.0: the page that shows the article list (at most one)
        $pdo->exec('ALTER TABLE posts ADD COLUMN lists_articles INTEGER NOT NULL DEFAULT 0');
    }
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_posts_due ON posts (published, publish_at)');
    $ucols = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
    if ($ucols && !in_array('totp_secret', $ucols, true)) {
        $pdo->exec('ALTER TABLE users ADD COLUMN totp_secret TEXT NOT NULL DEFAULT ""');
        $pdo->exec('ALTER TABLE users ADD COLUMN totp_last INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('ALTER TABLE users ADD COLUMN recovery TEXT NOT NULL DEFAULT ""');
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS comments (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        post_id INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
        author TEXT NOT NULL, body TEXT NOT NULL,
        approved INTEGER NOT NULL DEFAULT 0,
        created TEXT NOT NULL, ip TEXT NOT NULL DEFAULT "")');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_comments_post ON comments (post_id, approved, created)');
}

function wren_schema(PDO $pdo): void
{
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS settings (
            name  TEXT PRIMARY KEY,
            value TEXT NOT NULL DEFAULT ""
        );
        CREATE TABLE IF NOT EXISTS users (
            id       INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password TEXT NOT NULL,
            created  TEXT NOT NULL,
            totp_secret TEXT NOT NULL DEFAULT "",
            totp_last   INTEGER NOT NULL DEFAULT 0,
            recovery    TEXT NOT NULL DEFAULT ""
        );
        CREATE TABLE IF NOT EXISTS posts (
            id        INTEGER PRIMARY KEY AUTOINCREMENT,
            type      TEXT NOT NULL DEFAULT "article",  -- article | page
            slug      TEXT NOT NULL UNIQUE,
            title     TEXT NOT NULL,
            body      TEXT NOT NULL DEFAULT "",
            published INTEGER NOT NULL DEFAULT 1,
            show_title INTEGER NOT NULL DEFAULT 1,
            description TEXT NOT NULL DEFAULT "",
            allow_comments INTEGER NOT NULL DEFAULT 1,
            parent    INTEGER NOT NULL DEFAULT 0,
            newtab    INTEGER NOT NULL DEFAULT 0,
            position  INTEGER NOT NULL DEFAULT 0,
            publish_at TEXT NOT NULL DEFAULT "",
            noindex   INTEGER NOT NULL DEFAULT 0,
            seo_title TEXT NOT NULL DEFAULT "",
            share_image TEXT NOT NULL DEFAULT "",
            author    TEXT NOT NULL DEFAULT "",
            in_menu   INTEGER NOT NULL DEFAULT 1,
            pinned    INTEGER NOT NULL DEFAULT 0,
            summary   TEXT NOT NULL DEFAULT "",
            lists_articles INTEGER NOT NULL DEFAULT 0,
            created   TEXT NOT NULL,
            updated   TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS comments (
            id       INTEGER PRIMARY KEY AUTOINCREMENT,
            post_id  INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
            author   TEXT NOT NULL,
            body     TEXT NOT NULL,
            approved INTEGER NOT NULL DEFAULT 0,
            created  TEXT NOT NULL,
            ip       TEXT NOT NULL DEFAULT ""
        );
        CREATE INDEX IF NOT EXISTS idx_posts_type ON posts (type, published, created);
        CREATE INDEX IF NOT EXISTS idx_posts_due ON posts (published, publish_at);
        CREATE INDEX IF NOT EXISTS idx_comments_post ON comments (post_id, approved, created);
    ');
}

/* ---------------------------------------------------------------- settings */

function settings_cache(?string $write = null, string $value = ''): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (db()->query('SELECT name, value FROM settings') as $row) {
            $cache[$row['name']] = $row['value'];
        }
    }
    if ($write !== null) {
        $cache[$write] = $value;
    }
    return $cache;
}

function setting(string $name, string $default = ''): string
{
    return settings_cache()[$name] ?? $default;
}

function set_setting(string $name, string $value): void
{
    $st = db()->prepare('INSERT INTO settings (name, value) VALUES (?, ?)
                         ON CONFLICT(name) DO UPDATE SET value = excluded.value');
    $st->execute([$name, $value]);
    settings_cache($name, $value); // keep same-request reads consistent
}

/* ----------------------------------------------------------------- helpers */

function e(?string $s): string
{
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

function now(): string
{
    return gmdate('Y-m-d H:i:s');
}

/* Times are stored in UTC. The Timezone setting is only used to read and show
   a scheduled publish time; visible article dates stay as they always were. */
function site_tz(): DateTimeZone
{
    try {
        return new DateTimeZone(setting('timezone', 'Europe/London'));
    } catch (Exception) {
        return new DateTimeZone('Europe/London');
    }
}

function utc_to_local(string $utc, string $format): string
{
    return (new DateTime($utc, new DateTimeZone('UTC')))->setTimezone(site_tz())->format($format);
}

/* "Wed 4 November, 09:00" (long) or "4 Nov 09:00" (short) for a scheduled
   time, with the year added only when it isn't this year. */
function schedule_label(string $utc, bool $long = false): string
{
    $sameYear = utc_to_local($utc, 'Y') === (new DateTime('now', site_tz()))->format('Y');
    return $long
        ? utc_to_local($utc, $sameYear ? 'D j F, H:i' : 'D j F Y, H:i')
        : utc_to_local($utc, $sameYear ? 'j M H:i' : 'j M Y H:i');
}

/* A datetime-local value ("2026-11-04T09:00") in the site timezone → UTC, or
   null when it can't be read. Out-of-range values such as 31 February are
   refused rather than quietly rolled into March. */
function local_to_utc(string $local): ?string
{
    foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'] as $f) {
        $d = DateTime::createFromFormat('!' . $f, $local, site_tz());
        $errs = DateTime::getLastErrors();
        if ($d && (!$errs || ($errs['warning_count'] === 0 && $errs['error_count'] === 0))) {
            return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }
    }
    return null;
}

function slugify(string $s): string
{
    $s = strtolower(trim($s));
    if (function_exists('iconv')) {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if ($t !== false) {
            $s = $t;
        }
    }
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    $s = trim($s, '-');
    return $s !== '' ? $s : 'untitled';
}

function base_path(): string
{
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $dir;
}

function url(string $route = ''): string
{
    $base = base_path();
    if ($route === '') {
        return ($base ?: '') . '/';
    }
    if (setting('pretty_urls') === '1') {
        return $base . '/' . $route;
    }
    return ($base ?: '') . '/?q=' . rawurlencode($route);
}

/* The scheme and host this request arrived on, e.g. "https://www.example.com".
   Behind a proxy or load balancer (Coolify, Cloudflare and the like) PHP sees
   plain http, so the usual forwarded headers count as https too. */
function request_origin(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on'
        || (string)($_SERVER['SERVER_PORT'] ?? '') === '443';
    return ($https ? 'https' : 'http') . '://' . strtolower((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
}

/* "https://Example.com/anything" -> "https://example.com"; null if it isn't a
   web address. Only the scheme, host and port are kept: Wren adds its own
   folder (if it lives in one) when it builds addresses. */
function normalise_site_url(string $u): ?string
{
    $u = trim($u);
    if ($u !== '' && !preg_match('#^https?://#i', $u)) {
        $u = 'https://' . $u;
    }
    $p = parse_url($u);
    if (!$p || empty($p['host']) || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true)
        || !preg_match('/^[a-z0-9.-]+$/i', $p['host'])) {
        return null;
    }
    return strtolower($p['scheme']) . '://' . strtolower($p['host']) . (isset($p['port']) ? ':' . (int)$p['port'] : '');
}

/* The one address this site goes by (Settings → Site address), or "" if not set. */
function site_url(): string
{
    return setting('site_url');
}

function abs_url(string $route = ''): string
{
    return (site_url() ?: request_origin()) . url($route);
}

/* Public requests on any other address (www or not, http or https) are sent
   to the Site address with a 301, so search engines see one site, not two.
   Never for the admin, so a mistyped address can always be fixed; never for
   POSTs; and not when someone is working on a copy of the site on a test
   address (localhost, .test, …) that isn't the site's own. */
/* "https://www.Example.com:8443" -> "example.com": the domain an origin is
   on, ignoring www. and any port. */
function origin_domain(string $origin): string
{
    return preg_replace('/^www\./', '', strtolower((string)parse_url($origin, PHP_URL_HOST)));
}

/* True when this request is on a different domain from the Site address
   altogether (not just www. or http/https of the same one): usually a site
   that has been moved, e.g. from a development subdomain to the real domain. */
function site_url_moved(): bool
{
    $want = site_url();
    return $want !== '' && origin_domain(request_origin()) !== origin_domain($want);
}

/* Public requests on another form of the site's own domain (www. or not,
   http or https) are sent to the Site address with a 301, so search engines
   see one site, not two. A request on a different domain altogether is NOT
   redirected: that's a moved site, and sending visitors back to the old
   address (which may no longer exist) only produces errors. The admin then
   offers to switch the Site address with one click. Never for the admin,
   and never for POSTs. */
function enforce_site_url(string $q): void
{
    $want = site_url();
    $have = request_origin();
    if ($want === '' || $want === $have || str_starts_with($q, 'admin') || site_url_moved()
        || !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
        return;
    }
    header('Location: ' . $want . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function flash(?string $msg = null): ?string
{
    if ($msg !== null) {
        $_SESSION['wren_flash'] = $msg;
        return null;
    }
    $m = $_SESSION['wren_flash'] ?? null;
    unset($_SESSION['wren_flash']);
    return $m;
}

/* ------------------------------------------------- two-factor (TOTP) auth */
/* RFC 6238 time-based one-time passwords: 6 digits, 30-second steps, SHA-1 —
   the combination every authenticator app speaks. No dependencies. */

function base32_encode(string $bin): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($bin) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $out .= $alphabet[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
    }
    return $out;
}

function base32_decode(string $b32): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $b32 = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $b32));
    $bits = '';
    foreach (str_split($b32) as $c) {
        $v = strpos($alphabet, $c);
        if ($v === false) {
            continue;
        }
        $bits .= str_pad(decbin($v), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $out .= chr(bindec($byte));
        }
    }
    return $out;
}

function totp_code(string $secretB32, int $step): string
{
    $key = base32_decode($secretB32);
    $msg = pack('J', $step);                       // 64-bit big-endian counter
    $hash = hash_hmac('sha1', $msg, $key, true);
    $offset = ord($hash[19]) & 0xf;
    $part = ((ord($hash[$offset]) & 0x7f) << 24)
          | ((ord($hash[$offset + 1]) & 0xff) << 16)
          | ((ord($hash[$offset + 2]) & 0xff) << 8)
          | (ord($hash[$offset + 3]) & 0xff);
    return str_pad((string)($part % 1000000), 6, '0', STR_PAD_LEFT);
}

/* Returns the matching step number, or 0. Allows one step of clock drift
   either way, and refuses any step already used (replay protection). */
function totp_verify(string $secretB32, string $entered, int $lastUsed): int
{
    $entered = preg_replace('/\D/', '', $entered);
    if (strlen($entered) !== 6) {
        return 0;
    }
    $now = intdiv(time(), 30);
    for ($i = -1; $i <= 1; $i++) {
        $step = $now + $i;
        if ($step <= $lastUsed) {
            continue;
        }
        if (hash_equals(totp_code($secretB32, $step), $entered)) {
            return $step;
        }
    }
    return 0;
}

function recovery_generate(): array
{
    $codes = [];
    for ($i = 0; $i < 8; $i++) {
        $raw = strtolower(bin2hex(random_bytes(5)));      // 40 bits each
        $codes[] = substr($raw, 0, 5) . '-' . substr($raw, 5);
    }
    return $codes;
}

function recovery_store(array $codes): string
{
    return json_encode(array_map(fn($c) => hash('sha256', $c), $codes));
}

/* Consumes a recovery code if it matches; returns true on success. */
function recovery_use(array $user, string $entered): bool
{
    $entered = strtolower(trim($entered));
    $hashes = json_decode($user['recovery'] ?: '[]', true) ?: [];
    $hash = hash('sha256', $entered);
    foreach ($hashes as $i => $h) {
        if (hash_equals($h, $hash)) {
            unset($hashes[$i]);
            db()->prepare('UPDATE users SET recovery = ? WHERE id = ?')
                ->execute([json_encode(array_values($hashes)), $user['id']]);
            return true;
        }
    }
    return false;
}

function totp_uri(string $secret, string $user): string
{
    $issuer = rawurlencode(setting('site_title', 'Wren'));
    return 'otpauth://totp/' . $issuer . ':' . rawurlencode($user)
         . '?secret=' . $secret . '&issuer=' . $issuer . '&period=30&digits=6';
}

/* ---------------------------------------------------------------- security */

function csrf_token(): string
{
    if (empty($_SESSION['wren_csrf'])) {
        $_SESSION['wren_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['wren_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        exit('Wren: this form has expired. Go back, reload the page, and try again.');
    }
}

function is_admin(): bool
{
    return !empty($_SESSION['wren_user']);
}

function require_admin(): void
{
    if (!is_admin()) {
        redirect(url('admin/login'));
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        theme_licence_refresh(8);   // a licensed theme's licence, when it's due a fresh one
    }
}

/* ---------------------------------------------------- markdown (tiny, tidy) */
/* Headings, paragraphs, bold, italic, code spans and fenced blocks, links,
   images, quotes, lists, rules. Raw HTML passes through untouched: authors
   are trusted admins, exactly as in sNews.                                  */

function markdown(string $text): string
{
    $text = str_replace(["\r\n", "\r"], "\n", $text);

    // Protect fenced code blocks first.
    $stash = [];
    $text = preg_replace_callback('/^```[\w-]*\n(.*?)\n?```[ \t]*$/ms', function ($m) use (&$stash) {
        $stash[] = '<pre><code>' . e($m[1]) . '</code></pre>';
        return "\x02" . (count($stash) - 1) . "\x03";
    }, $text);

    $blocks = preg_split('/\n{2,}/', trim($text)) ?: [];
    $html = [];

    foreach ($blocks as $block) {
        $block = trim($block, "\n");
        if ($block === '') {
            continue;
        }
        // Stashed code block
        if (preg_match('/^\x02(\d+)\x03$/', $block, $m)) {
            $html[] = $stash[(int)$m[1]];
            continue;
        }
        // Horizontal rule
        if (preg_match('/^(\*{3,}|-{3,}|_{3,})$/', $block)) {
            $html[] = '<hr>';
            continue;
        }
        // Heading
        if (preg_match('/^(#{1,6})\s+(.+)$/', $block, $m)) {
            $level = strlen($m[1]);
            $html[] = "<h$level>" . md_inline($m[2]) . "</h$level>";
            continue;
        }
        // Blockquote
        if (preg_match('/^>\s?/m', $block) && preg_match('/^(\s*>)/', $block)) {
            $inner = preg_replace('/^>\s?/m', '', $block);
            $html[] = '<blockquote>' . markdown($inner) . '</blockquote>';
            continue;
        }
        // Lists
        $lines = explode("\n", $block);
        $isUl = !array_filter($lines, fn($l) => !preg_match('/^\s*[-*+]\s+/', $l));
        $isOl = !array_filter($lines, fn($l) => !preg_match('/^\s*\d+[.)]\s+/', $l));
        if ($isUl || $isOl) {
            $tag = $isUl ? 'ul' : 'ol';
            $items = array_map(
                fn($l) => '<li>' . md_inline(preg_replace('/^\s*(?:[-*+]|\d+[.)])\s+/', '', $l)) . '</li>',
                $lines
            );
            $html[] = "<$tag>\n" . implode("\n", $items) . "\n</$tag>";
            continue;
        }
        // Raw HTML block: starts with a tag, leave alone.
        if (preg_match('/^<(\/?)[a-zA-Z][^>]*>/', $block)) {
            $html[] = $block;
            continue;
        }
        // Paragraph
        $html[] = '<p>' . md_inline(str_replace("\n", "<br>\n", $block)) . '</p>';
    }

    return implode("\n\n", $html);
}

function md_inline(string $s): string
{
    // Code spans first, protected from further formatting.
    $stash = [];
    $s = preg_replace_callback('/`([^`\n]+)`/', function ($m) use (&$stash) {
        $stash[] = '<code>' . e($m[1]) . '</code>';
        return "\x02" . (count($stash) - 1) . "\x03";
    }, $s);

    $s = preg_replace('/!\[([^\]]*)\]\(([^)\s]+)\)/', '<img src="$2" alt="$1">', $s);
    $s = preg_replace('/\[([^\]]+)\]\(([^)\s]+)\)/', '<a href="$2">$1</a>', $s);
    $s = preg_replace('/\*\*([^*\n]+)\*\*/', '<strong>$1</strong>', $s);
    $s = preg_replace('/(?<![\w*])\*([^*\n]+)\*(?![\w*])/', '<em>$1</em>', $s);

    return preg_replace_callback('/\x02(\d+)\x03/', fn($m) => $stash[(int)$m[1]], $s);
}

/* --------------------------------------------------------------- indexnow */
/* One quiet ping to api.indexnow.org when content changes tells Bing,
   DuckDuckGo, Yandex, Seznam and Naver to recrawl within minutes. Silent,
   short-timeout, fire-and-forget: publishing never breaks or blocks on it. */

function indexnow_key(): string
{
    $key = setting('indexnow_key');
    if ($key === '') {
        $key = bin2hex(random_bytes(16));
        set_setting('indexnow_key', $key);
    }
    return $key;
}

function indexnow_ping(array $urls): void
{
    if (setting('indexnow', '1') !== '1' || !$urls || !ini_get('allow_url_fopen')) {
        return;
    }
    $payload = json_encode([
        'host'        => (string)parse_url(abs_url(), PHP_URL_HOST),
        'key'         => indexnow_key(),
        'keyLocation' => abs_url(indexnow_key() . '.txt'),
        'urlList'     => array_values(array_unique($urls)),
    ]);
    $ctx = stream_context_create(['http' => [
        'method'        => 'POST',
        'header'        => "Content-Type: application/json; charset=utf-8\r\n",
        'content'       => $payload,
        'timeout'       => 2,
        'ignore_errors' => true,
    ]]);
    @file_get_contents(setting('indexnow_endpoint', 'https://api.indexnow.org/indexnow'), false, $ctx);
}

/* ---------------------------------------------------------- update check */
/* Tells the admin when a newer release is out on GitHub; updating is still
   the usual "replace index.php". Only admin pages ever check, at most every
   12 hours (an hour after a failure), so public visitors never wait on it and
   a shared host's IP stays well inside GitHub's 60-requests-an-hour limit. */
function http_get_json(string $url): ?array
{
    $headers = ['User-Agent: Wren/' . WREN_VERSION, 'Accept: application/vnd.github+json'];
    $raw = false;
    if (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create(['http' => [
            'method' => 'GET', 'header' => implode("\r\n", $headers) . "\r\n",
            'timeout' => 3, 'ignore_errors' => true,
        ]]);
        $raw = @file_get_contents($url, false, $ctx);
        $status = isset($http_response_header[0])
            && preg_match('#\s(\d{3})\s#', $http_response_header[0] . ' ', $m) ? (int)$m[1] : 0;
        if ($status !== 200) {
            $raw = false;
        }
    } elseif (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers,
                                CURLOPT_TIMEOUT => 3, CURLOPT_FOLLOWLOCATION => true]);
        $raw = curl_exec($ch);
        if (curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200) {
            $raw = false;
        }
        curl_close($ch);
    }
    $data = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($data) ? $data : null;
}

/* The latest release as ['version', 'url', 'checked', 'ok'], from a 12-hour
   cache unless $force; null when update checks are switched off. */
function update_info(bool $force = false): ?array
{
    if (setting('update_check', '1') !== '1') {
        return null;
    }
    $cache = json_decode(setting('update_cache'), true);
    if (!$force && is_array($cache)
        && time() - (int)$cache['checked'] < ($cache['ok'] ? 43200 : 3600)) {
        return $cache;
    }
    $rel = http_get_json(setting('update_endpoint',
        'https://api.github.com/repos/' . WREN_REPO . '/releases/latest'));
    $version = ltrim((string)($rel['tag_name'] ?? ''), 'vV');
    $info = ['version' => '', 'url' => 'https://github.com/' . WREN_REPO . '/releases/latest',
             'checked' => time(), 'ok' => false];
    if (preg_match('/^\d+(\.\d+){1,3}$/', $version)) {
        $info['version'] = $version;
        $info['ok'] = true;
        $html = (string)($rel['html_url'] ?? '');
        if (str_starts_with($html, 'https://github.com/' . WREN_REPO . '/')) {
            $info['url'] = $html;
        }
    } elseif (is_array($cache) && ($cache['version'] ?? '') !== '') {
        // Keep the last good answer through a failed check, so a notice
        // doesn't vanish just because GitHub didn't answer this time.
        $info['version'] = $cache['version'];
        $info['url'] = $cache['url'];
    }
    set_setting('update_cache', json_encode($info));
    return $info;
}

function update_status_text(): string
{
    $info = update_info();
    if ($info === null) {
        return 'update checks off';
    }
    $when = utc_to_local(gmdate('Y-m-d H:i:s', (int)$info['checked']), 'j M H:i');
    if ($info['version'] === '') {
        return 'could not check for updates (' . $when . ')';
    }
    return version_compare($info['version'], WREN_VERSION, '>')
        ? '<a href="' . e($info['url']) . '" target="_blank" rel="noopener">' . e($info['version']) . ' available</a>'
        : 'up to date (checked ' . $when . ')';
}

function update_available(): ?array
{
    $info = update_info();
    return $info && $info['version'] !== '' && version_compare($info['version'], WREN_VERSION, '>')
        ? $info : null;
}

/* ------------------------------------------------------------ theme licences */
/* Themes bought from a theme shop are licensed for one website. Such a theme
   says so with a comment in its theme.html:
       <!-- wren-licensed-theme: aurora from https://wrencms.com/shop/ -->
   Themes without that comment (your own, free ones, starter packs) are never
   checked. For a licensed theme, Wren keeps a licence document signed by the
   shop, naming the theme and the website. If it's missing, for another theme,
   for another website, or not genuinely signed, the admin shows a notice and
   the site's footer says the theme isn't licensed. localhost and other test
   addresses always pass, so a site can be built before it goes live. */

function theme_licence_marker(?string $theme = null): ?array
{
    if ($theme === null) {
        $file = WREN_DIR . '/theme.html';
        $theme = is_file($file) ? (string)file_get_contents($file) : '';
    }
    if (!preg_match('/<!--\s*wren-licensed-theme:\s*([a-z0-9][a-z0-9-]{1,39})(?:\s+from\s+(https?:\/\/[^\s>]+?))?\s*-->/i', $theme, $m)) {
        return null;
    }
    $from = $m[2] ?? '';
    if (str_starts_with(strtolower($from), 'http:') && !domain_is_local((string)parse_url($from, PHP_URL_HOST))) {
        $from = '';   // licences only come over https (plain http is for a shop on a test address)
    }
    return ['id' => strtolower($m[1]), 'from' => $from !== '' ? rtrim($from, '/') . '/' : ''];
}

/* This site's address without "www." or a port, e.g. "example.com". */
function site_domain(): string
{
    $h = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $h = preg_replace('/:\d+$/', '', $h);
    return preg_replace('/^www\./', '', rtrim($h, '.'));
}

function domain_is_local(string $d): bool
{
    if ($d === '' || $d === 'localhost' || $d === '[::1]' || preg_match('/\.(localhost|test|local|invalid|example)$/', $d) === 1) {
        return true;
    }
    return filter_var($d, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false && str_starts_with($d, '127.');   // 127.0.0.0/8, not 127.example.com
}

/* "https://www.Shop.com/x/" -> "shop.com", for comparing a licence's issuer with the theme's shop */
function licence_host(string $url): string
{
    return preg_replace('/^www\./', '', strtolower((string)parse_url($url, PHP_URL_HOST)));
}

/* The licence's details if it was genuinely signed by a theme shop, else null. */
function theme_licence_read(string $text): ?array
{
    if (!function_exists('sodium_crypto_sign_verify_detached')
        || !preg_match('/-----BEGIN WREN THEME LICENCE-----(.*?)-----END WREN THEME LICENCE-----/s', $text, $m)) {
        return null;
    }
    $parts = explode('.', preg_replace('/\s+/', '', $m[1]));
    if (count($parts) !== 2) {
        return null;
    }
    $payload = base64_decode($parts[0], true);
    $sig = base64_decode($parts[1], true);
    if ($payload === false || $sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
        return null;
    }
    foreach (WREN_THEME_KEYS as $k) {
        $pk = base64_decode($k, true);
        if ($pk !== false && strlen($pk) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            && sodium_crypto_sign_verify_detached($sig, $payload, $pk)) {
            $data = json_decode($payload, true);
            return is_array($data) ? $data : null;
        }
    }
    return null;
}

/* ['needed' => bool, 'ok' => bool, 'why' => text, 'theme' => marker, 'licence' => details] */
function theme_licence_state(): array
{
    static $state = null;
    if ($state !== null) {
        return $state;
    }
    $marker = theme_licence_marker();
    if (!$marker) {
        return $state = ['needed' => false, 'ok' => true, 'why' => '', 'theme' => null, 'licence' => null];
    }
    $lic = theme_licence_read(setting('theme_licence'));
    $here = site_domain();
    $why = match (true) {
        domain_is_local($here)                              => '',
        !function_exists('sodium_crypto_sign_verify_detached') => 'This server\'s PHP is missing the sodium extension, which Wren needs to check theme licences. Ask your host to turn it on.',
        setting('theme_licence') === ''                     => setting('theme_licence_error') !== '' ? setting('theme_licence_error') : 'There\'s no licence for this theme yet.',
        $lic === null                                       => 'The saved licence isn\'t a genuine one.',
        ($lic['theme'] ?? '') !== $marker['id']             => 'The saved licence is for a different theme.',
        !theme_licence_issuer_ok($lic, $marker)             => 'The saved licence is from a different shop than the theme\'s.',
        ($lic['domain'] ?? '') !== $here                    => 'The licence is for ' . ($lic['domain'] ?? '?') . ', not ' . $here . '.',
        (int)($lic['expires'] ?? 0) < time()                => 'The licence needs renewing, and Wren couldn\'t get a fresh one from '
                                                               . ($marker['from'] !== '' ? licence_host($marker['from']) : 'the shop') . '. Press Get licence to try now.',
        default                                             => '',
    };
    return $state = ['needed' => true, 'ok' => $why === '', 'why' => $why, 'theme' => $marker, 'licence' => $lic];
}

function theme_licence_issuer_ok(array $lic, array $marker): bool
{
    return $marker['from'] === '' || licence_host((string)($lic['issuer'] ?? '')) === licence_host($marker['from']);
}

/* Fetch a fresh licence for this site from the shop that sold the theme.
   $status is the shop's answer: 0 if it couldn't be reached. */
function theme_licence_fetch(string $from, string $key, ?string &$error, ?string $domain = null, int $timeout = 8, ?int &$status = null): ?string
{
    $url = $from . 'licence/' . rawurlencode($key) . '?domain=' . rawurlencode($domain ?? site_domain());
    $body = false;
    $status = 0;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => min(4, $timeout), CURLOPT_FOLLOWLOCATION => false,
                                CURLOPT_PROTOCOLS => domain_is_local((string)parse_url($from, PHP_URL_HOST)) ? CURLPROTO_HTTPS | CURLPROTO_HTTP : CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'Wren/' . WREN_VERSION]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    } elseif (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'ignore_errors' => true, 'follow_location' => 0,
                                                 'header' => 'User-Agent: Wren/' . WREN_VERSION . "\r\n"]]);
        $body = @file_get_contents($url, false, $ctx);
        $status = isset($http_response_header[0]) && preg_match('#\s(\d{3})\s#', $http_response_header[0] . ' ', $mm) ? (int)$mm[1] : 0;
    }
    if (!is_string($body) || $status === 0) {
        $error = 'Wren couldn\'t reach ' . parse_url($from, PHP_URL_HOST) . ' just now. Try again in a moment.';
        return null;
    }
    if ($status !== 200) {
        $error = trim(mb_substr(strip_tags($body), 0, 300)) ?: 'The shop answered ' . $status . '.';
        return null;
    }
    return $body;
}

/* Saves a licence after checking it fits this theme and this site. */
function theme_licence_save(string $text, ?string &$error): bool
{
    $marker = theme_licence_marker();
    $lic = theme_licence_read($text);
    $here = site_domain();
    $error = match (true) {
        $marker === null                         => 'The theme in use doesn\'t need a licence.',
        !function_exists('sodium_crypto_sign_verify_detached') => 'This server\'s PHP is missing the sodium extension, which Wren needs to check theme licences. Ask your host to turn it on.',
        $lic === null                            => 'That isn\'t a genuine Wren theme licence. Copy the whole thing, including the BEGIN and END lines.',
        ($lic['theme'] ?? '') !== $marker['id']  => 'That licence is for a different theme (' . ($lic['theme'] ?? '?') . ').',
        !theme_licence_issuer_ok($lic, $marker)  => 'That licence is from a different shop than the theme\'s.',
        !domain_is_local($here) && ($lic['domain'] ?? '') !== $here => 'That licence is for ' . ($lic['domain'] ?? '?') . ', not this site (' . $here . ').',
        (int)($lic['expires'] ?? 0) < time()     => 'That licence has run out. Press Get licence for a fresh one.',
        default                                  => null,
    };
    if ($error !== null) {
        return false;
    }
    set_setting('theme_licence', trim($text));
    set_setting('theme_licence_key', (string)($lic['key'] ?? ''));
    set_setting('theme_licence_error', '');
    return true;
}

/* Licences last a month or so; Wren fetches a fresh one when fewer than 20 days are
   left, at most every 6 hours, for the website the licence is for (never whatever a
   visitor's Host header says). If the shop says the licence was cancelled or moved,
   it's dropped straight away; if the shop can't be reached, the old one carries on. */
function theme_licence_refresh_due(): bool
{
    $marker = theme_licence_marker();
    $lic = $marker ? theme_licence_read(setting('theme_licence')) : null;
    return $marker && $lic && $marker['from'] !== '' && setting('theme_licence_key') !== ''
        && ($lic['domain'] ?? '') === site_domain() && !domain_is_local(site_domain())
        && (int)($lic['expires'] ?? 0) < time() + 20 * 86400
        && (int)setting('theme_licence_tried', '0') < time() - 6 * 3600;
}

function theme_licence_refresh(int $timeout = 4): void
{
    if (!theme_licence_refresh_due()) {
        return;
    }
    set_setting('theme_licence_tried', (string)time());   // first, so visitors arriving together don't all ask
    $marker = theme_licence_marker();
    $lic = theme_licence_read(setting('theme_licence'));
    $text = theme_licence_fetch($marker['from'], setting('theme_licence_key'), $err, (string)$lic['domain'], $timeout, $status);
    if ($text !== null) {
        theme_licence_save($text, $err);
    } elseif (in_array($status, [403, 404, 409], true)) {   // cancelled, unknown, or moved to another website
        set_setting('theme_licence', '');
        set_setting('theme_licence_error', 'The shop no longer licenses this theme for this website: ' . $err);
    }
}

/* From a public page: after the visitor has their page where the server allows it. */
function theme_licence_refresh_later(): void
{
    if (!theme_licence_refresh_due()) {
        return;
    }
    register_shutdown_function(function () {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
        theme_licence_refresh();
    });
}

function theme_licence_panel(): string
{
    $s = theme_licence_state();
    if (!$s['needed']) {
        return '';
    }
    $lic = $s['licence'];
    $status = $s['ok']
        ? ($lic ? 'Licensed for <strong>' . e($lic['domain'] ?? '') . '</strong>' . (domain_is_local(site_domain()) ? ' (and this test address always works)' : '')
                : 'This test address doesn\'t need a licence. Add one before the site goes live.')
        : '<span style="color:var(--red)">Not licensed: ' . e($s['why']) . '</span>';
    return '<h1 style="font-size:1.2rem" id="licence">Theme licence</h1>
      <p>Your theme, <strong>' . e($s['theme']['id']) . '</strong>, is licensed for one website. ' . $status . '.</p>'
      . ($s['theme']['from'] !== '' ? '<form method="post">' . csrf_field() . '<input type="hidden" name="form" value="licence_get">
        <label>Licence key <span class="hint">(from your account where you bought the theme)</span>
          <input name="licence_key" value="' . e(setting('theme_licence_key')) . '" autocomplete="off" autocapitalize="characters" placeholder="WREN-XXXX-XXXX-XXXX-XXXX"></label>
        <button>Get licence</button>
        <p class="muted">Moved the site, or changed the licence\'s website in your account? Press Get licence again.</p></form>' : '')
      . '<details style="margin-top:1rem"><summary class="muted">Or paste a licence</summary><form method="post">' . csrf_field()
      . '<input type="hidden" name="form" value="licence_paste"><textarea name="licence_text" style="min-height:8rem" placeholder="-----BEGIN WREN THEME LICENCE-----"></textarea>
        <button>Save licence</button></form></details>
      <hr style="border:0;border-top:1px solid var(--line);margin:2.2rem 0">';
}

/* ------------------------------------------------------ scheduled publishing */
/* No cron: every request, public or admin, checks for articles whose time has
   come. The check is one indexed SELECT, so nothing is written on ordinary
   requests. A published post takes its scheduled time as its date, not the
   moment someone happened to visit. "AND published = 0" on the UPDATE means
   two simultaneous requests can't both publish (or both ping) the same post. */
function publish_due(): void
{
    $st = db()->prepare('SELECT id, slug, noindex FROM posts WHERE published = 0 AND publish_at != ""
                         AND publish_at <= ? LIMIT 20');
    $st->execute([now()]);
    $due = $st->fetchAll();
    if (!$due) {
        return;
    }
    $up = db()->prepare('UPDATE posts SET published = 1, created = publish_at, updated = ?,
                         publish_at = "" WHERE id = ? AND published = 0');
    $urls = [];
    foreach ($due as $p) {
        $up->execute([now(), $p['id']]);
        if ($up->rowCount() > 0 && !(int)$p['noindex']) {
            $urls[] = abs_url($p['slug']); // posts hidden from search are never pinged
        }
    }
    if ($urls) {
        $urls[] = abs_url();
        indexnow_ping($urls);
    }
}

/* ------------------------------------------------------------------ posts */

function post_by_slug(string $slug, bool $publishedOnly = true): ?array
{
    $sql = 'SELECT * FROM posts WHERE slug = ?' . ($publishedOnly ? ' AND published = 1' : '');
    $st = db()->prepare($sql);
    $st->execute([$slug]);
    $row = $st->fetch();
    return $row ?: null;
}

function excerpt(string $body, int $limit = 320): string
{
    $html = markdown($body);
    // strip_tags keeps the *contents* of style/script blocks; remove them first
    $html = preg_replace('/<(style|script)\b[^>]*>.*?<\/\1>/is', '', $html);
    $plain = trim(strip_tags($html));
    $plain = preg_replace('/\s+/', ' ', $plain);
    // UTF-8 safe without requiring the mbstring extension.
    if (preg_match('/^.{0,' . $limit . '}$/us', $plain)) {
        return $plain;
    }
    preg_match('/^.{0,' . $limit . '}(?=\s|$)/us', $plain, $m);
    $cut = $m[0] ?? substr($plain, 0, $limit);
    return rtrim($cut) . '…';
}

function unique_slug(string $slug, int $ignoreId = 0): string
{
    $base = $slug;
    $n = 2;
    while (true) {
        $st = db()->prepare('SELECT id FROM posts WHERE slug = ? AND id != ?');
        $st->execute([$slug, $ignoreId]);
        if (!$st->fetch()) {
            return $slug;
        }
        $slug = $base . '-' . $n++;
    }
}

/* ---------------------------------------------------------- media library */

function media_dir(): string
{
    $dir = WREN_DIR . '/media';
    // Belt and braces: even though uploads are validated, nothing in here may
    // ever run as PHP on Apache, and an SVG opened on its own can't run script
    // (SVGs are also checked on upload; in pages they're shown as plain images).
    $old = "<FilesMatch \"\\.(?i:php|phtml|phar)$\">\nRequire all denied\n</FilesMatch>\n";
    $new = $old . "<IfModule mod_headers.c>\n<FilesMatch \"\\.(?i:svg)$\">\n"
         . "Header set Content-Security-Policy \"default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox\"\n"
         . "Header set X-Content-Type-Options \"nosniff\"\n</FilesMatch>\n</IfModule>\n";
    if (!is_dir($dir)) {
        mkdir($dir, 0755);
    }
    $ht = $dir . '/.htaccess';
    // Write it fresh, or bring Wren's own older version up to date; a file the
    // owner has edited is left alone.
    if (!is_file($ht) || @file_get_contents($ht) === $old) {
        @file_put_contents($ht, $new);
    }
    return $dir;
}

/* An uploaded SVG is accepted only if it's a plain drawing: no scripts, event
   handlers, embedded web pages, external links or XML entities. Rather than
   trying to clean a file, Wren refuses it and says why. */
function svg_is_safe(string $svg, ?string &$why): bool
{
    $why = null;
    if (!preg_match('/<svg[\s>]/i', $svg)) {
        $why = 'That file is not an SVG image.';
        return false;
    }
    if (stripos($svg, '<!ENTITY') !== false || preg_match('/<!DOCTYPE[^>]*\[/i', $svg)) {
        $why = 'That SVG defines XML entities, which Wren doesn\'t accept. Re-export it as a plain SVG.';
        return false;
    }
    // Decode entities (&#106;avascript:) and squash whitespace before looking.
    $t = strtolower(html_entity_decode($svg, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $squashed = preg_replace('/[\s\x00-\x1f]+/', '', $t);
    $bad = preg_match('/<(script|foreignobject|iframe|embed|object|handler|listener)\b/', $t)
        || preg_match('/[\s"\'\/]on[a-z]+\s*=/', $t)
        || preg_match('/(java|vb)script:|data:text\/html|@import/', $squashed)
        || preg_match('/url\(\s*["\']?\s*(https?:|\/\/)/', $t);
    // Links may only point inside the drawing (#id) or at an embedded image.
    if (!$bad && preg_match_all('/(?:xlink:)?href\s*=\s*["\']\s*([^"\']*)/', $t, $m)) {
        foreach ($m[1] as $h) {
            if ($h !== '' && $h[0] !== '#' && !str_starts_with($h, 'data:image/')) {
                $bad = true;
                break;
            }
        }
    }
    if ($bad) {
        $why = 'That SVG contains scripts or links to other files, which Wren doesn\'t accept. Re-export it as a plain drawing.';
        return false;
    }
    return true;
}

function media_url(string $file): string
{
    return base_path() . '/media/' . rawurlencode($file);
}

function media_list(): array
{
    $dir = media_dir();
    $out = [];
    foreach (scandir($dir) ?: [] as $f) {
        if (preg_match('/\.(jpe?g|png|gif|webp|svg)$/i', $f)) {
            $out[$f] = filemtime($dir . '/' . $f);
        }
    }
    arsort($out);
    return array_keys($out);
}

function media_accept_upload(array $file, ?string &$error, bool $allowIco = false, string $base = ''): ?string
{
    $error = null;
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $error = $file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE
            ? 'That file is bigger than this server allows (' . ini_get('upload_max_filesize') . ' max).'
            : 'The upload did not arrive intact — try again.';
        return null;
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if ($ext === 'jpeg') {
        $ext = 'jpg';
    }
    $allowed = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];
    if ($ext === 'svg') {
        // SVG is text, not a bitmap: check what it contains instead.
        if (!svg_is_safe((string)file_get_contents($file['tmp_name']), $error)) {
            return null;
        }
    } elseif ($ext === 'ico' && $allowIco) {
        if (file_get_contents($file['tmp_name'], false, null, 0, 4) !== "\x00\x00\x01\x00") {
            $error = 'That file does not look like an ICO icon.';
            return null;
        }
    } else {
        if (!isset($allowed[$ext])) {
            $error = 'Only JPG, PNG, GIF, WebP and SVG images can be uploaded'
                   . ($allowIco ? ' (and ICO for the site icon).' : '.');
            return null;
        }
        $mime = function_exists('finfo_open')
            ? (finfo_file(finfo_open(FILEINFO_MIME_TYPE), $file['tmp_name']) ?: '')
            : ($allowed[$ext]); // hosts without fileinfo still get the decode check below
        if ($mime !== $allowed[$ext]) {
            $error = 'That file does not look like a ' . strtoupper($ext) . ' image.';
            return null;
        }
        if (@getimagesize($file['tmp_name']) === false) {
            $error = 'That file could not be read as an image.';
            return null;
        }
    }
    $base = $base !== '' ? $base : slugify(pathinfo($file['name'], PATHINFO_FILENAME));
    $name = $base . '.' . $ext;
    $n = 2;
    while (file_exists(media_dir() . '/' . $name)) {
        $name = $base . '-' . $n++ . '.' . $ext;
    }
    if (!move_uploaded_file($file['tmp_name'], media_dir() . '/' . $name)) {
        $error = 'The server could not save the file — check the folder is writable.';
        return null;
    }
    return $name;
}

/* ----------------------------------------------------------- starter packs */
/* A starter pack is one JSON file: a theme, pages, menu links, articles,
   settings and the business details its wording needs. Packs live in a
   packs/ folder beside this file (or are uploaded in Settings → Starter
   packs). Install fills [[tokens]] from a short form, so one pack becomes
   anyone's site. Business details are also kept as settings, and theme.html
   may use the same [[tokens]] — so a changed phone number updates the
   header and footer without touching the theme. Format: see the wiki.      */

const WREN_PACK_FORMAT = 1;

function packs_dir(): string
{
    $dir = WREN_DIR . '/packs';
    // Packs are install files, not web pages: keep them from being downloaded
    // on Apache even if the folder was made by hand over FTP.
    if (is_dir($dir) && !is_file($dir . '/.htaccess') && is_writable($dir)) {
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    return $dir;
}

function pack_validate(mixed $p, ?string &$error): ?array
{
    $error = null;
    if (!is_array($p) || (int)($p['wren_pack'] ?? 0) !== WREN_PACK_FORMAT) {
        $error = 'That is not a Wren starter pack (format ' . WREN_PACK_FORMAT . ').';
        return null;
    }
    $id = (string)($p['id'] ?? '');
    if (!preg_match('/^[a-z0-9][a-z0-9-]{0,40}$/', $id) || trim((string)($p['name'] ?? '')) === '') {
        $error = 'The pack needs a name and a short lowercase id.';
        return null;
    }
    if (!empty($p['requires']) && version_compare(WREN_VERSION, (string)$p['requires'], '<')) {
        $error = 'This pack needs Wren ' . $p['requires'] . ' or newer.';
        return null;
    }
    foreach ($p['fields'] ?? [] as $f) {
        if (!preg_match('/^[a-z][a-z0-9_]{0,30}$/', (string)($f['key'] ?? ''))) {
            $error = 'A pack field has an invalid key.';
            return null;
        }
    }
    foreach (['pages', 'links', 'articles'] as $k) {
        if (isset($p[$k]) && !is_array($p[$k])) {
            $error = 'The pack\'s ' . $k . ' must be a list.';
            return null;
        }
    }
    if (isset($p['theme']) && !is_string($p['theme'])) {
        $error = 'The pack\'s theme must be HTML text.';
        return null;
    }
    return $p;
}

function pack_list(): array
{
    $out = [];
    foreach (glob(packs_dir() . '/*.json') ?: [] as $file) {
        $p = pack_validate(json_decode((string)file_get_contents($file), true), $err);
        if ($p) {
            $out[$p['id']] = $p;
        }
    }
    ksort($out);
    return $out;
}

function pack_load(string $id): ?array
{
    return pack_list()[$id] ?? null;
}

/* Derived values every pack can use without asking: a dialable phone number
   and the year. */
function pack_values(array $values): array
{
    if (isset($values['phone'])) {
        $values['phone_link'] = preg_replace('/[^0-9+]/', '', $values['phone']);
    }
    $values['year'] = gmdate('Y');
    return $values;
}

/* Replace [[key]] tokens. $escape for HTML/markdown bodies; titles and
   settings stay plain because Wren escapes them on output. */
function pack_fill(string $text, array $values, bool $escape): string
{
    return preg_replace_callback('/\[\[([a-z][a-z0-9_]*)\]\]/', function ($m) use ($values, $escape) {
        if (!array_key_exists($m[1], $values)) {
            return $m[0];
        }
        return $escape ? e($values[$m[1]]) : $values[$m[1]];
    }, $text);
}

/* Business details saved by a pack install: [key => [label, value]] */
function pack_fields(): array
{
    $f = json_decode(setting('pack_fields'), true);
    return is_array($f) ? $f : [];
}

function pack_field_values(): array
{
    return pack_values(array_map(fn($f) => (string)($f['value'] ?? ''), pack_fields()));
}

function pack_install(array $pack, array $values, array $opt): array
{
    $values = pack_values($values);
    $pdo = db();
    $done = ['pages' => 0, 'links' => 0, 'articles' => 0];
    $slugMap = [];  // pack slug => slug actually used
    $idMap = [];    // pack slug => new post id

    if (!empty($opt['theme']) && isset($pack['theme'])) {
        $themeFile = WREN_DIR . '/theme.html';
        if (is_file($themeFile)) {
            copy($themeFile, WREN_DIR . '/theme-' . gmdate('Ymd-His') . '.html.bak');
        }
        // Tokens stay in the theme and are filled per request from settings.
        if (file_put_contents($themeFile, $pack['theme']) === false) {
            throw new RuntimeException('Could not write theme.html — check the folder is writable.');
        }
    }

    $pdo->beginTransaction();
    try {
        if (!empty($opt['remove_sample'])) {
            $pdo->exec('DELETE FROM posts WHERE slug = "hello-world" AND type = "article"');
        }
        // Settle every slug first, so bodies can link to each other with
        // [[url_some_slug]] even when a slug had to change to stay unique.
        $taken = [];
        foreach (['pages', 'links', 'articles'] as $k) {
            foreach ($pack[$k] ?? [] as $item) {
                $want = slugify((string)($item['slug'] ?? pack_fill((string)($item['title'] ?? ''), $values, false)));
                $slug = unique_slug($want);
                for ($n = 2; isset($taken[$slug]); $n++) {
                    $slug = unique_slug($want . '-' . $n);
                }
                $taken[$slug] = true;
                $slugMap[$want] = $slug;
                $values['url_' . str_replace('-', '_', $want)] = url($slug);
            }
        }
        $ins = $pdo->prepare('INSERT INTO posts (type, slug, title, body, published, show_title, description,
                              allow_comments, parent, newtab, position, created, updated)
                              VALUES (?, ?, ?, ?, 1, ?, ?, ?, 0, ?, ?, ?, ?)');
        $add = function (string $type, array $item, int $ageDays = 0) use ($ins, $values, &$slugMap, &$idMap, $pdo) {
            $title = pack_fill((string)($item['title'] ?? 'Untitled'), $values, false);
            $want = slugify((string)($item['slug'] ?? $title));
            $slug = $slugMap[$want];
            $when = gmdate('Y-m-d H:i:s', time() - $ageDays * 86400);
            $isLink = $type === 'link';
            $ins->execute([
                $type, $slug, $title,
                $isLink ? pack_fill((string)($item['url'] ?? ''), $values, false)
                        : pack_fill((string)($item['body'] ?? ''), $values, true),
                (int)($item['show_title'] ?? 1),
                pack_fill((string)($item['description'] ?? ''), $values, false),
                (int)($item['allow_comments'] ?? ($type === 'article' ? 1 : 0)),
                (int)($item['newtab'] ?? 0),
                (int)($item['position'] ?? 0),
                $when, $when,
            ]);
            $idMap[$want] = (int)$pdo->lastInsertId();
        };
        foreach ($pack['pages'] ?? [] as $p) {
            $add('page', $p);
            $done['pages']++;
        }
        foreach ($pack['links'] ?? [] as $l) {
            $add('link', $l);
            $done['links']++;
        }
        foreach ($pack['articles'] ?? [] as $a) {
            $add('article', $a, max(0, (int)($a['days_ago'] ?? 0)));
            $done['articles']++;
        }
        // Second pass: menu parents, now that every item has an id.
        $par = $pdo->prepare('UPDATE posts SET parent = ? WHERE id = ?');
        foreach (array_merge($pack['pages'] ?? [], $pack['links'] ?? []) as $item) {
            $parent = slugify((string)($item['parent'] ?? ''));
            $self = slugify((string)($item['slug'] ?? pack_fill((string)($item['title'] ?? ''), $values, false)));
            if (($item['parent'] ?? '') !== '' && isset($idMap[$parent], $idMap[$self])) {
                $par->execute([$idMap[$parent], $idMap[$self]]);
            }
        }

        $allowed = ['site_title', 'tagline', 'meta_description', 'og_image', 'blog_title', 'blog_slug',
                    'blog_position', 'posts_per_page', 'list_thumbs', 'comments', 'home_page'];
        foreach ($pack['settings'] ?? [] as $name => $value) {
            if (!in_array($name, $allowed, true)) {
                continue;
            }
            $value = pack_fill((string)$value, $values, false);
            if ($name === 'home_page') {
                if (empty($opt['home'])) {
                    continue;
                }
                $value = $slugMap[slugify($value)] ?? '';
            }
            if ($name === 'blog_slug') {
                $value = slugify($value);
            }
            set_setting($name, $value);
        }

        $fields = [];
        foreach ($pack['fields'] ?? [] as $f) {
            $fields[$f['key']] = ['label' => (string)($f['label'] ?? $f['key']),
                                  'value' => (string)($values[$f['key']] ?? '')];
        }
        // Packs made before 1.16.0 describe the articles page with settings;
        // turn that into the page that shows the article list.
        $ps = $pack['settings'] ?? [];
        if (!empty($opt['home']) && (isset($ps['blog_title']) || isset($ps['blog_slug']))
            && setting('home_page') !== '' && !article_list_where_page()) {
            make_article_list_page(pack_fill((string)($ps['blog_title'] ?? 'Blog'), $values, false),
                                   pack_fill((string)($ps['blog_slug'] ?? ($ps['blog_title'] ?? 'blog')), $values, false),
                                   (int)($ps['blog_position'] ?? 0));
        }
        set_setting('pack_fields', json_encode($fields));
        set_setting('pack_installed', $pack['id'] . '@' . ($pack['version'] ?? '1'));
        $pdo->commit();
    } catch (Throwable $t) {
        $pdo->rollBack();
        throw $t;
    }
    return $done;
}

/* ------------------------------------------------------------- theme layer */
/* If a file named theme.html sits beside this one, Wren uses it.
   Otherwise the built-in default below is used. Tags a theme may use:
   {{site_title}} {{tagline}} {{page_title}} {{menu}} {{content}}
   {{home_url}} {{rss_url}} {{year}} {{generator}} {{seo_head}}
   {{author}} (an article's author, if one is set; blank elsewhere)
   {{logo}} (the logo from Settings as an image; blank if none)
   {{brand}} (the logo if there is one, otherwise the site title)
   {{url:some-slug}} for a page's address, and [[key]] for any business
   detail saved by a starter pack (e.g. [[phone]], [[email]]).              */

/* Make (or reuse) the page that lists articles. Used when upgrading from the
   old Settings fields and when a starter pack still uses them. A page that
   already has the slug becomes the list page rather than moving the address. */
function make_article_list_page(string $title, string $slug, int $position): void
{
    $slug = slugify($slug) ?: 'blog';
    $st = db()->prepare('SELECT id FROM posts WHERE slug = ? AND type = "page"');
    $st->execute([$slug]);
    $id = (int)($st->fetch()['id'] ?? 0);
    if (!$id) {
        db()->prepare('INSERT INTO posts (type, slug, title, body, published, position, show_title,
                       allow_comments, lists_articles, created, updated) VALUES ("page", ?, ?, "", 1, ?, 1, 0, 1, ?, ?)')
            ->execute([unique_slug($slug), $title !== '' ? $title : 'Blog', $position, now(), now()]);
        $id = (int)db()->lastInsertId();
    }
    db()->prepare('UPDATE posts SET lists_articles = (id = ?) WHERE type = "page"')->execute([$id]);
}

/* Once, on the first visit after upgrading to 1.16.0: a page-first site that
   has articles gets its articles page (name, address and menu position from
   the old Settings), so its menu and addresses stay exactly as they were. */
/* Sites made before 1.17.0 keep their article lists exactly as they were:
   pictures start switched off, and the owner can turn them on in Settings.
   New sites get them on the right, set when the site is created. */
function list_thumbs_migrate(): void
{
    if (!array_key_exists('list_thumbs', settings_cache())) {
        set_setting('list_thumbs', 'none');
    }
}

function articles_page_migrate(): void
{
    if (setting('articles_page_v') === '1') {
        return;
    }
    set_setting('articles_page_v', '1');
    $hasArticles = (int)db()->query('SELECT COUNT(*) c FROM posts WHERE type = "article"')->fetch()['c'] > 0;
    $hasList = (int)db()->query('SELECT COUNT(*) c FROM posts WHERE lists_articles = 1')->fetch()['c'] > 0;
    if (setting('home_page') !== '' && $hasArticles && !$hasList) {
        make_article_list_page(setting('blog_title', 'Blog'), setting('blog_slug', 'blog'),
                               (int)setting('blog_position', '0'));
    }
}

function menu_html(string $activeSlug = ''): string
{
    $homePage = setting('home_page');
    $rows = db()->query('SELECT id, type, slug, title, body, position, parent, newtab FROM posts
                         WHERE type IN ("page", "link") AND published = 1
                         AND (type = "link" OR in_menu = 1)
                         ORDER BY position, title')->fetchAll();
    $byId = [];
    foreach ($rows as $r) {
        $byId[$r['id']] = $r;
    }
    $isHome = fn(array $r) => $homePage !== '' && $r['type'] === 'page' && $r['slug'] === $homePage;
    $tops = [];
    $children = [];
    $homeKids = [];
    foreach ($rows as $r) {
        if ($isHome($r)) {
            continue; // shown as Home already
        }
        $pid = (int)$r['parent'];
        if ($pid && isset($byId[$pid]) && $isHome($byId[$pid])) {
            $homeKids[] = $r; // nested under the homepage: a dropdown under Home
        } elseif ($pid && isset($byId[$pid])) {
            $children[$pid][] = $r;
        } else {
            $tops[] = $r; // no parent, or parent unpublished/deleted/not in menu: promote
        }
    }
    $link = function (array $r) use ($activeSlug) {
        if ($r['type'] === 'link') {
            $u = trim($r['body']);
            if ($u === '') { // heading-only menu label: no destination, still themed + focusable
                return '<a href="#" class="menu-label" onclick="return false">' . e($r['title']) . '</a>';
            }
            $tb = !empty($r['newtab']) ? ' target="_blank" rel="noopener"' : '';
            return '<a href="' . e($u) . '"' . $tb . '>' . e($r['title']) . '</a>';
        }
        $cls = $activeSlug === $r['slug'] ? ' class="active"' : '';
        return '<a href="' . e(url($r['slug'])) . '"' . $cls . '>' . e($r['title']) . '</a>';
    };
    $entries = [];
    $cls = ($activeSlug === '' ? ' class="active"' : '');
    $home = '<a href="' . e(url()) . '"' . $cls . '>Home</a>';
    if ($homeKids) {
        $branchActive = $activeSlug === '' || in_array($activeSlug, array_column($homeKids, 'slug'), true);
        $home = '<span class="menu-sub' . ($branchActive ? ' active-branch' : '') . '">' . $home
              . '<span class="menu-drop">' . implode('', array_map($link, $homeKids)) . '</span></span>';
    }
    $entries[] = [PHP_INT_MIN, $home];
    foreach ($tops as $r) {
        $kids = $children[$r['id']] ?? [];
        if (!$kids) {
            $entries[] = [(int)$r['position'], $link($r)];
            continue;
        }
        $branchActive = $activeSlug !== '' && ($r['slug'] === $activeSlug
            || in_array($activeSlug, array_column($kids, 'slug'), true));
        $sub = implode('', array_map($link, $kids));
        $entries[] = [(int)$r['position'],
            '<span class="menu-sub' . ($branchActive ? ' active-branch' : '') . '">'
            . $link($r) . '<span class="menu-drop">' . $sub . '</span></span>'];
    }
    usort($entries, fn($a, $b) => $a[0] <=> $b[0]); // stable in PHP 8
    return implode("\n", array_column($entries, 1));
}

/* Any image address (absolute, root-relative or relative) as a full URL on
   the Site address, as social networks need. */
function abs_src(string $src): string
{
    $src = trim($src);
    if ($src === '' || preg_match('#^https?://#i', $src)) {
        return $src;
    }
    if (str_starts_with($src, '//')) {
        return 'https:' . $src;
    }
    $origin = site_url() ?: request_origin();
    return $origin . (str_starts_with($src, '/') ? $src : base_path() . '/' . $src);
}

/* The first <img> in some rendered HTML as ['src' => …, 'alt' => …], or null. */
function first_image(string $html): ?array
{
    if (!preg_match('/<img\b[^>]*>/i', $html, $tag)) {
        return null;
    }
    $attr = function (string $n) use ($tag): string {
        if (!preg_match('/\s' . $n . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag[0], $m)) {
            return '';
        }
        $v = ($m[1] ?? '') !== '' ? $m[1] : ($m[2] ?? '');
        return html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    };
    $src = $attr('src');
    return $src === '' ? null : ['src' => $src, 'alt' => $attr('alt')];
}

/* The picture for an article in article lists: its Share image, else the
   first picture in its text, or "" if it has neither. */
function article_thumb(array $p): string
{
    $share = trim((string)($p['share_image'] ?? ''));
    if ($share !== '') {
        return $share;
    }
    // Only the text needs rendering, and only when it holds a picture at all.
    $body = (string)($p['body'] ?? '');
    if (!preg_match('/!\[|<img\b/i', $body)) {
        return '';
    }
    return first_image(markdown($body))['src'] ?? '';
}

/* The homepage's <title>: the Home page search title setting, or "Site title · Tagline". */
function home_search_title(): string
{
    $t = setting('home_seo_title');
    if ($t !== '') {
        return $t;
    }
    $site = setting('site_title', 'Wren');
    $tag = setting('tagline');
    return $tag !== '' ? $site . ' · ' . $tag : $site;
}

/* A square-ish site icon for the publisher in structured data, if the site has one. */
/* The site icon (favicon) and logo chosen in Settings, as addresses, or "". */
function site_asset_url(string $which): string
{
    $f = setting($which);
    $path = media_dir() . '/' . $f;
    // ?v= changes when the file does, so browsers (which cache icons hard) notice.
    return $f !== '' && is_file($path) ? media_url($f) . '?v=' . filemtime($path) : '';
}

/* The logo as an <img>, or "" when there isn't one. */
function site_logo_html(): string
{
    $u = site_asset_url('site_logo');
    return $u === '' ? '' : '<img class="site-logo" src="' . e($u) . '" alt="' . e(setting('site_title', 'Wren')) . '">';
}

function site_icon_url(): string
{
    if (($logo = site_asset_url('site_logo')) !== '') {
        return abs_src($logo);
    }
    foreach (['apple-touch-icon.png', 'icon-512.png', 'icon.png', 'logo.png', 'favicon.png'] as $f) {
        if (is_file(WREN_DIR . '/' . $f)) {
            return abs_src($f);
        }
    }
    return '';
}

function article_author(array $p): string
{
    return trim((string)($p['author'] ?? '')) ?: setting('author_name');
}

/* "12 November 2026 · By Alan Paynter" for an article. */
function post_meta_html(array $p): string
{
    $author = article_author($p);
    return '<p class="post-meta">' . e(gmdate('j F Y', strtotime($p['created'])))
        . ($author !== '' ? ' &middot; <span class="post-author">By ' . e($author) . '</span>' : '') . '</p>';
}

function iso_time(string $utc): string
{
    return (new DateTime($utc, new DateTimeZone('UTC')))->format('c');
}

function render(string $pageTitle, string $content, string $activeSlug = '', array $seo = []): never
{
    $themeFile = WREN_DIR . '/theme.html';
    $theme = is_file($themeFile) ? (string)file_get_contents($themeFile) : default_theme();
    // Business details from a starter pack ([[phone]] etc.) and page addresses
    // ({{url:contact}}) — unknown [[tokens]] render as nothing.
    $details = pack_field_values();
    $theme = preg_replace_callback('/\[\[([a-z][a-z0-9_]*)\]\]/', fn($m) => e($details[$m[1]] ?? ''), $theme);
    $theme = preg_replace_callback('/\{\{url:([a-z0-9-]*)\}\}/', fn($m) => e(url($m[1])), $theme);
    // A site icon chosen in Settings replaces any icon links the theme has.
    $iconUrl = site_asset_url('site_icon');
    if ($iconUrl !== '') {
        $theme = preg_replace('/<link\b[^>]*\brel\s*=\s*["\'](?:shortcut\s+)?icon["\'][^>]*>\s*/i', '', $theme);
    }

    $siteTitle = setting('site_title', 'Wren');

    // ---- SEO head block: description, canonical, Open Graph / Twitter card
    $desc = trim($seo['description'] ?? '') ?: setting('meta_description', setting('tagline'));
    // A search title stands on its own; otherwise "Page · Site title" as before.
    $fullTitle = trim((string)($seo['title'] ?? '')) !== ''
        ? trim((string)$seo['title'])
        : ($pageTitle !== '' ? $pageTitle . ' · ' . $siteTitle : $siteTitle);
    $canonical = abs_url($seo['route'] ?? $activeSlug);
    if (($seo['pg'] ?? 1) > 1) {
        $canonical .= (str_contains($canonical, '?') ? '&' : '?') . 'pg=' . (int)$seo['pg'];
    }
    $head  = '<meta name="description" content="' . e($desc) . '">' . "\n";
    if ($iconUrl !== '') {
        $types = ['svg' => 'image/svg+xml', 'png' => 'image/png', 'ico' => 'image/x-icon', 'gif' => 'image/gif',
                  'jpg' => 'image/jpeg', 'webp' => 'image/webp'];
        $head .= '<link rel="icon" href="' . e($iconUrl) . '" type="'
               . ($types[strtolower(pathinfo(setting('site_icon'), PATHINFO_EXTENSION))] ?? 'image/png') . '">' . "\n";
    }
    if (!empty($seo['noindex'])) {
        // Hidden from search engines: ask them not to index it, and don't claim
        // a canonical address for a page that shouldn't be in their results.
        $head .= '<meta name="robots" content="noindex, follow">' . "\n";
    } else {
        $head .= '<link rel="canonical" href="' . e($canonical) . '">' . "\n";
    }
    $head .= '<meta property="og:site_name" content="' . e($siteTitle) . '">' . "\n";
    $head .= '<meta property="og:type" content="' . e($seo['type'] ?? 'website') . '">' . "\n";
    $head .= '<meta property="og:title" content="' . e($fullTitle) . '">' . "\n";
    $head .= '<meta property="og:description" content="' . e($desc) . '">' . "\n";
    $head .= '<meta property="og:url" content="' . e($canonical) . '">' . "\n";
    // Share image: the page's own (Share image field, then first image in the
    // body), falling back to the site-wide one.
    $img = abs_src((string)($seo['image'] ?? ''));
    $imgAlt = $img !== '' ? (string)($seo['image_alt'] ?? '') : '';
    if ($img === '') {
        $img = abs_src(setting('og_image'));
    }
    if ($img !== '') {
        $head .= '<meta property="og:image" content="' . e($img) . '">' . "\n";
        if ($imgAlt !== '') {
            $head .= '<meta property="og:image:alt" content="' . e($imgAlt) . '">' . "\n";
        }
    }
    if (!empty($seo['article'])) {
        $a = $seo['article'];
        $head .= '<meta property="article:published_time" content="' . e(iso_time($a['created'])) . '">' . "\n";
        $head .= '<meta property="article:modified_time" content="' . e(iso_time($a['updated'])) . '">' . "\n";
        if ($a['author'] !== '') {
            $head .= '<meta property="article:author" content="' . e($a['author']) . '">' . "\n";
        }
        $ld = [
            '@context'         => 'https://schema.org',
            '@type'            => 'BlogPosting',
            'headline'         => mb_substr($a['headline'], 0, 110),
            'description'      => $desc,
            'datePublished'    => iso_time($a['created']),
            'dateModified'     => iso_time($a['updated']),
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $canonical],
        ];
        if ($img !== '') {
            $ld['image'] = [$img];
        }
        if ($a['author'] !== '') {
            $ld['author'] = ['@type' => 'Person', 'name' => $a['author']];
        }
        $ld['publisher'] = ['@type' => 'Organization', 'name' => $siteTitle];
        if (($icon = site_icon_url()) !== '') {
            $ld['publisher']['logo'] = ['@type' => 'ImageObject', 'url' => $icon];
        }
        $head .= '<script type="application/ld+json">'
               . json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)
               . '</script>' . "\n";
    }
    $head .= '<meta name="twitter:card" content="' . ($img !== '' ? 'summary_large_image' : 'summary') . '">';
    if (str_contains($content, 'class="post-thumb"')) {
        $head .= "\n" . '<style>:where(article.has-thumb)::after{content:"";display:table;clear:both}'
               . ':where(.post-thumb){display:block;width:9rem;max-width:35%;margin:.3rem 0 .6rem}'
               . ':where(.thumb-right .post-thumb){float:right;margin-left:1.25rem}'
               . ':where(.thumb-left .post-thumb){float:left;margin-right:1.25rem}'
               . ':where(.post-thumb img){display:block;width:100%;height:auto;aspect-ratio:4/3;object-fit:cover;border-radius:4px}'
               . ':where(article.has-thumb .post-body){overflow:hidden}'
               . ':where(article.has-thumb .post-body>:first-child){margin-top:0}'
               . '@media (max-width:540px){:where(.post-thumb){width:6.5rem;margin-bottom:.3rem}'
               . ':where(article.has-thumb .post-body){overflow:visible}}</style>';
    }
    if (str_contains($content, 'class="post-nav"')) {
        $head .= "\n" . '<style>:where(.post-nav){display:flex;justify-content:space-between;gap:1.5em;'
               . 'margin:2em 0 0;padding-top:1em;border-top:1px solid rgba(0,0,0,.1)}'
               . ':where(.post-nav a){display:block;max-width:48%;text-decoration:none}'
               . ':where(.post-nav .next){margin-left:auto;text-align:right}'
               . ':where(.post-nav small){display:block;opacity:.7;font-size:.8em;letter-spacing:.05em;text-transform:uppercase}</style>';
    }
    if (str_contains($vars_menu = menu_html($activeSlug), 'menu-drop')) {
        $head .= "\n" . '<style>.menu-sub{position:relative;display:inline-flex;align-items:center}'
               . '.menu-drop{display:none;position:absolute;left:0;top:100%;min-width:11em;'
               . 'background:#fff;border:1px solid rgba(0,0,0,.12);border-radius:6px;'
               . 'padding:.35em 0;z-index:50;box-shadow:0 4px 12px rgba(0,0,0,.09);'
               . 'text-align:left}'
               . '.menu-sub:hover .menu-drop,.menu-sub:focus-within .menu-drop{display:block}'
               . '.menu-drop a{display:block;padding:.35em 1em;margin:0!important;white-space:nowrap}'
               . '.menu-label{cursor:default}</style>';
    }

    $vars = [
        '{{seo_head}}'   => $head,
        '{{site_title}}' => e($siteTitle),
        '{{tagline}}'    => e(setting('tagline')),
        '{{page_title}}' => e($fullTitle),
        '{{author}}'     => e($seo['article']['author'] ?? ''),
        '{{logo}}'       => site_logo_html(),
        '{{brand}}'      => site_logo_html() ?: e($siteTitle),
        '{{menu}}'       => menu_html($activeSlug),
        '{{content}}'    => $content,
        '{{home_url}}'   => e(url()),
        '{{rss_url}}'    => e(url('rss')),
        '{{year}}'       => gmdate('Y'),
        '{{generator}}'  => 'Wren ' . WREN_VERSION,
    ];
    $html = strtr($theme, $vars);
    if (!str_contains($theme, '{{seo_head}}')) {
        $html = preg_replace('/<\/head>/i', $head . "\n</head>", $html, 1);
    }
    theme_licence_refresh_later();
    $lic = theme_licence_state();
    if (!$lic['ok']) {
        $note = '<p class="wren-unlicensed" style="text-align:center;font:13px/1.4 system-ui,sans-serif;margin:12px 0;opacity:.85">'
              . 'Theme not licensed for this domain</p>';
        $html = stripos($html, '</body>') !== false ? preg_replace('/<\/body>/i', $note . '</body>', $html, 1) : $html . $note;
    }
    echo $html;
    exit;
}

function default_theme(): string
{
    return <<<'HTML'
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{page_title}}</title>
<link rel="alternate" type="application/rss+xml" title="{{site_title}}" href="{{rss_url}}">
<meta name="generator" content="{{generator}}">
<style>
:root {
  --paper:  #FBFAF6;
  --ink:    #262219;
  --quiet:  #7C7669;
  --moss:   #55613B;
  --moss-d: #414B2C;
  --straw:  #EDE9DD;
  --line:   #E2DDCF;
}
* { box-sizing: border-box; }
html { font-size: 17px; }
body {
  margin: 0;
  background: var(--paper);
  color: var(--ink);
  font-family: Georgia, 'Times New Roman', serif;
  line-height: 1.65;
}
.wrap { max-width: 44rem; margin: 0 auto; padding: 0 1.25rem; }
header.site { padding: 3.5rem 0 0; }
.masthead {
  font-size: 2.6rem; font-weight: 400; letter-spacing: -0.02em;
  margin: 0; line-height: 1.1;
}
.masthead a { color: var(--ink); text-decoration: none; }
.masthead a::after { content: "."; color: var(--moss); }
.masthead a:has(img)::after { content: none; }
.masthead img.site-logo { display: block; max-height: 4rem; width: auto; }
.tagline { color: var(--quiet); font-style: italic; margin: 0.35rem 0 0; }
nav.menu {
  margin: 1.75rem 0 0; padding: 0.65rem 0;
  border-top: 1px solid var(--line); border-bottom: 1px solid var(--line);
  font-family: system-ui, -apple-system, sans-serif;
  font-size: 0.82rem; letter-spacing: 0.06em; text-transform: uppercase;
}
nav.menu a { color: var(--quiet); text-decoration: none; margin-right: 1.4rem; }
nav.menu a:hover, nav.menu a.active { color: var(--moss-d); }
main { padding: 2.5rem 0 3rem; }
article + article { margin-top: 3rem; padding-top: 3rem; border-top: 1px solid var(--line); }
.post-title { font-size: 1.75rem; font-weight: 400; margin: 0 0 0.3rem; line-height: 1.25; }
.post-title a { color: var(--ink); text-decoration: none; }
.post-title a:hover { color: var(--moss-d); }
.list-intro { margin-bottom: 3rem; }
.no-articles { color: var(--quiet); }
.list-title {
  font-family: system-ui, -apple-system, sans-serif; font-size: 0.85rem; font-weight: 600;
  color: var(--quiet); letter-spacing: 0.08em; text-transform: uppercase; margin: 0 0 1.5rem;
}
.post-meta {
  font-family: system-ui, -apple-system, sans-serif;
  font-size: 0.78rem; color: var(--quiet);
  letter-spacing: 0.05em; text-transform: uppercase; margin: 0 0 1.1rem;
}
.post-body a { color: var(--moss-d); text-decoration-color: var(--moss); text-underline-offset: 2px; }
.post-body img { max-width: 100%; height: auto; }
.post-body blockquote {
  margin: 1.5rem 0; padding: 0.1rem 1.25rem;
  border-left: 3px solid var(--moss); background: var(--straw);
  font-style: italic;
}
.post-body pre {
  background: var(--ink); color: var(--straw);
  padding: 1rem 1.25rem; overflow-x: auto; border-radius: 4px;
  font-size: 0.85rem; line-height: 1.5;
}
.post-body code { font-family: ui-monospace, 'Cascadia Code', Menlo, monospace; }
.post-body p code, .post-body li code {
  background: var(--straw); padding: 0.1em 0.35em; border-radius: 3px; font-size: 0.88em;
}
.post-body h2, .post-body h3 { font-weight: 400; margin-top: 2rem; }
.post-body hr { border: 0; border-top: 1px solid var(--line); margin: 2.25rem 0; }
a.more {
  font-family: system-ui, -apple-system, sans-serif; font-size: 0.82rem;
  letter-spacing: 0.05em; text-transform: uppercase;
  color: var(--moss-d); text-decoration: none;
}
a.more:hover { text-decoration: underline; }
.pagination {
  display: flex; justify-content: space-between; margin-top: 3rem;
  font-family: system-ui, -apple-system, sans-serif; font-size: 0.85rem;
}
.pagination a { color: var(--moss-d); text-decoration: none; }
.post-nav { font-family: system-ui, -apple-system, sans-serif; font-size: 0.9rem; border-top-color: var(--line); }
.post-nav a { color: var(--ink); }
.post-nav a:hover { color: var(--moss-d); }
.post-nav small { color: var(--quiet); opacity: 1; font-size: 0.72rem; }
footer.site {
  border-top: 1px solid var(--line); padding: 1.4rem 0 3rem;
  font-family: system-ui, -apple-system, sans-serif;
  font-size: 0.78rem; color: var(--quiet);
}
footer.site a { color: var(--quiet); }
@media (max-width: 480px) { html { font-size: 16px; } .masthead { font-size: 2.1rem; } }
</style>
</head>
<body>
<div class="wrap">
  <header class="site">
    <p class="masthead"><a href="{{home_url}}">{{brand}}</a></p>
    <p class="tagline">{{tagline}}</p>
    <nav class="menu">{{menu}}</nav>
  </header>
  <main>
{{content}}
  </main>
  <footer class="site">
    &copy; {{year}} {{site_title}} &middot; <a href="{{rss_url}}">RSS</a> &middot; Powered by {{generator}}
  </footer>
</div>
</body>
</html>
HTML;
}

/* ----------------------------------------------------------- public views */

/* The article list: on the homepage when it shows "Latest articles", or on
   the page that has "Show the article list" ticked (its text goes above). */
/* Which side article-list thumbnails sit on: "left", "right", or "" for none. */
function list_thumb_side(): string
{
    $v = setting('list_thumbs', 'none');
    return in_array($v, ['left', 'right'], true) ? $v : '';
}

function view_article_list(?array $page = null, bool $asHome = false): never
{
    $routeBase = $page && !$asHome ? $page['slug'] : '';
    $perPage = max(1, (int)setting('posts_per_page', '5'));
    $pg = max(1, (int)($_GET['pg'] ?? 1));
    $offset = ($pg - 1) * $perPage;

    $total = (int)db()->query('SELECT COUNT(*) c FROM posts WHERE type = "article" AND published = 1')
                      ->fetch()['c'];
    $st = db()->prepare('SELECT * FROM posts WHERE type = "article" AND published = 1
                         ORDER BY pinned DESC, created DESC LIMIT ? OFFSET ?');
    $st->bindValue(1, $perPage, PDO::PARAM_INT);
    $st->bindValue(2, $offset, PDO::PARAM_INT);
    $st->execute();
    $posts = $st->fetchAll();

    $listTitle = $asHome || !$page ? '' : $page['title'];
    $listSeo = ['route' => $routeBase, 'pg' => $pg];
    $seoTitle = $page ? trim((string)($page['seo_title'] ?? '')) : '';
    if ($seoTitle !== '' || $asHome || !$page) {
        $listSeo['title'] = ($seoTitle !== '' ? $seoTitle : home_search_title()) . ($pg > 1 ? ' · Page ' . $pg : '');
    } elseif ($pg > 1) {
        $listTitle .= ' · Page ' . $pg;
    }
    if ($page) {
        $listSeo['description'] = trim((string)($page['description'] ?? '')) ?: ($page['body'] !== '' ? excerpt($page['body'], 158) : '');
        $listSeo['noindex'] = (int)($page['noindex'] ?? 0) === 1;
        $listSeo['image'] = trim((string)($page['share_image'] ?? ''));
    }

    // The page's own heading and text, above the list (first page only).
    // A list page with no text keeps the small list heading it always had.
    $intro = '';
    $listH1 = '<h1 class="list-title">' . e($page ? $page['title'] : setting('site_title', 'Wren')) . '</h1>';
    if ($page && trim($page['body']) !== '') {
        $intro = $pg === 1
            ? '<article class="list-intro">'
              . ((int)($page['show_title'] ?? 1) ? '<h1 class="post-title">' . e($page['title']) . '</h1>' : '')
              . '<div class="post-body">' . markdown($page['body']) . '</div></article>'
            : '';
        $listH1 = $pg === 1 ? '' : $listH1;
    } elseif ($page && !(int)($page['show_title'] ?? 1)) {
        $listH1 = '';
    }

    if (!$posts && $pg === 1 && $page) {
        render($listTitle, ($listH1 . $intro) . '<p class="no-articles">No articles yet.</p>', $routeBase, $listSeo);
    }
    if (!$posts && $pg === 1) {
        $content = '<article><h1 class="post-title">Nothing here yet</h1>'
                 . '<div class="post-body"><p>This site runs on Wren. '
                 . '<a href="' . e(url('admin')) . '">Sign in</a> to write your first article.</p></div></article>';
        render($listTitle, $content, $routeBase, $listSeo);
    }

    // One H1 for the list itself; each article in it is an H2.
    $out = [$listH1 . $intro];
    $thumbSide = list_thumb_side();
    foreach ($posts as $p) {
        $link = e(url($p['slug']));
        // A summary (Markdown, so it may hold a picture) if there is one,
        // otherwise the automatic plain-text excerpt as before.
        $summary = trim((string)($p['summary'] ?? ''));
        $summaryHtml = $summary !== '' ? markdown($summary) : '';
        // A thumbnail beside the summary, unless the summary has its own picture.
        $thumb = '';
        if ($thumbSide !== '' && !str_contains($summaryHtml, '<img')) {
            $src = article_thumb($p);
            if ($src !== '') {
                // The title already links to the article, so the picture is
                // decorative: no alt text, and kept out of the tab order.
                $thumb = '<a class="post-thumb" href="' . $link . '" tabindex="-1" aria-hidden="true">'
                       . '<img src="' . e($src) . '" alt="" loading="lazy" decoding="async"></a>';
            }
        }
        $classes = array_filter([(int)($p['pinned'] ?? 0) ? 'pinned' : '',
                                 $thumb !== '' ? 'has-thumb thumb-' . $thumbSide : '']);
        $out[] = '<article' . ($classes ? ' class="' . implode(' ', $classes) . '"' : '') . '>'
               . '<h2 class="post-title"><a href="' . $link . '">' . e($p['title']) . '</a></h2>'
               . post_meta_html($p)
               . $thumb
               . '<div class="post-body">' . ($summaryHtml !== '' ? $summaryHtml : '<p>' . e(excerpt($p['body'])) . '</p>') . '</div>'
               . '<a class="more" href="' . $link . '">Read on &rarr;</a>'
               . '</article>';
    }

    $nav = '';
    $pages = (int)ceil($total / $perPage);
    if ($pages > 1) {
        $mk = function (int $n, string $label) use ($routeBase) {
            $base = $routeBase === '' ? url() : url($routeBase);
            $u = $n === 1 ? $base : $base . (str_contains($base, '?') ? '&' : '?') . 'pg=' . $n;
            return '<a href="' . e($u) . '">' . $label . '</a>';
        };
        $nav = '<div class="pagination">'
             . '<span>' . ($pg > 1 ? $mk($pg - 1, '&larr; Newer') : '') . '</span>'
             . '<span>' . ($pg < $pages ? $mk($pg + 1, 'Older &rarr;') : '') . '</span>'
             . '</div>';
    }

    render($listTitle, implode("\n", $out) . $nav, $routeBase, $listSeo);
}

function comments_enabled(array $post): bool
{
    return in_array($post['type'], ['article', 'page'], true)
        && setting('comments', '1') === '1'
        && (int)($post['allow_comments'] ?? 1) === 1;
}

function handle_comment_post(array $post): void
{
    if (!comments_enabled($post) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }
    csrf_check();
    if (trim((string)($_POST['website'] ?? '')) !== '') {
        redirect(url($post['slug']) . '#comments'); // honeypot caught a bot; discard silently
    }
    $last = (int)($_SESSION['wren_last_comment'] ?? 0);
    if (time() - $last < 30) {
        flash('You are commenting a little fast — wait half a minute and try again.');
        redirect(url($post['slug']) . '#comments');
    }
    $author = trim((string)($_POST['author'] ?? ''));
    $body = trim((string)($_POST['comment'] ?? ''));
    if ($author === '' || $body === '' || strlen($author) > 200 || strlen($body) > 12000) {
        flash('A name (up to 80 characters) and a comment (up to 4000) are both needed.');
        redirect(url($post['slug']) . '#comments');
    }
    $st = db()->prepare('INSERT INTO comments (post_id, author, body, approved, created, ip)
                         VALUES (?, ?, ?, 0, ?, ?)');
    $st->execute([$post['id'], $author, $body, now(), $_SERVER['REMOTE_ADDR'] ?? '']);
    $_SESSION['wren_last_comment'] = time();
    flash('Thanks — your comment is awaiting moderation and will appear once approved.');
    redirect(url($post['slug']) . '#comments');
}

function comments_html(array $post): string
{
    if (!comments_enabled($post)) {
        return '';
    }
    $st = db()->prepare('SELECT author, body, created FROM comments
                         WHERE post_id = ? AND approved = 1 ORDER BY created');
    $st->execute([$post['id']]);
    $rows = $st->fetchAll();

    $items = '';
    foreach ($rows as $c) {
        $items .= '<div class="comment"><p class="post-meta">' . e($c['author']) . ' &middot; '
                . e(gmdate('j F Y', strtotime($c['created']))) . '</p>'
                . '<p>' . nl2br(e($c['body'])) . '</p></div>';
    }
    $count = count($rows);
    $notice = ($f = flash()) ? '<p class="comment-notice">' . e($f) . '</p>' : '';

    return '
<style>
.comments { margin-top: 2.5rem; border-top: 1px solid var(--line, #ddd); padding-top: 1.5rem; }
.comments h2 { font-size: 1.15em; }
.comment { border-bottom: 1px solid var(--line, #eee); padding: 0.75rem 0; }
.comment p { margin: 0.25rem 0; }
.comment-form label { display: block; margin-top: 0.8rem; font-size: 0.9em; }
.comment-form input[type=text], .comment-form textarea {
  width: 100%; box-sizing: border-box; padding: 0.5rem 0.6rem; font: inherit;
  border: 1px solid var(--line, #ccc); border-radius: 5px; }
.comment-form textarea { min-height: 7rem; }
.comment-form button { margin-top: 0.8rem; font: inherit; font-weight: 700; cursor: pointer;
  padding: 0.55rem 1.2rem; border: 0; border-radius: 6px;
  background: var(--orange, var(--moss, #444)); color: #fff; }
.comment-notice { border-left: 3px solid var(--orange, var(--moss, #888));
  background: var(--paper, var(--straw, #f5f5f5)); padding: 0.6rem 0.9rem; }
.hp-field { display: none; }
</style>
<section class="comments" id="comments">
<h2>' . ($count ? $count . ' comment' . ($count === 1 ? '' : 's') : 'Comments') . '</h2>
' . $items . $notice . '
<form class="comment-form" method="post" action="' . e(url($post['slug'])) . '#comments">
' . csrf_field() . '
<div class="hp-field" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
<label>Name <input type="text" name="author" maxlength="80" required></label>
<label>Comment <textarea name="comment" maxlength="4000" required></textarea></label>
<button>Post comment</button>
</form>
</section>';
}

/* Links to the next older and next newer article, by date. Articles hidden
   from search engines are left out, so they're only reached by their link. */
function post_nav_html(array $post): string
{
    $find = function (string $dir) use ($post): ?array {
        $older = $dir === 'older';
        $st = db()->prepare('SELECT slug, title FROM posts WHERE type = "article" AND published = 1 AND noindex = 0
            AND id != ? AND (created ' . ($older ? '<' : '>') . ' ? OR (created = ? AND id ' . ($older ? '<' : '>') . ' ?))
            ORDER BY created ' . ($older ? 'DESC' : 'ASC') . ', id ' . ($older ? 'DESC' : 'ASC') . ' LIMIT 1');
        $st->execute([$post['id'], $post['created'], $post['created'], $post['id']]);
        return $st->fetch() ?: null;
    };
    $older = $find('older');
    $newer = $find('newer');
    if (!$older && !$newer) {
        return '';
    }
    $link = fn(array $p, string $cls, string $rel, string $label) =>
        '<a class="' . $cls . '" rel="' . $rel . '" href="' . e(url($p['slug'])) . '"><small>' . $label . '</small> '
        . e($p['title']) . '</a>';
    return '<nav class="post-nav" aria-label="More articles">'
        . ($older ? $link($older, 'prev', 'prev', '&larr; Older') : '')
        . ($newer ? $link($newer, 'next', 'next', 'Newer &rarr;') : '')
        . '</nav>';
}

function view_post(array $post, bool $asHome = false): never
{
    if ($post['type'] === 'page' && (int)($post['lists_articles'] ?? 0)) {
        view_article_list($post, $asHome);
    }
    $meta = $post['type'] === 'article' ? post_meta_html($post) : '';
    $h1 = ($post['show_title'] ?? 1)
        ? '<h1 class="post-title">' . e($post['title']) . '</h1>'
        : '';
    $bodyHtml = markdown($post['body']);
    $content = '<article>'
             . $h1
             . $meta
             . '<div class="post-body">' . $bodyHtml . '</div>'
             . ($post['type'] === 'article' ? post_nav_html($post) : '')
             . comments_html($post)
             . '</article>';
    // Share image: the Share image field, else the first image in the body
    // (with its alt text, also used when it's the same picture as the field's).
    $first = first_image($bodyHtml);
    $share = trim((string)($post['share_image'] ?? ''));
    $image = $share !== '' ? $share : ($first['src'] ?? '');
    $imageAlt = $first && ($share === '' || $first['src'] === $share) ? $first['alt'] : '';
    $seoTitle = trim((string)($post['seo_title'] ?? ''));
    $seo = [
        'title'       => $seoTitle !== '' ? $seoTitle : ($asHome ? home_search_title() : ''),
        'description' => trim($post['description'] ?? '') ?: excerpt($post['body'], 158),
        'route'       => $asHome ? '' : $post['slug'],
        'type'        => $post['type'] === 'article' ? 'article' : 'website',
        'noindex'     => (int)($post['noindex'] ?? 0) === 1,
        'image'       => $image,
        'image_alt'   => $imageAlt,
    ];
    if ($post['type'] === 'article') {
        $seo['article'] = [
            'headline' => $seoTitle !== '' ? $seoTitle : $post['title'],
            'created'  => $post['created'],
            'updated'  => $post['updated'],
            'author'   => article_author($post),
        ];
    }
    render($asHome ? '' : $post['title'], $content, $asHome ? '' : $post['slug'], $seo);
}

function view_404(): never
{
    http_response_code(404);
    $content = '<article><h1 class="post-title">Not found</h1>'
             . '<div class="post-body"><p>No page lives at this address. '
             . 'Try the <a href="' . e(url()) . '">home page</a>.</p></div></article>';
    render('Not found', $content);
}

function view_rss(): never
{
    $st = db()->query('SELECT * FROM posts WHERE type = "article" AND published = 1
                       ORDER BY created DESC LIMIT 10');

    header('Content-Type: application/rss+xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<rss version="2.0"><channel>';
    echo '<title>' . e(setting('site_title', 'Wren')) . '</title>';
    echo '<link>' . e(abs_url()) . '</link>';
    echo '<description>' . e(setting('tagline')) . '</description>';
    echo '<generator>Wren ' . WREN_VERSION . '</generator>';
    foreach ($st as $p) {
        echo '<item>';
        echo '<title>' . e($p['title']) . '</title>';
        echo '<link>' . e(abs_url($p['slug'])) . '</link>';
        echo '<guid>' . e(abs_url($p['slug'])) . '</guid>';
        echo '<pubDate>' . gmdate(DATE_RSS, strtotime($p['created'])) . '</pubDate>';
        echo '<description>' . e(excerpt(trim((string)$p['summary']) !== '' ? $p['summary'] : $p['body'], 500)) . '</description>';
        echo '</item>';
    }
    echo '</channel></rss>';
    exit;
}

function view_sitemap(): never
{
    header('Content-Type: application/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    $homePage = setting('home_page');
    $hp = $homePage !== '' ? post_by_slug($homePage) : null;
    if (!$hp || !(int)$hp['noindex']) {
        echo '<url><loc>' . e(abs_url()) . '</loc></url>' . "\n";
    }
    $st = db()->query('SELECT slug, updated FROM posts WHERE published = 1 AND noindex = 0
                       AND type IN ("article", "page") ORDER BY type, created');
    foreach ($st as $p) {
        if ($p['slug'] === $homePage) {
            continue; // it lives at /
        }
        echo '<url><loc>' . e(abs_url($p['slug'])) . '</loc><lastmod>'
           . gmdate('Y-m-d', strtotime($p['updated'])) . '</lastmod></url>' . "\n";
    }
    echo '</urlset>';
    exit;
}

/* ------------------------------------------------------------- first run  */

function needs_setup(): bool
{
    return (int)db()->query('SELECT COUNT(*) c FROM users')->fetch()['c'] === 0;
}

function view_setup(): never
{
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $site = trim((string)($_POST['site_title'] ?? ''));
        $user = trim((string)($_POST['username'] ?? ''));
        $pass = (string)($_POST['password'] ?? '');
        if ($site === '' || $user === '' || strlen($pass) < 8) {
            $err = 'Every field is required, and the password needs at least 8 characters.';
        } else {
            $st = db()->prepare('INSERT INTO users (username, password, created) VALUES (?, ?, ?)');
            $st->execute([$user, password_hash($pass, PASSWORD_DEFAULT), now()]);
            set_setting('site_title', $site);
            set_setting('tagline', trim((string)($_POST['tagline'] ?? '')));
            set_setting('posts_per_page', '5');
            set_setting('list_thumbs', 'right');
            set_setting('pretty_urls', '0');
            $st = db()->prepare('INSERT INTO posts (type, slug, title, body, published, created, updated)
                                 VALUES ("article", "hello-world", "Hello, world", ?, 1, ?, ?)');
            $st->execute(["Welcome to **" . $site . "** — a brand-new site running on Wren.\n\nThis is your first article. Sign in to the [admin area](" . url('admin') . ") to edit or delete it, write something of your own, and add pages to the menu.", now(), now()]);
            $_SESSION['wren_user'] = $user;
            session_regenerate_id(true);
            if (pack_list()) {
                flash('Your site is live. Start from a ready-made design, or skip this and write your own.');
                redirect(url('admin/packs'));
            }
            flash('Welcome to Wren. Your site is live.');
            redirect(url('admin'));
        }
    }
    admin_shell('Set up your site', '
      <h1>A new nest</h1>
      <p class="lede">Wren needs a minute of your time, then stays out of your way.</p>
      ' . ($err ? '<p class="err">' . e($err) . '</p>' : '') . '
      <form method="post">
        ' . csrf_field() . '
        <label>Site title <input name="site_title" required value="' . e((string)($_POST['site_title'] ?? '')) . '"></label>
        <label>Tagline <span class="hint">(optional)</span> <input name="tagline" value="' . e((string)($_POST['tagline'] ?? '')) . '"></label>
        <label>Admin username <input name="username" autocomplete="username" required value="' . e((string)($_POST['username'] ?? '')) . '"></label>
        <label>Admin password <span class="hint">(8+ characters)</span> <input type="password" autocomplete="new-password" name="password" required></label>
        <button>Create site</button>
      </form>', false);
}

/* ------------------------------------------------------------ admin views */

function admin_shell(string $title, string $body, bool $nav = true): never
{
    $menu = '';
    if ($nav) {
        $menu = '<nav>
            <a href="' . e(url('admin')) . '">Articles</a>
            <a href="' . e(url('admin/pages')) . '">Pages</a>
            <a href="' . e(url('admin/links')) . '">Links</a>
            <a href="' . e(url('admin/media')) . '">Media</a>
            <a href="' . e(url('admin/comments')) . '">Comments' . admin_pending_badge() . '</a>
            <a href="' . e(url('admin/settings')) . '">Settings</a>
            <span class="grow"></span>
            <a href="' . e(url()) . '">View site</a>
            <a href="' . e(url('admin/logout')) . '">Sign out</a>
        </nav>';
    }
    $f = flash();
    $flashHtml = $f ? '<p class="flash">' . e($f) . '</p>' : '';
    if ($nav && !($ls = theme_licence_state())['ok']) {
        $flashHtml = '<p class="err">Your theme isn\'t licensed for this website: ' . e($ls['why'])
            . ' <a href="' . e(url('admin/settings')) . '#licence">Sort it out in Settings</a>.</p>' . $flashHtml;
    }
    if ($nav && site_url_moved()) {
        $flashHtml = site_url_moved_notice() . $flashHtml;
    }
    if ($nav && ($up = update_available())) {
        $flashHtml = '<p class="update">Wren ' . e($up['version']) . ' is available &mdash; you have '
            . WREN_VERSION . '. <a href="' . e($up['url']) . '" target="_blank" rel="noopener">Download it from GitHub</a>,
            then replace index.php as usual.</p>' . $flashHtml;
    }
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>' . e($title) . ' · Wren</title>
<style>
:root { --paper:#FBFAF6; --ink:#262219; --quiet:#7C7669; --moss:#55613B; --moss-d:#414B2C;
        --straw:#EDE9DD; --line:#E2DDCF; --red:#8C3B2E; }
* { box-sizing:border-box; }
body { margin:0; background:var(--paper); color:var(--ink);
       font-family: system-ui, -apple-system, "Segoe UI", sans-serif; font-size:15px; line-height:1.55; }
.shell { max-width: 46rem; margin: 0 auto; padding: 1.5rem 1.25rem 4rem; }
.brand { font-family: Georgia, serif; font-size: 1.3rem; margin: 0 0 1rem; }
.brand::after { content:"."; color: var(--moss); }
nav { display:flex; gap:1.1rem; align-items:center; border-top:1px solid var(--line);
      border-bottom:1px solid var(--line); padding:0.6rem 0; margin-bottom:1.75rem;
      font-size:0.82rem; letter-spacing:0.05em; text-transform:uppercase; }
nav a { color:var(--quiet); text-decoration:none; }
nav a:hover { color:var(--moss-d); }
nav .grow { flex:1; }
h1 { font-family: Georgia, serif; font-weight:400; font-size:1.6rem; margin:0 0 0.4rem; }
.lede { color: var(--quiet); margin-top:0; }
table { width:100%; border-collapse:collapse; margin-top:1rem; }
th { text-align:left; font-size:0.75rem; letter-spacing:0.06em; text-transform:uppercase;
     color:var(--quiet); font-weight:600; padding:0.4rem 0.5rem; border-bottom:1px solid var(--line); }
td { padding:0.55rem 0.5rem; border-bottom:1px solid var(--line); vertical-align:middle; }
td.actions { text-align:right; white-space:nowrap; }
a { color: var(--moss-d); }
.draft { color:var(--quiet); font-size:0.78rem; border:1px solid var(--line);
         padding:0.05rem 0.4rem; border-radius:3px; margin-left:0.4rem; }
form label { display:block; margin:0.9rem 0 0; font-weight:600; font-size:0.85rem; }
form .hint { font-weight:400; color:var(--quiet); }
input[type=text], input[type=password], input[type=number], input:not([type]), textarea, select {
  width:100%; margin-top:0.25rem; padding:0.55rem 0.65rem; font:inherit;
  border:1px solid var(--line); border-radius:4px; background:#fff; color:var(--ink); }
textarea { min-height: 22rem; font-family: ui-monospace, Menlo, monospace; font-size:0.88rem; line-height:1.6; }
.md-field { margin-top:0.9rem; }
.md-field > label { margin-top:0; }
.md-bar { display:flex; flex-wrap:wrap; gap:0.25rem; align-items:center; margin-top:0.35rem;
          padding:0.3rem; background:var(--straw); border:1px solid var(--line); border-bottom:0; border-radius:4px 4px 0 0; }
.md-bar[hidden] { display:none; }
.md-bar button { margin:0; background:#fff; color:var(--ink); border:1px solid var(--line); font-weight:400;
                 font-size:0.8rem; padding:0.25rem 0.55rem; border-radius:3px; min-width:2rem; }
.md-bar button:hover { background:var(--paper); border-color:var(--moss); }
.md-bar button:disabled { opacity:0.4; cursor:default; }
.md-bar button.on { background:var(--moss); color:#fff; border-color:var(--moss); }
.md-bar .grow { flex:1; }
.md-bar + textarea { margin-top:0; border-radius:0 0 4px 4px; }
.md-preview { display:block; width:100%; border:1px solid var(--line); border-radius:0 0 4px 4px; background:#fff; }
.md-preview[hidden] { display:none; }
.md-pick { display:flex; flex-wrap:wrap; gap:0.4rem; align-items:center; padding:0.5rem; background:#fff;
           border:1px solid var(--line); border-bottom:0; max-height:14rem; overflow:auto; }
.md-pick button { margin:0; padding:0; background:var(--straw); border:2px solid transparent; border-radius:4px; width:84px; height:64px; }
.md-pick button:hover { border-color:var(--moss); background:var(--straw); }
.md-pick img { width:100%; height:100%; object-fit:cover; border-radius:2px; }
.md-pick a { font-size:0.8rem; margin-left:0.4rem; }
input:focus, textarea:focus, select:focus { outline:2px solid var(--moss); outline-offset:1px; border-color:var(--moss); }
button { margin-top:1.2rem; background:var(--moss); color:#fff; border:0; font:inherit; font-weight:600;
         padding:0.6rem 1.3rem; border-radius:4px; cursor:pointer; }
button:hover { background:var(--moss-d); }
button.danger { background:transparent; color:var(--red); padding:0.2rem 0.4rem; font-weight:400; font-size:0.85rem; }
.row { display:flex; gap:1rem; } .row > * { flex:1; }
.check { display:flex; gap:0.5rem; align-items:center; font-weight:400; margin-top:0.9rem; }
.check input { width:auto; margin:0; }
.flash { background:var(--straw); border-left:3px solid var(--moss); padding:0.6rem 0.9rem; }
.update { background:#fff; border:1px solid var(--moss); border-left-width:3px;
          padding:0.6rem 0.9rem; }
.err { background:#F6E7E4; border-left:3px solid var(--red); padding:0.6rem 0.9rem; }
.topline { display:flex; align-items:baseline; justify-content:space-between; }
.btn-link { display:inline-block; background:var(--moss); color:#fff; text-decoration:none;
            padding:0.45rem 1rem; border-radius:4px; font-size:0.85rem; font-weight:600; }
.btn-link:hover { background:var(--moss-d); }
.muted { color:var(--quiet); font-size:0.82rem; }
.upform { display:flex; gap:0.8rem; align-items:center; flex-wrap:wrap; margin:1rem 0 1.6rem;
          padding:0.9rem; background:var(--straw); border-radius:8px; }
.upform button { margin-top:0; }
.upform input[type=file] { width:auto; background:transparent; border:0; padding:0.2rem 0; }
.mgrid { display:grid; grid-template-columns:repeat(auto-fill, minmax(230px,1fr)); gap:1rem; }
.mitem { border:1px solid var(--line); border-radius:8px; background:#fff; overflow:hidden; }
.mitem img { width:100%; height:140px; object-fit:cover; display:block; background:var(--straw); }
.mmeta { padding:0.6rem 0.7rem; font-size:0.8rem; }
.mmeta b { display:block; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-size:0.8rem; }
.mmeta input { font-family:ui-monospace,Menlo,monospace; font-size:0.72rem; margin-top:0.4rem; cursor:pointer; }
.mmeta form { display:inline; }
.mmeta .danger { margin-top:0.2rem; padding-left:0; }
.badge { background:var(--moss); color:#fff; border-radius:9px; padding:0 0.45rem;
         font-size:0.7rem; font-weight:700; }
button.approve { background:transparent; color:var(--moss-d); border:1px solid var(--moss);
                 margin-top:0; padding:0.2rem 0.6rem; font-weight:600; font-size:0.85rem; }
button.approve:hover { background:var(--moss); color:#fff; }
.cbody { margin-top:0.35rem; font-size:0.88rem; }
.codes { display:flex; flex-wrap:wrap; gap:0.5rem; margin:0.9rem 0; }
.codes span { font-family:ui-monospace,Menlo,monospace; font-size:0.95rem; letter-spacing:0.05em;
              background:var(--straw); border:1px solid var(--line); border-radius:5px;
              padding:0.35rem 0.7rem; }
</style></head><body><div class="shell">
<p class="brand">Wren</p>' . $menu . $flashHtml . $body . '</div></body></html>';
    exit;
}

function view_login(): never
{
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $fails = (int)($_SESSION['wren_fails'] ?? 0);
        if ($fails > 2) {
            sleep(min($fails, 8)); // slow brute force to a crawl
        }
        $st = db()->prepare('SELECT * FROM users WHERE username = ?');
        $st->execute([trim((string)($_POST['username'] ?? ''))]);
        $u = $st->fetch();
        if ($u && password_verify((string)($_POST['password'] ?? ''), $u['password'])) {
            unset($_SESSION['wren_fails']);
            if (password_needs_rehash($u['password'], PASSWORD_DEFAULT)) {
                db()->prepare('UPDATE users SET password = ? WHERE id = ?')
                    ->execute([password_hash((string)$_POST['password'], PASSWORD_DEFAULT), $u['id']]);
            }
            if (($u['totp_secret'] ?? '') !== '') {
                session_regenerate_id(true);
                $_SESSION['wren_2fa_pending'] = $u['id'];   // not signed in yet
                redirect(url('admin/verify'));
            }
            $_SESSION['wren_user'] = $u['username'];
            session_regenerate_id(true);
            redirect(url('admin'));
        }
        $_SESSION['wren_fails'] = $fails + 1;
        $err = 'That username and password don\'t match.';
    }
    admin_shell('Sign in', '
      <h1>Sign in</h1>
      ' . ($err ? '<p class="err">' . e($err) . '</p>' : '') . '
      <form method="post">
        ' . csrf_field() . '
        <label>Username <input name="username" autocomplete="username" required></label>
        <label>Password <input type="password" name="password" autocomplete="current-password" required></label>
        <button>Sign in</button>
      </form>', false);
}

function view_2fa_verify(): never
{
    $id = (int)($_SESSION['wren_2fa_pending'] ?? 0);
    if (!$id) {
        redirect(url('admin/login'));
    }
    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$id]);
    $u = $st->fetch();
    if (!$u) {
        unset($_SESSION['wren_2fa_pending']);
        redirect(url('admin/login'));
    }
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $fails = (int)($_SESSION['wren_2fa_fails'] ?? 0);
        if ($fails > 2) {
            sleep(min($fails, 8));
        }
        $entered = trim((string)($_POST['code'] ?? ''));
        $step = totp_verify($u['totp_secret'], $entered, (int)$u['totp_last']);
        if ($step) {
            db()->prepare('UPDATE users SET totp_last = ? WHERE id = ?')->execute([$step, $u['id']]);
        }
        if ($step || recovery_use($u, $entered)) {
            unset($_SESSION['wren_2fa_pending'], $_SESSION['wren_2fa_fails']);
            $_SESSION['wren_user'] = $u['username'];
            session_regenerate_id(true);
            redirect(url('admin'));
        }
        $_SESSION['wren_2fa_fails'] = $fails + 1;
        $err = 'That code was not right. Codes change every 30 seconds — try the current one.';
    }
    admin_shell('Two-factor code', '
      <h1>Enter your code</h1>
      <p class="lede">Open your authenticator app and type the six-digit code for this site.</p>
      ' . ($err ? '<p class="err">' . e($err) . '</p>' : '') . '
      <form method="post">
        ' . csrf_field() . '
        <label>Six-digit code <span class="hint">(or one of your recovery codes)</span>
          <input name="code" autocomplete="one-time-code" inputmode="text"
                 autofocus required></label>
        <button>Verify</button>
      </form>
      <p class="muted" style="margin-top:1.5rem"><a href="' . e(url('admin/logout')) . '">Cancel and start again</a></p>', false);
}

function view_admin_list(string $type): never
{
    $st = db()->prepare('SELECT * FROM posts WHERE type = ? ORDER BY
                         CASE WHEN type = "page" THEN position ELSE 0 END, created DESC');
    $st->execute([$type]);
    $rows = '';
    foreach ($st as $p) {
        $badge = $p['published'] ? '' : ($p['publish_at'] !== ''
            ? '<span class="draft">Scheduled &middot; ' . e(schedule_label($p['publish_at'])) . '</span>'
            : '<span class="draft">draft</span>');
        if ((int)$p['noindex']) {
            $badge .= '<span class="draft">hidden from search</span>';
        }
        if ((int)($p['lists_articles'] ?? 0)) {
            $badge .= '<span class="draft">article list</span>';
        }
        if ((int)($p['pinned'] ?? 0)) {
            $badge .= '<span class="draft">pinned</span>';
        }
        if ($p['type'] === 'page' && !(int)$p['in_menu']) {
            $badge .= '<span class="draft">not in menu</span>';
        }
        $rows .= '<tr>
            <td><a href="' . e(url('admin/edit/' . $p['id'])) . '">' . e($p['title']) . '</a>' . $badge . '</td>
            <td class="muted">' . e(gmdate('j M Y', strtotime($p['created']))) . '</td>
            <td class="actions">
              <a href="' . e($p['type'] === 'link' ? (trim($p['body']) ?: url()) : url($p['slug'])) . '">View</a> &nbsp;
              <form method="post" action="' . e(url('admin/delete')) . '" style="display:inline"
                    onsubmit="return confirm(\'Delete &quot;' . e($p['title']) . '&quot;? This cannot be undone.\')">
                ' . csrf_field() . '
                <input type="hidden" name="id" value="' . (int)$p['id'] . '">
                <button class="danger">Delete</button>
              </form>
            </td></tr>';
    }
    if ($rows === '') {
        $rows = '<tr><td colspan="3" class="muted">Nothing here yet — write the first one.</td></tr>';
    }
    $label = ['page' => 'Pages', 'link' => 'Menu links'][$type] ?? 'Articles';
    $one = in_array($type, ['page', 'link'], true) ? $type : 'article';
    admin_shell($label, '
      <div class="topline">
        <h1>' . $label . '</h1>
        <a class="btn-link" href="' . e(url('admin/new/' . $one)) . '">New ' . $one . '</a>
      </div>
      <table>
        <tr><th>Title</th><th>Created</th><th></th></tr>' . $rows . '
      </table>');
}

function parent_select(int $current, int $selfId): string
{
    $opts = '<option value="0">(top level)</option>';
    $st = db()->query('SELECT id, title FROM posts WHERE type IN ("page", "link") AND parent = 0
                       ORDER BY position, title');
    foreach ($st as $p) {
        if ((int)$p['id'] === $selfId) {
            continue;
        }
        $sel = $current === (int)$p['id'] ? ' selected' : '';
        $opts .= '<option value="' . (int)$p['id'] . '"' . $sel . '>' . e($p['title']) . '</option>';
    }
    return '<select name="parent">' . $opts . '</select>';
}

/* A Markdown box with a toolbar and a Preview tab. Without JavaScript it's
   the plain text box it always was. */
function md_field(string $name, string $label, string $hint, string $value, string $minHeight = '22rem'): string
{
    $id = 'md-' . $name;
    $b = fn(string $act, string $text, string $title) =>
        '<button type="button" data-md="' . $act . '" title="' . e($title) . '">' . $text . '</button>';
    return '<div class="md-field">
        <label for="' . $id . '">' . $label . ' <span class="hint">' . $hint . '</span></label>
        <div class="md-bar" hidden>'
          . $b('bold', '<b>B</b>', 'Bold (Ctrl/⌘+B)')
          . $b('italic', '<i>I</i>', 'Italic (Ctrl/⌘+I)')
          . $b('heading', 'H', 'Heading')
          . $b('link', 'Link', 'Link (Ctrl/⌘+K)')
          . $b('image', 'Image', 'Picture from Media')
          . $b('ul', '&bull; List', 'Bulleted list')
          . $b('ol', '1. List', 'Numbered list')
          . $b('quote', '&ldquo; Quote', 'Quote')
          . $b('code', '&lt;/&gt;', 'Code')
          . '<span class="grow"></span>
          <button type="button" data-tab="write" class="on">Write</button><button type="button" data-tab="preview">Preview</button>
        </div>
        <textarea id="' . $id . '" name="' . e($name) . '" style="min-height:' . e($minHeight) . '">' . e($value) . '</textarea>
        <iframe class="md-preview" title="Preview" sandbox="allow-popups allow-popups-to-escape-sandbox" hidden></iframe>
      </div>';
}

/* The editor's script: toolbar, image picker and preview. Plain JavaScript,
   no library. Every change goes through insertText so Ctrl/⌘+Z undoes it. */
function md_script(): string
{
    $media = [];
    foreach (media_list() as $f) {
        $media[] = ['n' => $f, 'u' => media_url($f)];
    }
    $cfg = json_encode(['preview' => url('admin/preview'), 'csrf' => csrf_token(), 'media' => $media,
                        'upload' => url('admin/media')], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    return <<<HTML
<script>
(function () {
  var C = $cfg;
  function put(ta, start, end, text, selA, selB) {
    ta.focus();
    ta.setSelectionRange(start, end);
    if (!document.execCommand || !document.execCommand('insertText', false, text)) {
      ta.setRangeText(text, start, end, 'end');
    }
    ta.setSelectionRange(start + selA, start + selB);
  }
  function wrap(ta, before, after, placeholder) {
    var a = ta.selectionStart, b = ta.selectionEnd, sel = ta.value.slice(a, b) || placeholder;
    put(ta, a, b, before + sel + after, before.length, before.length + sel.length);
  }
  function lines(ta, fn) {
    // From the start of the first selected line to the end of the last one.
    var v = ta.value, s = ta.selectionStart, e = ta.selectionEnd;
    if (e > s && v[e - 1] === '\\n') e--;
    var a = v.lastIndexOf('\\n', s - 1) + 1, b = v.indexOf('\\n', e);
    if (b < 0) b = v.length;
    var out = fn(v.slice(a, b).split('\\n')).join('\\n');
    put(ta, a, b, out, 0, out.length);
  }
  function prefix(ta, mark, numbered) {
    lines(ta, function (ls) {
      var re = numbered ? /^\\d+\\.\\s/ : new RegExp('^' + mark.replace(/[.*+?^\${}()|[\\]\\\\]/g, '\\\\$&'));
      var all = ls.every(function (l) { return l === '' || re.test(l); });
      return ls.map(function (l, i) {
        if (l === '' && ls.length > 1) return l;
        if (all) return l.replace(re, '');
        return (numbered ? (i + 1) + '. ' : mark) + l;
      });
    });
  }
  function act(ta, what, btn) {
    var sel = ta.value.slice(ta.selectionStart, ta.selectionEnd);
    if (what === 'bold') wrap(ta, '**', '**', 'bold text');
    else if (what === 'italic') wrap(ta, '*', '*', 'italic text');
    else if (what === 'heading') prefix(ta, '## ');
    else if (what === 'ul') prefix(ta, '- ');
    else if (what === 'ol') prefix(ta, '', true);
    else if (what === 'quote') prefix(ta, '> ');
    else if (what === 'code') {
      if (sel.indexOf('\\n') >= 0) wrap(ta, '```\\n', '\\n```', '');
      else wrap(ta, '`', '`', 'code');
    } else if (what === 'link') {
      var u = window.prompt('Link to which address? (https://… or /a-page)', 'https://');
      if (u && u !== 'https://') {
        var a = ta.selectionStart, b = ta.selectionEnd, t = sel || 'link text';
        put(ta, a, b, '[' + t + '](' + u + ')', 1, 1 + t.length);
      } else ta.focus();
    } else if (what === 'image') picker(ta, btn);
  }
  function picker(ta, btn) {
    var old = document.querySelector('.md-pick'); if (old) { old.remove(); return; }
    var box = document.createElement('div'); box.className = 'md-pick';
    if (!C.media.length) box.innerHTML = '<p class="muted">No pictures yet.</p>';
    C.media.forEach(function (m) {
      var b = document.createElement('button'); b.type = 'button'; b.title = m.n;
      var img = document.createElement('img'); img.src = m.u; img.alt = ''; img.loading = 'lazy'; b.appendChild(img);
      b.addEventListener('click', function () {
        var alt = m.n.replace(/\\.[a-z0-9]+$/i, '').replace(/[-_]+/g, ' ');
        var a = ta.selectionStart, e = ta.selectionEnd, md = '![' + alt + '](' + m.u + ')';
        var pre = a > 0 && ta.value[a - 1] !== '\\n' ? '\\n\\n' : '';
        put(ta, a, e, pre + md + '\\n', pre.length + 2, pre.length + 2 + alt.length);
        box.remove();
      });
      box.appendChild(b);
    });
    var up = document.createElement('a'); up.href = C.upload; up.target = '_blank'; up.textContent = 'Upload a new picture in Media →';
    box.appendChild(up);
    var bar = btn.closest('.md-bar');
    bar.parentNode.insertBefore(box, bar.nextSibling);
  }
  function preview(field, ta, frame) {
    var fd = new FormData(); fd.append('csrf', C.csrf); fd.append('text', ta.value);
    frame.srcdoc = '<p style="font:14px system-ui;color:#888">Loading preview…</p>';
    fetch(C.preview, {method: 'POST', body: fd, credentials: 'same-origin'})
      .then(function (r) { if (!r.ok) throw r.status; return r.text(); })
      .then(function (html) {
        frame.srcdoc = '<!doctype html><meta charset="utf-8"><base target="_blank"><style>'
          + 'body{font:17px/1.65 Georgia,serif;color:#262219;margin:0;padding:1rem 1.25rem}'
          + 'img{max-width:100%;height:auto}pre{background:#262219;color:#EDE9DD;padding:1rem;overflow-x:auto;border-radius:4px;font-size:.85rem}'
          + 'code{font-family:ui-monospace,Menlo,monospace}p code,li code{background:#EDE9DD;padding:.1em .35em;border-radius:3px}'
          + 'blockquote{margin:1.5rem 0;padding:.1rem 1.25rem;border-left:3px solid #55613B;background:#EDE9DD;font-style:italic}'
          + 'a{color:#414B2C}h1,h2,h3{font-weight:400}</style>' + (html || '<p style="color:#888">Nothing to preview yet.</p>');
      })
      .catch(function () { frame.srcdoc = '<p style="font:14px system-ui;color:#8C3B2E">The preview could not be loaded. Your text is safe; try again, or save.</p>'; });
  }
  document.querySelectorAll('.md-field').forEach(function (field) {
    var ta = field.querySelector('textarea'), bar = field.querySelector('.md-bar'), frame = field.querySelector('.md-preview');
    bar.hidden = false;
    bar.addEventListener('click', function (ev) {
      var btn = ev.target.closest('button'); if (!btn) return;
      if (btn.dataset.tab) {
        var show = btn.dataset.tab === 'preview';
        bar.querySelectorAll('[data-tab]').forEach(function (t) { t.classList.toggle('on', t === btn); });
        bar.querySelectorAll('[data-md]').forEach(function (t) { t.disabled = show; });
        frame.style.height = ta.offsetHeight + 'px';
        ta.hidden = show; frame.hidden = !show;
        var pk = field.querySelector('.md-pick'); if (pk) pk.remove();
        if (show) preview(field, ta, frame); else ta.focus();
        return;
      }
      act(ta, btn.dataset.md, btn);
    });
    ta.addEventListener('keydown', function (ev) {
      if (!(ev.ctrlKey || ev.metaKey) || ev.altKey) return;
      var k = ev.key.toLowerCase(), m = {b: 'bold', i: 'italic', k: 'link'}[k];
      if (m) { ev.preventDefault(); act(ta, m, bar.querySelector('[data-md="image"]')); }
    });
  });
  document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { var p = document.querySelector('.md-pick'); if (p) p.remove(); } });
})();
</script>
HTML;
}

/* The Preview tab: the text through Wren's own Markdown, nothing else. */
function admin_preview(): never
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit;
    }
    csrf_check();
    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo markdown((string)($_POST['text'] ?? ''));
    exit;
}

function view_admin_edit(?array $post, string $type): never
{
    $isNew = $post === null;
    if ($type === 'link') {
        admin_shell($isNew ? 'New menu link' : 'Edit menu link', '
      <h1>' . ($isNew ? 'New menu link' : 'Edit menu link') . '</h1>
      <p class="lede">A menu entry that points anywhere — another site, a file, a download — or nowhere, as a heading for a dropdown.</p>
      <form method="post" action="' . e(url('admin/save')) . '">
        ' . csrf_field() . '
        <input type="hidden" name="id" value="' . (int)($post['id'] ?? 0) . '">
        <input type="hidden" name="type" value="link">
        <label>Label <span class="hint">(what the menu shows)</span>
          <input name="title" required value="' . e($post['title'] ?? '') . '"></label>
        <label>URL <span class="hint">(leave blank to make a heading-only item other menu entries can sit under)</span>
          <input name="body" placeholder="https://…"
          value="' . e(trim($post['body'] ?? '')) . '"></label>
        <label>Menu position <span class="hint">(lower shows first)</span>
          <input type="number" name="position" value="' . (int)($post['position'] ?? 0) . '"></label>
        <label>Menu parent <span class="hint">(nest under another menu item)</span>
          ' . parent_select((int)($post['parent'] ?? 0), (int)($post['id'] ?? 0)) . '</label>
        <label class="check"><input type="checkbox" name="newtab" value="1" '
          . (($post['newtab'] ?? 0) ? 'checked' : '') . '> Open in a new tab</label>
        <label class="check"><input type="checkbox" name="published" value="1" '
          . (($post['published'] ?? 1) ? 'checked' : '') . '> Shown in menu</label>
        <button>' . ($isNew ? 'Create' : 'Save changes') . '</button>
      </form>');
    }
    $one = $type === 'page' ? 'page' : 'article';
    $posField = $type === 'page'
        ? '<label>Menu position <span class="hint">(lower shows first)</span>
             <input type="number" name="position" value="' . (int)($post['position'] ?? 0) . '"></label>
           <label>Menu parent <span class="hint">(nest this page under another menu item)</span>
             ' . parent_select((int)($post['parent'] ?? 0), (int)($post['id'] ?? 0)) . '</label>
           <label class="check"><input type="checkbox" name="show_title" value="1" '
             . (($post['show_title'] ?? 1) ? 'checked' : '') . '>
             Show title on the page <span class="hint">(untick for a homepage)</span></label>
           <label class="check"><input type="checkbox" name="in_menu" value="1" '
             . (($post['in_menu'] ?? 1) ? 'checked' : '') . '>
             Show in menu <span class="hint">(untick for pages such as Thanks or Privacy that are linked from elsewhere; they still work)</span></label>
           <label class="check"><input type="checkbox" name="lists_articles" value="1" '
             . (($post['lists_articles'] ?? 0) ? 'checked' : '') . '>
             Show the article list on this page <span class="hint">(the page\'s text appears above the list; only one page can do this)</span></label>'
        : '';
    $seoLen = mb_strlen((string)($post['seo_title'] ?? ''));
    $mediaOpts = '';
    foreach (media_list() as $f) {
        $mediaOpts .= '<option value="' . e(media_url($f)) . '">';
    }
    // Articles: the date (editable), pin to top and a summary for lists.
    $isArticle = $type === 'article';
    $dateVal = !$isNew && (int)$post['published'] ? utc_to_local($post['created'], 'Y-m-d\TH:i') : '';
    $articleFields = $isArticle
        ? '<label>Date <span class="hint">(' . e(site_tz()->getName()) . ' time: shown on the article and used to order lists; '
            . ($dateVal !== '' ? 'change it to move the article' : 'set when the article is published') . ')</span>
             <input type="datetime-local" name="created_at" value="' . e($dateVal) . '">
             <input type="hidden" name="created_orig" value="' . e($dateVal) . '">'
            . (!$isNew ? '<span class="hint">Last updated ' . e(utc_to_local($post['updated'], 'j M Y, H:i')) . '</span>' : '') . '</label>
           <label class="check"><input type="checkbox" name="pinned" value="1" '
             . (($post['pinned'] ?? 0) ? 'checked' : '') . '>
             Pin to top <span class="hint">(stays first in article lists, whatever its date)</span></label>
           ' . md_field('summary', 'Summary for lists', '(optional: shown in article lists instead of the automatic excerpt; Markdown, so it can include an image)', (string)($post['summary'] ?? ''), '6rem')
        : '';
    $authorField = $type === 'article'
        ? '<label>Author <span class="hint">(blank = ' . (setting('author_name') !== '' ? e(setting('author_name')) . ', from Settings' : 'none; set a default in Settings') . ')</span>
             <input name="author" value="' . e($post['author'] ?? '') . '"></label>'
        : '';
    $scheduleField = $type === 'article'
        ? '<label>Publish on <span class="hint">(' . e(site_tz()->getName()) . ' time)</span>
             <input type="datetime-local" name="publish_at" value="'
             . e(($post['publish_at'] ?? '') !== '' ? utc_to_local($post['publish_at'], 'Y-m-d\TH:i') : '') . '">
             <span class="hint">Leave blank to publish immediately when Published is ticked.</span></label>'
        : '';
    admin_shell($isNew ? "New $one" : 'Edit', '
      <h1>' . ($isNew ? "New $one" : 'Edit ' . $one) . '</h1>
      <form method="post" action="' . e(url('admin/save')) . '">
        ' . csrf_field() . '
        <input type="hidden" name="id" value="' . (int)($post['id'] ?? 0) . '">
        <input type="hidden" name="type" value="' . e($type) . '">
        <label>Title <input name="title" required value="' . e($post['title'] ?? '') . '"></label>
        <label>Slug <span class="hint">(leave blank to make one from the title)</span>
          <input name="slug" value="' . e($post['slug'] ?? '') . '"></label>
        ' . $posField . '
        <label>Search description <span class="hint">(for Google and social shares, ~155 characters; blank = automatic from the text)</span>
          <input name="description" maxlength="300" value="' . e($post['description'] ?? '') . '"></label>
        <label>Search title <span class="hint">(optional: the title in Google, used on its own instead of "Title · Site title"; aim for 50–60 characters)</span>
          <input name="seo_title" maxlength="120" value="' . e($post['seo_title'] ?? '') . '"
            oninput="this.nextElementSibling.textContent = this.value.length + \' characters\'">
          <span class="hint">' . $seoLen . ' characters</span></label>
        <label>Share image <span class="hint">(optional: the picture shown when this is shared on social media; blank = the first image in the text, then the site\'s share image)</span>
          <input name="share_image" list="wren-media" placeholder="pick from Media or paste an address" value="' . e($post['share_image'] ?? '') . '"></label>
        <datalist id="wren-media">' . $mediaOpts . '</datalist>
        ' . $authorField . '
        ' . $articleFields . '
        ' . md_field('body', 'Body', '(Markdown: use the buttons, or type **bold**, *italic*, ## headings, [links](url); pictures from <a href="' . e(url('admin/media')) . '">Media</a>)', (string)($post['body'] ?? '')) . '
        <label class="check"><input type="checkbox" name="published" value="1" '
          . (($post['published'] ?? 1) ? 'checked' : '') . '> Published</label>
        ' . $scheduleField . '
        <label class="check"><input type="checkbox" name="allow_comments" value="1" '
          . (($post['allow_comments'] ?? ($type === 'article' ? 1 : 0)) ? 'checked' : '') . '>
          Allow comments <span class="hint">(also requires comments to be on in Settings)</span></label>
        <label class="check"><input type="checkbox" name="noindex" value="1" '
          . (($post['noindex'] ?? 0) ? 'checked' : '') . '>
          Hide from search engines <span class="hint">(still visible to anyone with the link)</span></label>
        <button>' . ($isNew ? 'Create' : 'Save changes') . '</button>
      </form>' . md_script());
}

function admin_save(): never
{
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $type = in_array($_POST['type'] ?? '', ['page', 'link'], true) ? $_POST['type'] : 'article';
    $title = trim((string)($_POST['title'] ?? ''));
    $slug = slugify((string)($_POST['slug'] ?? '') !== '' ? (string)$_POST['slug'] : $title);
    $slug = unique_slug($slug, $id);
    $body = (string)($_POST['body'] ?? '');
    $published = isset($_POST['published']) ? 1 : 0;
    $position = (int)($_POST['position'] ?? 0);
    $showTitle = ($type === 'page' && !isset($_POST['show_title'])) ? 0 : 1;
    $description = trim((string)($_POST['description'] ?? ''));
    $allowComments = isset($_POST['allow_comments']) ? 1 : 0;
    $noindex = ($type !== 'link' && isset($_POST['noindex'])) ? 1 : 0;
    $seoTitle = $type === 'link' ? '' : mb_substr(trim((string)($_POST['seo_title'] ?? '')), 0, 120);
    $shareImage = $type === 'link' ? '' : trim((string)($_POST['share_image'] ?? ''));
    $author = $type === 'article' ? trim((string)($_POST['author'] ?? '')) : '';
    $inMenu = ($type === 'page' && !isset($_POST['in_menu'])) ? 0 : 1;
    $listsArticles = ($type === 'page' && isset($_POST['lists_articles'])) ? 1 : 0;
    $pinned = ($type === 'article' && isset($_POST['pinned'])) ? 1 : 0;
    $summary = $type === 'article' ? trim((string)($_POST['summary'] ?? '')) : '';
    $newtab = isset($_POST['newtab']) ? 1 : 0;
    $parent = (int)($_POST['parent'] ?? 0);
    if ($parent > 0) {
        $st = db()->prepare('SELECT id FROM posts WHERE id = ? AND type IN ("page", "link")
                             AND parent = 0 AND id != ?');
        $st->execute([$parent, $id]);
        if (!$st->fetch()) {
            $parent = 0; // parents must be existing top-level pages (one level deep)
        }
    }
    if ($type === 'link') {
        $body = trim($body);
        if ($body !== '' && !preg_match('#^(https?://|/)#i', $body)) {
            $body = 'https://' . $body; // bare domains become https
        }
    }

    if ($title === '') {
        flash('A title is required.');
        redirect(url($id ? 'admin/edit/' . $id : 'admin/new/' . $type));
    }
    // A share image is a plain web address: https://…, /path or a relative path.
    if ($shareImage !== '' && (preg_match('/[\s"\'<>]/', $shareImage)
        || (preg_match('/^[a-z][a-z0-9+.-]*:/i', $shareImage) && !preg_match('#^https?://#i', $shareImage)))) {
        flash('The Share image must be an image address, such as one from Media or starting with https:// — nothing was saved.');
        redirect(url($id ? 'admin/edit/' . $id : 'admin/new/' . $type));
    }
    // Articles only: a future "Publish on" schedules the post (published stays
    // 0 whatever the tick box says); now or past publishes straight away.
    $publishAt = '';
    $rawWhen = $type === 'article' ? trim((string)($_POST['publish_at'] ?? '')) : '';
    if ($rawWhen !== '') {
        $utc = local_to_utc($rawWhen);
        if ($utc === null) {
            flash('The "Publish on" date and time could not be read — pick it again, or leave it blank.');
            redirect(url($id ? 'admin/edit/' . $id : 'admin/new/' . $type));
        }
        if ($utc > now()) {
            $publishAt = $utc;
            $published = 0;
        } else {
            $published = 1;
        }
    }
    // A date typed into the editor wins over Wren's automatic dating.
    $setCreated = null;
    $rawDate = $type === 'article' ? trim((string)($_POST['created_at'] ?? '')) : '';
    if ($rawDate !== '' && $rawDate !== trim((string)($_POST['created_orig'] ?? ''))) {
        $setCreated = local_to_utc($rawDate);
        if ($setCreated === null) {
            flash('The date could not be read — pick it again.');
            redirect(url($id ? 'admin/edit/' . $id : 'admin/new/' . $type));
        }
        if ($setCreated > now()) {
            flash('The date can\'t be in the future. To publish an article later, use "Publish on" instead.');
            redirect(url($id ? 'admin/edit/' . $id : 'admin/new/' . $type));
        }
    }
    if ($id) {
        // An article going from unpublished to published is dated now, so a
        // draft written last week shows the day it went out. Read the old state
        // from the database, not the form. Editing a published article keeps
        // its date; pages and links are untouched.
        $st = db()->prepare('SELECT type, published FROM posts WHERE id = ?');
        $st->execute([$id]);
        $old = $st->fetch();
        $redate = $old && $old['type'] === 'article' && !(int)$old['published'] && $published;
        $st = db()->prepare('UPDATE posts SET title=?, slug=?, body=?, published=?, position=?,
                             show_title=?, description=?, allow_comments=?, parent=?, newtab=?,
                             publish_at=?, noindex=?, seo_title=?, share_image=?, author=?, in_menu=?,
                             pinned=?, summary=?, lists_articles=?, created=COALESCE(?, created), updated=? WHERE id=?');
        $st->execute([$title, $slug, $body, $published, $position, $showTitle, $description,
                      $allowComments, $parent, $newtab, $publishAt, $noindex, $seoTitle, $shareImage,
                      $author, $inMenu, $pinned, $summary, $listsArticles, $setCreated ?? ($redate ? now() : null), now(), $id]);
        if ($parent > 0) {
            // one level deep: a page that becomes a child passes its children to the top
            db()->prepare('UPDATE posts SET parent = 0 WHERE parent = ?')->execute([$id]);
        }
        flash('Saved.');
    } else {
        $st = db()->prepare('INSERT INTO posts (type, slug, title, body, published, position,
                             show_title, description, allow_comments, parent, newtab, publish_at,
                             noindex, seo_title, share_image, author, in_menu, pinned, summary, lists_articles,
                             created, updated)
                             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $st->execute([$type, $slug, $title, $body, $published, $position, $showTitle, $description,
                      $allowComments, $parent, $newtab, $publishAt, $noindex, $seoTitle, $shareImage,
                      $author, $inMenu, $pinned, $summary, $listsArticles, $setCreated ?? now(), now()]);
        $id = (int)db()->lastInsertId();
        flash(ucfirst($type) . ' created.');
    }
    if ($publishAt !== '') {
        flash('Scheduled for ' . schedule_label($publishAt, true) . '.');
    }
    if ($listsArticles) {
        // Only one page shows the list: this one takes over from any other.
        $st = db()->prepare('SELECT title FROM posts WHERE lists_articles = 1 AND id != ?');
        $st->execute([$id]);
        $was = $st->fetchAll(PDO::FETCH_COLUMN);
        db()->prepare('UPDATE posts SET lists_articles = 0 WHERE id != ?')->execute([$id]);
        if ($was) {
            flash(($type === 'page' ? 'Saved' : 'Created') . '. The article list has moved here from "' . implode('", "', $was) . '".');
        }
    }
    if ($published && $type !== 'link' && !$noindex) {
        indexnow_ping([abs_url($slug === setting('home_page') ? '' : $slug), abs_url()]);
    }
    redirect(url(['page' => 'admin/pages', 'link' => 'admin/links'][$type] ?? 'admin'));
}

function admin_delete(): never
{
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $st = db()->prepare('SELECT type, slug, noindex FROM posts WHERE id = ?');
    $st->execute([$id]);
    $p = $st->fetch();
    if ($p) {
        db()->prepare('DELETE FROM posts WHERE id = ?')->execute([$id]);
        if ($p['type'] !== 'link' && !(int)$p['noindex']) {
            indexnow_ping([abs_url($p['slug']), abs_url()]);
        }
        flash('Deleted.');
    }
    redirect(url(['page' => 'admin/pages', 'link' => 'admin/links'][$p['type'] ?? ''] ?? 'admin'));
}

function comment_preview(string $body): string
{
    if (preg_match('/^.{0,400}/us', $body, $m) && $m[0] !== $body) {
        return $m[0] . '…';
    }
    return $body;
}

function admin_pending_badge(): string
{
    $n = (int)db()->query('SELECT COUNT(*) c FROM comments WHERE approved = 0')->fetch()['c'];
    return $n ? ' <span class="badge">' . $n . '</span>' : '';
}

function view_admin_comments(): never
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $id = (int)($_POST['id'] ?? 0);
        $st = db()->prepare('SELECT c.*, p.slug, p.noindex FROM comments c JOIN posts p ON p.id = c.post_id
                             WHERE c.id = ?');
        $st->execute([$id]);
        $c = $st->fetch();
        if ($c && ($_POST['action'] ?? '') === 'approve') {
            db()->prepare('UPDATE comments SET approved = 1 WHERE id = ?')->execute([$id]);
            if (!(int)$c['noindex']) {
                indexnow_ping([abs_url($c['slug'])]);
            }
            flash('Approved.');
        } elseif ($c && ($_POST['action'] ?? '') === 'delete') {
            db()->prepare('DELETE FROM comments WHERE id = ?')->execute([$id]);
            flash('Deleted.');
        }
        redirect(url('admin/comments'));
    }
    $st = db()->query('SELECT c.*, p.title, p.slug FROM comments c JOIN posts p ON p.id = c.post_id
                       ORDER BY c.approved, c.created DESC');
    $rows = '';
    foreach ($st as $c) {
        $status = $c['approved'] ? '' : '<span class="draft">pending</span>';
        $approve = $c['approved'] ? '' : '
              <form method="post" style="display:inline">' . csrf_field() . '
                <input type="hidden" name="id" value="' . (int)$c['id'] . '">
                <input type="hidden" name="action" value="approve">
                <button class="approve">Approve</button></form> &nbsp;';
        $rows .= '<tr>
            <td><b>' . e($c['author']) . '</b>' . $status . '
                <div class="muted">on <a href="' . e(url($c['slug'])) . '#comments">' . e($c['title']) . '</a>
                &middot; ' . e(gmdate('j M Y H:i', strtotime($c['created']))) . '</div>
                <div class="cbody">' . nl2br(e(comment_preview($c['body']))) . '</div></td>
            <td class="actions">' . $approve . '
              <form method="post" style="display:inline"
                    onsubmit="return confirm(\'Delete this comment?\')">' . csrf_field() . '
                <input type="hidden" name="id" value="' . (int)$c['id'] . '">
                <input type="hidden" name="action" value="delete">
                <button class="danger">Delete</button></form>
            </td></tr>';
    }
    if ($rows === '') {
        $rows = '<tr><td class="muted">No comments yet.</td></tr>';
    }
    admin_shell('Comments', '
      <h1>Comments</h1>
      <p class="lede">New comments wait here until you approve them. Nothing appears on the site without your say-so.</p>
      <table>' . $rows . '</table>');
}

function view_admin_media(): never
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        if (isset($_POST['delete'])) {
            $f = basename((string)$_POST['delete']);
            if (preg_match('/^[\w\-]+\.(jpe?g|png|gif|webp|svg)$/i', $f) && is_file(media_dir() . '/' . $f)) {
                unlink(media_dir() . '/' . $f);
                flash('Image deleted.');
            }
        } elseif (!empty($_FILES['image']['name'])) {
            $name = media_accept_upload($_FILES['image'], $err);
            flash($name ? 'Uploaded ' . $name . ' — click its address below to copy it into a post.' : $err);
        }
        redirect(url('admin/media'));
    }
    $rows = '';
    foreach (media_list() as $f) {
        $u = media_url($f);
        $kb = (int)round(filesize(media_dir() . '/' . $f) / 1024);
        $rows .= '<div class="mitem">
            <a href="' . e($u) . '"><img src="' . e($u) . '" alt="" loading="lazy"></a>
            <div class="mmeta">
              <b>' . e($f) . '</b> <span class="muted">' . $kb . ' KB</span>
              <input readonly value="![' . e(pathinfo($f, PATHINFO_FILENAME)) . '](' . e($u) . ')"
                     onclick="this.select();document.execCommand(\'copy\')" title="Click to copy markdown">
              <form method="post" onsubmit="return confirm(\'Delete ' . e($f) . '?\')">
                ' . csrf_field() . '
                <input type="hidden" name="delete" value="' . e($f) . '">
                <button class="danger">Delete</button>
              </form>
            </div></div>';
    }
    if ($rows === '') {
        $rows = '<p class="muted">No images yet — upload the first one above.</p>';
    }
    $max = ini_get('upload_max_filesize');
    admin_shell('Media', '
      <h1>Media</h1>
      <p class="lede">Upload images, then click an address to copy its markdown into any article or page.</p>
      <form method="post" enctype="multipart/form-data" class="upform">
        ' . csrf_field() . '
        <input type="file" name="image" accept=".jpg,.jpeg,.png,.gif,.webp,.svg" required>
        <button>Upload</button>
        <span class="muted">JPG, PNG, GIF, WebP or SVG &middot; up to ' . e($max) . '</span>
      </form>
      <div class="mgrid">' . $rows . '</div>');
}

function twofactor_panel(): string
{
    $st = db()->prepare('SELECT * FROM users WHERE username = ?');
    $st->execute([$_SESSION['wren_user']]);
    $u = $st->fetch();
    $on = ($u['totp_secret'] ?? '') !== '';

    // Freshly generated recovery codes are shown exactly once.
    if (!empty($_SESSION['wren_2fa_codes'])) {
        $codes = $_SESSION['wren_2fa_codes'];
        unset($_SESSION['wren_2fa_codes']);
        $left = count(json_decode($u['recovery'] ?: '[]', true) ?: []);
        return '<p class="flash">Save these recovery codes somewhere safe — each works once if you
                lose your phone, and they will not be shown again.</p>
                <div class="codes">' . implode('', array_map(fn($c) => '<span>' . e($c) . '</span>', $codes)) . '</div>
                <p class="muted">' . (int)$left . ' unused codes.</p>';
    }

    if ($on) {
        $left = count(json_decode($u['recovery'] ?: '[]', true) ?: []);
        return '<p>Two-factor authentication is <b>on</b>. You will be asked for a six-digit code
                after your password. ' . (int)$left . ' unused recovery codes remain.</p>
          <form method="post">' . csrf_field() . '
            <input type="hidden" name="form" value="2fa_off">
            <label>Confirm your password to turn it off
              <input type="password" name="password" autocomplete="current-password" required></label>
            <button class="danger" style="border:1px solid var(--red);padding:0.5rem 1rem">Turn off two-factor</button>
          </form>';
    }

    if (empty($_SESSION['wren_2fa_setup'])) {
        return '<p class="lede">Add a second step to signing in: your password, then a six-digit
                code from an authenticator app on your phone.</p>
          <form method="post">' . csrf_field() . '
            <input type="hidden" name="form" value="2fa_start">
            <button>Set up two-factor</button>
          </form>';
    }

    $secret = (string)$_SESSION['wren_2fa_setup'];
    $pretty = trim(chunk_split($secret, 4, ' '));
    return '<p>In your authenticator app (Google Authenticator, Authy, 1Password, or similar)
            choose to add an account <b>by entering a key</b>, then type this one:</p>
      <div class="codes"><span>' . e($pretty) . '</span></div>
      <p class="muted">Account name: ' . e($_SESSION['wren_user']) . ' &middot; Type: time-based
      &middot; Some apps also accept this address:<br><code style="font-size:0.75rem;word-break:break-all">'
      . e(totp_uri($secret, $_SESSION['wren_user'])) . '</code></p>
      <form method="post">' . csrf_field() . '
        <input type="hidden" name="form" value="2fa_confirm">
        <label>Now enter the six-digit code it shows <span class="hint">(this proves it works before we switch it on)</span>
          <input name="code" inputmode="numeric" autocomplete="one-time-code" required></label>
        <button>Turn on two-factor</button>
      </form>';
}

function view_admin_packs(string $id = ''): never
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'upload') {
        csrf_check();
        $f = $_FILES['pack'] ?? null;
        $err = null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $err = 'Choose a starter pack (.json) to upload.';
        } elseif (($f['size'] ?? 0) > 4 * 1024 * 1024) {
            $err = 'That pack is larger than 4 MB.';
        } else {
            $p = pack_validate(json_decode((string)file_get_contents($f['tmp_name']), true), $err);
            if ($p) {
                if (!is_dir(WREN_DIR . '/packs') && !@mkdir(WREN_DIR . '/packs', 0755)) {
                    $err = 'Could not create the packs folder — check the folder is writable.';
                } elseif (!move_uploaded_file($f['tmp_name'], packs_dir() . '/' . $p['id'] . '.json')) {
                    $err = 'The server could not save the pack.';
                } else {
                    flash('Pack "' . $p['name'] . '" is ready to install.');
                    redirect(url('admin/packs/' . $p['id']));
                }
            }
        }
        flash($err ?? 'The upload failed.');
        redirect(url('admin/packs'));
    }

    if ($id === '') {
        $cards = '';
        foreach (pack_list() as $p) {
            $swatch = '';
            foreach (array_slice((array)($p['swatches'] ?? []), 0, 5) as $c) {
                if (preg_match('/^#[0-9a-fA-F]{3,8}$/', (string)$c)) {
                    $swatch .= '<span style="display:inline-block;width:18px;height:18px;border-radius:50%;'
                             . 'background:' . $c . ';border:1px solid var(--line);margin-right:4px"></span>';
                }
            }
            $counts = count($p['pages'] ?? []) . ' pages · ' . count($p['articles'] ?? []) . ' articles';
            $cards .= '<tr><td><b>' . e($p['name']) . '</b> <span class="muted">v' . e((string)($p['version'] ?? '1'))
                    . '</span><br><span class="muted">' . e((string)($p['description'] ?? '')) . '</span>'
                    . '<div style="margin-top:.4rem">' . $swatch . '<span class="muted">' . $counts . '</span></div></td>'
                    . '<td class="actions"><a class="btn-link" href="' . e(url('admin/packs/' . $p['id'])) . '">Use this pack</a></td></tr>';
        }
        $installed = setting('pack_installed');
        admin_shell('Starter packs', '
          <h1>Starter packs</h1>
          <p class="lede">A ready-made website for a kind of business: design, pages, menu and starter articles,
            filled in with your details. Everything it creates can be edited afterwards like anything else.</p>
          ' . ($installed !== '' ? '<p class="muted">Last installed: ' . e($installed) . '</p>' : '') . '
          ' . ($cards ? '<table><tr><th>Pack</th><th></th></tr>' . $cards . '</table>'
                      : '<p class="muted">No packs here yet. Upload one below, or place .json packs in a <code>packs</code> folder beside index.php.</p>') . '
          <form method="post" enctype="multipart/form-data" class="upform">
            ' . csrf_field() . '
            <input type="hidden" name="form" value="upload">
            <input type="file" name="pack" accept=".json,application/json">
            <button>Upload pack</button>
          </form>');
    }

    $pack = pack_load($id);
    if (!$pack) {
        flash('That starter pack could not be found.');
        redirect(url('admin/packs'));
    }
    $fields = $pack['fields'] ?? [];
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $values = [];
        foreach ($fields as $f) {
            $v = trim((string)($_POST['f'][$f['key']] ?? ''));
            if ($v === '' && !empty($f['required']) && $err === '') {
                $err = '"' . ($f['label'] ?? $f['key']) . '" is needed.';
            }
            $values[$f['key']] = $v;
        }
        if ($err === '' && empty($_POST['confirm'])) {
            $err = 'Tick the box to confirm — installing adds pages and articles to this site.';
        }
        if ($err === '') {
            try {
                $done = pack_install($pack, $values, [
                    'theme'         => !empty($_POST['theme']),
                    'home'          => !empty($_POST['home']),
                    'remove_sample' => !empty($_POST['remove_sample']),
                ]);
                flash('Installed "' . $pack['name'] . '": ' . $done['pages'] . ' pages, ' . $done['links']
                    . ' menu links and ' . $done['articles'] . ' articles. Have a look, then make it yours.');
                redirect(url('admin/pages'));
            } catch (Throwable $t) {
                $err = 'Nothing was installed: ' . $t->getMessage();
            }
        }
    }
    $rows = '';
    foreach ($fields as $f) {
        $k = $f['key'];
        $val = $_POST['f'][$k] ?? ($f['example'] ?? '');
        $hint = isset($f['hint']) ? ' <span class="hint">(' . e($f['hint']) . ')</span>' : '';
        $input = !empty($f['multiline'])
            ? '<textarea name="f[' . e($k) . ']" style="min-height:5rem">' . e((string)$val) . '</textarea>'
            : '<input name="f[' . e($k) . ']" value="' . e((string)$val) . '"' . (!empty($f['required']) ? ' required' : '') . '>';
        $rows .= '<label>' . e($f['label'] ?? $k) . $hint . ' ' . $input . '</label>';
    }
    $hasSample = (bool)post_by_slug('hello-world', false);
    $posted = $_SERVER['REQUEST_METHOD'] === 'POST';
    $chk = fn(string $n, bool $def) => ($posted ? !empty($_POST[$n]) : $def) ? 'checked' : '';
    $writable = is_writable(is_file(WREN_DIR . '/theme.html') ? WREN_DIR . '/theme.html' : WREN_DIR);
    admin_shell('Install ' . $pack['name'], '
      <div class="topline"><h1>' . e($pack['name']) . '</h1><a href="' . e(url('admin/packs')) . '">All packs</a></div>
      <p class="lede">' . e((string)($pack['description'] ?? '')) . '</p>
      ' . ($err ? '<p class="err">' . e($err) . '</p>' : '') . '
      <form method="post">
        ' . csrf_field() . '
        <p class="muted">Your details are written into the pages. The examples are filled in so you can see the
          finished site straight away — change them now or later.</p>
        ' . $rows . '
        <label class="check"><input type="checkbox" name="theme" value="1" ' . $chk('theme', $writable)
          . ($writable ? '' : ' disabled') . '> Use this pack\'s design
          <span class="hint">(' . ($writable ? 'any current theme.html is kept as a dated .bak copy'
                                              : 'the folder is not writable, so the design cannot be installed') . ')</span></label>
        <label class="check"><input type="checkbox" name="home" value="1" ' . $chk('home', true) . '>
          Make the pack\'s home page my homepage</label>
        ' . ($hasSample ? '<label class="check"><input type="checkbox" name="remove_sample" value="1" '
          . $chk('remove_sample', true) . '> Remove the "Hello, world" sample article</label>' : '') . '
        <label class="check"><input type="checkbox" name="confirm" value="1"> I understand this adds pages,
          menu links and articles to this site <span class="hint">(existing content is left alone)</span></label>
        <button>Install pack</button>
      </form>');
}

function business_details_fields(): string
{
    $pf = pack_fields();
    if (!$pf) {
        return '';
    }
    $out = '<h2 style="font-size:1rem;margin:1.8rem 0 0">Business details '
         . '<span class="hint" style="font-weight:400">(used in your theme\'s header and footer)</span></h2>';
    foreach ($pf as $k => $f) {
        $out .= '<label>' . e((string)($f['label'] ?? $k)) . ' <input name="pf[' . e((string)$k) . ']" value="'
              . e((string)($f['value'] ?? '')) . '"></label>';
    }
    return $out;
}

/* A Settings row for the site icon or logo: what's there now, a file box to
   replace it, and a tick box to remove it. */
function site_asset_field(string $which, string $label, string $hint, string $accept): string
{
    $u = site_asset_url($which);
    $now = $u !== ''
        ? '<span style="display:flex;gap:0.8rem;align-items:center;margin-top:0.35rem">'
          . '<img src="' . e($u) . '" alt="" style="max-height:48px;max-width:160px;background:#fff;border:1px solid var(--line);padding:4px;border-radius:4px">'
          . '<label class="check" style="margin:0"><input type="checkbox" name="remove_' . $which . '" value="1"> Remove</label></span>'
        : '';
    return '<label>' . e($label) . ' <span class="hint">(' . e($hint) . ')</span>' . $now
         . '<input type="file" name="' . $which . '" accept="' . e($accept) . '"></label>';
}

/* One line for Settings saying where the article list is shown. */
function article_list_where_page(): ?array
{
    return db()->query('SELECT id, title, published FROM posts WHERE type = "page" AND lists_articles = 1 LIMIT 1')->fetch() ?: null;
}

function articles_where(): string
{
    $p = article_list_where_page();
    // A homepage page that has since been deleted means the homepage lists articles again.
    $home = setting('home_page');
    $home = $home !== '' && post_by_slug($home) ? $home : '';
    if ($p) {
        return 'Articles are listed on ' . ($home === '' ? 'the homepage and on ' : '')
            . 'the page <a href="' . e(url('admin/edit/' . $p['id'])) . '">' . e($p['title']) . '</a>'
            . ((int)$p['published'] ? '' : ' (a draft, so they aren\'t listed anywhere yet)')
            . '. To list them elsewhere, tick "Show the article list on this page" on another page.';
    }
    return $home === ''
        ? 'Articles are listed on the homepage. To list them on a page instead, tick "Show the article list on this page" when editing that page.'
        : 'Articles aren\'t listed on any page. To list them, tick "Show the article list on this page" when editing a page.';
}

function site_url_warning(): string
{
    $want = site_url();
    $have = request_origin();
    if ($want === '' || $want === $have) {
        return '';
    }
    if (site_url_moved()) {
        // Text only: this sits inside the Settings form, and a form can't
        // hold another form (the button is in the notice at the top).
        return '<p class="err">This site is being used at <strong>' . e(request_origin()) . '</strong>, not its Site address <strong>'
            . e($want) . '</strong>. If it has moved, use the button at the top of this page, or type the new address here and save.</p>';
    }
    return '<p class="err">You\'re using the admin at <strong>' . e($have) . '</strong>, but the Site address is <strong>'
        . e($want) . '</strong>. Visitors on this address are sent there. If that\'s wrong, correct the Site address and save.</p>';
}

/* Shown on every admin page when the site is being used on a different
   domain from its Site address, with a button that fixes it. */
function site_url_moved_notice(): string
{
    $have = normalise_site_url(request_origin()) ?? request_origin();
    return '<form method="post" action="' . e(url('admin/settings')) . '" class="err">'
        . csrf_field() . '<input type="hidden" name="form" value="use_this_address">'
        . 'This site\'s Site address is <strong>' . e(site_url()) . '</strong>, but you\'re using it at <strong>'
        . e($have) . '</strong>. Search engines are still being given the old address. If the site has moved here, '
        . '<button class="approve" style="margin:0.4rem 0 0">Use ' . e($have) . ' as the Site address</button></form>';
}

function view_admin_settings(): never
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        if (($_POST['form'] ?? '') === '2fa_start') {
            $_SESSION['wren_2fa_setup'] = base32_encode(random_bytes(20));
            redirect(url('admin/settings') . '#twofactor');
        }
        if (($_POST['form'] ?? '') === '2fa_confirm') {
            $secret = (string)($_SESSION['wren_2fa_setup'] ?? '');
            $step = $secret ? totp_verify($secret, (string)($_POST['code'] ?? ''), 0) : 0;
            if (!$step) {
                flash('That code was not right — two-factor authentication is still off. Check the time on your phone and try again.');
                redirect(url('admin/settings') . '#twofactor');
            }
            $codes = recovery_generate();
            db()->prepare('UPDATE users SET totp_secret = ?, totp_last = ?, recovery = ? WHERE username = ?')
                ->execute([$secret, $step, recovery_store($codes), $_SESSION['wren_user']]);
            unset($_SESSION['wren_2fa_setup']);
            $_SESSION['wren_2fa_codes'] = $codes;   // shown once, on the next page load
            flash('Two-factor authentication is on.');
            redirect(url('admin/settings') . '#twofactor');
        }
        if (($_POST['form'] ?? '') === '2fa_off') {
            $st = db()->prepare('SELECT * FROM users WHERE username = ?');
            $st->execute([$_SESSION['wren_user']]);
            $u = $st->fetch();
            if (!$u || !password_verify((string)($_POST['password'] ?? ''), $u['password'])) {
                flash('Password was wrong — two-factor authentication is still on.');
            } else {
                db()->prepare('UPDATE users SET totp_secret = "", totp_last = 0, recovery = "" WHERE id = ?')
                    ->execute([$u['id']]);
                flash('Two-factor authentication is off.');
            }
            redirect(url('admin/settings') . '#twofactor');
        }
        if (in_array($_POST['form'] ?? '', ['licence_get', 'licence_paste'], true)) {
            $err = null;
            if ($_POST['form'] === 'licence_get') {
                $marker = theme_licence_marker();
                $key = strtoupper(trim((string)($_POST['licence_key'] ?? '')));
                $text = $marker && $marker['from'] !== '' && $key !== '' ? theme_licence_fetch($marker['from'], $key, $err) : null;
                if ($key === '') {
                    $err = 'Enter the licence key.';
                }
            } else {
                $text = (string)($_POST['licence_text'] ?? '');
            }
            if ($text !== null && theme_licence_save($text, $err)) {
                flash('Theme licence saved.');
            } else {
                flash('The licence wasn\'t saved. ' . $err);
            }
            redirect(url('admin/settings') . '#licence');
        }
        if (($_POST['form'] ?? '') === 'use_this_address') {
            $new = normalise_site_url(request_origin());
            if ($new !== null) {
                set_setting('site_url', $new);
                set_setting('site_url_set', '1');
                flash('Site address changed to ' . $new . '. Search engines will now be given this address.');
            }
            redirect(url('admin/settings'));
        }
        if (($_POST['form'] ?? '') === 'updatecheck') {
            $info = update_info(true);
            flash(match (true) {
                $info === null => 'Update checks are switched off.',
                !$info['ok'] => 'Could not reach GitHub just now — try again later.',
                version_compare($info['version'], WREN_VERSION, '>') => 'Wren ' . $info['version'] . ' is available.',
                default => 'You have the latest version of Wren.',
            });
            redirect(url('admin/settings'));
        }
        if (($_POST['form'] ?? '') === 'password') {
            $st = db()->prepare('SELECT * FROM users WHERE username = ?');
            $st->execute([$_SESSION['wren_user']]);
            $u = $st->fetch();
            $new = (string)($_POST['new_password'] ?? '');
            if (!$u || !password_verify((string)($_POST['current_password'] ?? ''), $u['password'])) {
                flash('Current password was wrong — nothing changed.');
            } elseif (strlen($new) < 8) {
                flash('New password needs at least 8 characters — nothing changed.');
            } else {
                db()->prepare('UPDATE users SET password = ? WHERE id = ?')
                    ->execute([password_hash($new, PASSWORD_DEFAULT), $u['id']]);
                flash('Password changed.');
            }
        } else {
            $su = trim((string)($_POST['site_url'] ?? ''));
            $suN = $su === '' ? '' : normalise_site_url($su);
            if ($suN === null) {
                flash('The Site address must be a web address such as https://example.com — nothing was saved.');
                redirect(url('admin/settings'));
            }
            set_setting('site_url', $suN);
            set_setting('site_url_set', '1');
            set_setting('site_title', trim((string)($_POST['site_title'] ?? 'Wren')));
            set_setting('home_seo_title', trim((string)($_POST['home_seo_title'] ?? '')));
            // Site icon and logo: a new upload replaces the old file; Remove clears it.
            $assetMsg = '';
            foreach (['site_icon' => 'site-icon', 'site_logo' => 'site-logo'] as $which => $base) {
                $oldFile = setting($which);
                if (!empty($_FILES[$which]['name'])) {
                    $saved = media_accept_upload($_FILES[$which], $err, $which === 'site_icon', $base);
                    if ($saved === null) {
                        $assetMsg .= ' ' . ($which === 'site_icon' ? 'Site icon' : 'Logo') . ' not saved: ' . $err;
                        continue;
                    }
                    set_setting($which, $saved);
                } elseif (isset($_POST['remove_' . $which])) {
                    set_setting($which, '');
                } else {
                    continue;
                }
                if ($oldFile !== '' && $oldFile !== setting($which) && is_file(media_dir() . '/' . basename($oldFile))) {
                    @unlink(media_dir() . '/' . basename($oldFile));
                }
            }
            set_setting('author_name', trim((string)($_POST['author_name'] ?? '')));
            set_setting('tagline', trim((string)($_POST['tagline'] ?? '')));
            set_setting('posts_per_page', (string)max(1, (int)($_POST['posts_per_page'] ?? 5)));
            $lt = (string)($_POST['list_thumbs'] ?? 'none');
            set_setting('list_thumbs', in_array($lt, ['left', 'right', 'none'], true) ? $lt : 'none');
            $tz = (string)($_POST['timezone'] ?? '');
            if (in_array($tz, timezone_identifiers_list(), true)) {
                set_setting('timezone', $tz);
            }
            set_setting('pretty_urls', isset($_POST['pretty_urls']) ? '1' : '0');
            set_setting('meta_description', trim((string)($_POST['meta_description'] ?? '')));
            set_setting('og_image', trim((string)($_POST['og_image'] ?? '')));
            set_setting('indexnow', isset($_POST['indexnow']) ? '1' : '0');
            set_setting('comments', isset($_POST['comments']) ? '1' : '0');
            set_setting('update_check', isset($_POST['update_check']) ? '1' : '0');
            $hp = (string)($_POST['home_page'] ?? '');
            if ($hp !== '' && !post_by_slug($hp)) {
                $hp = ''; // only published pages can be the homepage
            }
            set_setting('home_page', $hp);
            if ($pf = pack_fields()) {
                foreach ($pf as $k => $f) {
                    if (isset($_POST['pf'][$k])) {
                        $pf[$k]['value'] = trim((string)$_POST['pf'][$k]);
                    }
                }
                set_setting('pack_fields', json_encode($pf));
            }
            flash('Settings saved.' . $assetMsg);
        }
        redirect(url('admin/settings'));
    }
    $opts = '<option value="">Latest articles (default)</option>';
    foreach (db()->query('SELECT slug, title FROM posts WHERE type = "page" AND published = 1
                          ORDER BY position, title') as $p) {
        $sel = setting('home_page') === $p['slug'] ? ' selected' : '';
        $opts .= '<option value="' . e($p['slug']) . '"' . $sel . '>' . e($p['title']) . '</option>';
    }
    $tzOpts = '';
    $tzNow = site_tz()->getName();
    foreach (timezone_identifiers_list() as $tz) {
        $tzOpts .= '<option' . ($tz === $tzNow ? ' selected' : '') . '>' . e($tz) . '</option>';
    }
    admin_shell('Settings', '
      <h1>Settings</h1>
      <form method="post" enctype="multipart/form-data">
        ' . csrf_field() . '
        <input type="hidden" name="form" value="site">
        <label>Site address <span class="hint">(the one address search engines should use, e.g. https://example.com; visitors on its www. or http form are sent here. Blank = whatever address is used)</span>
          <input name="site_url" placeholder="https://example.com" value="' . e(site_url()) . '"></label>
        ' . site_url_warning() . '
        <label>Site title <input name="site_title" required value="' . e(setting('site_title', 'Wren')) . '"></label>
        <label>Tagline <input name="tagline" value="' . e(setting('tagline')) . '"></label>
        <label>Home page search title <span class="hint">(the homepage\'s title in Google, 50–60 characters works best; blank = "Site title · Tagline")</span>
          <input name="home_seo_title" maxlength="120" value="' . e(setting('home_seo_title')) . '"></label>
        <label>Author name <span class="hint">(shown on articles and given to search engines; each article can override it; blank = none)</span>
          <input name="author_name" value="' . e(setting('author_name')) . '"></label>
        <label>Site search description <span class="hint">(shown for the homepage in Google; blank = tagline)</span>
          <input name="meta_description" maxlength="300" value="' . e(setting('meta_description')) . '"></label>
        <label>Social share image URL <span class="hint">(optional, used by Open Graph)</span>
          <input name="og_image" value="' . e(setting('og_image')) . '"></label>
        ' . site_asset_field('site_icon', 'Site icon', 'the little picture in the browser tab: SVG, PNG or ICO, square; replaces any icon your theme sets', '.svg,.png,.ico') . '
        ' . site_asset_field('site_logo', 'Logo', 'SVG, PNG, JPG, GIF or WebP; shown by themes that use {{logo}} or {{brand}}, including the built-in one, and given to search engines', '.svg,.png,.jpg,.jpeg,.gif,.webp') . '
        <label>Homepage shows <span class="hint">(pick a page to run a page-first site)</span>
          <select name="home_page">' . $opts . '</select></label>
        <p class="muted" style="margin:0.35rem 0 0">' . articles_where() . '</p>
        <div class="row">
          <label>Articles per page
            <input type="number" name="posts_per_page" min="1" value="' . e(setting('posts_per_page', '5')) . '"></label>
          <label>Timezone <span class="hint">(for scheduled publishing)</span>
            <select name="timezone">' . $tzOpts . '</select></label>
        </div>
        <label>Pictures in article lists <span class="hint">(each article\'s Share image, or the first picture in its text)</span>
          <select name="list_thumbs">' . implode('', array_map(
              fn($v, $l) => '<option value="' . $v . '"' . (setting('list_thumbs', 'none') === $v ? ' selected' : '') . '>' . $l . '</option>',
              ['right', 'left', 'none'], ['On the right', 'On the left', 'None'])) . '</select></label>
        ' . business_details_fields() . '
        <label class="check"><input type="checkbox" name="comments" value="1" '
          . (setting('comments', '1') === '1' ? 'checked' : '') . '>
          Allow comments on articles <span class="hint">(all comments are held for your approval)</span></label>
        <label class="check"><input type="checkbox" name="indexnow" value="1" '
          . (setting('indexnow', '1') === '1' ? 'checked' : '') . '>
          Ping search engines on publish <span class="hint">(IndexNow: Bing, DuckDuckGo, Yandex &mdash; Google uses the sitemap instead)</span></label>
        <label class="check"><input type="checkbox" name="pretty_urls" value="1" '
          . (setting('pretty_urls') === '1' ? 'checked' : '') . '>
          Pretty URLs <span class="hint">(needs the .htaccess file from the Wren download)</span></label>
        <label class="check"><input type="checkbox" name="update_check" value="1" '
          . (setting('update_check', '1') === '1' ? 'checked' : '') . '>
          Tell me when a new version of Wren is out <span class="hint">(asks GitHub at most twice a day, only from the admin)</span></label>
        <button>Save settings</button>
      </form>
      <hr style="border:0;border-top:1px solid var(--line);margin:2.2rem 0">
      <h1 style="font-size:1.2rem">Starter packs</h1>
      <p class="muted">Ready-made designs and content for a kind of business.
        <a href="' . e(url('admin/packs')) . '">Browse or install a starter pack &rarr;</a></p>
      <hr style="border:0;border-top:1px solid var(--line);margin:2.2rem 0">
      <h1 style="font-size:1.2rem">Change password</h1>
      <form method="post">
        ' . csrf_field() . '
        <input type="hidden" name="form" value="password">
        <label>Current password <input type="password" name="current_password" autocomplete="current-password" required></label>
        <label>New password <span class="hint">(8+ characters)</span>
          <input type="password" name="new_password" autocomplete="new-password" required></label>
        <button>Change password</button>
      </form>
      <hr style="border:0;border-top:1px solid var(--line);margin:2.2rem 0">
      ' . theme_licence_panel() . '
      <h1 style="font-size:1.2rem" id="twofactor">Two-factor authentication</h1>
      ' . twofactor_panel() . '
      <form method="post" class="muted" style="margin-top:2.5rem">
        ' . csrf_field() . '
        <input type="hidden" name="form" value="updatecheck">
        Wren ' . WREN_VERSION . ' &middot; ' . update_status_text() . ' &middot; database: wren.db (SQLite)
        ' . (setting('update_check', '1') === '1'
            ? '<button class="approve" style="margin-left:0.5rem">Check now</button>' : '') . '
      </form>');
}

/* ----------------------------------------------------------------- router */

$q = trim((string)($_GET['q'] ?? ''), '/');

// Pretty URLs: if no ?q= given, look at the request path.
if ($q === '' && !empty($_SERVER['REQUEST_URI'])) {
    $path = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $base = base_path();
    if ($base !== '' && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base));
    }
    $path = trim($path, '/');
    if ($path !== '' && !str_ends_with($path, basename(__FILE__))) {
        $q = $path;
    }
}

if (needs_setup()) {
    view_setup();
}

publish_due();
articles_page_migrate();
list_thumbs_migrate();

// Fill in the Site address the first time the owner uses the admin after
// upgrading (not on a visitor's request, which might arrive on www. or http).
if (setting('site_url_set') !== '1' && str_starts_with($q, 'admin') && is_admin()) {
    set_setting('site_url', normalise_site_url(request_origin()) ?? '');
    set_setting('site_url_set', '1');
}
enforce_site_url($q);

/* One address per page: with pretty URLs on, an old-style ?q= address is the
   twin of a clean path, so send it there permanently.

   Crucially this must read the *browser's* query string, not $_GET: mod_rewrite
   turns /news into index.php?q=news, so $_GET['q'] is set on perfectly ordinary
   clean-URL requests too, and redirecting on that would loop forever. Admin
   paths and non-GET requests are exempt. */
$sent_query = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
parse_str($sent_query, $sent_params);
if (setting('pretty_urls') === '1'
    && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
    && array_key_exists('q', $sent_params)
    && !str_starts_with($q, 'admin')) {
    $extra = $sent_params;
    unset($extra['q']);
    $target = url($q) . ($extra ? '?' . http_build_query($extra) : '');
    header('Location: ' . $target, true, 301);
    exit;
}

$seg = $q === '' ? [] : explode('/', $q);

if (($seg[0] ?? '') === 'admin') {
    $sub = $seg[1] ?? '';
    if ($sub === 'login') {
        is_admin() ? redirect(url('admin')) : view_login();
    }
    if ($sub === 'verify') {
        view_2fa_verify();
    }
    if ($sub === 'logout') {
        session_destroy();
        redirect(url());
    }
    require_admin();
    match (true) {
        $sub === ''         => view_admin_list('article'),
        $sub === 'pages'    => view_admin_list('page'),
        $sub === 'links'    => view_admin_list('link'),
        $sub === 'media'    => view_admin_media(),
        $sub === 'comments' => view_admin_comments(),
        $sub === 'settings' => view_admin_settings(),
        $sub === 'packs'    => view_admin_packs(preg_replace('/[^a-z0-9-]/', '', $seg[2] ?? '')),
        $sub === 'save'     => admin_save(),
        $sub === 'preview'  => admin_preview(),
        $sub === 'delete'   => admin_delete(),
        $sub === 'new'      => view_admin_edit(null, in_array($seg[2] ?? '', ['page', 'link'], true) ? $seg[2] : 'article'),
        $sub === 'edit'     => (function () use ($seg) {
            $st = db()->prepare('SELECT * FROM posts WHERE id = ?');
            $st->execute([(int)($seg[2] ?? 0)]);
            $p = $st->fetch();
            $p ? view_admin_edit($p, $p['type']) : redirect(url('admin'));
        })(),
        default => redirect(url('admin')),
    };
}

$homePage = setting('home_page');

if ($q === '') {
    if ($homePage !== '' && ($hp = post_by_slug($homePage))) {
        view_post($hp, true);
    }
    view_article_list();
}
if ($q === 'rss') {
    view_rss();
}
if ($q === 'sitemap.xml') {
    view_sitemap();
}
if (preg_match('/^([a-f0-9]{32})\.txt$/', $q, $m) && $m[1] === setting('indexnow_key')) {
    header('Content-Type: text/plain; charset=utf-8');
    echo $m[1];
    exit;
}
if ($q === 'robots.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    echo "User-agent: *\nAllow: /\nSitemap: " . abs_url('sitemap.xml') . "\n";
    exit;
}
if ($homePage !== '' && $seg[0] === $homePage) {
    redirect(url()); // the homepage lives at /, keep one canonical address
}

$post = post_by_slug($seg[0]);
if ($post && $post['type'] === 'link') {
    redirect(trim($post['body']) ?: url());
}
if ($post) {
    handle_comment_post($post);
    view_post($post);
}
view_404();
