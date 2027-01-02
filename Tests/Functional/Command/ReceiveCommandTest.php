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

namespace KonradMichalik\Typo3Letterbox\Tests\Functional\Command;

use KonradMichalik\Ttt\Attribute\{Typo3ConfVarsSentinel, WithTypo3ConfVars};
use KonradMichalik\Typo3Letterbox\Command\ReceiveCommand;
use KonradMichalik\Typo3Letterbox\Domain\Model\MailFilter;
use KonradMichalik\Typo3Letterbox\Domain\Repository\MailRepository;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use Symfony\Component\Console\Application;
use Symfony\Component\Console\CommandLoader\FactoryCommandLoader;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * ReceiveCommandTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ReceiveCommandTest extends MailboxCommandTestCase
{
    private const string MESSAGE = "From: Shop <shop@example.org>\r\nTo: anna@example.org\r\nSubject: Receipt\r\n\r\nThanks\r\n";

    /** @var list<string>|null */
    private ?array $argv = null;

    protected function tearDown(): void
    {
        if (null !== $this->argv) {
            $_SERVER['argv'] = $this->argv;
        }
        parent::tearDown();
    }

    #[Test]
    public function storesMailFromStdinWithEnvelope(): void
    {
        $tester = $this->receive(['-i', '-f', 'bounce@example.org', 'Anna@Example.ORG'], self::MESSAGE);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame('', $tester->getDisplay());
        $mbox = (string) file_get_contents($this->path);
        self::assertStringStartsWith('From bounce@example.org ', $mbox);
        self::assertMatchesRegularExpression('/\nX-Letterbox-Envelope-To: Anna@example\.org\nMessage-ID: <[0-9a-f]{32}@localhost>\nFrom: Shop <shop@example\.org>\n/', $mbox);
        self::assertStringNotContainsString("\r", $mbox);
        $mail = $this->get(MailRepository::class)->findById($this->firstId());
        self::assertNotNull($mail);
        self::assertSame('Receipt', $mail->subject);
    }

    #[Test]
    public function senderFallsBackToTheFromHeader(): void
    {
        $tester = $this->receive(['anna@example.org'], self::MESSAGE);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringStartsWith('From shop@example.org ', (string) file_get_contents($this->path));
    }

    #[Test]
    public function minusTAddsHeaderRecipientsAndStripsBcc(): void
    {
        $message = "From: shop@example.org\nTo: anna@example.org, Ben <ben@Example.org>\nCc: carl@example.org\nbcc: dora@example.org,\n  eve@example.org\nSubject: Hidden copy\n\nBcc: stays in the body\n";

        $tester = $this->receive(['-t', '-i', 'extra@example.org', 'anna@example.org'], $message);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $mbox = (string) file_get_contents($this->path);
        self::assertStringContainsString('X-Letterbox-Envelope-To: extra@example.org, anna@example.org, ben@example.org, carl@example.org, dora@example.org, eve@example.org', $mbox);
        self::assertDoesNotMatchRegularExpression('/^bcc:/im', strstr($mbox, "\n\n", true) ?: '');
        self::assertStringNotContainsString('eve@example.org,', $mbox);
        self::assertStringContainsString("Subject: Hidden copy\n\nBcc: stays in the body", $mbox);
    }

    #[Test]
    public function identicalMessagesWithoutMessageIdGetDistinctIds(): void
    {
        $this->receive(['anna@example.org'], self::MESSAGE);
        $this->receive(['anna@example.org'], self::MESSAGE);

        $entries = $this->get(MailRepository::class)->findEntries(MailFilter::all(), 0, 10);
        self::assertCount(2, $entries);
        self::assertNotSame($entries[0]->id, $entries[1]->id);
    }

    #[Test]
    public function existingMessageIdIsKept(): void
    {
        $this->receive(['anna@example.org'], "From: shop@example.org\nmessage-id: <given@example.org>\nSubject: Receipt\n\nMessage-ID: in the body\n");

        $mbox = (string) file_get_contents($this->path);
        self::assertSame(1, preg_match_all('/^message-id:/im', strstr($mbox, "\n\n", true) ?: ''));
        self::assertStringContainsString("\nmessage-id: <given@example.org>\n", $mbox);
    }

    #[Test]
    public function foldedMessageIdIsKept(): void
    {
        $this->receive(['anna@example.org'], "From: shop@example.org\nMessage-ID:\n <given@example.org>\nSubject: Receipt\n\nbody\n");

        self::assertSame(1, preg_match_all('/^Message-ID:/im', (string) file_get_contents($this->path)));
    }

    #[Test]
    public function emptyMessageIdGetsAGeneratedOne(): void
    {
        $this->receive(['anna@example.org'], "From: shop@example.org\nMessage-ID:\nSubject: Receipt\n\nbody\n");

        self::assertMatchesRegularExpression('/\nMessage-ID: <[0-9a-f]{32}@localhost>\n/', (string) file_get_contents($this->path));
    }

    #[Test]
    public function versionAndHelpFlagsAfterDoubleDashStillStoreTheMail(): void
    {
        $application = new Application();
        $application->setAutoExit(false);
        $application->setCatchExceptions(false);
        $command = $this->get(ReceiveCommand::class);
        $application->setCommandLoader(new FactoryCommandLoader([ReceiveCommand::NAME => static fn (): ReceiveCommand => $command]));
        $argv = ['/abs/vendor/bin/typo3', 'letterbox:receive', '--', '-t', '-i', '-V', 'envid', '-h', '5'];
        $this->argv ??= $_SERVER['argv'] ?? [];
        $_SERVER['argv'] = $argv;
        $input = new ArgvInput($argv);
        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, self::MESSAGE);
        rewind($stream);
        $input->setStream($stream);
        $output = new BufferedOutput();

        $exitCode = $application->run($input, $output);

        self::assertSame(0, $exitCode, $output->fetch());
        self::assertStringContainsString('X-Letterbox-Envelope-To: anna@example.org', (string) file_get_contents($this->path));
    }

    #[Test]
    public function noRecipientsExitsNonZero(): void
    {
        $tester = $this->receive(['-i'], self::MESSAGE);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('no recipients', $tester->getDisplay());
        self::assertFileDoesNotExist($this->path);
    }

    #[Test]
    public function minusTWithoutAddressHeadersExitsNonZero(): void
    {
        $tester = $this->receive(['-t'], "From: shop@example.org\nSubject: Nobody\n\nbody\n");

        self::assertSame(1, $tester->getStatusCode());
        self::assertFileDoesNotExist($this->path);
    }

    /**
     * @param list<string> $argv
     */
    #[Test]
    #[DataProvider('invalidInput')]
    public function invalidInputExitsNonZero(array $argv, string $message, string $error): void
    {
        $tester = $this->receive($argv, $message);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString($error, $tester->getDisplay());
        self::assertFileDoesNotExist($this->path);
    }

    /**
     * @return array<string, array{list<string>, string, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'empty message' => [['anna@example.org'], '', 'empty'],
            'blank message' => [['anna@example.org'], "\n\n", 'empty'],
            'recipient with a line break' => [["anna@example.org\nX-Injected: yes"], self::MESSAGE, 'invalid'],
            'sender with a space' => [['-f', 'a b@example.org', 'anna@example.org'], self::MESSAGE, 'invalid'],
        ];
    }

    #[Test]
    public function oversizedMessageExitsNonZero(): void
    {
        $tester = $this->receive(['anna@example.org'], self::MESSAGE.str_repeat('x', ReceiveCommand::MAX_BYTES));

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('larger than', $tester->getDisplay());
        self::assertFileDoesNotExist($this->path);
    }

    #[Test]
    public function unconfiguredMailboxExitsNonZero(): void
    {
        $this->useMailbox('');

        $tester = $this->receive(['anna@example.org'], self::MESSAGE);

        self::assertSame(2, $tester->getStatusCode());
        self::assertStringContainsString('MAIL/transport_mbox_file is empty', $tester->getDisplay());
    }

    #[Test]
    #[WithTypo3ConfVars(['MAIL' => ['transport_mbox_file' => Typo3ConfVarsSentinel::Unset]])]
    public function unsetMailboxExitsNonZero(): void
    {
        $tester = $this->receive(['anna@example.org'], self::MESSAGE);

        self::assertSame(2, $tester->getStatusCode());
    }

    #[Test]
    public function unwritableMailboxExitsNonZeroWithoutWritingAnything(): void
    {
        $this->path = '/nonexistent-letterbox-dir/mails.mbox';
        $this->useMailbox($this->path);

        $tester = $this->receive(['anna@example.org'], self::MESSAGE);

        self::assertSame(2, $tester->getStatusCode());
        self::assertStringContainsString($this->path, $tester->getDisplay());
        self::assertFileDoesNotExist($this->path);
    }

    #[Test]
    public function retentionRunsAfterReceive(): void
    {
        // A limit of 1 has a slack of 1: the third mail crosses it and cuts back to one.
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['typo3_letterbox']['maxMessages'] = '1';
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['typo3_letterbox']['maxAgeDays'] = '0';
        $this->addMail('Old one');
        $this->addMail('Old two');

        $tester = $this->receive(['anna@example.org'], self::MESSAGE);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $entries = $this->get(MailRepository::class)->findEntries(MailFilter::all(), 0, 10);
        self::assertSame(['Receipt'], array_map(static fn ($entry): string => $entry->subject, $entries));
    }

    /**
     * @param list<string> $arguments
     */
    private function receive(array $arguments, string $message): CommandTester
    {
        $this->argv ??= $_SERVER['argv'] ?? [];
        $_SERVER['argv'] = ['/abs/vendor/bin/typo3', 'letterbox:receive', ...$arguments];

        $tester = new CommandTester($this->get(ReceiveCommand::class));
        $tester->setInputs([$message]);
        $tester->execute([]);

        return $tester;
    }
}
