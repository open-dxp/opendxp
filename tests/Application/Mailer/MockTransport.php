<?php

declare(strict_types=1);

namespace OpenDxp\Tests\Application\Mailer;

use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/**
 * Keeps the recipients and the last message instead of sending it.
 */
final class MockTransport extends AbstractTransport
{
    /** @var list<string> */
    public array $recipients = [];

    public string $message = '';

    protected function doSend(SentMessage $message): void
    {
        foreach ($message->getEnvelope()->getRecipients() as $recipient) {
            $this->recipients[] = $recipient->getAddress();
        }

        $this->message = $message->toString();
    }

    public function __toString(): string
    {
        return 'mock://';
    }
}
