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

namespace KonradMichalik\Typo3Letterbox\Tests\Unit\Backend;

use KonradMichalik\Typo3Letterbox\Backend\InboxStamp;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * InboxStampTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class InboxStampTest extends TestCase
{
    private string $path = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = sys_get_temp_dir().'/letterbox-stamp-'.bin2hex(random_bytes(4)).'.mbox';
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
        parent::tearDown();
    }

    #[Test]
    public function staysTheSameWhileNothingChanges(): void
    {
        file_put_contents($this->path, "From a\n\nbody\n");

        self::assertSame(InboxStamp::of($this->path, ['a']), InboxStamp::of($this->path, ['a']));
    }

    #[Test]
    public function changesWhenAMailIsAppendedWithinTheSameSecond(): void
    {
        file_put_contents($this->path, "From a\n\nbody\n");
        $before = InboxStamp::of($this->path, []);
        $mtime = (int) filemtime($this->path);

        file_put_contents($this->path, "From b\n\nbody\n", \FILE_APPEND);
        touch($this->path, $mtime);

        self::assertNotSame($before, InboxStamp::of($this->path, []));
    }

    #[Test]
    public function changesWhenTheFileIsReplaced(): void
    {
        file_put_contents($this->path, "From a\n\nbody\n");
        $before = InboxStamp::of($this->path, []);
        $mtime = (int) filemtime($this->path);

        $replacement = $this->path.'.new';
        file_put_contents($replacement, "From b\n\nbody\n");
        touch($replacement, $mtime);
        rename($replacement, $this->path);

        self::assertNotSame($before, InboxStamp::of($this->path, []), 'same size and mtime, but a new inode');
    }

    #[Test]
    public function changesWhenTheReadIdsChange(): void
    {
        file_put_contents($this->path, "From a\n\nbody\n");

        self::assertNotSame(InboxStamp::of($this->path, []), InboxStamp::of($this->path, ['a']));
    }

    #[Test]
    public function aMissingFileDiffersFromAnEmptyOne(): void
    {
        $missing = InboxStamp::of($this->path, []);
        touch($this->path);

        self::assertNotSame($missing, InboxStamp::of($this->path, []));
    }

    #[Test]
    public function changesWhenTheFileBecomesUnreadable(): void
    {
        file_put_contents($this->path, "From a\n\nbody\n");
        $before = InboxStamp::of($this->path, []);

        chmod($this->path, 0o000);
        $after = InboxStamp::of($this->path, []);
        chmod($this->path, 0o644);

        self::assertNotSame($before, $after);
    }

    #[Test]
    public function differsForAnotherMissingFile(): void
    {
        self::assertNotSame(InboxStamp::of($this->path, []), InboxStamp::of($this->path.'.other', []));
    }
}
