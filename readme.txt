=== GoodForge Internal Linking Assistant ===
Contributors: shamardak, goodforge
Tags: internal links, link suggestions, orphan pages, internal linking, seo
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Internal link suggestions from your own content as you write, plus orphan pages and every internal link, from an index built in minutes.

== Description ==

GoodForge Internal Linking Assistant reads what you're writing and suggests the posts and pages on your site worth linking to, with the link words taken from your own sentences. One click inserts the link. It also shows which pages nothing links to and lists every internal link on your site.

Everything runs from a compact index in your own database, built in minutes right after you install it.

= Suggestions from what you're writing =

* Open the "Internal links" sidebar in the block editor to get the 10 best matches for the post you're editing, unsaved changes included.
* Suggestions come from your content: the plugin ranks every published post and page by the phrases it shares with your text. There's no list of posts to flag or keep up to date.
* Each suggestion shows the matched phrases and proposes link words from your own text.
* Posts you already link to are left out.
* "Insert link" adds the link to the first matching words in a paragraph or list item. "Copy link" is there when you'd rather choose the words yourself.

= Your whole site indexed in minutes, not months =

* The index is built right after activation, so suggestions, the orphan report and the link counts are complete from the first day.
* In our test, 5,000 real-length posts (about 1,400 words each) were indexed in just over a minute with a 128 MB PHP memory limit. Times depend on your host.
* The build runs in the background in short batches of about one second, so your site stays responsive. You can pause and resume it.
* If WP-Cron doesn't run on your site, the progress screen runs the batches itself while it's open.
* Large sites can build the index from the command line with `wp goodforge ila index`.
* After that, every publish, update and trash keeps the index current.

= Block-safe linking =

* Links are added through the block editor's own formatting, exactly as if you'd selected the words and added the link yourself. Undo removes them.
* The plugin never rewrites saved post HTML.
* Headings are never linked, and blocks that keep their text in block settings are left untouched.

= Find what needs links =

* **Orphan pages:** published posts and pages that no other post links to, and weakly linked ones with a single linking post. Filter by post type and category.
* **Links:** every internal link on your site with its link words, source and target. Search the link words, and filter for links that point to a page that doesn't exist.
* **"Linked from" and "Links out" columns** in the Posts and Pages lists. Sort by "Linked from" to see the orphans first.

= Light on your site =

* Two database tables of its own for the index. No autoloaded options except one small settings row.
* No external service, no code from external servers or CDNs.
* A Health card under Tools > Link Health and a section in Tools > Site Health > Info show whether the index is complete and what to do when something goes wrong. "Copy site info to clipboard" carries it to support.

= No nags =

* Nothing appears in the editor until you open the sidebar from its icon, and no suggestions are requested before then.
* No dashboard banners and no notices outside the plugin's own screen.
* One review request, shown only on Tools > Link Health and only after you've inserted 20 suggestions. "Don't ask again" ends it for good.

= Privacy =

The plugin makes no external requests, collects no usage data and does no tracking. The index lives in your own database. Deleting the plugin removes its tables and settings, unless you turn on "Keep data when the plugin is deleted" on its Settings tab.

= Pro add-on =

A separate Pro add-on is planned, with inbound suggestions (posts that should link to the one you're editing) and bulk apply, a broken internal links report, custom post types and WooCommerce products as link targets, and updating links when a URL changes. Everything described above is in this free plugin and stays free.

= For developers =

* `goodforge_ila_post_types` (filter): the post types the index covers. Default `[ 'post', 'page' ]`. Rebuild the index after changing it.
* `goodforge_ila_loaded` (action): fires once the plugin has booted with all requirements met. Arguments: the plugin's public API object.
* `goodforge_ila_index_completed` (action): fires once when a full index build completes. Arguments: the number of posts and pages indexed.
* `goodforge_ila_count_links_to( $url )` and the `goodforge_ila_links_to` filter: the number of internal links pointing at an address, and the links themselves. Check the `GOODFORGE_ILA_API_VERSION` constant before using them.

= Support =

* Plugin home: [plugins.aj-ua.com/internal-linking-assistant](https://plugins.aj-ua.com/internal-linking-assistant/)
* Questions and bug reports: the support forum on WordPress.org, or support@aj-ua.com

Made by GoodForge, the plugin brand of an independent WordPress developer.

== Frequently Asked Questions ==

= How long does the first index take? =

About a minute for 5,000 posts in our test, longer on slow shared hosting. Tools > Link Health shows the progress. For very large sites, `wp goodforge ila index` builds it from the command line.

= Does it change links I've already written? =

No. It adds a link only when you click "Insert link", and never edits saved posts on its own.

= Does it work with the classic editor? =

The suggestions sidebar needs the block editor. The orphan report, the link list and the posts list columns work with any editor.

= Does it read page builder content? =

It indexes the post content WordPress stores for each post. Content a page builder keeps elsewhere, for example in custom fields, isn't indexed.

= Can I use it with my SEO plugin? =

Yes. It doesn't add meta tags, sitemaps or schema, so it doesn't overlap with what SEO plugins output.

= Which post types are covered? =

Published posts and pages. Developers can add other post types with the `goodforge_ila_post_types` filter.

== Screenshots ==

1. The "Internal links" sidebar: suggestions for the post you're editing, with matched phrases and the proposed link words.
2. Orphan pages: posts and pages that nothing links to, filtered by category.
3. Links: every internal link on the site, including links to pages that don't exist.
4. "Linked from" and "Links out" columns in the Posts list.
5. The index under Tools > Link Health with its Health card.

== Changelog ==

= 1.0.1 =
* Developer API 0.3.0 for add-ons: `link_sources()`, `broken_targets()`, `broken_links()`, `address_key()` and `reindex()`.
* New `goodforge_ila_indexable` filter to leave single posts out of the index.
* No change to the editor sidebar, the reports or the index for site owners.

= 1.0.0 =
* First public release.
* Link suggestions in the block editor's "Internal links" sidebar: the 10 best matches for the post you're editing, with matched phrases and proposed link words from your own text.
* One-click link insertion through the block editor's own formatting, undoable, never rewriting saved HTML.
* A local index in two custom tables, built in background batches with progress, pause and resume, and kept current on publish, update and trash.
* `wp goodforge ila index` to build the index from the command line.
* Orphan and weakly linked pages report, filtered by post type and category.
* Links list: every internal link on the site, searchable, with a filter for links to pages that don't exist.
* "Linked from" and "Links out" columns in the Posts and Pages lists.
* Index health card under Tools > Link Health and in Tools > Site Health > Info.

== Upgrade Notice ==

= 1.0.1 =
Adds the developer API that add-ons use. Nothing changes for site owners.
