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

namespace KonradMichalik\Typo3Letterbox\Domain\Model;

use Closure;

/**
 * Attachment.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class Attachment
{
    /**
     * @param int|(Closure(): int)       $size    a closure decodes the part only when the size is asked for
     * @param string|(Closure(): string) $content a closure decodes the part only when the content is asked for
     */
    public function __construct(
        public int $index,
        public string $filename,
        public string $contentId,
        public string $mimeType,
        private int|Closure $size,
        private string|Closure $content,
    ) {}

    /**
     * A getter, so `{attachment.size}` in Fluid keeps working.
     */
    public function getSize(): int
    {
        return $this->size instanceof Closure ? ($this->size)() : $this->size;
    }

    public function content(): string
    {
        return $this->content instanceof Closure ? ($this->content)() : $this->content;
    }
}
