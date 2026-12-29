# Apps

Apps puts a catalog app on a domain. It replaces the old Easy Installer, which stays
disabled (security item C5): no customer-supplied URL, no HTTP download, no unpack by root inside
a customer folder.

## Design

- **JSON manifests.** Each app is `kloxo/file/apps/<id>/manifest.json` plus the templates and
  scripts named in that file. The catalog is in the repository. There is no remote catalog.
- **Pinned versions.** Every manifest names one version, an `https` download URL and a SHA-256.
  The download is refused when the hash does not match.
- **JSON registry.** Installed apps are listed in `etc/conf/apps-installed.json`. The file stores
  the install id, domain, folder, created names, private directory and the previous document root.
  It does not store the admin password.
- **Site user.** Download placement, undo, backup, restore, upgrade and clone run as the site's
  Unix user, on that site's PHP. The worker supplies `str_contains` and the other PHP 8 string
  checks when the site PHP is 7.4. Root does not write or delete inside the customer folder.

## What the panel can do

From Domain Home, in the Apps section, after the login, the CSRF token and `KloxoAppsJobs::mayManage()`. Each app tile shows the manifest description. Choosing a tile opens the install page (`a=show&sa=clickinstall&app=<id>`). The last tile is **Apps** and opens the catalog page (`a=show&sa=clickinstall`). Domain Home does not print the install form. An old Domain Home link with `app=` redirects to that page.

The Apps page opens on Applications. WordPress is a wide featured card with its screenshot. The other apps are poster cards with a screenshot, logo, description and Install. Category chips and a search box filter the catalog. The back control is a `<` button on the left of the Apps title and returns to Domain Home. The numbers at the top open Installed, the whole account, or the catalog.

Before an app is installed, the panel checks the site PHP version, the PHP extensions the app and the unpacker need, and MariaDB when the app uses a database. A missing extension is installed with apt, then PHP-FPM is reloaded and the check runs again. The app archive is downloaded before the job starts. If a component is still missing, or the archive cannot be downloaded, the app is not installed and the reasons stay on the form. **Installed** switches to a tab on the same page. **This domain** lists the apps on the domain that is open. **Whole account** shows a domain list and the apps on each domain, including a domain that has none yet. Choosing a domain narrows that list. Each install uses the full width, with Site, Admin, Clone, Upgrade, Backup, Restore and Uninstall as rectangular tiles: an icon, and the name under it. A new install still goes on the domain that is open. Uninstall is one click, then a confirmation: the page shows each deletion step first, and nothing is removed until the signed-in account confirms. Uninstall deletes the app files and, when the install created them, the database and the database user.

- Install into an empty folder (or the domain root when the manifest allows it).
- Uninstall a recorded install after the step list and a confirmation. Old records without a `created` list refuse to
  delete files when the folder holds anything besides `.well-known` and `cgi-bin`.
- Back up the files, the private directory and the app database outside the web root (mode 0600),
  and restore that backup. Backup waits for the copy to finish, and the result stays on the Manage tab. Restore refuses `..`, absolute paths and links.
- Upgrade: back up first, download the pinned archive, keep the manifest `keep` paths, run the
  app upgrade script, and restore the backup if the site does not answer.
- Clone the files and the database into an empty folder of the same site user, then rewrite the
  config and the site URL.

A weekly cron job (`kloxo/file/cron/kloxo-app-updates`) writes `log/apps-updates.json`. Newer
upstream versions are shown for review. The job does not change a pinned manifest and does not
upgrade an installed app.

WordPress is listed first. The catalog also includes Grav 2.2.48, a flat-file CMS with no database.
Grav setup writes the site title and the first admin account. A local PHP run of that setup
answered the home page and issued an admin API token; a live Ubuntu install is UNVERIFIED.

Live install, remove, backup, upgrade and clone on Ubuntu are UNVERIFIED. The behaviour above is
covered by `tests/p2/test_apps.php` and `tests/p2/test_apps_jobs.php` with fake databases and
local archives.
