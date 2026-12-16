# Unraid Docker Page Speedup

This fork of ghzgod's Unraid Docker Page Speedup keeps the Docker template cache and five-second stats interval. Three optional settings reduce work in the shared webGUI layout, on the Docker page with Docker Folders, and on Community Applications Home.

## Install or upgrade

Use **Plugins > Install Plugin** with this URL:

```
https://raw.githubusercontent.com/adierkens/unraid-docker-page-speedup/main/docker.page.speedup.plg
```

The fork uses the same plugin ID and settings as the original. Install only one copy. Back up `/boot/config/plugins/docker.page.speedup/docker.page.speedup.cfg` before switching. An in-place upgrade from 2026.12.07 preserves the settings and recognizes the existing Docker patches with their original `.dpspeedup.orig` backups. Future update checks use this fork.

The patcher checks exact file hashes for **Unraid 7.3.2** and, when Apps Home is enabled, **Community Applications revision `43a9a025`**. Other versions or local edits may prevent Apply. Disable the relevant options before updating Unraid or Community Applications.

## Settings

Open **Settings > Utilities > Unraid Docker Page Speedup** or click the plugin's bolt icon. The last three settings default to off, including on upgrades.

| Setting | Default | Effect |
|---|---|---|
| `TEMPLATE_CACHE` | `1` | Caches directory listings and parsed template XML for one Docker page request. Set to `0` to restore stock. |
| `STATS_INTERVAL` | `5` | Refreshes Docker stats every 1, 2, 3, 5, 10 or 15 seconds. `1` restores stock. Changes take effect when the collector next starts. |
| `NCHAN_BATCH` | `0` | `3` checks worker names, namespaces and exact script arguments in `/proc` across the webGUI. Unconfirmed matches use Unraid's original check. Skips matching Docker log theme writes and redundant temperature and disabled NUT footer checks. Dashboard also checks for a running `upsmon`. |
| `DOCKER_SPINNER` | `0` | `1` skips the initial loading overlay when Docker Folders is visible and hides both the native table and its buttons. Native requests, rows, actions and polling continue. |
| `CA_HOME` | `0` | `1` speeds up six Home rankings and the compatibility lookup. Skips writing unchanged converted templates when the plugin support index matches. Private template checks and moderation still run. |

**Apps can report Modified Code** while `CA_HOME` is enabled. This option patches only `community.applications/include/exec.php`. It leaves the manifest, helpers, Apps page, search and warning behavior intact. Turn it off and apply before updating Apps.

## Rollback

Set any new option to `0` and click **Apply** to restore that file. To return to the original two optimizations, disable all three new options. Removing the plugin through **Plugins** restores all five managed files and removes the plugin settings. No running service or stats collector is restarted.

The plugin stages and lints replacements before touching live files in RAM. It checks the originals, existing patches and backups on every apply or removal. If a check fails, look for `docker-page-speedup` in syslog. Preserve both the live file and its adjacent `.dpspeedup.orig` for comparison with the matching release. Resolve any mismatch before retrying. A reboot reinstalls the plugin with its saved settings.

## Build and test

Run `./build.sh [version]` to regenerate the self-contained `docker.page.speedup.plg`, then `php tests/package.php` to compare the embedded files and check the update URL.

The offline integration suite uses PHP 8.1+ with DOM and Node.js. Set `DPS_FIXTURES` to a directory outside the checkout and run `php tests/lifecycle.php`. The test uses temporary copies of the following files from the matching plugin directories under `/usr/local/emhttp/plugins/`. Keep all fixtures outside Git.

| Plugin | Files | Fixture names, in order |
|---|---|---|
| `dynamix` | `include/DefaultPageLayout.php`, `include/ThemeHelper.php` | `layout.original`, `ThemeHelper.original` |
| `dynamix.docker.manager` | `include/DockerClient.php` (stock and 2026.12.07 patched), `nchan/docker_load` (stock), `DockerContainers.page`, `log.htm` | `DockerClient.original.php`, `DockerClient.test.php`, `docker_load.original`, `DockerContainers.original`, `DockerLog.original` |
| `community.applications` | `include/exec.php`, `include/helpers.php` | `ca-exec.original`, `ca-helpers.original` |
| `nut-dw` | `include/nut_config.php`, `nutFooter.page` | `NutConfig.original`, `nutFooter.original` |
| `dynamix.system.temp` | `TempButton.page` | `TempButton.original` |
