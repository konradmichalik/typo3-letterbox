[Docs](../README.md) › [Usage](../usage.md) › External access

# External access

Hand the caught mails of a test system to testers without a backend account (tester inbox) and to end-to-end tests ([JSON API](../reference/api.md)).

## Turn on external access

> [!WARNING]
> Everyone with the inbox link or the token sees every caught mail of that system, including password reset links. External access is meant for test systems without real data. It is always off in the root context `Production`.

1. Tick "Enable external access" ([`externalAccess`](../configuration.md#externalaccess)).
1. Set the environment variables in the process environment of the web server or PHP:

    ```bash
    LETTERBOX_EXTERNAL_ACCESS=Production/Staging
    LETTERBOX_ACCESS_TOKEN=$(openssl rand -hex 32)
    ```

1. Make sure Letterbox is the mail transport and the site runs over HTTPS.
1. Set `SYS/trustedHostsPattern`, see [Host header](../background.md#host-header).
1. Open the "External access" button in the module's doc header (route `system_letterbox.access`, administrators only).

The page shows whether external access is on. When it is off, it names each reason and what to change:

| Reason | Cause | What to do |
| --- | --- | --- |
| `setting_off` | "Enable external access" is not ticked | Tick it |
| `env_missing` | `LETTERBOX_EXTERNAL_ACCESS` is unset or empty | Set it to the current context |
| `env_context_mismatch` | The value differs from the context | Set it to exactly the context shown |
| `production` | The context is the root context `Production` | Nothing, external access is never on there. Use a test system with its own context such as `Production/Staging` |
| `transport_not_letterbox` | `MAIL/transport` is not the Letterbox transport | Turn on [`enable`](../configuration.md#enable), or set the transport in `additional.php`, see [`MAIL/transport_mbox_file`](../configuration.md#mailtransport_mbox_file) |
| `token_missing` | `LETTERBOX_ACCESS_TOKEN` is unset or shorter than 32 characters | Set a random secret of at least 32 characters |
| `https_required` | The request came in over plain HTTP | Open the site over HTTPS |

The page always shows whether the token is configured (never the token itself), the API base URL with a `curl` example using a placeholder token, and a reminder that changing the token revokes the link for everyone. Once the token is configured it also shows the tester link in full with a copy button: admins can read every mail anyway.

In DDEV, `.ddev/config.yaml` sets `LETTERBOX_EXTERNAL_ACCESS=Development` and a fixed test token, and `ddev install` sets "Enable external access" in `additional.php`, so the tester inbox and the API work right after `ddev install`. The token is public in this repository: never reuse it, and do not run `ddev share` with it. To use your own token, put it in the git-ignored `.ddev/config.local.yaml` and run `ddev restart`; DDEV [merges `web_environment` lists](https://ddev.readthedocs.io/en/stable/users/extend/customization-extendibility/#extending-configyaml-with-custom-configyaml-files) and the later file wins:

```yaml
web_environment:
    - LETTERBOX_ACCESS_TOKEN=<at least 32 characters>
```

## Share the tester inbox

1. [Turn on external access](#turn-on-external-access).
1. Copy the tester link from the backend page "External access".
1. Send it to your testers.

The link opens a read-only inbox with every caught mail, without a backend account, for 7 days per opening. To build the link without the backend:

```bash
php -r 'echo hash_hmac("sha256", "tester-link", getenv("LETTERBOX_TESTER_LINK_KEY") ?: getenv("LETTERBOX_ACCESS_TOKEN")), PHP_EOL;'
```

Append it as `<site URL>_letterbox/inbox?t=<link secret>`. Changing the key revokes the link and every session for everyone. To revoke it without breaking API clients, set [`LETTERBOX_TESTER_LINK_KEY`](../configuration.md#letterbox_tester_link_key) and change that value instead of the token. What the inbox shows and how it is protected: [Tester inbox](../background.md#tester-inbox).

## Read a mail in an end-to-end test

One suite that runs against DDEV Mailpit locally and against Letterbox on stage, for example to follow a password reset link.

1. [Turn on external access](#turn-on-external-access) on stage.
1. Set `LETTERBOX_URL` and `LETTERBOX_ACCESS_TOKEN` on stage, `MAILPIT_URL` in DDEV (for example `https://shop.ddev.site:8026`).
1. Add the helper `e2e/mailbox.ts` and use it in the test, see below.

The helper hides which mailbox is behind it. Because every refusal is a `404`, a wrong token looks like a mail that never arrives: the helper then ends in its timeout. Endpoints and authentication: [JSON API](../reference/api.md).

<details>
<summary>Helper e2e/mailbox.ts for Letterbox and Mailpit</summary>

The Mailpit calls follow its API: `GET /api/v1/search?query=to:...` and `GET /api/v1/message/{ID}`, see the [endpoint reference](https://github.com/axllent/mailpit/blob/develop/_autodocs/endpoints.md).

```ts
export type Link = { url: string; isPasswordReset: boolean };
export type Message = { id: string; subject: string; links: Link[] };

type Read = (to: string) => Promise<Message | null>;

const sleep = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

async function poll<T>(read: () => Promise<T | null>, timeoutMs = 30_000): Promise<T> {
  const deadline = Date.now() + timeoutMs;
  while (Date.now() < deadline) {
    const value = await read();
    if (value !== null) return value;
    await sleep(1_000);
  }
  throw new Error('No matching mail arrived in time');
}

function mailbox(latestMessage: Read) {
  return {
    latestMessage,
    // afterId skips the mail that was already there before the test triggered a new one
    resetLink: (to: string, afterId?: string) =>
      poll(async () => {
        const message = await latestMessage(to);
        if (message === null || message.id === afterId) return null;
        return message.links.find((link) => link.isPasswordReset)?.url ?? null;
      }),
  };
}

function letterbox(baseUrl: string, token: string) {
  return mailbox(async (to) => {
    const response = await fetch(`${baseUrl}/_letterbox/api/v1/messages/latest?to=${encodeURIComponent(to)}`, {
      headers: { 'X-Letterbox-Token': token },
    });
    return response.ok ? ((await response.json()) as Message) : null;
  });
}

// Mailpit has no link list, so the links come from the text part with the same rule as Letterbox.
function isPasswordReset(url: string): boolean {
  const { pathname, searchParams } = new URL(url);
  return (
    pathname.toLowerCase().replace(/\/+$/, '').endsWith('/login/password-reset/validate') ||
    searchParams.has('tx_felogin_login[hash]') ||
    searchParams.get('tx_felogin_login[action]') === 'showChangePassword'
  );
}

function mailpit(baseUrl: string) {
  return mailbox(async (to) => {
    const search = await fetch(`${baseUrl}/api/v1/search?query=${encodeURIComponent(`to:${to}`)}&limit=1`);
    const hit = ((await search.json()) as { messages: { ID: string }[] }).messages[0];
    if (hit === undefined) return null;

    const detail = (await (await fetch(`${baseUrl}/api/v1/message/${hit.ID}`)).json()) as {
      ID: string;
      Subject: string;
      Text: string;
    };
    const urls = detail.Text.match(/https?:\/\/[^\s<>"')\]]+/g) ?? [];
    return {
      id: detail.ID,
      subject: detail.Subject,
      links: urls.map((url) => ({ url, isPasswordReset: isPasswordReset(url) })),
    };
  });
}

export const mails = process.env.MAILPIT_URL
  ? mailpit(process.env.MAILPIT_URL)
  : letterbox(process.env.LETTERBOX_URL!, process.env.LETTERBOX_ACCESS_TOKEN!);
```

</details>

<details>
<summary>Test e2e/password-reset.spec.ts: a frontend user resets the password</summary>

The page `/forgot-password` carries the felogin "forgot password" plugin and `anna@example.org` is a frontend user. The ids are those of the core felogin templates, adjust them to your own templates.

```ts
import { expect, test } from '@playwright/test';
import { mails } from './mailbox';

test('a frontend user sets a new password through the reset mail', async ({ page }) => {
  test.setTimeout(60_000);
  const to = 'anna@example.org';
  const before = await mails.latestMessage(to);

  await page.goto('/forgot-password');
  await page.locator('#tx-felogin-input-data').fill(to);
  await page.locator('form input[type="submit"]').click();

  const resetLink = await mails.resetLink(to, before?.id);

  await page.goto(resetLink);
  await page.locator('#tx-felogin-input-newpassword-1').fill('N3w-Passw0rd-for-tests');
  await page.locator('#tx-felogin-input-newpassword-2').fill('N3w-Passw0rd-for-tests');
  await page.locator('form input[type="submit"]').click();

  await expect(page.locator('#tx-felogin-input-newpassword-1')).toHaveCount(0);
});
```

</details>
