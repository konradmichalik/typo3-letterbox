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

namespace KonradMichalik\Typo3Letterbox\Tests\Unit\Domain\Model;

use KonradMichalik\Typo3Letterbox\Domain\Model\Attachment;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * AttachmentTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class AttachmentTest extends TestCase
{
    private int $sizeCalls = 0;

    #[Test]
    public function sizeIsComputedOnlyWhenAskedFor(): void
    {
        $attachment = new Attachment(0, 'a.pdf', '', 'application/pdf', function (): int {
            ++$this->sizeCalls;

            return 42;
        }, 'x');

        self::assertSame(0, $this->sizeCalls);
        self::assertSame(42, $attachment->getSize());
        self::assertSame(1, $this->sizeCalls);
    }
}
