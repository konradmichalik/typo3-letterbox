[Docs](../README.md) › [Reference](../reference.md) › Checks

# Checks

The fixed rules the Checks tab of the backend module runs over a stored mail. Nothing is fetched from the network, links and images are only read.

![Checks tab with warnings and infos for a newsletter](../images/backend-module-checks.png)

| Rule | Severity | Triggers when |
|------|----------|---------------|
| `script_or_form` | Error | The HTML part contains `script`, `form`, `iframe`, `object` or `embed`. One finding per element type, with the first such tag as excerpt. |
| `html_size` | Warning | The HTML part is larger than 102 KB (104448 bytes), which Gmail clips. |
| `missing_text` | Warning | The mail has no plain-text part, or it is blank. |
| `img_alt` | Warning | An `img` has no `alt` attribute. An empty `alt` counts as set. One finding with the count. |
| `http_link` | Warning | A link starts with `http:`. One finding with the count and the first URL. |
| `from_not_site_domain` | Warning | The domain of the From address is neither a host of a TYPO3 site (including language and base variants) nor a subdomain of one. Skipped when no site exists. |
| `missing_lang` | Info | The HTML part has an `html` element without a `lang` attribute. A fragment without `html` is not flagged. |
| `remote_image` | Info | An `img` loads from `http:` or `https:`. The message says when it looks like a tracking pixel: `width` and `height` attributes, or CSS `width` and `height`, both 0 or 1 (with or without `px`). |

An HTML part over the parser limits (see [Read caught mails](../usage/mails.md#read-caught-mails-in-the-backend)) still gets `html_size` and the rules that read only the text, links and From address; the rules that read the HTML structure are skipped.

Each finding shows a badge with the severity word, a message and, where there is something to point at, an excerpt of the offending HTML (at most 120 characters, whitespace collapsed). There are no line numbers. The tab label counts errors and warnings and shows no number at 0; a mail without findings shows "No findings."
