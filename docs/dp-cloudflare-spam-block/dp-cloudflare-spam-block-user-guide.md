# Comment Spam → Cloudflare Block — User Guide

A plain-language guide for WordPress admins. No developer knowledge needed.

---

## 1. Overview

**What it does:** When someone leaves a spam comment on your site, this plugin
automatically blocks that person's internet address (their "IP address") at
Cloudflare — the service that sits in front of your website — so they can't keep
hitting your site with spam.

**Why it's needed:** On sites that use Cloudflare, the usual way of blocking bad
visitors (at the web server) doesn't actually work, because all traffic looks
like it's coming from Cloudflare rather than the real spammer. This plugin blocks
them in the one place that *does* work: Cloudflare itself.

**Where to find it in WordPress:**
- **Settings → Spam → Cloudflare** — where you set it up.
- **Tools → Blocked IPs** — where you see who's been blocked and can unblock them.

**When to use it:** Set it up once. After that it works on its own. You'd only
return to it to check who's been blocked, or to unblock someone by mistake.

---

## 2. Quick Reference

| Task | How to do it |
|------|--------------|
| Set up the plugin | Settings → Spam → Cloudflare → enter API token + Zone ID → Save |
| Check the setup works | Settings → Spam → Cloudflare → **Test Cloudflare connection** |
| Turn blocking on or off | Settings → Spam → Cloudflare → tick/untick **Enable blocking** → Save |
| Choose what triggers a block | Settings → Spam → Cloudflare → **What triggers a block** → pick an option → Save |
| Change how long blocks last | Settings → Spam → Cloudflare → **Auto-expire blocks after … days** → Save |
| See who's blocked | Tools → Blocked IPs |
| Unblock someone | Tools → Blocked IPs → **Unblock** next to their address |

---

## 3. Features Walkthrough

### The settings screen

**Path:** Settings → Spam → Cloudflare

This is where you set the plugin up and control how it behaves. The fields are:

- **Enable blocking** — the master on/off switch. When unticked, the plugin does
  nothing.
