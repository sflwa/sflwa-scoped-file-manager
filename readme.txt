=== SFLWA Scoped File Manager ===
Contributors: sflwa, webcami
Tags: file manager, documents, folder tree, shortcode, access logs
Requires at least: 7.2
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Scoped file and folder manager confined within wp-content, with [sfm_folder] explorer, block and Elementor integrations, and access logging.

== Description ==

SFLWA Scoped File Manager provides a container-scoped file manager in wp-admin and a frontend directory explorer for WordPress sites.

Key features:
* **Container-Scoped Security:** All file operations and frontend explorers are strictly confined within a configured relative folder inside `wp-content` (defaulting to `wp-content`), using `realpath()` checks and symlink rejection.
* **Admin File Manager:** Browse, search, create folders, rename, move (drag-and-drop or modal), delete, and upload files using WordPress nonces, `manage_options` checks, and `WP_Filesystem` where applicable.
* **Frontend Explorer:** Display scoped folders via the `[sfm_folder]` shortcode, the `SFM Folder Explorer` WordPress block, or the Elementor `SFM Folder Explorer` widget.
* **Access Logging & CSV Export:** Document views route through `admin-ajax.php?action=sflwa_sfm_view_doc` (supporting logged-out visitors), validate real files inside the active container before logging, block invalid or injected paths, and export logs to CSV.

A sincere thank you to **WebCami** for supporting this work on GitHub.

== Shortcode, Block & Elementor Usage ==

Shortcode:
* `[sfm_folder]` — Renders the active container root.
* `[sfm_folder path="Sort" sort="date" order="desc"]` — Scopes to a relative subfolder inside the active container root and sorts items.

Attributes / Controls (shared by shortcode, WordPress block, and Elementor widget):
* `path` — Relative path from the active container root (defaults to root when omitted).
* `sort` — `alpha` (default) or `date`.
* `order` — `asc` or `desc` (defaults to `asc` for `alpha` and `desc` for `date`).

== External services ==

This plugin does not send frontend visitor files to external services. It includes the shared SFLWA Support handler (`sflwa-support-handler.php`), which connects to external services only when triggered in the WordPress admin area:

* **Optional Plugin Registration (South Florida Web Advisors):** When an administrator explicitly clicks a registration button on the SFLWA Support dashboard or plugin support page, the site sends a `POST` request to `https://southfloridawebadvisors.com/wp-json/sflwa/v1/submit-plugin-info` containing `plugin_name` and `website_url` to record optional usage registration. Nothing is sent automatically on install, activation, or page load.
  * Service provided by: South Florida Web Advisors, Inc.
  * Privacy Policy: https://southfloridawebadvisors.com/privacy-policy/
  * Terms of Service: https://southfloridawebadvisors.com/terms-of-service/

* **WordPress.org Plugin Directory Check:** When viewing the SFLWA Support dashboard or plugin support page, the plugin may check whether the plugin slug exists on WordPress.org (via `plugins_api()`) and cache the result for 12 hours so it can display a link to the WordPress.org support forum if applicable.
  * Service provided by: WordPress.org
  * Privacy Policy: https://wordpress.org/about/privacy/
  * Terms of Service: https://wordpress.org/about/terms/

== Installation ==

1. Upload `sflwa-scoped-file-manager` to `/wp-content/plugins/` or install via WordPress.
2. Activate **SFLWA Scoped File Manager** in **Plugins**.
3. Go to **File Manager > Settings** to select your container root inside `wp-content`, configure frontend access logging, and copy the `[sfm_folder]` shortcode reference.
4. Manage files under **File Manager** and review views under **File Manager > Access Logs**.

== Changelog ==
= 1.3.0 =
* Added Download Button to admin and right mouse click / context menu

= 1.2.0 = 
* Fix for files with spaces already on the server

= 1.1.2 =
* Github Support link

= 1.1.1 =
* Fixed Tested and Plugin Details

= 1.1.0 =
* Replaced `rename()` with `WP_Filesystem::move()` in `SFLWA_SFM_Updater` to normalize extracted release directories.
* Configured WordPress plugin details modal banner and icon URLs via `SFLWA_SFM_Updater::get_modal_media()`.

= 1.0.0 =
* Added container-scoped security with `WP_CONTENT_DIR` relative roots, `realpath()` boundary checks, symlink rejection, and explicit disallowed-upload notices.
* Routed filesystem deletions and moves through `WP_Filesystem` with nonce and `manage_options` enforcement.
* Rebuilt the admin file manager and settings UI with AJAX folder picker modals, inline toolbar, live search, drag-and-drop uploads/moves, item dates, and shortcode reference guidance on Settings.
* Fixed `[sfm_folder]` tree and scoped subfolder (`path`) rendering, added `sort` (`alpha`/`date`) and `order` (`asc`/`desc`) parameters, and opened document views in a new tab (`noopener noreferrer`).
* Routed document views through `admin-ajax.php?action=sflwa_sfm_view_doc` with `nopriv` support, real-file validation against injected/missing paths, access logging, CSV export, and `wp_safe_redirect()` with a scoped `allowed_redirect_hosts` filter.
* Added the dynamic `SFM Folder Explorer` WordPress block (`blocks/folder-explorer/block.json`), Elementor widget (`SFLWA_SFM_Folder_Widget`), and root-level `sflwa-support-handler.php` integration.


== Thank You ==
Thank you to WebCami to supporting me
