# AGENTS.md

Guidance for agents changing this repository: First Nations Broadcasting public website, Drupal 11.4.11, run with Docker Compose.
Originally derived from commit `24b8963`; includes the static export fix and S3 publishing notes. Where this file and the code disagree, trust the code and update this file.

## Environment

| Item | Value |
| --- | --- |
| Core | Drupal 11.4.11 (`composer.json`, `composer.lock`), Drush ^13.6 |
| App image | `drupal:11.4.11-apache`, pinned by digest in `Dockerfile` |
| Database | MariaDB 11.4.13, pinned by digest in `compose.yaml` |
| Services | `db`, `app` (http://localhost:8080, bound to 127.0.0.1), `publisher` (static export worker) |
| Paths in container | root `/app`, docroot `/app/web`, private files `/var/drupal/private`, export jobs `/var/site-publish` |
| Host needs | Docker Compose plugin, Python 3.9+; `install-site.sh` also needs host `php` |
| Tests / CI / linters | None in the repository |

Required env vars (`web/sites/default/settings.php` throws without them): `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `DRUPAL_HASH_SALT`, `DRUPAL_TRUSTED_HOSTS`.
If `APP_ENV` is not `local`, the database connection requires TLS with the RDS CA bundle (`DB_SSL_CA`, default `/app/docker/rds-global-bundle.pem`).

**Code is baked into the image.** Only `config/static-publish.yml` is bind-mounted. Editing files on the host changes nothing in a running site until you rebuild.

## Layout

| Path | Contents |
| --- | --- |
| `web/modules/custom/fnb_site/` | `fnb_page` content type, seed pages, `fnb_editorial` text format, stream settings, live player |
| `web/modules/custom/site_content/` | Components, schema and update hooks, editorial workflow, draft preview, page publishing, static export |
| `web/themes/custom/fnb/` | Theme (no base theme): `css/site.css`, `js/site.js`, templates, `assets/source/` images |
| `web/sites/default/settings.php` | Environment-driven settings |
| `config/static-publish.yml` | Non-secret static publishing settings (disabled by default) |
| `docker/` | Apache vhost (includes TV stream proxy), `healthz.php` |
| `scripts/`, `*.sh` | Runtime, backup, restore, rebuild and packaging tools. Also `import-fnr-source.php`, `audit-site.php`, `remove-unused-blocks.php` (Drush scripts, see Commands) |
| `build/` | Core and image provenance, lock hash |
| `deploy/static/` | Example IAM, CloudFront and credential files |
| `docs/` | `source-inventory.md` (page inventory); `DEPLOYMENT.md` (local S3 publishing only; other deployment not written) |

Not in Git (do not edit or commit): `vendor/`, `web/core/`, `web/*/contrib/`, Drupal scaffold files, `.secrets/`, `backups/`, uploaded files. There is no `config/sync/` directory.

## Commands

| Goal | Command | Effect on data |
| --- | --- | --- |
| First install into an empty checkout | `./install-site.sh [PORT]` | Creates secrets and database |
| Start | `./start.sh` | Keeps data |
| Start after code changes | `./start.sh --build` | Rebuilds image and clears cache; **does not run database updates** |
| Run database updates | `./scripts/compose exec -T app vendor/bin/drush updatedb -y` | Changes database |
| Clear cache | `./scripts/compose exec -T app vendor/bin/drush cr` | None |
| Stop | `./shutdown-site.sh` | Keeps data |
| Back up | `./backup.sh [NAME]` | Writes `backups/NAME.tar.gz` |
| Restore into a new directory | `./restore.sh BACKUP NEW_DIR NAME [PORT]` | Creates a new site |
| Replace this site from a backup | `./startup-site.sh [BACKUP]` | **Destroys current containers, volumes and image** |

To update a running local site from `main`: back up, `git pull --ff-only`, `./start.sh --build`, then run database updates.

Always use `./scripts/compose` rather than bare `docker compose` (it supplies the env file).

### Drush scripts

`scripts/` is copied into the image (`Dockerfile`), so after `./start.sh --build` run `drush php:script scripts/NAME.php` from `/app`. If the image has not been rebuilt since the script was added, drush reports `Unable to find` the file; either rebuild or copy the script in and run it from `/tmp`:

```sh
./scripts/compose exec -T app sh -c 'cat > /tmp/NAME.php' < scripts/NAME.php
./scripts/compose exec app vendor/bin/drush php:script /tmp/NAME.php
```

| Script | Purpose |
| --- | --- |
| `audit-site.php` | Read-only list of unused blocks, single-block wrappers and unreferenced theme images |
| `remove-unused-blocks.php` | Deletes blocks that no page, block or revision uses. Preview by default; `-- apply` deletes. Back up first |
| `import-fnr-source.php` | Copies text, images and audio from firstnationsradio.org. Preview by default; `-- apply` saves |

`drush updatedb` prints `The directory /app/config/sync/ does not exist`. This is expected (there is no `config/sync/`) and does not stop updates.

### Checks available without a running site

```sh
for f in $(git ls-files '*.php' '*.module' '*.install'); do php -l "$f"; done
for f in $(git ls-files '*.sh') scripts/{backup,restore,compose,fetch-rds-ca,static-publish-worker}; do sh -n "$f"; done
python3 -c 'import ast,glob; [ast.parse(open(f).read()) for f in glob.glob("scripts/*.py")]'
```

(The second line uses bash brace expansion.) These check syntax only. Behaviour must be verified in a running site, so say so if you could not do that.
Sandboxed agents may be unable to pull the pinned images or Composer packages; check this early. Small stand-ins for Drupal classes can exercise isolated logic, but do not replace a site test.

## Hard rules

- Ask before running anything that destroys data (`startup-site.sh`, `docker compose down --volumes`) or publishes to S3.
- Never commit secrets. AWS credentials come from environment variables, a task role, or the untracked `.secrets/static-publish.yml`.
- `install-site.sh` sets the administrator to `admin` / `admin`. It is for local use only; change it before the site is reachable by anyone else.
- Do not delete or renumber existing update hooks.
- Content lives in the database and is edited by people. Never overwrite it without a guard that detects editor changes.

## Working with the site owner's running site

- `localhost:8080` is on the user's computer. A cloud or sandboxed agent cannot reach it; give commands to run and ask for the output.
- The Compose service is called `app` (not `php`), so use `./scripts/compose exec app vendor/bin/drush ...`.
- A cloud agent cannot delete GitHub branches; give the user `git push origin --delete BRANCH` and `git fetch --prune`.
- Give long commands as single lines; wrapped commands have been run with arguments missing.
- The user's `config/static-publish.yml` holds local destination settings that differ from the repository. Do not commit them or overwrite them.

## Conditional specifications

### If you change fields, bundles, layouts, roles, workflow or editor settings (`site_content`)
1. Add the next `site_content_update_NNNN()` to `site_content.install` (latest is `8055`, so next is `8056`).
2. **Also call it from `site_content_install()`**, which lists update functions explicitly. Otherwise fresh installs miss the change.
3. Make it idempotent. Use `site_content_add_field()` for new fields.
4. Preserve translations and revisions. Save content changes as new revisions, and use a transaction for multi-entity changes.
5. If a new field is translatable, pass `$translatable = TRUE`.
6. Grant `site_editor` any new permission it needs.
7. Rebuild, then run `updatedb`. Test on both an upgraded copy and a fresh install.

Note: fresh install runs the base install steps, `install_header`, then `8021`–`8055`. It does **not** call `8001`–`8020`, so some homepage restructuring done there (for example `8014`) may be absent on a fresh install. Do not assume fresh and upgraded sites have identical content.

### If you add a component bundle
Also update: `target_bundles` on `field_site_sections` and `field_sc_items`; the `site_editorial` workflow; `site_editor` permissions; the bundle lists in `site_content_form_alter()` and the moderation widget alter in `site_content.module`; `ComponentRenderer::build()`; and the templates and CSS. `site_content_update_8021` and `8034` are examples (not necessarily complete for every item).

### If you change `fnb_site.install`
- `fnb_site_update_11001`–`11011`, `11015` and `11016` re-run `fnb_site_install()`, which **overwrites page `body` values**. Do not copy that pattern. Write a targeted update instead (next is `11053`).
- `site_content` removes `body` from the page form and display. Visible content is in `field_site_sections`, so editing seed `body` HTML does not change an installed site.

### If you change rendering or markup
- Rendering path: `site_content_preprocess_node/page()` → `ComponentRenderer` → `templates/site-content-component.html.twig`.
- `/fnb/news` is an editable `fnb_page` in the FNB site (stored internally as the `/news` alias). Its `news_listing` component automatically discovers FNB `site_news_item` blocks; nested references may remain for editing but are not required to display a story. Preserve story migration from legacy `fnb_news` nodes.
- The FNB component bundles, `field_sc_layout` options, renderer and Twig templates are shared by `/fnb`, `/fnr` and `/darwinfm`. Keep imported block content site-scoped with `field_site_id`; do not clone the layout definitions per site.
- `fnb_site_update_11041` imports DarwinFM home, Sponsorship and Contact content using the existing component bundles and adds the corresponding menu links. It only seeds the homepage when its sections and body are empty. Fresh installs run the same import from `site_content_install()` after creating the site shells.
- `fnb_site_update_11042` imports First Nations Radio public pages and source media into existing shared components. It preserves populated pages and the installed FNR header logo, and only seeds the homepage if its sections and body are empty. Radio and TV/EPG controls use `fnb_site.settings` stream values; fresh installs call the same importer from `site_content_install()`.
- `fnb_site_update_11043` replaces the imported FNR weekday image grid with a link to the dynamic FNB Watch Live guide, and removes those unused theme assets. It uses the `site_content.watch_live_id` state key rather than a hard-coded node ID.
- `fnb_site_update_11044`–`11047` copy and repair the FNB Watch Live television/EPG component and place it last on the FNR home page with FNR site scope. They are also invoked during fresh installs.
- `fnb_site_update_11048` restores the FNB shared header only if its entity was deleted, using the theme logo and structured navigation; it updates the FNB state mapping without replacing FNR or DarwinFM headers.
- `fnb_site_update_11049` points the FNR First Nations Radio header link to `/fnr/first-nations-radio` and refreshes the unchanged imported page from the public source using existing components. It skips the content replacement if the imported component list has editorial changes.
- `fnb_site_update_11050` converts the FNR broadcaster profile to the shared photo-and-text component with the image on the left. `site_content_update_8051` adds site scoping to photo components.
- `fnb_site_update_11051` adds missing source sections to the FNR radio page and allows `<audio>` in `fnb_editorial`. `scripts/import-fnr-source.php` fetches exact text and media from firstnationsradio.org (preview unless passed `apply`).
- `fnb_site_update_11052` points FNR header and footer About, Sponsorship and Contact links at the FNR nodes.
- The outbound site path processor must stay below priority 300 so core applies path aliases before the site prefix is added. The inbound processor resolves the FNR and Darwin FM pages that share names with FNB pages.
- The `field_site_id` labels and FNR/Darwin FM chrome titles come from `fnb_site.settings:sites`; keep that config as the source for display names.
- Update `8048` transfers legacy News revision content into `site_news_item`, removes `field_photo_zoom` after mapping it to `field_photo_action`, and replaces retired layout choices with `default`. If a legacy News node has translations that cannot be transferred safely, the old bundle is retained and logged rather than deleted.
- Keep cache metadata: add tags, contexts and access dependencies for anything new you load.
- Resolve entities through `DraftPreview::resolve()` so drafts and languages work.
- Nesting is capped at depth 15 with cycle detection; keep both.
- Headers and footers are shared blocks found through `site_content.header_ids`/`footer_ids` by site, with `header_id`/`footer_id` as the FNB fallback. `fnb_site.site_page_ids.<site>` identifies the FNR and Darwin FM home pages. `showreel_id` and `watch_live_id` identify special pages. Do not hard-code entity IDs.
- Component labels ending in ` — page layout` have special handling (no edit pencil).
- Older update hooks match content by page title, label or text. Renaming content does not re-run them.

### If you change the Background colour option
- `field_sc_tone` (label **Background colour**) is a list field on `site_component`, `site_photo`, `site_youtube`, `site_footer` and the `fnb_page` node. Hooks: `site_content_update_8052` (blocks), `8053` (footer), `8054` (photo, video, pages), `8055` (the full colour list). Block and node storage are separate, so a list change must update both (see `8055`).
- Eleven colours: white, cream, grey, sand, sky, ochre (dark text) and black, charcoal, ocean, forest, rust (white text). Keys are the CSS class suffixes.
- Applied as `sc-component--tone-*` on blocks (`site-content-component.html.twig`), `site-tone--*` on the header and footer (they override the `site-palette--*` colour scheme via `--site-chrome-*` variables), and `site-main--tone-*` on `<main>` for a page (`page.html.twig`, set in `site_content_preprocess_page()`).
- The field is hidden from view displays; it only drives classes. An empty value changes nothing.
- When a page has no page-level colour, the page-title ribbon takes the first block's colour and the space above the footer takes the last block's (`:has()` rules at the end of `site.css`). A page-level colour wins.
- To add a colour: add it to the list in a new update hook (update both storages), then add matching rules for the three class families in `site.css`. Rich-text `bg-white` and `bg-black` classes also still work.

### If you change styles or front-end behaviour
- Site CSS is `web/themes/custom/fnb/css/site.css`; many rules are minified on long lines, and later rules override earlier ones. Search the whole file for a selector before adding one.
- Editor-only assets are in `site_content/css` and `js`, declared in `site_content.libraries.yml`.
- FNB page titles render in the compact `.page-title-ribbon` below the shared header, aligned to the screen's left edge. The moderation-state widget belongs at the top of the left edit column. Draft preview, live view and publish-component actions belong in Drupal's node local-task tabs for FNB pages, not in a custom ribbon or edit form.
- New rich-text elements or classes must be allowed in the `fnb_editorial` filter **and** CKEditor source editing settings, through an update hook.
- YouTube videos use the `site_youtube` bundle with `youtube-nocookie.com` embeds. Do not paste iframes into rich text.
- Check narrow screens. Breakpoints in use include 520, 560, 760 and 900px, plus container queries.
- Image provenance is recorded in `assets/source/README.md`; add new source images there.

### If you change the live Radio / TV players
- The stored layout key is `radio_player` for **both** radio and television; `field_live_service` selects which.
- Player code spans `fnb_site.module`, `fnb_site/templates/components/fnb-live-player.html.twig`, and fields on the block (`field_player_entries`, `field_radio_common_js`).
- Stream URLs are Drupal config (`fnb_site.settings`), edited at `/admin/config/media/fnb-streams`. Changing `config/install/` does not affect an installed site.
- A new station needs changes in the config schema, install defaults, `FnbStreamsSettingsForm`, `fnb_site_stream_variables()` and an update hook.
- `[stream:ID]` tokens in player HTML are replaced at render time.
- TV streams from `stream.aboriginalbroadcasting.org` are relayed same-origin through `/quickroll4/` in `docker/apache.conf`. Only channels `broadcast1`–`4` and `schedfeed1.cgi` pass. A new feed needs the proxy rule (and for streams, the rewrite regex in `fnb_site.module`) updated. This proxy does not exist on a static S3 host.
- Player HTML and JavaScript are output raw. Keep those fields restricted to `administer site configuration` (`site_content_entity_field_access()`).
- Scripts load from jsDelivr at floating versions (`@1`, `@1.19`), so upstream releases can change behaviour.

### If you change how the site is distributed for review
- `review-kit/make-review-kit.sh BACKUP [TAG] [--no-push]` builds a multi-arch (Windows and Apple Silicon/Intel Mac) image to `ghcr.io/firstnationsbroadcasting/fnb-website:TAG`, scrubs accounts and emails from a copy of the backup database, and writes `dist/fnb-review-kit.zip` (compose file, database, files, Start/Stop scripts, guide). Reviewers install only Docker Desktop.
- The kit's admin password is set to `review` on first start; other accounts are blocked. Keep `review-kit/template/` in step with `compose.yaml` environment settings (it is a separate, simplified copy without the publisher).
- Start scripts open http://localhost:8080, which shows the site chooser (`fnb_site_preprocess_page()`). The owner reported the kit working on 8 December 2026, before that address change. The image visibility (public or private) is set on GitHub.

### If you are asked to publish to S3 or debug a publish
Follow `docs/DEPLOYMENT.md`. In short:
- `site.source_url` must be `http://app:8080` and `source_host` `localhost`. Inside the publisher, `localhost` is the publisher itself.
- Credentials come from `aws-vault`, profile `larrakia-deployer`, passed into the `publisher` container only: `aws-vault exec larrakia-deployer -- ./scripts/compose up -d --no-deps --force-recreate publisher`
- Recreating the publisher any other way drops them. Check with `./scripts/compose exec -T publisher aws sts get-caller-identity`.
- The job message hides AWS errors. Run the `aws` command in the publisher to see them.
- Run **Export only** first. Publishing can delete files under the destination prefix.

### If you change publishing, preview or workflow
- States are `draft` and `published`; default is `draft`.
- "Publish page and its components" is `PagePublisher`: one language, dependencies first, locked, transactional, with a signed fingerprint of the reviewed revisions. It includes header and footer drafts, and does **not** deploy to S3.
- Draft preview must never be cached (`DraftPreviewSubscriber`, `DraftPreviewRequestPolicy`).

### If you change static export or S3 publishing
- Flow: `StaticPublishForm` → `PublishJobs` → `scripts/static-publish-worker.php` → `StaticExporter` → `S3Publisher`.
- Add any new setting to the allowed-key list and defaults in `PublishSettings::load()`; unknown keys are rejected.
- `system.site` `page.front` may be an alias or `/node/ID`. Resolve it through `path_alias.manager`; never compare it to one form only (`Multilingual::nodeUrl()`).
- Every link form of a page (front URL, alias, `/node/ID`) must be mapped in `StaticExporter::$pages`.
- Twig `escape('css')` turns `/` into `\2F `. The exporter decodes CSS escapes before resolving `url()`.
- Asset paths in inline `style` attributes must stay root-relative: browsers resolve `url()` in a CSS custom property against the stylesheet that uses it. The export therefore has to be served from a domain root.
- TV streams and the programme guide use `/quickroll4/`, proxied by Apache. A plain S3 / CloudFront export has no such route, so they will not work there without an equivalent.
- To diagnose a failed export, read the job message at `/admin/content/site/publish` and `./scripts/compose logs publisher`. The exporter stops at the first error, so rerun after each fix.
- The `publisher` service runs the same image as `app`; rebuild with `./start.sh --build` so both get code changes.
- The exporter fails on local Drupal forms, unknown internal links with unsupported extensions, and a missing front page. New file types must be added to its extension list.
- Never expose credentials or process output in the UI or job files.
- `S3Publisher::publish()` takes an injectable runner; use it to test without AWS.
- Keep `publish.enabled: false` in the committed file unless asked.

### If you change dependencies, core or base images
- Keep `composer.json`, `composer.lock`, `Dockerfile`, `compose.yaml`, `build/runtime.json` and `build/provenance.json` consistent, including `composer_lock_sha256`.
- Restore requires `composer.lock` and `provenance.json` to match the backup **byte for byte**. Take a backup first and expect older backups not to restore onto the new source.
- Add contributed modules with Composer, never by committing them.

### If you add or rename a top-level file or directory
The image deliberately excludes `README.md`, `AGENTS.md`, `docs/` and `deploy/` (also listed in `.dockerignore`); they live in Git only and are not part of `backup.sh` archives. Do not add them back to the `Dockerfile` or the `tar` list.
Update every relevant list: `Dockerfile` `COPY`/`chmod`, the `tar` list in `scripts/backup`, `CODE` in `scripts/make-zip.py`, and `.gitignore` / `.dockerignore`.

### If you deploy or restart non-local environments
`docs/DEPLOYMENT.md` covers publishing to S3 from local Compose (credentials via `aws-vault`, profile `larrakia-deployer`). ECS/RDS deployment is not written. Do not infer a procedure; ask.

## Code conventions

- Custom PHP: PSR-4 under `Drupal\<module>\`, two-space indent. Newer code is often compact with long lines; match the file you are editing.
- Hooks are procedural functions in `.module` and `.install` files.
- Some code is single-language by description but language-aware in practice (`Multilingual.php`). The modules declare no language dependency; keep language handling intact.

## Known issues

Found by reading the code; not reproduced in a running site. (The owner reported export and S3 publishing working after the fix in `b846b7f`.) Remove entries once fixed.

| Issue | Impact |
| --- | --- |
| `scripts/rebuild-site.py` checks volume label `io.trovio.site-root`; `compose.yaml` sets `io.site.site-root` | `./rebuild-site.sh` should fail ownership checks whenever project volumes exist |
| Its `idle_publisher()` looks for `Drupal\trovio_content\...\PublishJobs`; the class is in `site_content` | The guard against interrupting a publish job never fires |
| Archive names differ: `make-zip.py` writes `fnb-drupal-website.zip`; `make-zip.sh` help and `rebuild-site.py` use `trovio-drupal-website` / `fnb-drupal.zip` | `--archive` would not preserve the previous ZIP; instructions are wrong |
| `scripts/backup` omits `install-site.sh`, `rebuild-site.sh`, `make-zip.sh` (and the image does not contain them) | Sites restored from `backup.sh` archives lack these tools |
| Publish job messages do not include the underlying AWS or HTTP error | Diagnosis needs the manual checks in `docs/DEPLOYMENT.md` |
| Live TV and the programme guide depend on the Apache `/quickroll4/` proxy | They do not work on a plain S3 / CloudFront copy |

Do not fix these as a side effect of unrelated work; raise them or fix them when asked.

## Before you finish

1. Run the syntax checks.
2. If a site is available: `./start.sh --build`, `updatedb`, `drush cr`, then check affected pages both logged out and as `site_editor`, in draft and live views.
3. Report what you verified and what you did not.
4. Update `README.md`, `docs/` and this file if behaviour, commands or structure changed.
