=== MFX Forum Reply by Email ===
Contributors: MemberFix
Tags: buddyboss, forums, email, reply, postmark
Requires at least: 5.8
Tested up to: 6.4
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0+
License URI: http://www.gnu.org/licenses/gpl-2.0.txt

Allow users to reply to BuddyBoss forum notifications directly via email using Postmark inbound webhooks.

== Description ==

MFX Forum Reply by Email enables your community members to reply to forum discussion notifications directly from their email client. When they reply to a notification email, their response is automatically posted as a reply in the forum.

**Features:**

* Seamless email replies - users simply reply to notification emails
* Secure token-based verification
* Postmark integration for reliable email processing
* Admin dashboard with logging and error tracking
* Automatic quote/signature removal from replies
* User permission verification

**Requirements:**

* BuddyBoss Platform with Forums enabled
* Postmark account for inbound email processing

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`
2. Activate the plugin through the 'Plugins' menu
3. Go to Settings → Reply by Email
4. Configure your Postmark settings (see setup guide in the Help tab)
5. Enable the feature and save

== Frequently Asked Questions ==

= Do I need a Postmark account? =

Yes, this plugin uses Postmark's inbound email service to receive and process email replies. You'll need to create a Postmark account and set up inbound email routing.

= Is it secure? =

Yes! The plugin uses cryptographically signed tokens to verify that:
- The email is from the correct user
- The reply is to a valid topic
- The token hasn't expired

= What happens to email signatures? =

The plugin automatically strips common email signatures and quoted text, so only the actual reply content is posted to the forum.

= Can users reply to any topic? =

Users can only reply to topics they have permission to reply to. The plugin respects all BuddyBoss forum permissions.

== Changelog ==

= 1.0.0 =
* Initial release
* Postmark inbound email integration
* Token-based security
* Admin settings page
* Logging system
* Error notifications

== Upgrade Notice ==

= 1.0.0 =
Initial release.
