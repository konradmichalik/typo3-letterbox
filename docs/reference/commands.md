[Docs](../README.md) › [Reference](../reference.md) › Commands

# Commands

The Letterbox console commands. Run them with `vendor/bin/typo3`, in DDEV with `ddev exec vendor/bin/typo3`.

| Command | Purpose | Schedulable |
| --- | --- | --- |
| [`letterbox:list`](#letterboxlist) | List the caught mails, newest first | No |
| [`letterbox:show`](#letterboxshow) | Print one part of a mail | No |
| [`letterbox:clear`](#letterboxclear) | Delete every caught mail | No |
| [`letterbox:prune`](#letterboxprune) | Remove mails beyond the retention limits | Yes |
| [`letterbox:receive`](#letterboxreceive) | Store one mail from stdin, as a `sendmail_path` replacement | No |
| [`letterbox:testmails:send`](#letterboxtestmailssend) | Send test mails, only with `debugMode` | No |

Every command exits with `0` on success and with `1` and an error message on stderr on invalid input, a missing mail or a missing configuration, including an empty `MAIL/transport_mbox_file`. `letterbox:receive` and `letterbox:testmails:send` differ, see their sections.

## `letterbox:list`

Lists the caught mails, newest first.

```bash
vendor/bin/typo3 letterbox:list [--limit=<n>] [--to=<address>] [--subject=<text>]
```

| Option | Default | Meaning |
| --- | --- | --- |
| `--limit`, `-l` | `20` | Number of mails, a whole number from 1 to 500 |
| `--to` | none | Only mails to this address |
| `--subject` | none | Only mails whose subject contains this text |

```bash
vendor/bin/typo3 letterbox:list --limit 2 --to recipient@example.com
```

<details>
<summary>Example output with two test mails</summary>

```text
 ---------------------------------- --------------------- -------------------- -------------------------- -------------------------------------------
  ID                                 Received              From                 To                         Subject
 ---------------------------------- --------------------- -------------------- -------------------------- -------------------------------------------
  573f7372c57fd142aacd78d96db9932e   2026-12-13 12:52:54   sender@example.org   recipient@example.com      Letterbox test mail #5: From line in body
  da6c5125a6e8b4c6880797d4ecd76743   2026-12-13 12:52:54   sender@example.org   recipient@example.com +2   Letterbox test mail #4: Cc and Bcc
 ---------------------------------- --------------------- -------------------- -------------------------- -------------------------------------------
```

</details>

The time is shown in the PHP default timezone, `unknown` when the arrival time is unreadable. More than one recipient is shown as the first plus a count, such as `recipient@example.com +2`. Long subjects are cut at 60 characters, and control characters in sender, recipient and subject are removed, so a mail cannot send escape sequences to the terminal.

## `letterbox:show`

Prints one part of a caught mail, without formatting.

```bash
vendor/bin/typo3 letterbox:show <id> [--part=text|html|source|headers] [--raw]
```

| Argument or option | Default | Meaning |
| --- | --- | --- |
| `id` | required | The 32 character mail ID from `letterbox:list` |
| `--part`, `-p` | `text` | `text`, `html`, `source` or `headers` |
| `--raw` | off | Print control characters unchanged, also on a terminal |

```bash
vendor/bin/typo3 letterbox:show da6c5125a6e8b4c6880797d4ecd76743 --part headers
```

<details>
<summary>Example output: the headers of a test mail with Cc and Bcc</summary>

```text
X-Letterbox-Envelope-To: recipient@example.com, cc@example.com, bcc@example.com
From: sender@example.org
To: recipient@example.com
Subject: Letterbox test mail #4: Cc and Bcc
Cc: cc@example.com
X-Mailer: TYPO3
Message-ID: 7d38694cdfe637f695891325d8021963@example.org
MIME-Version: 1.0
Date: Sun, 13 Dec 2026 12:52:54 +0100
Content-Type: text/plain; charset=utf-8
Content-Transfer-Encoding: quoted-printable
```

</details>

Piped or redirected, every part is printed byte for byte. When the output is a terminal (checked with `stream_isatty()`, not with colour support, so `NO_COLOR`, `TERM=dumb` or `--no-ansi` change nothing), control characters other than tab and line feed are removed from every part, `source` included. `--raw` turns that off. An unknown ID or part exits with `1`.

## `letterbox:clear`

Deletes every caught mail.

```bash
vendor/bin/typo3 letterbox:clear [--force]
```

| Option | Meaning |
| --- | --- |
| `--force`, `-f` | Clear without asking. Required in non-interactive runs, otherwise the command exits with `1` |

```bash
vendor/bin/typo3 letterbox:clear --force
```

```text
 [OK] Cleared 3 mails.
```

Answering "no" to the prompt deletes nothing and exits with `0`.

## `letterbox:prune`

Removes mails beyond the [retention limits](../background.md#retention), exactly and without the slack the transport allows.

```bash
vendor/bin/typo3 letterbox:prune [--max-messages=<n>] [--max-age-days=<n>]
```

| Option | Default | Meaning |
| --- | --- | --- |
| `--max-messages` | `maxMessages` setting | Keep at most this many mails, `0` for no limit |
| `--max-age-days` | `maxAgeDays` setting | Remove mails older than this, `0` for no limit |

```bash
vendor/bin/typo3 letterbox:prune --max-messages 3
```

```text
 [OK] Removed 2 mails.
```

An option replaces its setting for this run only, and a value that is not a whole number of 0 or more exits with `1`. If another process rewrites the file while the command prunes, it tries once more; when that also removes nothing, it prints a warning and exits with `1`. To run it regularly, see [Keep the mailbox small](../usage/mails.md#keep-the-mailbox-small).

## `letterbox:receive`

Stores one mail from stdin in the mailbox, as a replacement for `sendmail_path`. Setup: [Catch mails that bypass the TYPO3 mailer](../usage/mails.md#catch-mails-that-bypass-the-typo3-mailer).

```bash
vendor/bin/typo3 letterbox:receive -- [-t] [-i] [-f <sender>] [<recipient>...]
```

Keep the `--` after the command name. Without it the console application reads sendmail flags starting with `-V` or `-h` (for example `-V envid` or `-h 5`) as its own `--version` or `--help`, prints that and exits with `0` without reading the mail, so the sender believes it was delivered. The `--` right after the command name is skipped and does not end the sendmail options.

Flags are read from the raw command line, because TYPO3 would drop everything after the first flag it does not know:

| Flag | Effect |
| --- | --- |
| `-t` | Take the recipients from the To, Cc and Bcc headers |
| `-i` | Ignored |
| `-f <sender>`, `-r <sender>` | Envelope sender, the value may be attached (`-fsender`). Otherwise the address of the From header, else none |
| Addresses | Further arguments are recipients, also comma separated |

Other sendmail flags (`-o...`, `-F name`, `-b...`, long options and unknown ones) are accepted and ignored, flags can be combined (`-ti`), and a later `--` ends the options. Without the leading `--`, Symfony's own options apply to the same command line: `-v` makes the output verbose, and `-q`, `-h`, `-V` and `-n` are read by the console application, not ignored. PHP's `mail()` does not pass them, other senders may.

```bash
printf 'From: shop@example.org\nTo: anna@example.org\nSubject: Order 1042\n\nThanks for your order.\n' \
  | vendor/bin/typo3 letterbox:receive -- -t -i
```

The command prints nothing on success. Bcc recipients go into the `X-Letterbox-Envelope-To` header and the `Bcc` header itself is removed from the stored copy, as for caught mails. A message without a `Message-ID` header gets one, as an MTA would add it, so identical messages are stored as separate mails. The message is limited to 25 MiB, and the [retention](../background.md#retention) limits are applied afterwards.

| Exit code | Meaning |
| --- | --- |
| `0` | Stored. Nothing is printed |
| `1` | Invalid input: empty message, over 25 MiB, unparsable, no recipients (neither arguments nor `-t` addresses), or an address with whitespace, control characters or `, < > "` |
| `2` | The mailbox is not configured (`transport_mbox_file` empty or rejected by the file deny pattern) or not writable |

Errors go to stderr as one line starting with `letterbox:receive:`.

## `letterbox:testmails:send`

Sends test mails through the configured mail transport. The command is registered only when [`debugMode`](../configuration.md#debugmode) is enabled; flush the caches after enabling it.

```bash
vendor/bin/typo3 letterbox:testmails:send [--count=<n>]
```

| Option | Default | Meaning |
| --- | --- | --- |
| `--count` | `5` | Number of mails, a whole number from 1 to 100. Anything else exits with code `2` |

```bash
vendor/bin/typo3 letterbox:testmails:send --count 5
```

```text
 [OK] Sent 5 test mail(s).
```

It cycles through five mails from `sender@example.org` to `recipient@example.com`:

1. Plain text
1. HTML with an inline image
1. HTML with an attachment
1. Cc and Bcc recipients
1. A body line starting with `From`, which must survive the mbox escaping
