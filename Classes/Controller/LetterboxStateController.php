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

namespace KonradMichalik\Typo3Letterbox\Controller;

use KonradMichalik\Typo3Letterbox\Backend\{InboxStamp, ReadState};
use KonradMichalik\Typo3Letterbox\Backend\ToolbarItem\LetterboxToolbarItem;
use KonradMichalik\Typo3Letterbox\Domain\Repository\MailRepository;
use Psr\Http\Message\{ResponseFactoryInterface, ResponseInterface, ServerRequestInterface};
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Core\Http\JsonResponse;

/**
 * LetterboxStateController.
 *
 * Answers the poll of the toolbar item and the module. An unchanged stamp costs one stat() and no index read.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[AsController]
final readonly class LetterboxStateController
{
    public function __construct(
        private LetterboxToolbarItem $toolbarItem,
        private MailRepository $mailRepository,
        private ReadState $readState,
        private ResponseFactoryInterface $responseFactory,
    ) {}

    public function stateAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!LetterboxToolbarItem::canReadState()) {
            return $this->responseFactory->createResponse(403);
        }

        $stamp = InboxStamp::of($this->mailRepository->path(), $this->readState->readIds());
        if ($stamp === ($request->getQueryParams()['stamp'] ?? null)) {
            return $this->responseFactory->createResponse(204)->withHeader('Cache-Control', 'no-store');
        }

        $this->toolbarItem->setRequest($request);
        $state = ['stamp' => $stamp] + $this->toolbarItem->summary();
        if ($this->toolbarItem->checkAccess()) {
            $state += ['item' => $this->toolbarItem->getItem(), 'dropDown' => $this->toolbarItem->getDropDown()];
        }

        return (new JsonResponse($state))->withHeader('Cache-Control', 'no-store');
    }
}
