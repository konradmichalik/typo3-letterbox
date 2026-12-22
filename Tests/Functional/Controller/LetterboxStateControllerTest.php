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

namespace KonradMichalik\Typo3Letterbox\Tests\Functional\Controller;

use DateTimeImmutable;
use KonradMichalik\Ttt\Attribute\WithTypo3ConfVars;
use KonradMichalik\Typo3Letterbox\Backend\{InboxStamp, ReadState};
use KonradMichalik\Typo3Letterbox\Backend\ToolbarItem\LetterboxToolbarItem;
use KonradMichalik\Typo3Letterbox\Configuration\ExtensionSettings;
use KonradMichalik\Typo3Letterbox\Controller\LetterboxStateController;
use KonradMichalik\Typo3Letterbox\Domain\Model\MailFilter;
use KonradMichalik\Typo3Letterbox\Domain\Repository\MailRepository;
use KonradMichalik\Typo3Letterbox\Mail\LetterboxTransport;
use KonradMichalik\Typo3Letterbox\Mbox\{MailboxLock, MailboxWriter, MboxFormat};
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\{ResponseFactoryInterface, ResponseInterface};
use TYPO3\CMS\Backend\Routing\{Router, UriBuilder};
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\{Environment, SystemEnvironmentBuilder};
use TYPO3\CMS\Core\Http\{NormalizedParams, ServerRequest};
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

use function dirname;

/**
 * LetterboxStateControllerTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[WithTypo3ConfVars(['MAIL' => ['transport' => LetterboxTransport::class]])]
final class LetterboxStateControllerTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3_letterbox',
    ];

    private string $path = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = Environment::getVarPath().'/letterbox-test/state.mbox';
        GeneralUtility::mkdir_deep(dirname($this->path));
        if (is_file($this->path)) {
            unlink($this->path);
        }
        $GLOBALS['TYPO3_CONF_VARS']['MAIL']['transport_mbox_file'] = $this->path;
        $this->get(CacheManager::class)->getCache('typo3_letterbox_index')->flush();

        $this->importCSVDataSet(__DIR__.'/../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    #[Test]
    public function unchangedStampAnswersWithoutReadingTheIndex(): void
    {
        $this->append('One');
        $stamp = InboxStamp::of($this->path, $this->get(ReadState::class)->readIds());

        $response = $this->state($stamp);

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('', (string) $response->getBody());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertFalse($this->get(CacheManager::class)->getCache('typo3_letterbox_index')->get('v10_'.hash('sha256', $this->path)), 'the index is neither built nor cached');
    }

    #[Test]
    public function changedStampAnswersWithCountsAndMarkup(): void
    {
        $this->append('Older');
        $this->append('Newer');
        $entries = $this->get(MailRepository::class)->findEntries(MailFilter::all(), 0, 2);
        $this->get(ReadState::class)->markRead($entries[1]->id);

        $response = $this->state('stale');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        $data = json_decode((string) $response->getBody(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertSame(InboxStamp::of($this->path, $this->get(ReadState::class)->readIds()), $data['stamp']);
        self::assertSame('ok', $data['state']);
        self::assertSame(1, $data['unread']);
        self::assertSame(2, $data['total']);
        self::assertSame($entries[0]->id, $data['newest']);
        self::assertIsString($data['item']);
        self::assertStringContainsString('toolbar-item-badge', $data['item']);
        self::assertIsString($data['dropDown']);
        self::assertStringContainsString('Newer', $data['dropDown']);
        self::assertNotFalse($this->get(CacheManager::class)->getCache('typo3_letterbox_index')->get('v10_'.hash('sha256', $this->path)), 'the cache key the 204 test checks is the one the index uses');
    }

    #[Test]
    public function emptyMailboxHasNoNewestMail(): void
    {
        $data = json_decode((string) $this->state('stale')->getBody(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertIsArray($data);
        self::assertSame('ok', $data['state'], 'a configured file that does not exist yet is an empty mailbox');
        self::assertSame(0, $data['total']);
        self::assertNull($data['newest']);
    }

    #[Test]
    public function withoutToolbarItemOnlyTheCountsAreSent(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['typo3_letterbox']['showToolbarItem'] = '0';
        $this->append('One');

        $response = $this->state('stale');

        self::assertSame(200, $response->getStatusCode());
        $data = json_decode((string) $response->getBody(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertSame(1, $data['total']);
        self::assertArrayNotHasKey('item', $data);
        self::assertArrayNotHasKey('dropDown', $data);
    }

    #[Test]
    public function nonAdminIsForbidden(): void
    {
        $user = new BackendUserAuthentication();
        $user->user = ['uid' => 2, 'admin' => 0];
        $GLOBALS['BE_USER'] = $user;

        self::assertSame(403, $this->state('stale')->getStatusCode());
    }

    #[Test]
    #[WithTypo3ConfVars(['MAIL' => ['transport' => 'smtp']])]
    public function anotherTransportIsForbidden(): void
    {
        self::assertSame(403, $this->state('stale')->getStatusCode());
    }

    #[Test]
    public function thePollDoesNotKeepTheSessionAlive(): void
    {
        self::assertStringContainsString('skipSessionUpdate=1', (string) $this->get(UriBuilder::class)->buildUriFromRoute('ajax_letterbox_state'));
    }

    private function state(string $stamp): ResponseInterface
    {
        $request = (new ServerRequest('https://typo3-testing.local/typo3/ajax/letterbox/state', 'GET'))
            ->withQueryParams(['stamp' => $stamp, 'skipSessionUpdate' => '1'])
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', $this->get(Router::class)->getRoute('ajax_letterbox_state'));
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $GLOBALS['TYPO3_REQUEST'] = $request;

        $toolbarItem = new LetterboxToolbarItem(
            $this->get(BackendViewFactory::class),
            $this->get(MailRepository::class),
            $this->get(ExtensionSettings::class),
            $this->get(UriBuilder::class),
            $this->get(ReadState::class),
        );
        $controller = new LetterboxStateController($toolbarItem, $this->get(MailRepository::class), $this->get(ReadState::class), $this->get(ResponseFactoryInterface::class));

        return $controller->stateAction($request);
    }

    private function append(string $subject): void
    {
        $raw = "From: Sender <s@example.org>\nTo: Recipient <r@example.org>\nSubject: {$subject}\nMessage-ID: <".bin2hex(random_bytes(4))."@example.org>\nContent-Type: text/plain\n\nbody\n";
        (new MailboxWriter($this->path, new MboxFormat(), new MailboxLock($this->get(LockFactory::class))))->append('s@example.org', new DateTimeImmutable('2026-10-27 10:00:00'), $raw);
    }
}
