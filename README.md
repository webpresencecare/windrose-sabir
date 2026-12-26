# Windrose Sabir - Languages

> Part of **[the Windrose Suite](https://www.webpresencecare.com/windrose/)**: WordPress for networks of sites, private by default, multilingual if you want it, free for everyone. Each Windrose plugin and theme works on its own.

Multilingual add-on for [Multisite Language Switcher](https://wordpress.org/plugins/multisite-language-switcher/) (MSLS), part of the Windrose Suite. One site per language, as MSLS does; Windrose Sabir adds what a multilingual network needs on top: **language groups** (which sites are translations of each other, and the main site of each group), **Copy** (a post copied to another language as a linked draft, with its media), the **language item** block for the Navigation block, a clean-up of **translation links** that no longer fit their group, and the **Logbook** export of the network's languages and translations.

Requires WordPress 7.2, PHP 8.4 and Multisite Language Switcher (`Requires Plugins`). Network-activated only.

Windrose Sabir is tested with Multisite Language Switcher 3.2.0, on WordPress installations with one network. On an installation with several networks, each network would have its own language groups (they are network options and site meta), but that has not been tested.

## What it does

- **Main site of a group** (optional): the site of the source language. With Windrose Anchors 0.4.0 or later active, Anchors' "Follow language groups" makes it the media hub of the group's sites: Sabir answers Anchors' filter `windrose_anchors_group_hubs` (site ID => main site ID); nothing happens without Anchors.
- **Copy** (module): the editor's **Languages** panel (`PluginDocumentSettingPanel`) lists the other sites of the group with the post's translation there (title, status, edit link) or a box "Copy to <language>", and says beforehand what happens to the media (for example "1 image or file will be shared with the network first.", from the text `%d image or file will be shared with the network first.`). "Copy as drafts" makes, on each chosen site, a **draft** by the person who copies, linked as translation in MSLS (the new draft joins the source's existing set). Also a bulk action "Copy to <language> as drafts" in the post lists. Copy runs MSLS's content import pipeline (`ContentImporter::import_content()`, its hooks and add-on importers run) with Windrose Sabir's own importer for every type (`msls_content_import_<type>_importer`), because Copy treats each part its own way (below), and it writes the translation links itself: with MSLS 3.2.0, an import started outside wp-admin, as the Languages panel's REST request is, would save its links in the option `msls_0` (`Options::create()` takes the post ID it is given only when `is_admin()` is true). Copied: title, blocks, excerpt, parent (its translation), menu order, discussion, password, featured image, terms, custom fields of an allow list (`_wp_page_template`, `footnotes`; filter `windrose_sabir_copy_meta_keys`), the post format. Checks: Copy on, both sites in the same group, the content type copied from this site, `read_post` here (`edit_post` for a password-protected post), the post type's `create_posts` **on the target site**, no translation there yet. Content passes the **target site's KSES rules** for the person (core's filters set up again on each switch). If something fails, the draft and its file copies are deleted; whatever an importer left switched is restored.
- **Media in a copy**: the panel's "Images" choice (REST `images`): network items (default) or "Copy the files to each site". With network items, Windrose Anchors 0.4.0 or later and the target site allowed, an image of the target's media hub (the source is that hub, or the image is a network item of it) becomes a **network item** there; a hub image not shared yet is **shared first** when the person may share it on the hub (`upload_files` and `edit_post` on that item, Windrose Anchors' own rule, `Hub::can_share()`: Anchors 0.6.4 or later; with an older Anchors the file is copied); the hub's own item when the target is the hub. An image attached to a post not published yet on the hub (a draft prepared in several languages) becomes a network item too with Anchors 0.5.0, when the person may read that post there. Any other case (file copies chosen, no Anchors, another hub, no right to share) **copies the file** into the target's media library through core's sideload (title, caption, alt, description; files only from inside the source's uploads folder; a later copy of the same file reuses it, `_windrose_sabir_source`). A file is copied only for people who may read the media item on the site that holds the file: an item anyone can see on the web (not private, attached to nothing or to a published post), else `read_post` on it there, else `read_post` on the post it is attached to (an image someone else put into the person's own draft), as core decides for media in the REST API. A post's content can name any attachment ID, so the right to copy the post says nothing about its media: a private item, or the image of someone else's draft, is not copied and its title is not shown. Then, and without the right to upload on the target, the content keeps the file's address. Block references move (`id`, `mediaId`, `ids`, `wp-image-<ID>`, `data-id`, file addresses of copies in attributes; classic `<img>` too), read and changed with WordPress's HTML API (`Copy\Tags`): class lists and attributes only, never the post's text. MSLS's `_msls_linked` is never written on a copy.
- **Rights in Copy**: they are asked on the two sites of the copy, and nowhere else.
  - On the source site: `read_post` on the post (`edit_post` when it has a password). Every member of a site may read its published posts, so a Subscriber of the source site passes this check.
  - On the target site: the post type's `create_posts` (a Contributor or more) for the draft, `upload_files` for file copies and network items, `unfiltered_html` for content that skips KSES.
  - Translation links: the new draft is linked in MSLS on the source post, on the draft, and on every post already in the source post's set of translations, on the other sites of the group. No right is asked for these writes, neither `edit_post` on the source post nor anything on the other sites. Someone who may read a post on one site and create drafts on another can therefore take that post's translation slot for the target language; the switcher and `hreflang` follow once the draft is published. An editor of either site can change the link in MSLS's translation box.
  - `GET windrose-sabir/v1/copy/<post>` (what the Languages panel reads) answers everyone who may read the post: the names of the group's sites, the ID of the post's translation on each (drafts included; title, status and links only for people who may read or edit it on its site), and how many media items would go each way.
- **Terms**: the translation linked in MSLS when it exists there; otherwise, by the target site's setting, a term of the same name or a new one, linked (default), or left out.
- **Language item** (`windrose/language-item`, Site Editor module): MSLS's links for the current page; inside a Navigation block one navigation item per language (core's Navigation accepts it through `allowedBlocks`, server and editor), elsewhere a list; or a dropdown (`layout: dropdown`): a native `<details>` element whose summary is the current language, the others in its list (inside a Navigation block with core's submenu classes, so it looks like a submenu; no script). Names in their own language (with the region when two sites share a language), codes (with the name for screen readers), codes and names, or MSLS's labels; `lang`, `hreflang` (short when unique), `translate="no"`; the current language is plain text, not a link (`aria-current="true"`). What it shows follows the network setting `windrose_sabir_language_item`: Windrose Sabir's own settings (display, show the current language, hide languages without a translation or link them to their home page, separator, order: the group's or the current language first), or each site's MSLS settings (its description as the label, codes with the language display "codes" or MSLS's "Flag only", "Show the current blog", "Show only links with a translation", the text of "before/after each item" as the separator; list wrappers and flags left out). Block attributes `display`, `showCurrent` and `hideMissing` override the setting when set; unset, they follow it.
- **Language display** (Network Admin, Windrose Sabir, Modules): MSLS's own switcher shows names (default) or codes through `msls_link_create`, so no flag on the front end; the toolbar (admin bar) follows the same choice, the name or code replacing MSLS's flag after site names (`Toolbar`, `admin_bar_menu` priority 1000, after MSLS's 999); "flags" leaves MSLS as configured. Only once a group exists.
- **Translation links** (Network Admin, Windrose Sabir, Translation links): the links of sites in a group that no longer fit (`no-site`, `missing`, `not-linked-back`, `own-language`, `invalid`), with the post or term and the site; nothing changes until "Remove" is confirmed (row, bulk or all), and each link is checked again first.
- **Site Health**: `windrose_sabir_language_item` (block themes: a language item in the header part, following patterns, template parts and the Navigation menu, also core's fallback menu) and `windrose_sabir_translation_links`.
- **Logbook** (module): Network Admin, Windrose Sabir, Logbook downloads the logbook (JSON, schema 1: groups, sites with locale and BCP 47 tag, translation sets with type, ID, status, address, title) and an address table (CSV, one column per site, one row per set of published translations; cells never start as formulas). The JSON is the network administrator's own record: it names every linked post that is published, scheduled, a draft, pending or private, with its title, so keep the file as you would keep a database export. WP-CLI writes the same export: `wp windrose-sabir logbook export --file=logbook.json --csv=addresses.csv`. With the Logbook module switched off, the screen leaves the menu, and its REST route, the downloads and the WP-CLI command refuse.
- **Modules** (Network Admin, Windrose Sabir, Modules): switches for Copy, Site Editor and Logbook (language groups are always on), and the language display.
- **Per-site settings** in a "Copy (Windrose Sabir)" section of MSLS's settings page (saved by MSLS's form): the content types this site copies, and what Copy does with terms without a translation on this site.
- **Network Admin, Windrose Sabir, Language groups**: groups of sites that are translations of each other, for example "example.com: English, French", while a social wall or a presentation site stays outside every group. Several groups per network are allowed (two independent multilingual projects). A group holds at least two sites and one site per language (MSLS finds a site by its language); a site is in one group at most. DataViews table with search, **Add language group**, **Edit** and **Delete** (with a confirmation), and the list of sites in no group, each with its language and MSLS state ("not set up", "excluded", archived).
- **MSLS follows the groups**, through its documented filters only:
  - `msls_blog_collection_construct`: on a site in a group, MSLS's site list is that group's sites; on a site in no group, it is empty. MSLS uses this list for the language switcher (shortcode, widget, block), the hreflang links, the editor's translation box, the list columns and the admin bar. In a group, the group itself is the site list: MSLS's reference user no longer limits it. Archived, spam and deleted sites are left out (as in MSLS's own list), and MSLS still skips sites where it is not set up or excluded;
  - `msls_supported_post_types` and `msls_supported_taxonomies`: none on a site in no group, so MSLS shows no editor boxes and no list columns there;
  - `msls_output_get_alternate_links` and `msls_output_get_alternate_links_arr`: the hreflang `x-default` link MSLS prints (3.2.0 and later, on a page with several languages) points to the translation on the **main site of the page's language group**, in place of the network's main site or the first site. MSLS's own setting wins: with "hreflang x-default" set to None or to a site (Settings, Multisite Language Switcher), Windrose Sabir changes nothing, and neither when code on `msls_output_get_alternate_links_default` decides the link or other code added an `x-default` link of its own. MSLS's choice also stays when the group has no main site or the main site has no translation of the page. Only the address of that one link changes (`X_Default`); `msls_output_get_alternate_links_default` is not used: MSLS 3.2.0 documents that a callback on that filter takes the place of its own "hreflang x-default" setting ([`Output::get_alternate_links()`](https://github.com/lloc/Multisite-Language-Switcher/blob/3.2.0/includes/Frontend/Output.php)).
- **No group, no change**: until a group is saved, MSLS works exactly as without Windrose Sabir (existing networks are not affected by installing it).
- **Settings, Multisite Language Switcher** on each site: a "Language group (Windrose Sabir)" section naming the site's group and the other sites of it, and a notice at the top when the site is in no group (MSLS's settings then have no effect there).
- **Site Health** (Tools, Site Health), test `windrose_sabir_language_group`: good when the site is in a group with MSLS set up, or in no group without MSLS; recommended when the network has no group yet, when a site in a group has no MSLS language, or when MSLS is set up on a site in no group (add it to a group, or tick MSLS's "Exclude this blog from output").

## Data

| Where | Key | Holds |
|---|---|---|
| Network option | `windrose_sabir_groups` | List of `{ id, label, main }` (`main`: main site ID, 0 for none) |
| Site meta (`wp_blogmeta`) | `windrose_sabir_group` | The site's group ID |
| Network option | `windrose_sabir_modules` | `{ copy, site_editor, logbook }` (booleans, all on by default) |
| Network option | `windrose_sabir_display` | `names` (default), `codes` or `flags` |
| Network option | `windrose_sabir_language_item` | `{ follows: sabir or msls, display: name, code, label or code_name, show_current, hide_missing, separator (up to 8 characters), order: fixed or current_first }`; missing: Windrose Sabir's settings with names, the current language shown, missing translations linked, no separator, the group's order |
| Site option | `windrose_sabir_site` | `{ post_types: list or null (every type MSLS handles), terms: create or skip }` |
| Post meta on a file copy | `_windrose_sabir_source` | `<site ID>:<attachment ID>` of the real file (to reuse a copy) |
| MSLS options | `msls_<post ID>`, `msls_term_<term ID>` | MSLS's translation links, written by Copy through MSLS's option classes |

The site meta is the source of truth for membership; a value naming a group that no longer exists counts as no group. Core deletes a site's meta with the site. The meta is registered (`register_meta( 'blog', ... )`): a value is made a whole number when it is saved, and a site without one reads 0. It is not offered to the REST API: groups are written through the plugin's own routes and screen only, which keep their rules (one site per language). The registration names who may write the value (`manage_sites`).

**Uninstall** removes `windrose_sabir_groups`, `windrose_sabir_modules`, `windrose_sabir_display`, `windrose_sabir_language_item` (every network), the `windrose_sabir_group` site meta, `windrose_sabir_site` and `_windrose_sabir_source` on every site, and the cached update check. MSLS's own settings and translation links (also those Copy wrote), and the drafts and media Copy made, are not touched: MSLS then links the sites of its reference user again.

REST routes (`windrose-sabir/v1`; network administrators only, `manage_network_options`, except `copy/<post>`):

| Route | Methods | Does |
|---|---|---|
| `groups` | GET | Groups with their sites, and every site of the network (`locale`, `language`, `msls` = configured, excluded or missing, `status`, `group`, `settings` link) |
| `groups` | POST (`label`, `sites`, `main`) | Creates a group (201) |
| `groups/<id>` | POST, PUT, PATCH (`label`, `sites`, `main`) | Changes a group |
| `groups/<id>` | DELETE | Deletes a group |
| `groups/preview` | POST (`id`, `sites`) | What saving would do to translation links, read only |
| `settings` | GET, POST (`modules`, `display`, `language_item`) | Module switches, the language display and what the language item shows |
| `links` | GET | Translation links that no longer fit, with names (the dry run) |
| `links/remove` | POST (`items`: site, kind, id, locale) | Removes them, each checked again; answers `removed`, `kept` and the new list |
| `logbook` | GET | Counts and the download addresses (403 while the Logbook module is off) |
| `copy/<post>` | GET, POST (`sites`) | Copy (any logged-in person who may read the post, or edit it when it has a password; the target site's rights are checked per site) |

Errors answer 400 (name missing, too long or taken; fewer than two sites; unknown site; site in another group; two sites with the same language; a main site outside the group) or 404, with a sentence for people. Every success answers with the same body as GET.

Language names come from PHP's intl extension, in their own language ("Français (France)"); nothing is asked from wordpress.org. Without intl the locale code is shown.

**Windrose Common**, the small library every Windrose plugin bundles (it holds the updater), is in `common/`. Its source is the `common/` folder of [Windrose Helm](https://github.com/webpresencecare/windrose-helm): the copy here is replaced as a whole by that repository's `bin/sync-common.sh`, so a change is made there, never in this folder.

## Releasing

For maintainers; a release is made from the `main` branch of this repository.

1. Write the new version in every place that holds it: the `Version` header and the `WINDROSE_SABIR_VERSION` constant in `windrose-sabir.php`, the same constant in `stubs/constants.php`, `version` in `package.json` and `package-lock.json`, and `Stable tag` in `readme.txt`, with a changelog entry there. Then `npm run build`, refresh the translations template, run the checks (both under Development) and commit.
2. When the CI run of that commit is green, push a tag named `v` and the version (`vX.Y.Z`). `.github/workflows/release.yml` then builds `windrose-sabir.zip` with `bin/build-zip.sh` and publishes the release; its notes start with the `Requires at least` and `Requires PHP` headers of `windrose-sabir.php`, which the updater reads (the workflow fails when one is missing or is not a version of two or three numbers). The release is a draft first: the workflow reads its notes back and publishes it only when the two lines are there, each on its own; otherwise it stays a draft, which no site sees.

## Development

JavaScript in `src/network` (the network screens), `src/editor` (the Languages panel) and `src/language-item` (the block's editor side; its `block.json` and front-end style are in `blocks/language-item`), built into `build/` (committed): React with WordPress components and DataViews (bundled: WordPress does not provide it).

```
npm install
npm run build
npx wp-scripts lint-js src
npx wp-scripts lint-style "src/**/*.scss"
```

After every build, `bin/guard-build.mjs` adds the direct access guard to the generated PHP files (`*.asset.php`; `bin/build-zip.sh` refuses a build without it), and `bin/third-party-notices.js` writes `build/third-party-notices.txt`: the npm packages whose code webpack put into the built files (`webpack.config.js` adds that list to wp-scripts' own configuration), each with its version, license and license text.

PHP checks: `composer install`, then `vendor/bin/phpcs --standard=phpcs.xml.dist` and `vendor/bin/phpstan analyse -c phpstan.neon.dist` (PHP 8.4). PHPStan reads MSLS's classes from a folder `.msls` inside this plugin's folder, which git ignores: `bash bin/get-msls.sh .msls` downloads MSLS 3.2.0 from GitHub into it, or make `.msls` a symbolic link to an MSLS folder you already have. PHPStan does not need Windrose Anchors: the methods Copy calls are in `stubs/windrose-anchors.php`.

**PHPUnit** runs in multisite mode against the WordPress test library, never on a site's data. `bash bin/install-wp-tests.sh <folder>` puts WordPress, the test library, a test configuration and MSLS (`<folder>/msls`) into a folder of your choice, for the test database its `DB_*` variables name; `WP_TESTS_DIR` then names `<folder>/develop/tests/phpunit`. The tests take MSLS from the folder `WINDROSE_MSLS_DIR` names, else from `msls` next to the test library (where the script puts it), else from `.msls` in this plugin's folder. They load Windrose Anchors too when they find it: the file `WINDROSE_ANCHORS_FILE` names, else `windrose-anchors/windrose-anchors.php` beside this plugin's folder (a checkout of https://github.com/webpresencecare/windrose-anchors next to this one); `WINDROSE_ANCHORS_FILE=none` leaves it out. Without Windrose Anchors, Copy's network media tests are skipped, as they are on GitHub.

**Browser tests.** The Playwright tests in `tests/e2e/` are not run on GitHub, and nothing in this repository installs or configures Playwright. To run them you need `@playwright/test` and `@axe-core/playwright` installed yourself; a Playwright configuration of your own (`testDir` this folder, `baseURL` the main site's `https://` address, and the stored login of a network administrator whose own language is left at each site's); and WP-CLI (`wp`) on the same machine, working on that network and able to delete folders in its uploads folder. The tests read three environment variables: `WINDROSE_E2E_HOST` (the network's host, default `localhost`), `WINDROSE_E2E_WP_PATH` (the WordPress folder; without it WP-CLI finds WordPress from the folder the tests run in, and the tests ask it for the folder) and `WINDROSE_E2E_DATA` (the `data` folder of the WordPress test library, `tests/phpunit/data` of wordpress-develop, for the test image; no default: the tests stop without it). They expect a test network, never a live one: a subdirectory network on a server with PHP's intl extension, whose main site is named "Windrose" and is in English (`en_US`), with the sites `/fr/` (French, `fr_FR`), `/ar/` (Arabic, `ar`, with its language pack installed, so its admin screens are right-to-left) and `/social/` (named "Social", in English); Multisite Language Switcher 3.2.0 or later active for the network, set up on the main site and on `/fr/`, with its "hreflang x-default" setting on automatic; Windrose Sabir active for the network with its modules on and the language display on names (as on a new network); Windrose Anchors active for the network; and, as the theme of new sites, a block theme whose header holds a Navigation block. They create and delete their own sites (`/sabir-e2e-en/`, `/sabir-e2e-fr/`, `/sabir-e2e-net-a/`, `/sabir-e2e-net-b/`), pages, translation links and, when `/social/` has none, its Multisite Language Switcher settings. While they run, the network's language groups are set aside; afterwards the groups, the group of every site, Windrose Sabir's network settings and the Windrose Anchors settings they change are put back as they were.

**Translations.** `languages/windrose-sabir.pot` is the template translators start from, made with WP-CLI from the PHP files and the built scripts. Refresh it after `npm run build` when texts have changed, from the plugin's folder:

```
wp i18n make-pot . languages/windrose-sabir.pot --exclude=node_modules,vendor,tests,src,bin,stubs,dist --headers='{"Report-Msgid-Bugs-To":"https://github.com/webpresencecare/windrose-sabir/issues"}'
```

**On GitHub**, `.github/workflows/ci.yml` runs on every push to `main` and every pull request: `php -l` on PHP 8.4 and 8.5, PHPCS, PHPStan (PHP 8.4), JavaScript and style lint with a fresh build equal to the committed `build/`, PHPUnit multisite on PHP 8.4 and 8.5 against the newest WordPress release and the nightly (`WP_BUILD`), with MSLS from GitHub (`bin/install-wp-tests.sh`: the release tag 3.2.0; `MSLS_REF` for another tag or commit). Playwright stays local (it needs a running network).

## Status

Updates come from this repository's GitHub releases: each download is checked against the sha256 digest GitHub publishes before it is installed. A release that needs a newer WordPress or PHP than the site has is not installed: WordPress refuses it where it checks, and the plugin's updater refuses the download in every other case. A wordpress.org version may come later, after independent reviews.

## Security

Please report vulnerabilities privately, never in a public issue: see [SECURITY.md](SECURITY.md).

## Contributing

Reviews, tests and issues are welcome: see [CONTRIBUTING.md](CONTRIBUTING.md).

## How this code is written

I write this plugin with Claude Code (Anthropic's AI coding assistant): I design each feature, test it on real sites and review every release. Commits written with Claude say so in a `Co-Authored-By` line. Human review is especially welcome.

## License

GPL-2.0-or-later. The built scripts contain code of npm packages under their own licenses (most of them MIT): `build/third-party-notices.txt`, also in the release zip, names each one with its version and its license text.
