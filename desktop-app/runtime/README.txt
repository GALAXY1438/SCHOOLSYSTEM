# Bundled runtimes live here.

This folder is intentionally empty in the repository. At build time it is
populated with the runtime the desktop app ships with, so each school install
works completely offline:

    runtime/
      php/      -> portable PHP 8 build (php.exe, php.ini, ext/)
      pgsql/    -> portable PostgreSQL build (bin/, lib/, share/)

Run `scripts/fetch-runtime.ps1` to copy them from this machine, or copy an
existing `C:\php` and `C:\Program Files\PostgreSQL\<ver>` into this folder.
The script never copies the PostgreSQL `data/` folder (that holds live data).

On first launch the app creates a private PostgreSQL cluster for the school
under the user's app-data folder and starts it on 127.0.0.1:5432. If a
database server is already listening on that port, the app uses it instead.

If `runtime/` is empty the app falls back to a PHP or PostgreSQL that is
already installed on the machine.
