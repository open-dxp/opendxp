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

namespace OpenDxp\Tests\Feature\Workflow;

use OpenDxp\Test\Elements;
use OpenDxp\Test\Factory\DocumentPageFactory;
use OpenDxp\Test\Factory\DocumentSnippetFactory;
use OpenDxp\Test\Workflows;
use OpenDxp\TestFoundation\Container;
use OpenDxp\Tests\Application\Workflow\Ticket;
use OpenDxp\Workflow\Manager;

it('applies a transition of a Symfony workflow', function () {
    $ticket = new Ticket();

    Container::get(Workflows::class)->apply($ticket, 'test_ticket', 'close');

    expect($ticket->getState())->toBe('closed');
});

it('applies a transition of an OpenDXP workflow to an element', function () {
    $page = DocumentPageFactory::createOne();

    Container::get(Workflows::class)->apply($page, 'test_review', 'submit');

    $canPublish = Container::get(Workflows::class)->can(Elements::refresh($page), 'test_review', 'publish');
    expect($canPublish)->toBeTrue();
});

it('tells that a transition cannot apply in the current place', function () {
    $page = DocumentPageFactory::createOne();

    $canPublish = Container::get(Workflows::class)->can($page, 'test_review', 'publish');

    expect($canPublish)->toBeFalse();
});

it('applies a workflow without label whose transition has no options', function () {
    $page = DocumentPageFactory::createOne();

    Container::get(Workflows::class)->apply($page, 'test_plain', 'finish');

    expect(Container::get(Manager::class)->getWorkflowConfig('test_plain')->getLabel())->toBe('test_plain');
});

it('keeps a permission denied by a workflow with higher priority', function () {
    $snippet = DocumentSnippetFactory::createOne();

    expect(Container::get(Manager::class)->isDeniedInWorkflow($snippet, 'publish'))->toBeTrue();
});
