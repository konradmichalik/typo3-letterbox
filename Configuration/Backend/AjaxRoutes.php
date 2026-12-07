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

use KonradMichalik\Typo3Letterbox\Controller\LetterboxStateController;

return [
    'letterbox_state' => [
        'path' => '/letterbox/state',
        'methods' => ['GET'],
        'target' => LetterboxStateController::class.'::stateAction',
        // A poll must not keep an idle backend session alive.
        'parameters' => ['skipSessionUpdate' => 1],
    ],
];
