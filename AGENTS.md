# AGENTS.md

TYPO3 extension `typo3_letterbox` (`konradmichalik/typo3-letterbox`): a mail transport that catches mails in an mbox file and a backend module to read them. TYPO3 13.4 and 14, PHP 8.2 to 8.6.

## Commands

- `ddev composer cgl lint`, `ddev composer cgl fix`, `ddev composer cgl sca`, `ddev composer cgl analyze` (missing and unused Composer dependencies)
- Translation files and keys are checked by `ddev composer lint:translations` (`move-elevator/typo3-translation-validator`, validation errors, missing references and orphans fail the run). The validator only sees `translate()` and `redirectWithFlash()` calls (`translationHelperMethods`) and literal keys, so keys that are assembled or handed to other methods are listed with a reason in `Configuration/TranslationValidator.yaml`. A new key reached that way needs an entry there. The validator is not in `composer.json`: `.github/workflows/translations.yml` calls the reusable translations workflow, which installs it in CI. Locally add it first with `ddev composer config allow-plugins.move-elevator/composer-translation-validator true` and `ddev composer require --dev move-elevator/typo3-translation-validator`, and restore `composer.json` and `composer.lock` afterwards.
- `ddev composer cgl migration:rector -- --dry-run`. Without `--dry-run` it rewrites files, check `git status` afterwards.
- Tests run on the host, not in DDEV: `XDEBUG_MODE=off composer test:unit`, `XDEBUG_MODE=off composer test:functional`. With Xdebug on, its `max_nesting_level` breaks a deep-nesting test.
- `ddev composer bundle` bundles non-TYPO3 vendor libraries into `Resources/Private/Libs/` for TER. The folder is ignored by git and built in the release workflow.
- Console commands: `letterbox:list|show|clear|prune|receive` (`ddev exec vendor/bin/typo3 ...`). `list`, `show`, `clear` and `receive` are tagged by hand in `Configuration/Services.php` with `schedulable: false`, because TYPO3 13 has no `#[AsNonSchedulableCommand]`. `prune` is autoconfigured and schedulable.
- `letterbox:receive` is a sendmail replacement (`sendmail_path`). It parses the sendmail flags from `$_SERVER['argv']` in `SendmailArguments`, because TYPO3 binds the input before the command runs and loses every token after the first unknown flag. Smoke test: `printf 'To: b@example.org\nSubject: x\n\nbody\n' | ddev 14 typo3 letterbox:receive -- -t -i`. The leading `--` keeps Symfony from reading sendmail's `-V`/`-h` as `--version`/`--help`; `afterCommand()` skips it.
- Checks tab: `Classes/Check/` (`MailChecker` with one private method per rule, `Finding` holds an XLIFF key below `check.` plus arguments, `SiteHosts`). A new rule needs the key, a unit test and a row in the table in [docs/reference/checks.md](docs/reference/checks.md).
- Switch: extension setting `enable` and env `LETTERBOX_ENABLE` (`1|true|on`, `0|false|off`, else the setting). `ext_localconf.php` calls `TransportTakeover::apply()`, which makes Letterbox the transport, clears `MAIL/dsn` and keeps the original transport and DSN at runtime in `MAIL/transport_letterbox_takeover`, only to name them in the backend. `TransportSummary` names a transport for the backend (type, or DSN scheme, host and port, never credentials). The switch cannot disable an explicit `additional.php` setup. Letterbox catches every mail and delivers none: there are no modes, catch list, delivery transport or release.
- Module state "not the mail transport": `InactiveScreen` builds its variables, `?browse=1` (carried by `InboxQuery`) opens the list of an earlier mbox file read-only, without "Clear all".
- Flash messages are shown as toasts: `FlashToasts` takes them out of the queue before the module template renders, `InboxController::page()` hands them over as inline setting `Letterbox.toasts`, `inbox.js` shows them with `@typo3/backend/notification.js`.
- `RetentionService` applies the retention limits after the transport and `letterbox:receive` have written a mail.
- `ddev install 13 --classic` sets up a Composer-free TYPO3 to check the bundle.

## Conventions

