# Configuration

Every extension setting, environment variable and mail setting Letterbox reads.

The extension settings are in Admin Tools › Settings › Extension Configuration › `typo3_letterbox` (System › Settings in TYPO3 14), grouped in the tabs Basic, Backend, Retention, External access and Debug. Flush the caches after changing `enable`, `debugMode` or `enableBackendModule`; `externalAccess` takes effect with the next request.

| Setting | Type | Default | Effect |
| --- | --- | --- | --- |
| [`enable`](#enable) | boolean | `0` | Catch mails: take over the mail transport on this system |
| [`enableBackendModule`](#enablebackendmodule) | boolean | `1` | Show the backend module |
| [`mailsPerPage`](#mailsperpage) | integer | `10` | Mails per page in the module list |
| [`showToolbarItem`](#showtoolbaritem) | boolean | `1` | Show the toolbar item to administrators |
| [`maxMessages`](#maxmessages) | integer | `500` | Keep at most this many mails |
| [`maxAgeDays`](#maxagedays) | integer | `30` | Remove mails older than this many days |
| [`externalAccess`](#externalaccess) | boolean | `0` | Let the tester inbox and the JSON API answer |
| [`debugMode`](#debugmode) | boolean | `0` | Register `letterbox:testmails:send` |

The PHP examples below go in `config/system/additional.php`. A value set there overrides the Extension Configuration form, so changing the setting in the form has no effect while the line is there.

Environment variables are set outside TYPO3, in the process environment of the web server or PHP, not in `additional.php`:

| Variable | Effect |
| --- | --- |
| [`LETTERBOX_ENABLE`](#letterbox_enable) | Overrides `enable` on one system |
| [`LETTERBOX_EXTERNAL_ACCESS`](#letterbox_external_access) | The application context external access is allowed in |
| [`LETTERBOX_ACCESS_TOKEN`](#letterbox_access_token) | Shared secret of the JSON API and the tester inbox |
| [`LETTERBOX_TESTER_LINK_KEY`](#letterbox_tester_link_key) | Optional key of the tester link, to rotate it without touching the API token |

The mailbox itself is the core mail setting [`MAIL/transport_mbox_file`](#mailtransport_mbox_file).

## `enable`

Catch mails with Letterbox: takes over the mail transport on this system, without touching `additional.php`. Flush the caches after changing it. [`LETTERBOX_ENABLE`](#letterbox_enable) overrides it. What the takeover changes: [How Letterbox takes over the transport](background.md#how-letterbox-takes-over-the-transport).

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['typo3_letterbox']['enable'] = '1';
```

> [!WARNING]
> Letterbox catches every mail and delivers none, in every context. Turn it off on a live system; Reports warns in a `Production` context.

## `enableBackendModule`

Shows the backend module under System › Letterbox. Without it the mails stay in the mbox file. Flush the caches after changing it.

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['typo3_letterbox']['enableBackendModule'] = '0';
```

## `mailsPerPage`

Number of mails per page in the list of the backend module.

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['typo3_letterbox']['mailsPerPage'] = '25';
```

## `showToolbarItem`

Shows the [toolbar item](usage/mails.md#see-that-mails-are-being-caught) to administrators while Letterbox catches mails.

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['typo3_letterbox']['showToolbarItem'] = '0';
```

## `maxMessages`

Keep at most this many mails; the oldest are removed after a new mail is caught. `0` for no limit. See [Retention](background.md#retention).

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['typo3_letterbox']['maxMessages'] = '1000';
```

## `maxAgeDays`

Remove mails older than this many days after a new mail is caught. `0` for no limit. See [Retention](background.md#retention).

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['typo3_letterbox']['maxAgeDays'] = '7';
```

## `externalAccess`

Enable external access: the tester inbox and the JSON API may answer. It is only one of several conditions, see [Turn on external access](usage/external-access.md#turn-on-external-access).

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['typo3_letterbox']['externalAccess'] = '1';
```

## `debugMode`

Registers the [`letterbox:testmails:send`](reference/commands.md#letterboxtestmailssend) command. Flush the caches after enabling it.

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['typo3_letterbox']['debugMode'] = '1';
```

## `LETTERBOX_ENABLE`

Overrides [`enable`](#enable) on one system. It is read on every request; a changed value applies once PHP sees it, for example after `ddev restart`.

| Value | Effect |
| --- | --- |
| `1`, `true`, `on` | On, whatever the setting says |
| `0`, `false`, `off` | Off, whatever the setting says |
| empty, unset or anything else | The setting decides |

```bash
LETTERBOX_ENABLE=1
```

## `LETTERBOX_EXTERNAL_ACCESS`

Must equal the exact application context, for example `Production/Staging`. Any other value, including a context that only starts the same, keeps external access off. It is never on in the root context `Production`.

```bash
LETTERBOX_EXTERNAL_ACCESS=Production/Staging
```

## `LETTERBOX_ACCESS_TOKEN`

The shared secret of the JSON API and the tester inbox, at least 32 characters. Without it, or when it is shorter, both stay off. Changing it revokes the tester link and every session for everyone, unless [`LETTERBOX_TESTER_LINK_KEY`](#letterbox_tester_link_key) is set.

```bash
LETTERBOX_ACCESS_TOKEN=$(openssl rand -hex 32)
```

## `LETTERBOX_TESTER_LINK_KEY`

Optional. The key of the tester link and of the tester sessions, at least 32 characters. Unset, the tester link is derived from `LETTERBOX_ACCESS_TOKEN`. Set, the link is derived from this key instead, so changing it revokes the link and every tester session while API clients keep working. A value shorter than 32 characters closes the tester inbox, it never falls back to the token.

```bash
LETTERBOX_TESTER_LINK_KEY=$(openssl rand -hex 32)
```

## `MAIL/transport_mbox_file`

Path of the mbox file. It must be writable and not match the file deny pattern. Required with an `additional.php` setup; with the [switch](#enable) it defaults to `letterbox/mails.mbox` in the TYPO3 var path, and a value set in `additional.php` is used as set.

> [!WARNING]
> Keep the file outside the web root (`Environment::getPublicPath()`), for example `/var/www/mbox/mails.mbox`. Inside it, everyone can download every caught mail, and the temporary copy retention writes next to it as well. Reports shows an error and the transport logs a warning for every caught mail while the file is there.

Instead of the switch, the transport can be set in `config/system/additional.php`:

```php
$GLOBALS['TYPO3_CONF_VARS']['MAIL']['dsn'] = '';
$GLOBALS['TYPO3_CONF_VARS']['MAIL']['transport'] = \KonradMichalik\Typo3Letterbox\Mail\LetterboxTransport::class;
$GLOBALS['TYPO3_CONF_VARS']['MAIL']['transport_mbox_file'] = '/var/www/mbox/mails.mbox';
```

> [!WARNING]
> If `MAIL/dsn` is not empty, TYPO3 core ignores `MAIL/transport` and sends live through the DSN. Letterbox is bypassed and mails reach real recipients. Keep `dsn` empty.

The TYPO3 var path counts as outside. In classic mode it is `typo3temp/var/` below the web root, protected only by the `.htaccess` file the Install Tool writes there, which only Apache reads. On nginx, Caddy or another web server, add a rule that denies access to `typo3temp/var/`, or everyone can download the default mailbox `typo3temp/var/letterbox/mails.mbox`. Reports shows a notice with the directory, for the default mailbox already before the first mail.
