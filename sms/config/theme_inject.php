<?php
/**
 * Monochrome theme injector.
 *
 * Pages that include includes/header.php or the login screens already load
 * the theme assets. The rest of the standalone pages (parent/teacher portals,
 * reports, utilities) are plain HTML documents with their own inline CSS, so
 * this hook adds the shared stylesheet, toggle and pre-paint script to every
 * HTML response that does not already reference them.
 */

if (!defined('SMS_THEME_INJECT')) {
    define('SMS_THEME_INJECT', true);

    function sms_theme_asset_base(): string
    {
        $docRoot = isset($_SERVER['DOCUMENT_ROOT'])
            ? rtrim(str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']) ?: ''), '/')
            : '';
        $appRoot = rtrim(str_replace('\\', '/', realpath(dirname(__DIR__)) ?: ''), '/');

        if ($docRoot !== '' && $appRoot !== '' && strpos($appRoot, $docRoot) === 0) {
            return substr($appRoot, strlen($docRoot));
        }
        return '';
    }

    function sms_theme_html_inject(string $html): string
    {
        if ($html === '' || stripos($html, '</head>') === false) {
            return $html;
        }
        if (strpos($html, 'mono-theme.css') !== false) {
            return $html;
        }

        $script = isset($_SERVER['SCRIPT_NAME']) ? basename($_SERVER['SCRIPT_NAME']) : '';
        if ($script !== '' && preg_match('/^(print_|download_)/i', $script)) {
            return $html;
        }

        $base = sms_theme_asset_base();
        $css  = htmlspecialchars($base . '/assets/css/mono-theme.css?v=9', ENT_QUOTES, 'UTF-8');
        $js   = htmlspecialchars($base . '/assets/js/theme.js?v=2', ENT_QUOTES, 'UTF-8');

        $fonts = '';
        if (stripos($html, 'icons.css') === false) {
            $fonts = "    <link rel=\"stylesheet\" href=\"{$base}/assets/css/icons.css?v=3\">\n";
        }

        $head = $fonts
              . "    <link rel=\"stylesheet\" href=\"{$css}\">\n"
              . "    <script src=\"{$js}\" defer></script>\n"
              . "    <script>(function(){try{var m=localStorage.getItem('sms_theme')||'system';"
              . "var t=(m==='light'||m==='dark')?m:((window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches)?'dark':'light');"
              . "document.documentElement.classList.add('theme-booting');"
              . "document.documentElement.setAttribute('data-theme-mode',m);"
              . "document.documentElement.setAttribute('data-theme',t);}catch(e){}})();</script>\n";

        $html = preg_replace_callback(
            '/<\/head>/i',
            static fn(): string => $head . '</head>',
            $html,
            1
        );

        $toggle = '<button class="mono-theme-toggle" onclick="toggleTheme()" id="themeToggleBtn" '
                . 'title="Switch theme" aria-label="Switch theme">'
                . '<span class="mi mi-dark_mode" id="themeIcon"></span></button>';

        $html = preg_replace_callback(
            '/<body([^>]*)>/i',
            static fn(array $m): string => '<body' . $m[1] . ">\n" . $toggle,
            $html,
            1
        );

        return $html ?? '';
    }

    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        ob_start('sms_theme_html_inject');
    }
}
