[Docs](../README.md) › [Usage](../usage.md) › Mails

# Mails

Catch the mails of a system, read and check them in the backend, and keep the mailbox small.

## Catch every mail on a system

1. Tick "Catch mails with Letterbox" ([`enable`](../configuration.md#enable)) in Admin Tools › Settings › Extension Configuration › `typo3_letterbox` (System › Settings in TYPO3 14).
1. Flush the caches.
1. Send a mail from TYPO3, for example a form or a password reset.

The mail lands in the mbox file and appears in the backend module; nothing is delivered. To switch only one system, set [`LETTERBOX_ENABLE=1`](../configuration.md#letterbox_enable) there instead. What the switch changes: [How Letterbox takes over the transport](../background.md#how-letterbox-takes-over-the-transport).

> [!WARNING]
> Letterbox catches every mail and delivers none, in every context. Turn it off on a live system.

## Read caught mails in the backend

![Letterbox backend module with mail list and HTML preview](../images/backend-module.png)

1. Open System › Letterbox. The module is for administrators only and reads the file set in `transport_mbox_file`, so existing mbox files stay readable.
1. Click a mail in the list.

The detail view shows the mail in these tabs:

| Tab | Shows |
| --- | --- |
| HTML | The sandboxed preview, with a Preview and Code switch and a width switch: desktop (full width), tablet (520px) and mobile (360px). Code shows the HTML part as sent, escaped and unsanitised. It is also shown, without the switch, when no preview can be built (HTML over 2 MiB, too many elements or a parse failure) |
| Text | The plain text part, with `http` and `https` URLs linked |
| Headers | All headers of the mail |
| Source | The raw message, which can be downloaded |
| Links | Every link in the mail with copy and open buttons. Password reset links are flagged |
| Checks | Findings sorted error, warning, info, see [Checks](../reference/checks.md). The tab counts errors and warnings |
| Attachments | Each attachment, to download |

The list:

- shows caught mails with pagination and scrolls inside its own area. It can be collapsed to give the detail view the full width, stored per backend user.
- shows the subject and "sender to recipient" per row, with names where the mail has them. Every address in the mail header (From, To, Cc) is a link that searches the list for that address.
- searches by sender, recipient (name or address) and subject. The quick filters All and Unread show counts for the current search. Search, filter and page stay in every link.
- marks unread mails with a dot. A mail counts as read once its detail view was opened, per backend user, for at most the 2000 most recently read mails. With the Unread filter active, an opened mail stays in the list until the list is fetched again. "Mark all as read", an icon button inside the Unread filter that shows only while mails are unread, marks every mail as read for this user only.
- has a meta line with the mbox file, the number and size of the mails and the [retention limits](../background.md#retention).

Header actions are icon buttons: download `.eml` and delete. Deleting a mail and clearing all mails ask for confirmation first. Opening a mail that no longer exists returns to the list with a message, and messages after delete, clear and mark all read appear as toasts. Without caught mails the module shows an empty state, which also names the test mail command when `debugMode` is on.

The list follows new mails by itself, see [Live updates](../background.md#live-updates). "Load remote images" in the HTML tab allows remote images for the current mail only, over https, see [HTML preview](../background.md#html-preview).

## Try Letterbox with test mails

1. [Catch every mail](#catch-every-mail-on-a-system) first: the command sends through the configured mail transport.
1. Enable [`debugMode`](../configuration.md#debugmode) and flush the caches.
1. Send the five test mails:

    ```bash
    vendor/bin/typo3 letterbox:testmails:send
    ```

The mails appear in the module: plain text, HTML with an inline image, HTML with an attachment, Cc and Bcc, and a `From` line in the body. Options: [`letterbox:testmails:send`](../reference/commands.md#letterboxtestmailssend).

## Keep the mailbox small

1. Set [`maxMessages`](../configuration.md#maxmessages) and [`maxAgeDays`](../configuration.md#maxagedays), or keep the defaults of 500 mails and 30 days.
1. To apply them to a file that receives no new mails, add the task "Execute console commands" in the Scheduler (EXT:scheduler) and select [`letterbox:prune`](../reference/commands.md#letterboxprune).

After a caught mail, mails beyond the limits are removed, but the count may first run 10 percent over `maxMessages`. The Scheduler task applies the limits exactly. How the limits are applied: [Retention](../background.md#retention).

## Catch mails that bypass the TYPO3 mailer

PHP `mail()` calls from legacy code or other extensions do not go through the TYPO3 mailer. [`letterbox:receive`](../reference/commands.md#letterboxreceive) stores them anyway.

1. Point PHP's `sendmail_path` at the command, with absolute paths and the PHP CLI binary (`php`, not `php-fpm` or `php-cgi`), because the command runs in a fresh process without your shell's `PATH` or working directory:

    ```ini
    sendmail_path = "/usr/bin/php /var/www/html/vendor/bin/typo3 letterbox:receive -- -t -i"
    ```

1. Set it in `php.ini` or the FPM pool configuration (`php_admin_value[sendmail_path]`). `sendmail_path` is `PHP_INI_SYSTEM`, so `ini_set()` and `.user.ini` do not work.
1. Pass the environment of the web request to the command, above all `TYPO3_CONTEXT` and the database variables. PHP-FPM pools with `clear_env = yes` (the default) do not pass them on: set `clear_env = no` or list the variables in the pool with `env[NAME] = ...`.

Every `mail()` call now lands in Letterbox. The command boots TYPO3 once per mail: fine for test systems, slow for mass mailing. It stores every mail, so using it is the explicit choice to catch.

## See that mails are being caught

Outside the module, three places tell administrators that mails are caught.

### Toolbar item

Administrators see a "Mail catcher active" button in the backend toolbar while Letterbox is the configured transport. It is how a tester learns why a mail did not arrive. [`showToolbarItem`](../configuration.md#showtoolbaritem) turns it off.

- It stays visible with invalid mail settings, because that is where the problem shows.
- The badge counts the mails the current backend user has not opened yet. At 0 there is no badge.
- The dropdown explains that mails are not delivered, lists the subjects of the latest 5 mails with their arrival time (unread ones in bold), each linking to the mail, and has an "Open Letterbox" button on the right of the line with the number of mails. Without the backend module (`enableBackendModule` off) the subjects are plain text and the button is missing.
- Badge and dropdown update by themselves within about 5 seconds when mails arrive or are read. While the dropdown is open they keep their state and update when it closes. While the browser tab is hidden nothing is asked, and failed requests are retried less often, up to once a minute. The data comes from the [`letterbox_state`](../reference/api.md#backend-state-route) route.
- After a [takeover](../background.md#how-letterbox-takes-over-the-transport) the dropdown starts with "Letterbox took over the mail transport (extension setting)" or "(LETTERBOX_ENABLE)" and the original transport (type, or DSN scheme, host and port).
- Instead of the mails the dropdown names the problem: no mbox file configured, invalid mail settings (sending fails until they are fixed), or an mbox file that cannot be read, for example a directory or a file without read permission.

### Reports status

With EXT:reports installed (`composer require typo3/cms-reports`, listed under `suggest`), Admin Tools › Reports › Status has a "Letterbox" section. It names the transport, that every mail is caught, the mbox file, the retention limits and whether external access is on. When another transport is configured it only says that Letterbox is not the mail transport; after a takeover the transport line is Info with the source and the original transport, without credentials.

| Severity | When |
| --- | --- |
| Error | The mail settings are invalid, or the mbox file is inside the web root |
| Warning | Letterbox catches in any `Production` context, the mbox file or directory is not writable, or no mbox file is configured. The `letterbox/` directory of the default mailbox may be missing before the first mail, it is created then, so only a var path that is not writable warns |
| Info | External access is on. It is never on in root `Production` |
| Notice | The mbox file is in the TYPO3 var path below the web root (classic mode). The message names the directory a web server other than Apache has to deny, see [`transport_mbox_file`](../configuration.md#mailtransport_mbox_file) |
| OK | The rest, including "Keeps all mails" when both retention limits are `0` |

### Recent mails widget

With EXT:dashboard installed (`composer require typo3/cms-dashboard`, listed under `suggest`), the dashboard offers the widget "Recent mails" in the group "System Information".

- It lists the latest 6 mails: subject, recipient (the first one by name, or its address when it has none, plus `+N` for more) and arrival time, each subject linking to the mail, plus an "Open Letterbox" button.
- It is for administrators. On TYPO3 14 it is not offered to other users, on TYPO3 13 it renders empty for them.
- Without a configured mbox file it says so, and when Letterbox is not the active transport it adds a note.
