=== DigitalCore 役立ちYES/NO投票 ===
Tags: feedback, voting, helpful
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.3.2
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Add a simple Yes or No helpfulness vote to posts and pages, and see the totals in the WordPress admin.

== Description ==

Ask readers whether an article was helpful. Site administrators can see the Yes and No totals in the Posts and Pages lists while voting is enabled for an item. A dash indicates that the vote is currently hidden; those totals are retained.

Automatic placement is off by default. Choose published posts, published pages, or both in the plugin settings. An administrator can also include or exclude an individual item. Exclusion hides a manually placed vote as well and does not delete its totals. The site front page, posts index, privacy policy, and some form or listing pages are excluded from automatic placement. Drafts, private content, and password-protected content cannot collect votes.

== Installation ==

1. Install and activate the plugin from the WordPress Plugins screen.
2. For manual placement, add a native Shortcode block to a post or page and put only `[ame_helpful_vote]` in that block. Plain text, custom HTML, and synced patterns do not opt a page in.
3. To choose automatic placement, open the plugin settings in the WordPress admin. Each post or page also has a display setting for administrators.

On a multisite installation, activate this plugin separately for each site, not across the entire network.

== Frequently Asked Questions ==

= Where are votes stored? =

The vote goes to the site's own WordPress REST API, not to an external service operated by the plugin. The plugin's totals table stores the post ID and the two counts. It does not store voters' names or IP addresses. Server logs are managed separately by the site host.

= Can a visitor vote twice? =

The browser stores a marker for each successful vote in local storage without a plugin-defined expiry. This reduces accidental repeats in that browser. Different browsers or cleared or unavailable storage can allow repeat votes; this is not a one-person-one-vote system.

= Is data removed when I deactivate the plugin? =

No. Hiding the widget, deactivating the plugin, or uninstalling it does not automatically remove its vote totals. While the plugin is active, permanently deleting a post or page removes its totals. Moving an item to the Trash alone does not.

== Changelog ==

= 0.3.2 =
* Add display rules for posts and pages while preserving the existing vote table.
* Keep the widget from appearing twice when manual and automatic placement overlap.
* Use WordPress database identifier placeholders for table names.
