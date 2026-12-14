# Bundled runtimes live here.

This folder is intentionally empty in the repository. At build time it is
populated with the runtime the desktop app ships with, so each school install
works completely offline:

    runtime/
      php/      -> portable PHP 8 build (php.exe, php.ini, ext/)
      pgsql/    -> portable PostgreSQL 16+ build (bin/, lib/, share/)

Run `scripts/fetch-runtime.ps1` to download them, or copy an existing
`C:\php` and `C:\Program Files\PostgreSQL\<ver>` into this folder.

If `runtime/` is empty the app will fall back to a PHP/PHP or a PostgreSQL
that is already installed on the machine.
