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

namespace KonradMichalik\Typo3Letterbox\Tests\Unit\Mail;

use InvalidArgumentException;
use KonradMichalik\Typo3Letterbox\Mail\LetterboxSettings;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * LetterboxSettingsTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class LetterboxSettingsTest extends TestCase
{
    #[Test]
    public function rejectsPhpMboxPath(): void
    {
        $this->expectException(InvalidArgumentException::class);

        LetterboxSettings::fromMailSettings(['transport_mbox_file' => '/var/www/html/public/x.php']);
    }

    #[Test]
    public function knowsWhenTheMailboxIsInsideThePublicPath(): void
    {
        $settings = static fn (string $file): LetterboxSettings => LetterboxSettings::fromMailSettings(['transport_mbox_file' => $file]);

        self::assertTrue($settings('/srv/site/public/mails.mbox')->isMailboxPublic('/srv/site/public', '/srv/site/var'));
        self::assertTrue($settings('/srv/site/public/fileadmin/../mails.mbox')->isMailboxPublic('/srv/site/public/', '/srv/site/var'));
        self::assertTrue($settings('/srv/site/public/a/b/mails.mbox')->isMailboxPublic('/srv/site/public', '/srv/site/var'));
        self::assertFalse($settings('/srv/site/var/mails.mbox')->isMailboxPublic('/srv/site/public', '/srv/site/var'));
        self::assertFalse($settings('/srv/site/public-old/mails.mbox')->isMailboxPublic('/srv/site/public', '/srv/site/var'));
        self::assertFalse($settings('/srv/site/public/../mails.mbox')->isMailboxPublic('/srv/site/public', '/srv/site/var'));
        self::assertFalse($settings('/srv/site/typo3temp/var/mails.mbox')->isMailboxPublic('/srv/site', '/srv/site/typo3temp/var'), 'classic mode: the var path below the web root is protected by TYPO3');
        self::assertTrue($settings('/srv/site/mails.mbox')->isMailboxPublic('/srv/site', '/srv/site/typo3temp/var'));
    }

    #[Test]
    public function namesTheVarPathToDenyWhenOnlyItKeepsTheMailboxPrivate(): void
    {
        $settings = static fn (string $file): LetterboxSettings => LetterboxSettings::fromMailSettings(['transport_mbox_file' => $file]);

        self::assertSame('typo3temp/var/', $settings('/srv/site/typo3temp/var/letterbox/mails.mbox')->varPathToDeny('/srv/site', '/srv/site/typo3temp/var'));
        self::assertSame('typo3temp/var/', $settings('/srv/site/typo3temp/var/mails.mbox')->varPathToDeny('/srv/site/', '/srv/site/typo3temp/var/'));
        self::assertNull($settings('/srv/site/var/letterbox/mails.mbox')->varPathToDeny('/srv/site/public', '/srv/site/var'), 'Composer mode: the var path is outside the web root');
        self::assertNull($settings('/srv/site/mails.mbox')->varPathToDeny('/srv/site', '/srv/site/typo3temp/var'), 'inside the web root but not in the var path is an error, not this notice');
        self::assertNull($settings('/var/www/mbox/mails.mbox')->varPathToDeny('/srv/site', '/srv/site/typo3temp/var'));
        self::assertNull($settings('/srv/site/mails.mbox')->varPathToDeny('/srv/site', '/srv/site'));
    }

    #[Test]
    public function aSymlinkedVarPathStillNeedsTheDenyRule(): void
    {
        $root = sys_get_temp_dir().'/letterbox-settings-'.bin2hex(random_bytes(4));
        mkdir($root.'/shared/letterbox', 0o777, true);
        mkdir($root.'/site/typo3temp', 0o777, true);
        symlink($root.'/shared', $root.'/site/typo3temp/var');

        try {
            $settings = LetterboxSettings::fromMailSettings(['transport_mbox_file' => $root.'/site/typo3temp/var/letterbox/mails.mbox']);

            self::assertSame('typo3temp/var/', $settings->varPathToDeny($root.'/site', $root.'/site/typo3temp/var'));
        } finally {
            unlink($root.'/site/typo3temp/var');
            rmdir($root.'/site/typo3temp');
            rmdir($root.'/site');
            rmdir($root.'/shared/letterbox');
            rmdir($root.'/shared');
            rmdir($root);
        }
    }
}
