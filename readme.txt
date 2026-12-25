=== Ecreate Blog Importer for RSS and Substack ===
Contributors: ecreateinfotech, gb071
Tags: rss, substack, importer, rss import, migration
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Import a blog from its RSS feed or a Substack export. Pictures move to the Media Library, posts become blocks, dates and categories are kept.

== Description ==

Moving a blog to WordPress should not mean copying posts by hand. **Ecreate Blog Importer** reads your old blog and brings every post across as a real WordPress post: the text as clean blocks, the pictures copied into your Media Library, the original publish date, the categories, and a featured image.

Paste your blog's address and the importer finds its feed for you, then reads every page of it where the platform allows. Or upload your Substack export, which holds every post you have written, paid posts and drafts included.

Nothing is created until you have seen the list of posts found and chosen which to import.

= Works with =

* **Substack**: upload the export ZIP (Settings > Exports > Create new export) for every post, or paste the address for the latest 20
* **WordPress and WordPress.com** blogs: every page of the feed is read, so the whole blog comes across
* **Ghost** and **Blogger**: read page by page
* **Medium**, **Wix**, **Squarespace**, **Tumblr**, **Webflow** and any other site with an RSS or Atom feed
* A feed saved as a file (.xml)

= How it works =

1. **Find.** Paste the blog's address, or upload the export or feed file.
2. **Check.** Every post found is listed with its date, words, pictures and categories. Untick any you do not want.
3. **Import.** Choose published or drafts, categories and pictures, then import. Large blogs are done one post per request, so there are no time-outs, and an interrupted import carries on where it stopped.
4. **Redirect.** Download a redirect list of old address to new address, ready for the free Redirection plugin, so your old links and search rankings keep working.

= Features =

* Posts become **clean core blocks**: paragraphs, headings, lists, quotes, code, tables and pictures with captions
* **Pictures copied into the Media Library**, so they keep working after the old blog is closed; the real file type is detected, so a WebP sent for a .jpg address is saved as WebP
* **Featured image** from the feed's cover picture or the post's first picture
* Original **publish dates** and **slugs** kept
* The blog's **categories** kept, and an extra category for every post if you want one
* **YouTube, Vimeo, Spotify and X** embeds become WordPress embeds
* Substack podcast episodes keep their audio
* Substack subscribe boxes and share buttons, tracking pixels and sharing widgets are left out
* **Already imported posts are recognised**, so running it again only adds what is new
* **Redirect list** (CSV) for the Redirection plugin or any other redirect tool
* **One-click undo** deletes every post and picture the import created
* Shows up in Tools > Import as well as Tools > Blog Importer
* No tracking, no account, nothing to set up

= What it does not do =

* A feed holds only what the platform puts in it. Substack, Medium, Wix and Squarespace feeds hold only recent posts, and Wix feeds give only a summary of each post. The list tells you when this is the case. For Substack, upload the export instead.
* Comments are not in feeds and are not imported.
* Posts are imported as posts. Pages and custom post types are not created.
* Uploading a Substack export needs PHP's zip extension, which nearly every host has. An export may hold up to 64 MB of post text.

This plugin is made by Ecreate Infotech. It is not affiliated with or endorsed by Substack or any other platform named here.

= Need more? =

We move complete sites to WordPress from Wix, Squarespace, Substack, Medium and other platforms: every page rebuilt, the design, forms, shop and redirects included. [Contact Ecreate Infotech](https://www.ecreateinfotech.com/contact/?utm_source=wordpress.org&utm_medium=readme&utm_campaign=ecreate-blog-importer).

== Installation ==

1. Install and activate the plugin from Plugins > Add New, or upload the `ecreate-blog-importer` folder to `/wp-content/plugins/`.
2. Open **Tools > Blog Importer** (or Tools > Import > Blog Importer).
3. Paste your blog's address, or upload your Substack export, and follow the steps.

== Frequently Asked Questions ==

= How do I import my Substack posts into WordPress? =

In Substack, open Settings, then Exports, and click Create new export. When it is ready, download the ZIP. In WordPress, open Tools > Blog Importer, upload the ZIP and click Upload and read. Every post is listed, including paid posts and drafts; drafts start unticked.

= How do I import an RSS feed into WordPress? =

Paste the blog's address or the feed's address into Tools > Blog Importer and click Find posts. The feed is found and read, page by page where the platform allows, and the posts are listed for you to import.

= Will my pictures still work after I close the old blog? =

Yes. Every picture is copied into your Media Library and the post points at the copy. A picture that cannot be fetched keeps its old address, so nothing disappears from the post, and you can replace it later.

= Can I import from Wix or Squarespace? =

Yes, from the blog's feed. Wix feeds give only a summary of each post and Squarespace feeds hold the latest posts only; the list marks posts that are summaries. For a complete move of a Wix or Squarespace site, including pages, contact us.

= What happens if I run it twice? =

Posts already imported to this site are recognised and marked "Already on this site", so they are not created twice. Only new posts are ticked.

= How do I keep my old links working? =

After the import, click Download redirect list. It is a CSV of old address and new address. Install the free Redirection plugin, open Tools > Redirection > Import and choose the file. Once your domain points at the new site, every old post address leads to the new post.

= Can I undo an import? =

Yes. Undo this import deletes every post this import created and every picture it copied, and puts the list back so you can import again with other choices.

= Does it contact other sites? =

Only the ones you ask it to: it fetches the blog's feed and its pictures when you start an import, through WordPress's own safe request function, which refuses addresses on your server or private network. The Substack export is read on your server; its subscriber list is never opened. The "More free plugins by Ecreate" panel asks the WordPress.org plugin directory for our other plugins. There is no tracking.

= What is removed when I delete the plugin? =

The plugin's own table and settings. Imported posts and pictures stay, because they are your content.

== Screenshots ==

1. Paste your blog's address or upload a Substack export.
2. Every post found, with its date, words, pictures and categories, and the import choices.
3. Importing, one post at a time.
4. Done: see your posts, download the redirect list, or undo the import.

== Changelog ==

= 1.0.0 =
* First release: import from RSS and Atom feeds (with feed discovery and paging) and from Substack exports, pictures into the Media Library, clean blocks, redirect list and undo.

== Upgrade Notice ==

= 1.0.0 =
First release.
