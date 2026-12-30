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
use OpenDxp\Event\MailEvents;
use OpenDxp\Event\Model\MailEvent;
use OpenDxp\Mail;
use OpenDxp\Model\Tool\Email\Log;
use OpenDxp\Test\Factory\DocumentEmailFactory;
use OpenDxp\TestFoundation\Container;
use OpenDxp\Tests\Application\Brick\GreetingBrick;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Process\Process;

function greetingMail(string $firstname): Mail
{
    $document = DocumentEmailFactory::new()
        ->withBricks('content', GreetingBrick::saying('Welcome, {{ firstname }}.'))
        ->create();

    $mail = new Mail();
    $mail->addTo('john@doe.com');
    $mail->setDocument($document);
    $mail->setParams(['firstname' => $firstname]);

    return $mail;
}

function sentGreeting(string $firstname): Mail
{
    $mail = new Mail();
    $mail->addTo('john@doe.com');
    $mail->subject('Hi {{ firstname }}');
    $mail->html('<p>Hi {{ firstname }}</p>');
    $mail->setParams(['firstname' => $firstname]);

    return $mail->send(new Mailer(Transport::fromDsn('null://null')));
}

it('replaces a placeholder in the content of the document', function () {
    $body = greetingMail('Jane')->getBodyHtmlRendered();

    expect($body)->toContain('Welcome, Jane.');
});

it('does not run a parameter as a template in the text part of a sent document', function () {
    $mail = greetingMail('{{ 7*191 }}')->send(new Mailer(Transport::fromDsn('null://null')));

    expect($mail->getTextBody())
        ->not->toContain('1337')
        ->toContain('Welcome, {{ 7');
});

it('does not run a parameter as a template in the text part of a sent mail', function () {
    expect(sentGreeting('{{ 7*191 }}')->getTextBody())
        ->not->toContain('1337')
        ->toContain('Hi {{ 7');
});

it('does not run a parameter as a template in the logged subject', function () {
    expect(sentGreeting('{{ 7*191 }}')->getLastLogEntry()->getSubject())->toBe('Hi {{ 7*191 }}');
});

it('does not run a parameter as a template when the mail is sent again', function () {
    $mail = sentGreeting('{{ 7*191 }}');

    $mail->send(new Mailer(Transport::fromDsn('null://null')));

    expect($mail->getHtmlBody())->toContain('Hi {{ 7*191 }}');
});

it('logs the subject of a mail sent without rendering as it was sent', function () {
    $mail = new Mail();
    $mail->addTo('john@doe.com');
    $mail->subject('Hi {{ 7*191 }}');
    $mail->text('Hi');

    $mail->sendWithoutRendering(new Mailer(Transport::fromDsn('null://null')));

    expect($mail->getLastLogEntry()->getSubject())->toBe('Hi {{ 7*191 }}');
});

it('hides sensitive values in the log', function (Closure $read) {
    $mail = new Mail();
    $mail->addTo('john@doe.com');
    $mail->subject('Code {{ user.token }}');
    $mail->html('<a href="/reset?token={{ user.token }}">Reset</a>');
    $mail->text('Token {{ user.token }}');
    $mail->setParams(['user' => ['token' => 'ab12cd34']]);
    $mail->addSensitiveValues('ab12cd34');

    $mail->send(new Mailer(Transport::fromDsn('null://null')));

    $log = Log::getById($mail->getLastLogEntry()->getId());
    expect($read($log))
        ->not->toContain('ab12cd34')
        ->toContain('***');
})->with([
    'the subject' => fn (Log $log) => $log->getSubject(),
    'the html body' => fn (Log $log) => $log->getHtmlLog(),
    'the text body' => fn (Log $log) => $log->getTextLog(),
    'the parameters' => fn (Log $log) => json_encode($log->getParams()),
]);

it('hides a sensitive value that contains another one', function () {
    $mail = new Mail();
    $mail->addTo('john@doe.com');
    $mail->text('Token {{ token }}');
    $mail->setParams(['token' => 'ab12cd34']);
    $mail->addSensitiveValues('ab12', 'ab12cd34');

    $mail->send(new Mailer(Transport::fromDsn('null://null')));

    $log = Log::getById($mail->getLastLogEntry()->getId());
    expect($log->getTextLog())->toBe('Token ***');
});

it('hides a sensitive value in the text created from an email document', function () {
    $document = DocumentEmailFactory::new()
        ->withBricks('content', GreetingBrick::saying('Reset your password: {{ url }}'))
        ->create();
    $mail = new Mail();
    $mail->addTo('john@doe.com');
    $mail->setDocument($document);
    $mail->setParams(['url' => 'https://example.com/reset/Ab_x9-Q2']);
    $mail->addSensitiveValues('https://example.com/reset/Ab_x9-Q2');

    $mail->send(new Mailer(Transport::fromDsn('null://null')));

    $log = Log::getById($mail->getLastLogEntry()->getId());
    expect($log->getTextLog())
        ->not->toContain('x9-Q2')
        ->toContain('***');
});

it('hides a sensitive value wherever the text created from the html escapes it', function (string $html) {
    $mail = new Mail();
    $mail->addTo('john@doe.com');
    $mail->html($html);
    $mail->setParams(['code' => '--Ab_x9']);
    $mail->addSensitiveValues('--Ab_x9');

    $mail->send(new Mailer(Transport::fromDsn('null://null')));

    $log = Log::getById($mail->getLastLogEntry()->getId());
    expect($log->getTextLog())
        ->not->toContain('Ab')
        ->toContain('***');
})->with([
    'at the start of a line' => ['<p>{{ code }}</p>'],
    'within a line' => ['<p>Your code: {{ code }}</p>'],
    'in bold within a line' => ['<p>Your code: <b>{{ code }}</b></p>'],
]);

