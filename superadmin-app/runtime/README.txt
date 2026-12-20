# Bundled runtimes live here.

This folder is intentionally empty in the repository. At build time it is
populated with the runtime the control centre ships with, so the owner machine
works completely offline:

    runtime/
      php/      -> portable PHP 8 build (php.exe, php.ini, ext/)
      pgsql/    -> portable PostgreSQL build (bin/, lib/, share/)

Run `scripts/fetch-runtime.ps1` to copy them from an existing install. The
script never copies the PostgreSQL `data/` folder (that holds live data).

On first launch the control centre creates a private PostgreSQL cluster under
the user's app-data folder and starts it on 127.0.0.1 (preferring port 5433 so
it never clashes with a school install on 5432). The chosen port is handed to
PHP through the SA_DB_PORT environment variable.
