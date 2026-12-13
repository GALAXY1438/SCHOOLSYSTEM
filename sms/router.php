<?php
/**
 * Router for the PHP built-in web server (`php -S host:port router.php`).
 *
 * Mirrors the security rules in .htaccess so that local development matches
 * production. Returning false tells the built-in server to serve the request
 * normally (static files or PHP scripts).
 */

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path = urldecode((string)$path);

// Direct access to these directories is never allowed
if (preg_match('#^/(config|backups|database|install)(/|$)#i', $path)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('403 Forbidden');
}

// Sensitive file types and debug dumps
if (preg_match('/\.(env|sql|log|bak|zip|pem|ini|lock|sh)$/i', $path)
    || preg_match('#/(debug_.*\.txt|.*_logs?\.txt)$#i', $path)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('403 Forbidden');
}

return false;