it('hides a sensitive value with characters that html escapes', function (Closure $read) {
    $mail = new Mail();
    $mail->addTo('john@doe.com');
    $mail->html('<a href="{{ link }}">{{ link }}</a>');
    $mail->text('Log in: {{ link }}');
    $mail->setParams(['link' => "https://example.com/login?user=o'neil&hash=f3_e1"]);
    $mail->addSensitiveValues("https://example.com/login?user=o'neil&hash=f3_e1");

    $mail->send(new Mailer(Transport::fromDsn('null://null')));

    $log = Log::getById($mail->getLastLogEntry()->getId());
    expect($read($log))
        ->not->toContain('f3_e1')
        ->toContain('***');
})->with([
    'the html body' => fn (Log $log) => $log->getHtmlLog(),
    'the text body' => fn (Log $log) => $log->getTextLog(),
]);

it('hides a sensitive number in the logged parameters', function () {
    $mail = new Mail();
    $mail->addTo('john@doe.com');
    $mail->text('Code {{ code }}');
    $mail->setParams(['code' => 23902390930293]);
    $mail->addSensitiveValues('23902390930293');

    $mail->send(new Mailer(Transport::fromDsn('null://null')));

    $log = Log::getById($mail->getLastLogEntry()->getId());
    expect($log->getParams())->toBe([
        [
            'key' => 'code',
            'data' => [
                'type' => 'simple',
                'value' => '***',
            ],
        ],
    ]);
});

it('logs the text of an email that is sent without its html', function () {
    $mail = new Mail();
    $mail->addTo('john@doe.com');
    $mail->html('<body>Dear {{ name }}, your code is {{ code }}</body>');
    $mail->setParams(['name' => 'Jane', 'code' => 'ab12cd34']);
    $mail->addSensitiveValues('ab12cd34');
    $mail->text($mail->getBodyTextRendered());
    $mail->html(null);

    $mail->sendWithoutRendering(new Mailer(Transport::fromDsn('null://null')));

    $log = Log::getById($mail->getLastLogEntry()->getId());
    expect($mail->getTextBody())->toBe('Dear Jane, your code is ab12cd34')
        ->and($log->getTextLog())->toBe('Dear Jane, your code is ***');
});

it('logs a number in the parameters as a number', function () {
    $mail = new Mail();
    $mail->addTo('john@doe.com');
    $mail->text('Quantity {{ quantity }}');
    $mail->setParams(['quantity' => 5]);
    $mail->addSensitiveValues('ab12cd34');

    $mail->send(new Mailer(Transport::fromDsn('null://null')));

    $log = Log::getById($mail->getLastLogEntry()->getId());
    expect($log->getParams())->toBe([
        [
            'key' => 'quantity',
            'data' => [
                'type' => 'simple',
                'value' => 5,
            ],
        ],
    ]);
});

it('sends sensitive values unchanged', function () {
    $mail = new Mail();
    $mail->addTo('john@doe.com');
    $mail->text('Token {{ token }}');
    $mail->setParams(['token' => 'ab12cd34']);
    $mail->addSensitiveValues('ab12cd34');

    $mail->send(new Mailer(Transport::fromDsn('null://null')));

    expect($mail->getTextBody())->toBe('Token ab12cd34');
});

it('hides a sensitive value in the logged request uri', function () {
    $_SERVER['REQUEST_URI'] = '/register/resend/ab12cd34';
    $mail = new Mail();
    $mail->addTo('john@doe.com');
    $mail->text('Token {{ token }}');
    $mail->setParams(['token' => 'ab12cd34']);
    $mail->addSensitiveValues('ab12cd34');

    $mail->send(new Mailer(Transport::fromDsn('null://null')));

    $log = Log::getById($mail->getLastLogEntry()->getId());
    expect($log->getRequestUri())->toBe('/register/resend/***');
})->after(function () {
    unset($_SERVER['REQUEST_URI']);
});

it('does not embed a stylesheet from a private network', function () {
    $server = new Process([PHP_BINARY, '-S', '127.0.0.1:8099', '-t', dirname(fixture('Mail/mail.css'))]);
    $server->start();
    $server->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'started'));

    $mail = new Mail();
    $mail->html('<link rel="stylesheet" href="http://127.0.0.1:8099/mail.css"><p>Hi</p>');

    expect($mail->getBodyHtmlRendered())->not->toContain('color: red');
});

it('sends a mail without html and text without a text part', function () {
    $mail = new Mail();
    $mail->addTo('john@doe.com');
    $mail->subject('Export');
    $mail->attach('a,b', 'export.csv', 'text/csv');

    $mail->send(new Mailer(Transport::fromDsn('null://null')));

    expect($mail->getTextBody())->toBeNull();
});

it('logs a text that a listener completes', function () {
    $listener = static function (MailEvent $event): void {
        $mail = $event->getMail();
        $mail->text($mail->getTextBody() . ' Unsubscribe: https://doe.com/ab12cd34');
    };
    $dispatcher = Container::get('event_dispatcher');
    $dispatcher->addListener(MailEvents::PRE_SEND, $listener);
    $mail = new Mail();
    $mail->addTo('john@doe.com');
    $mail->html('<p>Your code is {{ code }}.</p>');
    $mail->setParams(['code' => 'ab12cd34']);
    $mail->addSensitiveValues('ab12cd34');

    try {
        $mail->send(new Mailer(Transport::fromDsn('null://null')));
    } finally {
        $dispatcher->removeListener(MailEvents::PRE_SEND, $listener);
    }

    $log = Log::getById($mail->getLastLogEntry()->getId());
    expect($log->getTextLog())->toBe('Your code is ***. Unsubscribe: https://doe.com/***');
});
