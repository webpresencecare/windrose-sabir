=== Windrose Sabir - Languages ===
Contributors: patricia70
Tags: multilingual, multisite, language switcher, translation, hreflang
Requires at least: 7.2
Tested up to: 7.2
Requires PHP: 8.4
Requires Plugins: multisite-language-switcher
Stable tag: 0.6.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Multilingual add-on for Multisite Language Switcher: language groups, Copy to other languages, a Navigation block language item, Logbook export.

== Description ==

Multisite Language Switcher links the sites of a network as translations of each other, one site per language. Many networks also hold sites that are not translations: a social wall, a presentation site, a second project. Windrose Sabir adds **language groups** (Network Admin, Windrose Sabir, Language groups):

* A group holds the sites that are translations of each other, one per language, for example English and French.
* Multisite Language Switcher then links only the sites of the same group: the language switcher, the hreflang links for search engines, the translation boxes in the editor and the admin columns.
* Sites in no group show none of them.
* Several groups per network are allowed.
* A group can name its main site (the source language). The hreflang x-default link of Multisite Language Switcher then points to the translation on that site, unless you chose None or a site in Multisite Language Switcher's own setting. With Windrose Anchors, the main site can be the media hub of the group.
* Until a group is saved, Multisite Language Switcher works exactly as before.

Each site's settings page of Multisite Language Switcher says which group the site is in, and Site Health (Tools, Site Health) says whether the site's group and its Multisite Language Switcher settings match.

**Copy**: in the block editor, the Languages panel copies a post to the other sites of its group as drafts, linked as translations, so an editor there translates and publishes it. Title, blocks, excerpt, captions and credits, the featured image, categories and tags (their translations, or new terms to translate) and the page template come along. Images: with Windrose Anchors, you choose network items of the target site's media hub (images not shared yet are shared first when you may; with Anchors 0.5.0 also images of drafts not published yet) or copies of the files; without Anchors the files are copied into the other site's media library. Rights are checked on the other site, and the copied content follows that site's rules. A file is copied only when you may read that media item on the site that holds it. Also a bulk action in the post lists.

**Copy and translate** (off until a network administrator switches on Translate in Network Admin, Windrose Sabir, Modules): the same copy with its texts already translated. Always a draft: read it before you publish it. There are three ways, and each person can use the one that suits them:

* **In the browser: free.** Chrome and Edge on a computer have a translator of their own. Nothing to set up, no key, and the texts stay on the computer; the browser downloads each language once. The translations are simpler: expect more to correct. In the editor only.
* **With an AI service connected in WordPress: paid.** Better translations with one click, in the editor and for several posts at once in the post lists. It needs an API key in WordPress's own Settings, Connectors. The service bills its use, usually apart from a chat subscription.
* **From your own AI app, such as Claude or ChatGPT: included in your plan there.** Better translations too, without an API key. You ask for them in the app's chat, not in WordPress, for example: "Translate the post Spring fields into French." The app must be connected to the site the post is on, with an MCP plugin such as Easy MCP AI, Novamira or MCP Adapter (none of them is part of Windrose Sabir). Allow it the three Windrose Sabir abilities: find posts, read the texts of a post, create the translated draft. Not every plan allows such a connection.

**Testers welcome.** Copy and translate is new. I tested the translation in the browser myself. The AI service was tested with a stand-in only, and the AI app through the MCP Adapter plugin's command line only, not yet with a real service or app. If you try one of them, please tell me how it went, also when it worked: which service, app or MCP plugin, which languages, and how long the post was. https://github.com/webpresencecare/windrose-sabir/issues

Translated are the title, the excerpt, the text of WordPress's own blocks (paragraphs, headings, lists, quotes, buttons, tables...), footnotes, and the alternative texts and captions of images; code, custom HTML, shortcodes and the texts of other plugins' blocks stay as they are. Layout, links and media are those of a plain copy: a translation that changes the links or formatting is not used, and that text stays in the source language. Windrose Sabir holds no key of its own.

**Language item**: a block for the Navigation block (or anywhere) linking to the current page in the group's other languages, as a list or a dropdown, with each language's name in its own language (or its code, or both), and the lang and hreflang attributes; the current language is plain text, not a link. It follows Windrose Sabir's network settings or each site's Multisite Language Switcher settings; each block can override them. A network setting shows Multisite Language Switcher's own switcher with names or codes instead of flags.

