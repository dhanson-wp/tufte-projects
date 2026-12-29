=== Tufte Projects ===
Contributors: dhanson
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A Projects post type for showcasing plugins, themes, and tools, with fields synced from WordPress.org and GitHub.

== Description ==

Tufte Projects adds a Projects post type for showing off the plugins, themes, and tools you've built. Each project has a type, a set of tools, and fields such as version, license, requirements, and download link.

* Fields fill in from WordPress.org and GitHub twice a day, and you can override any of them by hand.
* Block Bindings put those fields into any template or pattern, and empty rows hide themselves.
* Templates for a single project and the projects archive come with the plugin. A block theme can override either one.
* Four patterns cover project cards, features, install steps, and FAQs.
* A sidebar panel in the editor shows synced values and offers a "Refresh now" button.

It was built for the Tufte Blocks theme and works with any block theme.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/`, or install it from the Plugins screen.
2. Activate it. Projects appear in the admin menu.
3. Add a project, enter a WordPress.org slug or a GitHub URL, and save.

To sync from the command line, run `wp tufte-projects sync [<id>]`.

== GitHub releases ==

If you'd like a project to follow published releases, enter its GitHub repository URL and fill in "GitHub release header file" under Project details. Use `style.css` for a theme or the main PHP filename for a plugin. The file needs to be in the root of the repository.

For example, a plugin in the `pressshot-plugin` repository can have its header in `pressshot.php`. For tag `v1.1.7` or `1.1.7`, that file needs a Version of `1.1.7`. Attach `pressshot-plugin-1.1.7.zip` or `pressshot-plugin.zip` to the release. If you upload both, the versioned ZIP wins.

Save the project, check the synced values, and clear any overrides you'd like GitHub to supply. Manual values and WordPress.org still take precedence. If a new release is missing its ZIP or the versions don't match, the project keeps its last good release. You can check the error and try "Refresh now" in the sidebar.

Leave the header field blank to keep reading the version from the default branch.

== Changelog ==

= 0.3.0 =
* You can filter the Projects archive by type and share a link to any of the filtered views. Each view uses the same cards and keeps screenshots at their original proportions.
* If the repository and the plugin have different names, the download can also match the main PHP filename. For example, `cover-parallax-style.php` can use `cover-parallax-style.zip`.
* Drafts with a GitHub release header now refresh twice a day, too.

= 0.2.1 =
* If GitHub returns a 403 or 429 from its API, Tufte Projects checks the public release page and the ZIP. If it can't verify both, your previous download stays put.

= 0.2.0 =
* You can now follow a project's latest GitHub release. The version, release date, and download stay together, even if you publish the tag before you upload the ZIP.

= 0.1.1 =
* A sync won't wipe a project's release date and download link anymore when GitHub rate-limits, times out, or errors on the latest release. It'll keep the last good values, and only a real "no releases" answer clears them.

= 0.1.0 =
* First release. The Projects feature moves out of the Tufte Blocks theme into this plugin, with the same post type, taxonomies, fields, and block binding, so existing projects keep working.
