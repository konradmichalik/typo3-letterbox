<?php

declare(strict_types=1);

/*
 * This file is part of the "typo3_letterbox" TYPO3 CMS extension.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\Typo3Letterbox\Backend\ToolbarItem;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use KonradMichalik\Typo3Letterbox\Backend\{InboxStamp, ReadState};
use KonradMichalik\Typo3Letterbox\Configuration\ExtensionSettings;
use KonradMichalik\Typo3Letterbox\Domain\Model\{MailFilter, QuickFilter};
use KonradMichalik\Typo3Letterbox\Domain\Repository\MailRepository;
use KonradMichalik\Typo3Letterbox\Mail\{LetterboxSettings, LetterboxTransport, TransportSummary, TransportTakeover};
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\{LoggerAwareInterface, LoggerAwareTrait};
use Throwable;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Toolbar\{RequestAwareToolbarItemInterface, ToolbarItemInterface};
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;

use function array_flip;
use function is_array;

/**
 * LetterboxToolbarItem.
 *
 * Makes an active mail catcher visible to admins: mails that go missing are otherwise hard to explain.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class LetterboxToolbarItem implements ToolbarItemInterface, RequestAwareToolbarItemInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    private const string PACKAGE = 'konradmichalik/typo3-letterbox';
    private const int LATEST_MAILS = 5;

    private ServerRequestInterface $request;

    /**
     * @var array<string, mixed>|null the item and its dropdown render in one request, the mailbox is read once
     */
    private ?array $variables = null;

    public function __construct(
        private readonly BackendViewFactory $backendViewFactory,
        private readonly MailRepository $mailRepository,
        private readonly ExtensionSettings $extensionSettings,
        private readonly UriBuilder $uriBuilder,
        private readonly ReadState $readState,
    ) {}

    public function setRequest(ServerRequestInterface $request): void
    {
        $this->request = $request;
    }

    public function checkAccess(): bool
    {
        return '0' !== $this->extensionSettings->get('showToolbarItem', '1') && self::canReadState();
    }

    /**
     * Admins see the state of an active Letterbox, also when the toolbar item is hidden and only the module asks.
     */
    public static function canReadState(): bool
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        if (!$user instanceof BackendUserAuthentication || !$user->isAdmin()) {
            return false;
        }

        $mail = $GLOBALS['TYPO3_CONF_VARS']['MAIL'] ?? [];

        // Invalid settings keep the item: it is where the admin learns that Letterbox is not working.
        return LetterboxTransport::isSelectedIn(is_array($mail) ? $mail : []);
    }

    /**
     * @return array{state: string, unread: int, total: int, newest: ?string}
     */
    public function summary(): array
    {
        $variables = $this->variables();
        $mails = $variables['mails'];

        return [
            'state' => (string) $variables['state'],
            'unread' => (int) $variables['count'],
            'total' => (int) $variables['total'],
            'newest' => is_array($mails) && isset($mails[0]['id']) ? (string) $mails[0]['id'] : null,
        ];
    }

    public function getItem(): string
    {
        return $this->render('ToolbarItems/LetterboxToolbarItem');
    }

    public function hasDropDown(): bool
    {
        return true;
    }

    public function getDropDown(): string
    {
        return $this->render('ToolbarItems/LetterboxToolbarItemDropDown');
    }

    /**
     * @return array<string, mixed>
     */
    public function getAdditionalAttributes(): array
    {
        return [];
    }

    public function getIndex(): int
    {
        return 50;
    }

    private function render(string $template): string
    {
        try {
            return $this->backendViewFactory->create($this->request, [self::PACKAGE])->assignMultiple($this->variables())->render($template);
        } catch (Throwable $exception) {
            $this->warn($exception);

            return '';
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function variables(): array
    {
        return $this->variables ??= $this->readVariables();
    }

    /**
     * @return array<string, mixed>
     */
    private function readVariables(): array
    {
        $mail = $GLOBALS['TYPO3_CONF_VARS']['MAIL'] ?? [];
        $settings = $this->settings(is_array($mail) ? $mail : []);
        $variables = [
            // Taken before the counts, so a mail that arrives meanwhile changes the stamp of the next poll.
            'stamp' => InboxStamp::of($this->mailRepository->path(), $this->readState->readIds()),
            'state' => null === $settings ? 'invalid' : 'noFile',
            'count' => 0,
            'total' => 0,
            'mails' => [],
            'moduleEnabled' => '0' !== $this->extensionSettings->get('enableBackendModule', '1'),
            'openUrl' => '',
            'takeover' => $this->takeover(is_array($mail) ? $mail : []),
        ];
        if (null === $settings || !$this->mailRepository->isConfigured()) {
            return $variables;
        }
        if (!$this->mailRepository->isReadable()) {
            return ['state' => 'unreadable'] + $variables;
        }

        try {
            $readIds = $this->readState->readIds();

            return [
                'state' => 'ok',
                'count' => $this->mailRepository->count(MailFilter::create('', QuickFilter::Unread, $readIds)),
                'total' => $this->mailRepository->count(MailFilter::all()),
                'mails' => $this->latestMails($variables['moduleEnabled'], array_flip($readIds)),
                'openUrl' => $variables['moduleEnabled'] ? (string) $this->uriBuilder->buildUriFromRoute('system_letterbox') : '',
            ] + $variables;
        } catch (Throwable $exception) {
            $this->warn($exception);

            return ['state' => 'unreadable'] + $variables;
        }
    }

    /**
     * @param array<string, mixed> $mail
     *
     * @return array{by: string, original: string}|null
     */
    private function takeover(array $mail): ?array
    {
        $takeover = TransportTakeover::of($mail);

        return null === $takeover ? null : ['by' => $takeover['by'], 'original' => TransportSummary::of(TransportTakeover::original($mail) ?? [])];
    }

    /**
     * @param array<string, int> $read
     *
     * @return list<array{id: string, subject: string, time: ?DateTimeImmutable, url: string, unread: bool}>
     */
    private function latestMails(bool $withLinks, array $read): array
    {
        $timezone = new DateTimeZone(date_default_timezone_get());
        $mails = [];
        foreach ($this->mailRepository->findEntries(MailFilter::all(), 0, self::LATEST_MAILS) as $entry) {
            $mails[] = [
                'id' => $entry->id,
                'subject' => $entry->subject,
                'time' => $entry->received?->setTimezone($timezone),
                'unread' => !isset($read[$entry->id]),
                'url' => $withLinks ? (string) $this->uriBuilder->buildUriFromRoute('system_letterbox.show', ['id' => $entry->id]) : '',
            ];
        }

        return $mails;
    }

    /**
     * @param array<string, mixed> $mail
     */
    private function settings(array $mail): ?LetterboxSettings
    {
        try {
            return LetterboxSettings::fromMailSettings($mail);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function warn(Throwable $exception): void
    {
        // The message of an exception can hold a path or a subject, so only its class is logged.
        $this->logger?->warning('The Letterbox toolbar item could not be rendered.', ['exception' => $exception::class]);
    }
}