- **Cloudflare API token** — a secret "password" that lets the plugin talk to
  your Cloudflare account. (If your developer has added the token to a site
  configuration file, this field will be greyed out and show a note saying so —
  that's normal and fine.)
- **Cloudflare Zone ID** — an identifier for your specific website inside
  Cloudflare.
- **What triggers a block** — choose whether to block on *any* spam (including
  comments you mark as spam yourself), or *only* spam that was caught
  automatically (for example, by Akismet).
- **Auto-expire blocks after … days** — blocks are automatically lifted after
  this many days so the list doesn't grow forever. The default is 90 days. Enter
  `0` if you want blocks to last permanently.

📸 Screenshot needed: The full "Comment Spam → Cloudflare Block" settings page at
Settings → Spam → Cloudflare, filled in with an example Zone ID (token field
left blank), showing all fields: Enable blocking, API token, Zone ID, What
triggers a block, and Auto-expire blocks after.

### The "Test connection" button

**Path:** Settings → Spam → Cloudflare (below the settings, after saving)

Click **Test Cloudflare connection** to confirm everything is set up correctly.
It checks that your token and Zone ID are valid *and* that the plugin is allowed
to create blocks. A green message saying *"Connected, and block permissions
confirmed"* means you're good to go. A red message tells you what needs fixing.

This test briefly creates and then removes a block for a harmless, reserved test
address, so it never affects a real visitor.

📸 Screenshot needed: The "Test connection" section of the settings page showing
a green success notice reading "Connected, and block permissions confirmed.
Zone: yourdomain.com".

### The "Blocked IPs" screen

**Path:** Tools → Blocked IPs

A list of every address the plugin has blocked at Cloudflare. For each one you
can see:

- **IP address** — the blocked address.
- **Blocked (UTC)** — when it was blocked (in UTC time).
- **Source** — whether it was caught automatically (Auto) or you marked it
  yourself (Manual).
- **Comment** — a link to the spam comment that caused the block, if available.
- **Unblock** — a button to remove the block from Cloudflare.

📸 Screenshot needed: The Tools → Blocked IPs screen showing a table with two or
three example blocked IP addresses, their dates, sources, and the Unblock
buttons.

---

## 4. Step-by-Step Tutorials

### How to set up the plugin for the first time

1. Go to **Settings → Spam → Cloudflare**.
2. In another browser tab, log in to your Cloudflare account.
3. In Cloudflare, click your profile (top-right) → **My Profile** → **API
   Tokens** → **Create Token** → **Create Custom Token**.
4. Give it a name (e.g. "WordPress spam blocker"). Under **Permissions**, add
   two rows:
   - **Zone** · **Firewall Services** · **Edit**
   - **Zone** · **Zone** · **Read**
5. Under **Zone Resources**, choose **Include → Specific zone →** your website.
6. Click **Continue to summary**, then **Create Token**, and **copy** the token
   that appears (you won't be able to see it again).
7. Back in Cloudflare, open your website → **Overview**. In the right-hand
   sidebar, find the **API** section and **copy the Zone ID**.
8. Return to WordPress (**Settings → Spam → Cloudflare**), paste the **API
   token** and **Zone ID** into their fields, make sure **Enable blocking** is
   ticked, and click **Save Changes**.
9. Click **Test Cloudflare connection**. You should see a green success message.

📸 Screenshot needed: The Cloudflare "Create Custom Token" screen showing the two
permission rows (Firewall Services: Edit, Zone: Read) and the Zone Resources set
to a specific zone.

### How to check who has been blocked

1. Go to **Tools → Blocked IPs**.
2. Review the list. The newest blocks appear at the top.

📸 Screenshot needed: The Tools → Blocked IPs list with several entries visible.

### How to unblock someone by mistake

1. Go to **Tools → Blocked IPs**.
2. Find the address you want to unblock.
3. Click **Unblock** on that row and confirm.
4. The block is removed from Cloudflare and the row disappears from the list.

📸 Screenshot needed: The confirmation dialog that appears after clicking
Unblock, reading "Unblock this IP at Cloudflare?".

### How to make blocks permanent (or shorter)

1. Go to **Settings → Spam → Cloudflare**.
2. In **Auto-expire blocks after … days**, enter the number of days you want
   blocks to last — or `0` to keep them forever.
3. Click **Save Changes**.

---

## 5. Troubleshooting

**Problem:** The "Test connection" button shows a red error mentioning the token.
**Cause:** The API token is wrong, expired, or wasn't given the right permissions.
**Fix:** Create a fresh token in Cloudflare with **Firewall Services: Edit** and
**Zone: Read** (see the setup tutorial), then paste it in and test again.

**Problem:** The test says *"Token can read the zone but cannot manage IP Access
Rules."*
**Cause:** The token is missing the **Firewall Services → Edit** permission.
**Fix:** Edit the token in Cloudflare (or create a new one) and add that
permission, then re-test.

**Problem:** Spam comments are still coming in.
**Cause:** This plugin **blocks** known spammers; it doesn't **detect** spam.
Detection is done by Akismet (or whatever anti-spam tool you use). It also only
stops a spammer *after* their first spam comment is caught, and determined
spammers change their address often.
**Fix:** Make sure Akismet (or similar) is active. This plugin then blocks the
addresses it catches. For heavy, constantly-changing spam, ask your developer
about adding a Cloudflare challenge to your comment form.

**Problem:** A warning appears saying the plugin is enabled but missing its token
or Zone ID.
**Cause:** Blocking is switched on but the setup isn't finished.
**Fix:** Click **Finish setup** in the warning (or go to Settings → Spam →
Cloudflare) and enter the API token and Zone ID.

**Problem:** Nothing appears in Tools → Blocked IPs.
**Cause:** Either no spam comments have come in since setup, or blocking isn't
fully configured.
**Fix:** Confirm the connection test passes. If it does, the list will fill up as
spam comments are caught. You don't need to do anything.

**Problem:** I need to block or unblock addresses in bulk.
**Cause:** This plugin manages blocks one at a time.
**Fix:** For bulk changes, use the Cloudflare dashboard directly (Security → WAF →
Tools), or contact your developer.

---

## 6. FAQ

**Do I need to set anything up inside Cloudflare, like a firewall rule?**
No. You only need to create the API token and copy the Zone ID. The plugin
creates and manages the blocks for you.

**Does this replace my anti-spam plugin (like Akismet)?**
No. You still need Akismet (or similar) to *identify* spam. This plugin takes the
spammers it identifies and *blocks* them at Cloudflare.

**Will it accidentally block real visitors?**
It only blocks addresses tied to comments that were marked as spam. As an extra
safeguard, it will never block Cloudflare's own addresses.

**What happens if I turn the plugin off or delete it?**
Turning it off stops new blocks. Deleting it removes its settings, but any blocks
already created in Cloudflare are deliberately left in place so nobody is
accidentally let back in. You can remove those from the Cloudflare dashboard if
you wish.

**Does this stop spam logins or hacking attempts too?**
No — only comment spam. Other attacks (like password-guessing) are handled
separately by your server security. Ask your developer if you'd like those
blocked at Cloudflare as well.

**Is my Cloudflare token safe?**
It's stored in your WordPress site's settings. For extra security, your developer
can store it in the site's configuration file instead, which greys out the field
in the settings screen.

**Why are the times shown in UTC?**
UTC is a standard worldwide time zone, used here so timestamps are consistent
regardless of your site's local time settings.
