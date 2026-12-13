# School Management System — Update Guide
# Files to copy when updating other schools

Generated: 2026-06-18
Source folder: sms/   (this is your master copy)

---

## STEP 1 — Copy these files to the target school folder

Replace the corresponding file in the school folder (e.g. schoolXYZ/) with the one from sms/

### Core pages (copy these):

| File | What changed |
|------|-------------|
| `new_exams.php` | Subject column reordering, Enter key navigation, stream-filtered export/template, SMS position fixes |
| `send_results_sms.php` | Class + stream position in SMS, "Adm:" prefix, "out of" instead of slash, school name in footer |
| `sms.php` | SMS credits button added next to Activate Subscription, removed API balance card |
| `super_admin_dashboard.php` | SMS credits button in header, removed SMS credits stat card |
| `backup_settings.php` | Upload backup feature, Restore button, mysqldump auto-detection + PHP fallback |
| `manage_credentials.php` | New file — was missing from mainschool |

### Includes (copy these):

| File | What changed |
|------|-------------|
| `includes/header.php` | Navigation updates |
| `includes/finance_access_check.php` | Removed debug info display |

### New utility scripts (copy these — run once then keep):

| File | Purpose |
|------|---------|
| `run_migrations.php` | Run database migrations safely on any school |
| `fix_sort_order.php` | One-time fix: sets sort_order for existing exam subjects |

---

## STEP 2 — Run the migration script on the target school database

After copying the files, visit this URL in the browser:

```
http://localhost/schoolmanagementsystem/SCHOOLFOLDER/run_migrations.php?key=migrate2026
```

Replace SCHOOLFOLDER with the actual folder name (e.g. school2, kutus, etc.)

This will:
- Add `sort_order` column to `exam_subjects_new`
- Add backup SMS columns to `school_settings`
- Add `sms_balance` column
- Add finance access columns
- Create `system_settings` table
- All safe to run multiple times — already-done steps are skipped

---

## STEP 3 — Run the sort order fix (one time only)

Visit:
```
http://localhost/schoolmanagementsystem/SCHOOLFOLDER/fix_sort_order.php
```

You should see: "Updated X subject rows across Y exams."

After this, the Arrange Subjects feature will work correctly.

---

## Files you do NOT need to copy

These files contain school-specific data and configuration — do NOT overwrite them:

- `config/database.php` — has the school's own DB name
- `config/activation_config.php` — has the school's activation key
- `.env` — has DB credentials
- `backups/` folder — school's own backups
- Any `debug_save_*.txt` files — delete these, they're temporary

---

## Quick copy command (PowerShell)

To copy all updated files to a school folder (replace TARGETFOLDER):

```powershell
$src = "sms"
$dst = "TARGETFOLDER"

$files = @(
    "new_exams.php",
    "send_results_sms.php",
    "sms.php",
    "super_admin_dashboard.php",
    "backup_settings.php",
    "manage_credentials.php",
    "run_migrations.php",
    "fix_sort_order.php",
    "includes\header.php",
    "includes\finance_access_check.php"
)

foreach ($f in $files) {
    $source = Join-Path $src $f
    $dest   = Join-Path $dst $f
    if (Test-Path $source) {
        Copy-Item $source $dest -Force
        Write-Host "Copied: $f"
    } else {
        Write-Host "MISSING: $f"
    }
}
Write-Host "Done. Now run: $dst/run_migrations.php?key=migrate2026"
```

---

## Summary of all changes made (this session)

1. **Exam subject reordering** — drag/arrow buttons to arrange subject columns per exam
2. **Enter key navigation** — Enter moves down to next student (same as Tab)
3. **Export/Template respects stream filter** — only downloads selected stream's students
4. **Template OUT OF row is blank** — teachers fill in marks without pre-filled values
5. **SMS message improvements** — "Adm:" prefix, "out of" instead of "/", class + stream positions, school name in footer
6. **Backup improvements** — mysqldump auto-detection, PHP fallback, upload & restore
7. **Finance modal** — removed debug info
8. **SMS credits** — button in header next to Activate Subscription
9. **Settings page** — redesigned with tabs (System / SMS / Payment)
10. **manage_credentials.php** — created for mainschool (was missing)
