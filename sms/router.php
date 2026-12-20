<?php
/**
 * Router for the PHP built-in web server (`php -S host:port router.php`).
 *
 * Mirrors the security rules in .htaccess so that local development matches
 * production, and adds clean-URL support (extension-less routes such as
 * `/students` resolve to `students.php`). Returning false tells the built-in
 * server to serve the request normally (static files or PHP scripts).
 */

$__router_path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$__router_path = urldecode((string)$__router_path);

// Direct access to these directories is never allowed
if (preg_match('#^/(config|backups|database|install)(/|$)#i', $__router_path)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('403 Forbidden');
}

// Sensitive file types and debug dumps
if (preg_match('/\.(env|sql|log|bak|zip|pem|ini|lock|sh)$/i', $__router_path)
    || preg_match('#/(debug_.*\.txt|.*_logs?\.txt)$#i', $__router_path)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('403 Forbidden');
}

// --- Clean URLs -------------------------------------------------------------
// 1) Redirect an explicit *.php request to its extension-less form (301)
//    (never on POST — the body would be lost)
if (preg_match('#^(.+)\.php$#i', $__router_path)
    && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    $__router_clean = preg_replace('#\.php$#i', '', $__router_path);
    $__router_query = parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);
    $__router_target = $__router_clean . ($__router_query !== null && $__router_query !== '' ? '?' . $__router_query : '');
    header('Location: ' . $__router_target, true, 301);
    exit;
}

// 2) Map an extension-less URL to the matching .php script on disk
$__router_docroot = rtrim(realpath($_SERVER['DOCUMENT_ROOT']), DIRECTORY_SEPARATOR);
$__router_literal = ($__router_path === '/')
    ? null
    : realpath($__router_docroot . $__router_path);

if ($__router_literal === false) {
    $__router_candidate = realpath($__router_docroot . rtrim($__router_path, '/') . '.php');
    if ($__router_candidate !== false
        && is_file($__router_candidate)
        && strpos($__router_candidate, $__router_docroot) === 0) {
        // Run the target script as if it were requested directly. SCRIPT_NAME /
        // PHP_SELF are set to the ".php" form to match Apache's internal rewrite,
        // so scripts relying on them (e.g. sidebar active state) behave the same.
        $__router_script = rtrim($__router_path, '/') . '.php';
        $_SERVER['SCRIPT_FILENAME'] = $__router_candidate;
        $_SERVER['SCRIPT_NAME'] = $__router_script;
        $_SERVER['PHP_SELF'] = $__router_script;

        unset($__router_path, $__router_docroot, $__router_literal, $__router_candidate, $__router_script);
        require $_SERVER['SCRIPT_FILENAME'];
        return true;
    }
}

return false;
