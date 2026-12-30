<?php

declare(strict_types=1);

/**
 * OpenDXP
 *
 * This source file is licensed under the GNU General Public License version 3 (GPLv3).
 *
 * Full copyright and license information is available in
 * LICENSE.md which is distributed with this source code.
 *
 * @copyright  Copyright (c) OpenDXP (https://www.opendxp.io)
 * @license    https://www.gnu.org/licenses/gpl-3.0.html  GNU General Public License version 3 (GPLv3)
 */

namespace OpenDxp\Tests\Feature\Mail;

use Closure;
use Exception;
use Monolog\Handler\TestHandler;
use OpenDxp\Event\MailEvents;
use OpenDxp\Event\Model\MailEvent;
use OpenDxp\Mail;
use OpenDxp\Mail\Mailer as RedirectingMailer;
use OpenDxp\Mail\Plugins\RedirectingPlugin;
use OpenDxp\Model\Tool\Email\Blocklist;
use OpenDxp\Model\Tool\Email\Log;
use OpenDxp\TestFoundation\Container;
use OpenDxp\Tests\Application\Mailer\MockTransport;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mime\Address;

function newsMail(): Mail
{
    $mail = new Mail();
    $mail->clearRecipients();
    $mail->setIgnoreDebugMode(true);
    $mail->from('shop@example.org');
    $mail->subject('News');
    $mail->text('Hello');

    return $mail;
}

beforeEach(function () {
    $entry = new Blocklist();
    $entry->setAddress('blocked@example.org');
    $entry->save();

    $this->transport = new MockTransport();
    $this->mailer = new Mailer($this->transport);
});

it('sends a mail only to the recipients that are not blocked', function (Closure $add, Closure $readLog) {
    $mail = newsMail();
    $mail->to('john@example.org');
    $add($mail, 'blocked@example.org');
    $add($mail, 'jane@example.org');

    $mail->send($this->mailer);

    expect($this->transport->recipients)
        ->toBe(['john@example.org', 'jane@example.org'])
        ->and($this->transport->message)
        ->not->toContain('blocked@example.org')
        ->and($readLog($mail->getLastLogEntry()))
        ->not->toContain('blocked@example.org')
        ->and($mail->getLastLogEntry()->getError())
        ->toBeNull()
        ->and($mail->wasBlocked())
        ->toBeFalse();
})->with([
    'a recipient' => [
        fn (Mail $mail, string $address) => $mail->addTo($address),
        fn (Log $log) => $log->getTo(),
    ],
    'a carbon copy' => [
        fn (Mail $mail, string $address) => $mail->addCc($address),
        fn (Log $log) => $log->getCc(),
    ],
    'a blind carbon copy' => [
        fn (Mail $mail, string $address) => $mail->addBcc($address),
        fn (Log $log) => $log->getBcc(),
    ],
]);

it('writes a blocked recipient to the log without the email log', function () {
    $handler = new TestHandler();
    Container::get('monolog.logger.opendxp')->pushHandler($handler);

    try {
        $mail = newsMail();
        $mail->disableLogging();
        $mail->to('jane@example.org', 'blocked@example.org');
        $mail->send($this->mailer);
    } finally {
        Container::get('monolog.logger.opendxp')->popHandler();
    }

    expect(array_column(array_column($handler->getRecords(), 'context'), 'address'))->toBe(['blocked@example.org']);
});

it('sends a mail to its carbon copy when its only recipient is blocked', function () {
    $mail = newsMail();
    $mail->to('blocked@example.org');
    $mail->cc('jane@example.org');

    $mail->send($this->mailer);

    expect($this->transport->recipients)->toBe(['jane@example.org']);
});

it('leaves out a blocked recipient that a listener adds', function () {
    $listener = fn (MailEvent $event) => $event->getMail()->addBcc('blocked@example.org');
    Container::get(EventDispatcherInterface::class)->addListener(MailEvents::PRE_SEND, $listener);

    $mail = newsMail();
    $mail->to('jane@example.org');

    $mail->send($this->mailer);

    expect($this->transport->recipients)->toBe(['jane@example.org']);
});

it('sends no mail when all recipients are blocked and logs it as blocked', function () {
    $mail = newsMail();
    $mail->to(new Address('blocked@example.org', 'Jane'));
    $mail->bcc('blocked@example.org');

    $mail->send($this->mailer);

    expect($this->transport->recipients)
        ->toBe([])
        ->and($mail->getLastLogEntry()->getError())
        ->toBe('Blocked: All recipients are on the email blocklist.')
        ->and($mail->getLastLogEntry()->getTo())
        ->toBe('"Jane" <blocked@example.org>')
        ->and($mail->getTo())
        ->toHaveCount(1)
        ->and($mail->wasBlocked())
        ->toBeTrue();
});

it('leaves out a blocked recipient with an international domain', function () {
    $entry = new Blocklist();
    $entry->setAddress('jane@xn--mller-kva.example');
    $entry->save();

    $mail = newsMail();
    $mail->to('jane@müller.example');
    $mail->cc('john@example.org');

    $mail->send($this->mailer);

    expect($this->transport->recipients)->toBe(['john@example.org']);
});

it('logs no mail as blocked that a listener sends itself', function () {
    $listener = fn (MailEvent $event) => $event->setArguments([]);
    Container::get(EventDispatcherInterface::class)->addListener(MailEvents::PRE_SEND, $listener);

    $mail = newsMail();
    $mail->to('blocked@example.org');

    $mail->send($this->mailer);

    expect($mail->getLastLogEntry()->getError())
        ->toBeNull()
        ->and($mail->getLastLogEntry()->getTo())
        ->toBe('blocked@example.org');
});

it('sends no blocked mail to the debug addresses', function () {
    $mail = newsMail();
    $mail->setIgnoreDebugMode(false);
    $mail->to('blocked@example.org');

    $mail->send(new RedirectingMailer($this->mailer, new RedirectingPlugin(['debug@example.org'])));

    expect($this->transport->recipients)
        ->toBe([])
        ->and($mail->getLastLogEntry()->getError())
        ->toBe('Blocked: All recipients are on the email blocklist.')
        ->and($mail->getLastLogEntry()->getTo())
        ->toBe('blocked@example.org');
});

it('keeps a blocked reply address', function () {
    $mail = newsMail();
    $mail->to('jane@example.org');
    $mail->replyTo('blocked@example.org');

    $mail->send($this->mailer);

    expect($this->transport->message)
        ->toContain('Reply-To: blocked@example.org')
        ->and($mail->getLastLogEntry()->getReplyTo())
        ->toBe('blocked@example.org');
});

it('refuses a mail without a recipient', function () {
    newsMail()->send($this->mailer);
})->throws(Exception::class, 'An email must have a "To", "Cc", or "Bcc" header.');
