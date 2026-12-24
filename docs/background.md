# Background

How Letterbox catches and keeps mails, how the module stays current, and how external access is protected.

## How Letterbox takes over the transport

When [`enable`](configuration.md#enable) or [`LETTERBOX_ENABLE`](configuration.md#letterbox_enable) is on and `MAIL/transport` is not Letterbox yet, `ext_localconf.php` takes over the transport. TYPO3 has loaded `settings.php` and `additional.php` at that point and has not built a mailer yet.

- `MAIL/transport` becomes the Letterbox transport and `MAIL/dsn` is cleared, because a DSN would bypass it.
- The original `transport` and `dsn` are kept for this request only, in `MAIL/transport_letterbox_takeover`, to name what Letterbox replaced. Nothing is written to `settings.php`.
- Without `transport_mbox_file`, mails go to `letterbox/mails.mbox` in the TYPO3 var path: `var/` in Composer mode, `typo3temp/var/` in classic mode. The directory is created with the first mail.
- `transport_mbox_file` from `additional.php` is used as set.
- Reports and the toolbar dropdown say "Letterbox took over the mail transport" with the source (extension setting or `LETTERBOX_ENABLE`) and the original transport as type, or DSN scheme, host and port. User, password and query of the DSN are never shown or logged.

When the switch is off, nothing changes. An explicit configuration in `additional.php` keeps working, and the switch cannot turn it off: remove the lines from `additional.php` instead.

## Caught mails

Every mail is stored in the mbox file and none is delivered. Every stored mail carries an `X-Letterbox-Envelope-To` header with the envelope recipients, because Bcc recipients are not part of the message headers. The header is only in the mbox file.

Storing is the purpose of the transport, so a mailbox that cannot be written (not writable, missing directory) makes the send fail with an exception.

> [!IMPORTANT]
> Caught mails can contain personal data of testers and test users, and the mbox file keeps their full content, including recipients. [Retention](#retention) removes old mails, the file itself stays. Keep the file outside the web root, restrict access to it and clear it regularly in the module.

## Retention

Two limits keep the file from growing without end: [`maxMessages`](configuration.md#maxmessages) (default 500) and [`maxAgeDays`](configuration.md#maxagedays) (default 30). `0` switches a limit off.

- The age comes from the arrival time in the mbox separator line (`From <sender> <date>`), which the transport writes in UTC. The `Date` header of the mail is not used, a sender can set it to anything. Separator lines written in local time instead shift the computed age by the server's UTC offset.
- A mail without a readable arrival time counts towards `maxMessages` but is never removed for its age.
- Pruning runs right after the transport has written a caught mail, and only when a limit is crossed. Mails that are not caught do not trigger it, and neither does opening the module. If pruning fails, the mail stays caught, the failure is logged as a warning and the send does not fail.
- After a caught mail the count may exceed `maxMessages` by a slack of 10 percent, at least 1 mail: with the default of 500 the file grows up to 550 mails, and the 551st cuts it back to exactly `maxMessages`. A full mailbox is therefore rewritten once per 51 mails instead of for every mail. The age limit has no slack, it removes all expired mails at once.
- [`letterbox:prune`](reference/commands.md#letterboxprune) applies the limits exactly, without the slack, on demand or in the Scheduler.

The meta line of the backend module shows the active limits, for example "keeps 500 mails or 30 days", and nothing when both are `0`.

## HTML preview

The preview runs in a sandboxed frame from its own route (`system_letterbox.preview`) with a restrictive content security policy. Remote images are blocked; "Load remote images" allows them for the current mail only, over https. Images that point to a missing `cid:` part are reported above the preview.

A PNG, JPEG, GIF or WebP image used more than once is embedded only once, as the background of a placeholder with the same size, so a newsletter that repeats its logo a thousand times keeps the preview small. Other repeated images (SVG, or images whose size PHP cannot read) are embedded on every use until those copies reach 5 MB. References beyond that stay empty and are listed with the missing `cid:` parts.

## When Letterbox is not the transport

While Letterbox is not the active mail transport, the module shows "Letterbox is not catching mails" instead of the inbox, and the meta line reads "Mail inbox · not active". The screen names the transport in use, as type or DSN scheme, host and port (never user, password or query), and has a card "Turn on Letterbox" with:

- a button to the core Settings module and the path to the extension configuration, where `enable` switches Letterbox on,
- the current transport, the extension setting (On or Off), and `LETTERBOX_ENABLE`,
- the three `additional.php` lines as an alternative, with a copy button.

When the mbox file of an earlier setup still holds mails, a line below the card says how many and links "Show them". That list is read-only: the doc header offers no "Clear all" while Letterbox is not the transport.

## Navigation without reload

The module is a TYPO3 JavaScript module (`Resources/Public/JavaScript/inbox.js`). Mail rows, pagination, quick filters, the width switch and "Load remote images" replace only the list or the detail view; search does the same after 300 ms of typing or on Enter. The reload button and the address links in the mail header refresh both.

Reload is not a page load, so anything that only a full page shows (the module state when Letterbox is switched on or off) follows through the live poll. The browser history and the backend URL follow, so back and reload work as usual. Typing in the search field replaces the current history entry instead of adding one per keystroke; Enter adds one.

Without JavaScript every one of these is a normal link or form and loads the full page.

## Live updates

While Letterbox is the mail transport, the module follows the mailbox without reload:

- When mails are added or removed, the list is fetched again within about 5 seconds. Focus, search text, the scroll position of the rows and the open mail stay, the browser history does not change. Screen readers hear "New mail received" when a new mail arrived.
- The number of mails in the meta line follows; the file size changes on the next load.
- The empty state turns into the list with the first mail, and back when the mailbox is cleared elsewhere, by reloading the page once.
- Reading mails does not fetch the list again, it already shows them as read. So "Mark all as read" in another tab leaves the dots here until the list is fetched again. Opening a mail, "Mark all as read", delete and clear update the toolbar badge at once.
- A failed list request is retried after 5 seconds, then less often up to once a minute. While the mbox file cannot be read or the mail settings are invalid, the list stays as it is.
- If the focused row was deleted elsewhere, focus moves to the active quick filter, as after any list change.
- The state comes from the toolbar item in the top frame. With `showToolbarItem` off the module asks the [`letterbox_state`](reference/api.md#backend-state-route) route itself, every 5 seconds while the tab is visible. The read-only list of an earlier mbox file (`?browse=1`) is not updated.

Known limitations:

- In Chrome, the first Tab after opening an HTML mail without reload can move focus out of the module frame. Core modules behave the same.
- The backend URL is kept in sync through core's `typo3-iframe-loaded` event. If core stops dispatching it, the address bar stays on the previous URL.

## External access

Letterbox can answer outside the backend: a [JSON API](reference/api.md) for automated tests and a read-only inbox for testers without a backend account. Both are off until you [switch them on](usage/external-access.md#turn-on-external-access), and every refusal is an empty-looking `404`, so a scanner cannot tell the surface exists. External access runs in two frontend middlewares before the site is resolved.

> [!WARNING]
> Everyone with the inbox link or the token sees every caught mail of that system, including password reset links. External access is meant for test systems without real data. It is always off in the root context `Production`.

### Tester inbox

The tester link has the form `<site URL>_letterbox/inbox?t=<link secret>`. The link secret is `hash_hmac('sha256', 'tester-link', <key>)`, 64 hex characters. The key is `LETTERBOX_ACCESS_TOKEN`, or `LETTERBOX_TESTER_LINK_KEY` when that is set. It opens the read-only inbox only: the API never accepts it, and the inbox never accepts the raw token in `?t=`. A leaked tester link therefore exposes the mails but cannot delete them or download sources.

- Opening the link checks the link secret and answers with a `303` to the clean URL `<site URL>_letterbox/inbox`, so the link secret leaves the address bar. The redirect sets an `HttpOnly`, `Secure`, `SameSite=Lax` cookie for that path, valid for 7 days. `Lax` keeps the cookie on the redirect when the link is clicked in webmail, chat or a ticket.
- The cookie holds its issue time and an HMAC of that time keyed with the same key, never the key itself. The server refuses a cookie older than 7 days or with a changed time, so a copied cookie stops working after a week, whatever its `Expires` says. Opening the tester link again starts a new week.
- Every request checks the cookie again, so changing the key ends every session and invalidates the tester link at once, for everyone. With `LETTERBOX_TESTER_LINK_KEY` set that is a rotation of the tester link alone, otherwise it means changing `LETTERBOX_ACCESS_TOKEN`, which also breaks every API client. The link has no expiry of its own, and its secret sits in the query string, so it can show up in access logs and the browser history: rotate the key when a tester leaves.
- The inbox lists all caught mails with search and pagination. It shows subject, sender, recipients, date, an HTML view and a text view, the links in the mail, and a button for the first password reset link. It lists the attachments of a mail and lets the tester download them.
- It never shows headers, the source or `.eml` files and runs no JavaScript. The HTML view is a sandboxed `srcdoc` frame with remote images blocked. "Load remote images" reloads that one mail with `?images=1`: the page policy then allows `img-src https:` for that response only, never in the text view, the list or any other mail. Loading them tells the sender the tester's IP address and that the mail was opened, which the notice says.
- The "Mails are not delivered" badge in the header explains itself on hover and on keyboard focus (CSS only). The inbox only answers GET and changes nothing; a tester cannot delete mails.
- It works without a configured site and in maintenance mode, and answers are never cached.

### Host header

TYPO3 checks the `Host` header before Letterbox runs. With a wrong host and `SYS/trustedHostsPattern` set, core throws an error, not a `404`. Set `trustedHostsPattern` on every system with external access.

### Backend password reset mails

Letterbox hides every mail with a link of the TYPO3 backend password reset (path ending in `/login/password-reset/validate`, so a custom `BE.entryPoint` is covered) from the tester inbox and the API. Such a mail is missing from lists, counts, search and `latest`, and its detail, source and attachments answer `404`, as does deleting it. Reset links of frontend users (felogin) stay visible, and the backend module still shows the mail. The check runs when the mail is indexed and reads the text and HTML part of every mail, whatever its size.

The filter does not replace the settings: a mail that reaches the mbox file by another route and links elsewhere is not covered. Set `BE/passwordResetForAdmins` to `false` so administrators cannot request a reset mail, or `BE/passwordReset` to `false` to turn the reset off.