**Translation links**: Network Admin, Windrose Sabir, Translation links lists the links that no longer fit their group (after a site changed group, or a post was deleted), and removes them after a confirmation. Site Health warns about them on each site.

**Logbook**: export the groups, the sites' languages and every set of translations as JSON, and an address table as CSV (Network Admin or WP-CLI: `wp windrose-sabir logbook export`). The JSON is a network administrator's own record: it names linked drafts and private posts too, with their titles. The address table lists published translations only.

Windrose Sabir only uses the filters Multisite Language Switcher documents; it never changes that plugin. It is tested with Multisite Language Switcher 3.2.0, on WordPress installations with one network; an installation with several networks has not been tested.

Windrose Sabir is part of the Windrose Suite, a free set of plugins and themes for WordPress networks: https://www.webpresencecare.com/windrose/ . Each Windrose plugin and theme works on its own.

Source code, issues and build steps: https://github.com/webpresencecare/windrose-sabir

Security: please report vulnerabilities privately through GitHub: https://github.com/webpresencecare/windrose-sabir/security/advisories/new . Never in a public support thread.

== External services ==

**The AI service you connect** (only with the Translate module, off by default). When someone chooses "Copy and translate" with that service, WordPress's AI client sends the texts of that post (title, excerpt, text of its blocks, footnotes, and the alternative texts and captions of its images), with the names of the two languages, to the service connected on that site in Settings, Connectors. The screen names the service beforehand, and nothing is sent at any other moment. To see which services are ready, WordPress may ask the connected service for its list of models; no text of the site is sent then. Which service it is, and under which terms, is your choice: read the terms and privacy policy of the service you connect.

