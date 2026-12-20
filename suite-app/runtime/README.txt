# Bundled runtimes live here.

This folder is intentionally empty in the repository. At build time it is
populated with the runtime the suite ships with, so the whole launcher works
completely offline:

    runtime/
      php/      -> portable PHP 8 build (php.exe, php.ini, ext/)
      pgsql/    -> portable PostgreSQL build (bin/, lib/, share/)

Run `scripts/fetch-runtime.ps1` to populate it (it reuses the school desktop
app's runtime, or copies from an existing local install). On first launch the
suite creates one private PostgreSQL cluster under the user's app-data folder
and starts it on 127.0.0.1, then serves both the School Management System and
the SuperAdmin Control Center from it.
