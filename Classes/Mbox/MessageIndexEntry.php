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

namespace KonradMichalik\Typo3Letterbox\Mbox;

use DateTimeImmutable;
use KonradMichalik\Typo3Letterbox\Domain\Model\{Address, MailLink};

/**
 * MessageIndexEntry.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class MessageIndexEntry
{
    /**
     * @param list<string>       $recipients         lowercase addresses from To, Cc, Bcc and the envelope
     * @param list<string>       $recipientLabels    per recipient, its display name or else its address
     * @param list<string>       $recipientAddresses lowercase addresses from To, Cc and the envelope, never from the Bcc header
     * @param ?DateTimeImmutable $received           arrival time from the separator line, unlike $date not set by the sender
     * @param list<Address>      $to
     * @param list<Address>      $cc
     * @param bool               $backendReset       the mail holds a link of the TYPO3 backend password reset, which the external surfaces hide
     * @param list<MailLink>     $links              the links of the text and HTML part, so the API list never reads a mail
     */
    public function __construct(
        public MessageSpan $span,
        public string $id,
        public ?DateTimeImmutable $date,
        public string $sender,
        public string $fromName,
        public array $recipients,
        public array $recipientLabels,
        public array $recipientAddresses,
        public string $subject,
        public int $attachmentCount,
        public ?DateTimeImmutable $received = null,
        public string $messageId = '',
        public array $to = [],
        public array $cc = [],
        public bool $backendReset = false,
        public array $links = [],
    ) {}

    public function withSpan(MessageSpan $span): self
    {
        return new self($span, $this->id, $this->date, $this->sender, $this->fromName, $this->recipients, $this->recipientLabels, $this->recipientAddresses, $this->subject, $this->attachmentCount, $this->received, $this->messageId, $this->to, $this->cc, $this->backendReset, $this->links);
    }
}