**The browser's translator** (only with the Translate module). When someone translates in the browser, the texts are translated on that person's computer and sent to no one. Chrome or Edge downloads the language from its maker the first time, as any other part of the browser: Google (https://policies.google.com/privacy) or Microsoft (https://www.microsoft.com/privacy/privacystatement).

**Your own AI app** (only with the Translate module and an MCP plugin you install). Windrose Sabir contacts no AI app. It offers three abilities through WordPress's Abilities API; an app you connected with an MCP plugin can use them with your rights, and then receives the texts of the posts you ask it to translate. Read the terms of the app and of the MCP plugin.

**GitHub.** The bundled update library contacts the GitHub API (api.github.com) to check for and download updates of Windrose plugins: sent are the repository name and a "Windrose" User-Agent. GitHub terms: https://docs.github.com/en/site-policy/github-terms/github-terms-of-service, privacy: https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement

== Privacy ==

Windrose Sabir collects nothing about visitors, sets no cookies and contacts no other service than those above. Copy moves content between sites of the network only; Copy and translate gives the texts of a post to the browser, the AI service or the AI app you chose for it, and nothing about visitors. Suggested privacy policy text is added under Settings, Privacy, Policy guide.

== Uninstall ==

Uninstalling removes the language groups, the module and display settings, each site's Windrose Sabir settings, and the marks on copied files. Multisite Language Switcher's settings and translation links (also those Copy made), the drafts and media Copy made, are kept; Multisite Language Switcher then links the sites of its reference user again.

== Frequently Asked Questions ==

= Is this plugin written with AI? =

Yes. I write the Windrose plugins and themes with Claude Code, Anthropic's AI coding assistant: I design each feature, test it on real sites and review every release, and every commit written with Claude says so. Independent reviews are welcome on GitHub.

== Changelog ==

= 0.6.1 =
* Ready for PHP 8.6: an internal constant has a new name, because PHP 8.6 reports the old one as deprecated. No change in behavior.

= 0.6.0 =
* New: Copy and translate. Next to Copy, in the Languages panel of the editor and in the bulk actions of the post lists: the same linked draft, its texts already translated. Off until a network administrator switches on Translate (Network Admin, Windrose Sabir, Modules), where the ways to translate are explained.
* In the browser: free, with the translator of Chrome or Edge on a computer. The texts stay on the computer; expect simpler translations.
* With the AI service the site is connected to in Settings, Connectors (its use is billed by the service). Windrose Sabir holds no key, names the service before anything is sent, and sends nothing unless someone asks for it.
* From your own AI app, such as Claude or ChatGPT: three abilities (find posts, read the texts of a post, create the translated draft) for an MCP plugin of your choice.
* A translation that changes the links or formatting of a text is not used: that text stays in the source language, and the result says so.
* Testers welcome, above all for the AI service and the AI app: see the description.
* The suggested privacy policy text speaks of translations while Translate is on.

= 0.5.6 =
* Copy to several posts at once: a post without a title, or one that is gone, is listed as "(no title)" in the list of what failed (before: an empty name).
* Language groups: the message about two sites with the same language names each site by its address, which is never empty and never the same twice.
* Translations: texts that were one entry with two meanings are now separate entries for translators, and every hint for translators describes its own text. No change in behavior.

= 0.5.5 =
* French translation (fr_FR): every text of the plugin, in the release zip. No change in behavior.

= 0.5.4 =
* WP-CLI: `wp windrose-sabir logbook export` now refuses while the Logbook module is switched off, as the Logbook screen and its downloads already did.
* Site Health: the message about two sites with the same language names the right screen (Network Admin, Windrose Sabir, Language groups).
* Logbook: the screen says in plainer words what the export is for, and the documentation says that the JSON names linked drafts and private posts with their titles.
* The release zip now holds a translations template (languages/windrose-sabir.pot) and build/third-party-notices.txt: the npm packages inside the built scripts, each with its version and license.
* Documentation and code comments describe the plugin as it is today; what they say about Multisite Language Switcher is checked against its version 3.2.0.
* Windrose Common 1.5.2 (comments only).

= 0.5.3 =
* In a language group with a main site, the hreflang x-default link that Multisite Language Switcher (3.2.0 and later) prints now points to the translation on the main site of the group, in place of the main site of the network. Your choice in Multisite Language Switcher's own setting "hreflang x-default" (None, or a site) wins, and so does code on its filter; without a translation on the group's main site nothing changes.
* A release that needs a newer WordPress or PHP than the site has is not installed: WordPress refuses it where it checks, and the plugin's updater refuses the download in every other case. Each release now says its minimum versions, and Windrose Common 1.5.1 passes them to WordPress with the update offer and the "View details" window. No automatic update is started for such a release.
* Built with the newest WordPress packages.
* Documentation: the rights Copy asks for (README, "Rights in Copy") are the rule of the plugin.
* Code: the tests find Multisite Language Switcher next to the test library or in the plugin's own folder; the browser tests read WordPress's folder and the folder of the test media from their settings.

= 0.5.2 =
* Security: Copy copies a media file, with its title, alternative text, caption and description, only when you may read that media item on the site that holds the file: media anyone can see on the web, the media of your own drafts (also an image someone else added to them), and for editors everyone's. Before, every media item named in the content of a post was copied. Media you may not read is left out and the content keeps the file's address.
* Tested with Multisite Language Switcher 3.2.0, on single-network installs.
* Documentation: who may copy a post and who may write translation links (README, "Rights in Copy").
* Code: the tests run on the newest WordPress release and on the nightly build, with Multisite Language Switcher 3.2.0; the browser tests put back the language group of every site.

= 0.5.1 =
* Code: translations load through WordPress's own loading (the plugin's Domain Path, WordPress 6.8 and later); the plugin no longer calls load_plugin_textdomain(). Nothing changes on sites.

= 0.5.0 =
* Copy: media references in the content (`wp-image-<ID>` classes, `data-id`, file addresses of copied images) are now read and moved with WordPress's HTML API instead of regular expressions. Fixes pictures whose reference was missed when an attribute before the class held a `>` (an alt text such as "5 > 3") or when `data-id` was written with single quotes; "wp-image-<ID>" written in the text of a post is no longer changed or counted as an image. A class attribute left empty is taken away.
* Copy: file addresses are moved in the attributes of the image's tags (`src`, `srcset`, `href`, `style`...) and in block attributes, no longer in the text of a post.

