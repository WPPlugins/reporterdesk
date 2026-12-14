=== ReporterDesk – News Management ===
Contributors: lalitr
Tags: newsroom, news, reporters, editorial workflow, frontend submission
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Run a newsroom on WordPress: reporters write news from a mobile-friendly dashboard, editors review and publish.

== Description ==

ReporterDesk turns your WordPress site into a small newsroom. Reporters get their own simple, phone-friendly dashboard to write news. They never see wp-admin. Editors review the news and publish it. Every published news can end with a box showing the reporter's photo, name and label.

News items are ordinary WordPress posts with the normal title, content, categories, tags and featured image. Your theme, permalinks and SEO plugins keep working as before.

= For reporters =

* A frontend login page with "remember me" and password reset.
* A simple dashboard made for phones, with three sections: **My News**, **Add News** and **Profile**.
* Add news with a headline, photo, text, category and optional summary and tags. Save it as a draft, send it for review, or publish it directly if the admin allows that.
* See the status of every news item: Draft, In review, Published or Needs changes, together with the editor's feedback.
* Update their name, phone, photo and password.

= For administrators and editors =

* **Chief Editor role:** the site administrator can make any user a Chief Editor from **ReporterDesk → Chief Editors**. Chief editors sit above all reporters: they see their own news and every reporter's news, review and publish it, and edit, activate or deactivate reporters (only administrators add or delete reporter accounts). News by administrators, editors and other chief editors stays out of their view. In wp-admin they see only ReporterDesk. They cannot change settings, plugins, themes or other users.

* **Reporter management:** add, edit, deactivate and delete reporters, and email them a secure link to set their password.
* **Per-reporter publishing:** for each reporter, choose whether their news is published directly or goes to review first.
* **Reporter labels:** give each reporter a label such as Field Reporter or Chief Reporter.
* **Category access:** allow a reporter to use all categories or only some of them. If a reporter does not pick a category, the news goes into the default WordPress category.
* **News Submissions:** the main ReporterDesk screen. It shows every news item with its photo, reporter and status. You can filter by status, reporter, category or date, and publish with one click.
* **Simple publishing:** a news item is either published straight away (for reporters you trust) or waits in "Pending review" until a Chief Editor or Editor publishes it. The editor can also send it back to the reporter with feedback, or unpublish it later. Every action is recorded in an audit log.
* **Email notifications:** each email can be switched on or off. This includes an optional email to editors when a reporter publishes directly.

= Reporter box =

At the end of every news written by a reporter or chief editor, ReporterDesk can add a box with their photo, name and label (chief editors show "Chief Editor" unless you set another label). It works with classic and block themes. In **ReporterDesk → Settings → Reporter box** you can choose:

* the heading text, for example "Reported by";
* whether the photo sits to the left of the name or above it;
* the photo shape (circle, rounded or square) and size;
* a border or a light background;
* whether to show the label and whether to link the name to all of the reporter's news.

A live preview shows your changes. Use the `[newscms_reporter_box]` shortcode to place the box somewhere else inside a news.

= Shortcodes =

* `[newscms_login]`: the reporter sign-in page.
* `[newscms_dashboard]`: the reporter dashboard.
* `[newscms_reporter_box]`: the reporter box, if you want it somewhere other than the end of the news.

= Privacy =

ReporterDesk does not send data to any external service and does not track visitors. Emails are sent through WordPress (`wp_mail`). Like WordPress itself, it shows the reporter's Gravatar when they have not uploaded a profile photo.

ReporterDesk stores:

* the reporter's phone number, profile photo, label, category access and publishing option as user meta;
* the workflow status and editor feedback of each news as post meta;
* a log of editorial actions (who did what and when) in its own database table.

This data stays in your WordPress database. Nothing is deleted when you deactivate the plugin.

== Installation ==

1. Install the plugin from **Plugins → Add New**, or upload the `newscms` folder to `/wp-content/plugins/`, then activate it.
2. Two pages are created for you: **Reporter Login** (`[newscms_login]`) and **Reporter Dashboard** (`[newscms_dashboard]`). You can choose other pages in **ReporterDesk → Settings**.
3. Go to **ReporterDesk → Reporters → Add Reporter** to create a reporter. They receive an email with a secure link to choose their password.
4. Share the Reporter Login page link with your reporters.

== Frequently Asked Questions ==

= Do reporters need access to wp-admin? =

No. Reporters work only in the frontend dashboard. They cannot open wp-admin and cannot publish anything unless an administrator allows them to publish directly.

= What can a Chief Editor do? =

A Chief Editor can write and publish their own news (**ReporterDesk → Add News**), see and publish every reporter's news, send it back to the reporter with feedback, unpublish it, edit it in ReporterDesk, and edit, activate or deactivate reporters. Adding and deleting reporter accounts needs the core create_users / delete_users capabilities, so only administrators can do it by default. They cannot see or change news written by administrators, editors or other chief editors. In wp-admin they see only the ReporterDesk menu and their own profile. Only a site administrator can make someone a Chief Editor, and only an administrator can change the ReporterDesk settings.

= Can a reporter publish without review? =

Only if you allow it. Every reporter starts with "Under review": their news waits in "Pending review" until a Chief Editor or Editor publishes it. For a reporter you trust, use the switch in **ReporterDesk → Reporters** or the "Submitted news" option when editing the reporter to choose "Publish directly". You can switch it back at any time, and you can choose to email the editors whenever such a reporter publishes.

= Does the reporter box work with my theme? =

The box is added through WordPress's standard content filter, which classic and block themes both use. It uses your theme's fonts and text colour, so it looks right on light and dark designs.

= How does a news get published? =

There is one step. If the reporter is set to "Publish directly", the news goes live as soon as they send it. Otherwise it waits in **ReporterDesk → News Submissions** under "Pending review", and a Chief Editor or Editor clicks **Publish**.

= I gave the Reporter or Chief Editor role to someone who already wrote posts. Where are they? =

They are added to ReporterDesk automatically when the user gets the role, with the same status (published, draft, pending or scheduled). Private posts are left alone. No emails are sent.

= What happens when a reporter is deactivated? =

They are signed out everywhere and can no longer sign in or add news. Their published news stays online.

= Is my data removed when I delete the plugin? =

No, unless you turn on the clean-up option in **ReporterDesk → Settings → Uninstall**. Posts and user accounts are never deleted. Reporters are moved to the Subscriber role.

== Screenshots ==

1. The reporter's news list on a phone.
2. Adding news from a phone.
3. The reporter's profile.
4. Managing reporters in wp-admin.
5. Reporter box settings with live preview.
6. The reporter box at the end of a news.

== Changelog ==

= 1.0.0 =
* Initial release: reporter dashboard, editorial workflow, Chief Editor role, reporter management with labels and per-reporter publishing, category access, email notifications and the reporter box.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