- The version lives in `composer.json` (`extra.typo3/cms.version`) and `ext_emconf.php`, bumped by `version-bumper`.
- The backend JavaScript modules live in `Resources/Public/JavaScript/` and are registered in `Configuration/JavaScriptModules.php`: `inbox.js` for the module, `toolbar.js` for the toolbar item in the top frame (loaded by its template, started through `Viewport.Topbar.Toolbar.registerEvent()`), `state-poller.js` polls `letterbox_state` from a given stamp, `toolbar.js` starts it with the `data-letterbox-stamp` of the toolbar item. `live.js` gives the module the state from the toolbar (`letterbox:changed` and `letterbox:refresh` on the top document) or, without toolbar item, from an own poll started with the `data-letterbox-stamp` of `<main>`. TYPO3 13 opens toolbar dropdowns with Bootstrap, TYPO3 14 as a native popover; `toolbar.js` handles both. Fragment requests carry the header `X-Letterbox-Fragment`.
- The Ajax route `letterbox_state` (`Configuration/Backend/AjaxRoutes.php`, `LetterboxStateController`) answers `204` while `InboxStamp` (path, `stat()` and readability of the mbox file plus the read ids) is unchanged. Access is `LetterboxToolbarItem::canReadState()`, which does not depend on `showToolbarItem`. Keep the `204` path free of index reads, a functional test checks the index cache.
- Every UI change follows [docs/development/design-rules.md](docs/development/design-rules.md); target screens are in [docs/development/screens.md](docs/development/screens.md).
- Update the matching page in [docs/](docs/README.md) with every behaviour change.
- External access runs in two frontend middlewares, `konradmichalik/typo3-letterbox/api` and `.../tester-inbox` (`Configuration/RequestMiddlewares.php`, before `typo3/cms-frontend/site`). After changing them flush the caches. `ExternalAccessGuard` decides whether they answer and holds the shared token, see [docs/background.md](docs/background.md#external-access). Root `Production` is always off.
- External access needs the extension setting `externalAccess` (default off, read from `$GLOBALS` in `ExternalAccessGuard`) and the environment variables. `ext_conf_template.txt` groups the settings in tabs with `customcategory`/`customsubcategory`, `basic` holds only `enable`. The `ddev install` hook `.ddev/.setup/hooks/post-typo3-setup.sh` ticks `externalAccess` and `debugMode`.
- External access environment variables: `LETTERBOX_EXTERNAL_ACCESS` (exact context) and `LETTERBOX_ACCESS_TOKEN` (at least 32 characters, shared by the API and the tester inbox). In DDEV `.ddev/config.yaml` sets `LETTERBOX_EXTERNAL_ACCESS=Development`. In DDEV `.ddev/config.yaml` also sets a fixed, publicly known test token, so the tester inbox and the API work out of the box, and it must never be used outside DDEV. A different token goes only in the git-ignored `.ddev/config.local.yaml` (`web_environment` lists are merged with `config.yaml`, the later file wins), then `ddev restart`. Never commit a real token.
- EXT:reports and EXT:dashboard are only suggested. `Classes/Report/` and `Classes/Widgets/` are excluded from autoconfiguration in `Services.yaml` and registered in `Configuration/Services.php` behind `hasDefinition(StatusRegistry::class)` and `hasDefinition(WidgetRegistry::class)`. Never autoconfigure them.

## Code style and static analysis

- `Tests/CGL/` is an isolated Composer project. Its `composer.lock` is committed and updated by Renovate, so tool releases only reach CI through a Renovate PR
- PHPStan level 8 with `konradmichalik/phpstan-typo3-preset` (`Tests/CGL/phpstan.neon`). Exceptions go below the marked line with a comment. `Tests/CGL/phpstan-baseline.neon` holds the findings of preset 0.7 in existing code; new code never goes there, shrink it when touching the code around an entry
- Dead code detection (`shipmonk/dead-code-detector` with `konradmichalik/phpstan-typo3-dead-code`) runs inside `sca`. Usages in tests do not count. Public API that nothing in the repository calls needs `@api`
- The ttt rule `ttt.directGlobalState` flags direct changes of `$GLOBALS`, `putenv()` and singletons in tests. Use the ttt attribute instead
- Read the current time from the injected `Context` (`$this->context->getAspect('date')`). `time()`, `date()` without a timestamp and `new DateTimeImmutable()` without an argument are disallowed in `Classes/`. Tests that reach such code need `#[FreezeTime]` from ttt
- Exception codes are checked by `konradmichalik/phpstan-exception-codes`: every `throw` needs a code between `1000000000` and `2147483647`, and a code is thrown in one place only
- PHP CS Fixer keeps `assertEquals` (`php_unit_strict` is off in `Tests/CGL/.php-cs-fixer.php`), because entries restored from the index or cache are compared by value

## Git workflow

- Commit format: `<type>: <description>` with type one of `feat`, `fix`, `refactor`, `docs`, `test`, `chore`, `perf`, `ci`
- The type is mandatory on commits and on PR titles. `.github/workflows/pr-labels.yml` turns it into a label and `.github/release.yml` sorts the generated release notes by it
- No co-author trailers