= 0.4.0 =
* Language item: follows a network setting (Network Admin, Windrose Sabir, Modules, "Language item"): Windrose Sabir's own settings (language names, codes, codes and names, or labels; the current language shown or not; languages without a translation hidden or linked to their home page; a separator; the group's order or the current language first), or each site's Multisite Language Switcher settings (its description as the label, or codes; "Show the current blog"; "Show only links with a translation"; the text of its item wrappers as the separator). The default gives the same result as before.
* Language item: each block setting left on "Network setting" follows it; a value chosen on the block overrides it. Blocks saved with a choice keep it.
* Language item: a dropdown form: the current language opens the other languages, with the browser's own disclosure element (no script, keyboard accessible); inside a Navigation block it looks like the Navigation's submenus, in the header and in the mobile menu.
* Language item: "Labels from Multisite Language Switcher" shows the language name when a site has no description, instead of its locale.

= 0.3.7 =
* Copy: a password-protected post is copied only by people who may edit it (and so know the password). Before, anyone who could read the published post on its site could copy it, and the draft carried its content and password.
* Copy: an image of the media hub is shared with the network first only when the person may share it in Windrose Anchors (upload files and edit that item on the hub). Before, uploading files was enough, so an Author could share someone else's image; it is now copied as a file instead.

= 0.3.6 =
* Links tab: posts are named also when they are in the trash (as plain text, not a link) or of a type registered only on their site (before: "no title"); posts and terms are read with one query per site.
* Code: a redundant query argument removed (WordPress's default); shorter readme description.

= 0.3.5 =
* Windrose Common 1.4.0: Files, for reading, writing and copying uploads and temporary files through WordPress's Filesystem API.
* Copy: pictures copied to another site, and the Logbook export written by WP-CLI, go through WordPress's Filesystem API.
* Code: the generated script files (`*.asset.php`) stop when opened directly.

= 0.3.4 =
* Language item: the current language is plain text, no longer a link to the page itself.

= 0.3.3 =
* Windrose Common 1.3.0: updates come from the public GitHub repositories, without a token (WordPress 7.2 RC no longer has the Secrets API, where the token was kept).

= 0.3.2 =
* The menu icon and the Language item block's icon are WordPress's own "language" SVG icon instead of a Dashicon; the menu icon follows the admin color scheme.
* Language groups: site links are 24px high (WCAG 2.2, target size).
* Site Health: the header check reads blocks with WordPress's block processor.
* Notices use WordPress's own notice function (`wp_admin_notice()`).
* Code: all WordPress packages on their newest releases (DataViews 22).

= 0.3.1 =
* Copy: the Languages panel shows the title and status of a draft or private translation only to people who may read it on its own site (they were visible to any reader of the post); published ones stay visible to all.
* Site Health: a site that now uses the same language as another site of its group (after a change of Site Language) is reported as critical.
* Logbook: addresses of terms and custom post types on other sites are their plain addresses (?cat=, ?taxonomy=, ?post_type=), which each site redirects with its own rules; posts of types the main site does not have are listed too.
* Bulk copy: at most 10 copies per run; the notice says how many are left (run the same action again on the same selection: posts already copied are skipped).
* The Languages panel no longer reloads after autosaves.
* Code: Multisite Language Switcher's own list of post types; one reader of its translation links. Windrose Common 1.2.0.

= 0.3.0 =
* The toolbar follows the language display: with language names or codes, the language after site names in the toolbar replaces Multisite Language Switcher's flag. The setting now says so.

= 0.2.0 =
* Copy: the editor's Languages panel and a bulk action copy posts to other sites of the group as linked drafts, with media (network items with Windrose Anchors, also for drafts with Anchors 0.5.0, or file copies, as you choose), terms and allowed custom fields; rights and content rules of the target site apply.
* Language item block for the Navigation block; language display (names, codes or flags) for Multisite Language Switcher's switcher.
* Translation links: list and removal of links that no longer fit their group; Site Health tests for them and for the language item in the header.
* Logbook export (JSON and CSV), also with WP-CLI.
* Modules screen; per-site Copy settings on Multisite Language Switcher's settings page.

= 0.1.0 =
* Language groups: Network Admin screen, Multisite Language Switcher limited to the sites of the current site's group, nothing on sites in no group.
* Group section and notice on Multisite Language Switcher's settings page; Site Health test.
* Optional main site per group; Windrose Anchors can use it as the group's media hub.
