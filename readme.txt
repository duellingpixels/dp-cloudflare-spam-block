=== Comment Spam → Cloudflare Block ===
Contributors: duellingpixels
Tags: spam, comments, cloudflare, fail2ban, security
Requires at least: 5.6
Tested up to: 6.5
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

When a comment is marked as spam, the commenter's IP is blocked at Cloudflare's edge via an IP Access Rule.

== Description ==

On sites behind Cloudflare, a server-level (iptables) ban does nothing to spam
bots, because their requests arrive from Cloudflare's edge — not from their real
IP. This plugin closes that gap: whenever a comment is marked as spam (by Akismet
or by hand), it adds the commenter's real IP to a Cloudflare **IP Access Rule
(Block)**, so they are stopped at the edge before they reach WordPress again.

It complements — and does not replace — WP fail2ban. WP fail2ban still *detects*
login brute-force, user enumeration, pingbacks, etc. — but on a Cloudflare-proxied
site its server-side (iptables) bans are largely ineffective, because attacker
traffic arrives from Cloudflare's edge, not the real IP. This plugin closes that
gap **for comment spam only**. The other categories remain detected-but-not-
edge-blocked unless you also route fail2ban's bans to Cloudflare at the server
level (a separate piece of work). See the FAQ.

Features:

* Blocks spam-comment IPs at Cloudflare automatically.
* Choose the trigger: any spam, or auto-detected spam only.
* Blocks auto-expire after a configurable number of days (default 90) so the list
  never grows without bound. Set to 0 to keep them forever.
* "Blocked IPs" admin screen with one-click unblock.
* "Test connection" button to verify the token and zone.
* API token can be defined in wp-config.php via `DPCSB_CF_API_TOKEN` instead of the
  database.
* IPv4 and IPv6.

== Installation ==

1. Upload the `dp-cloudflare-spam-block` folder to `/wp-content/plugins/`, or
   install the zip via Plugins → Add New → Upload.
2. Activate the plugin.
3. In Cloudflare, create a scoped API token (My Profile → API Tokens → Create
   Token → Custom token) with:
   * Zone → Firewall Services → **Edit**
   * Zone → Zone → **Read**
   Scope it to the zone for this site.
4. Copy your **Zone ID** from the Cloudflare dashboard (your domain → Overview →
   API section, right sidebar).
5. Go to Settings → "Spam → Cloudflare", paste the token and Zone ID, and click
   **Test Cloudflare connection**.

That's it — no manual firewall/WAF rule to create; the plugin manages the block
rules itself.

== Frequently Asked Questions ==

= Does this replace WP fail2ban? =

No. WP fail2ban still *detects* logins, enumeration, pingbacks and the rest. But
behind Cloudflare those bans are enforced with iptables, which never sees the
proxied HTTP traffic — so they don't actually stop the attacker at the edge. This
plugin fixes that specifically for **comment spam**. To get the same edge
enforcement for the other categories, you'd change fail2ban's ban action at the
server to call Cloudflare's API — that is not something this plugin does.

= Where are the blocks stored? =

As Cloudflare IP Access Rules (visible under Security → WAF → Tools in the
Cloudflare dashboard). The plugin keeps a local record so it can list and remove
them.

= What happens on uninstall? =

The plugin's option and table are removed. Existing Cloudflare rules are left in
place on purpose, so an accidental uninstall doesn't silently unblock everyone.

== Changelog ==

= 1.0.1 =
* Fixed the look-up of an existing Cloudflare rule. It used filter names Cloudflare does not publish, so after a failed block or a failed connection test the plugin could record or delete a rule for a different address. The look-up now only accepts a block rule whose address matches.

= 1.0.0 =
* Initial release.
