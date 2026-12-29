[Docs](../README.md) › [Reference](../reference.md) › JSON API

# JSON API

A token-protected, read-mostly API for end-to-end tests, for example to fetch the password reset link of a mail. It needs [external access](../usage/external-access.md#turn-on-external-access) to be on, which includes `LETTERBOX_ACCESS_TOKEN` (at least 32 characters). The tester link is derived from the same token unless `LETTERBOX_TESTER_LINK_KEY` is set, see [external access](../background.md#tester-inbox). Every client with the token sees and can delete every caught mail of the system.

Every endpoint sits below `<site URL>_letterbox/api/v1/`. On an install in a sub-directory the prefix follows the TYPO3 path, for example `https://example.org/sub/_letterbox/api/v1/`. The API sets no CORS headers and answers every refusal with `404 {"error":"not_found"}`, whether the cause is a wrong token or an inactive guard.

## Authentication

Send the token in a header, either one:

```bash
curl -H "Authorization: Bearer $LETTERBOX_ACCESS_TOKEN" "https://example.org/_letterbox/api/v1/messages/latest?to=anna@example.org"
curl -H "X-Letterbox-Token: $LETTERBOX_ACCESS_TOKEN" "https://example.org/_letterbox/api/v1/messages?limit=5"
```

A token in the query string is never accepted, even a correct one, because query strings end up in logs. Letterbox does not limit failed attempts, so use a long random token.

Apache with PHP-FPM or CGI drops the `Authorization` header unless you add `CGIPassAuth On` to the vhost or `.htaccess`. `X-Letterbox-Token` avoids that, and is also the choice behind basic auth, which uses `Authorization` itself.

## Endpoints

| Request | Answer |
|---------|--------|
| `GET messages` | `{"total": 1, "items": [summary]}`, newest first |
| `GET messages/latest?to=` | Summary of the newest matching mail, `404` when there is none |
| `GET messages/{id}` | Detail |
| `GET messages/{id}/source` | The raw message as `application/octet-stream` |
| `GET messages/{id}/attachments/{index}` | The attachment as `application/octet-stream` |
| `DELETE messages/{id}` | `204`, or `404` when the mail does not exist |
| `DELETE messages` | `204`, the mbox file is cleared |

When the mbox file cannot be changed, for example because it is not writable, both `DELETE` requests answer `500 {"error":"write_failed"}`. TYPO3 logs the exception class at error level, never the message, because it names the file path.

Query parameters of `GET messages`:

| Parameter | Meaning |
|-----------|---------|
| `to` | Exact address (case insensitive) among To, Cc and envelope recipients |
| `subject` | Case insensitive part of the subject |
| `limit` | 1 to 100, default 20 |
| `offset` | 0 to 1000000, default 0 |

`messages/latest` takes `to` only. An invalid value (a non-number, a value out of range, an array) answers `404`. Ids are 32 lowercase hex characters, paths take no trailing slash.

## Response shape

A summary:

```json
{
  "id": "0123456789abcdef0123456789abcdef",
  "messageId": "reset-1@example.org",
  "date": "2026-10-27T10:00:00+01:00",
  "subject": "Reset your password",
  "from": {"address": "noreply@example.org", "name": "Example Shop"},
  "to": [{"address": "anna@example.org", "name": "Anna Example"}],
  "cc": [],
  "attachmentCount": 1,
  "links": [
    {"url": "https://www.example.org/login?tx_felogin_login%5Bhash%5D=abc", "isPasswordReset": true},
    {"url": "https://www.example.org/imprint", "isPasswordReset": false}
  ]
}
```

The detail adds `text`, `html`, `headers` (an object of header name to list of values) and `attachments` (`index`, `filename`, `mimeType`, `size`, `contentId`). `date` and `from` can be `null`. `to` and `cc` list every recipient, Bcc is not part of the shape. Invalid UTF-8 in a mail is substituted, so the JSON is always valid.

`GET messages` and `messages/latest` take every summary field from the mail index. Only `links` needs the text and HTML part, which are read one mail at a time, so a page of mails with large attachments costs the memory of one mail. The detail decodes each attachment once to count its `size`, the attachment download decodes only that attachment, and `source` returns the stored message without parsing it.

## Backend state route

The backend Ajax route `letterbox_state` answers the state the toolbar item and the module poll for the current admin. Take its URL from `TYPO3.settings.ajaxUrls.letterbox_state` and add `stamp=…`; a hand-built URL lacks the route token.

- The stamp is built from the path, `stat()` and readability of the mbox file and the read state of the user. An unchanged stamp answers `204` without reading the file.
- A changed one answers `200` with `stamp`, `state` (`ok`, or `noFile`, `invalid`, `unreadable` as in the toolbar dropdown), `unread`, `total`, `newest` (the id of the newest mail or `null`) and, while the toolbar item is shown, its markup as `item` and `dropDown`.
- The route carries `skipSessionUpdate=1`, so asking does not keep the backend session alive. Other users get `403`, admins too while Letterbox is not the mail transport.
