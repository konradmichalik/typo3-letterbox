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

namespace KonradMichalik\Typo3Letterbox\Backend;

use RuntimeException;
use SplFileInfo;

/**
 * InboxStamp.
 *
 * Changes when the mailbox or the read state of the user changes, without reading the file. Unlike
 * Mailbox::fingerprint() it misses a rewrite to the same size and inode within one second; for a refresh hint the
 * next change corrects that. Extension and mail settings are left out: after
 * changing them the toolbar shows the new state on the next backend reload or the next mail.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class InboxStamp
{
    /**
     * @param list<string> $readIds
     */
    public static function of(string $path, array $readIds): string
    {
        clearstatcache(true, $path);
        $info = new SplFileInfo($path);
        try {
            $file = $info->isFile() ? $info->getSize().'|'.$info->getMTime().'|'.$info->getInode().'|'.(int) $info->isReadable() : 'missing';
        } catch (RuntimeException) {
            // Removed between isFile() and the stat, for example by letterbox:clear.
            $file = 'missing';
        }

        return hash('sha256', $path.'|'.$file.'|'.implode(',', $readIds));
    }
}
