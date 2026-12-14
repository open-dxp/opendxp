<?php

declare(strict_types=1);

namespace OpenDxp\Tests\Feature\Document;

use OpenDxp\Document\Editable\EditableHandler;
use OpenDxp\Document\Renderer\DocumentRendererInterface;
use OpenDxp\Test\Factory\DocumentPageFactory;
use OpenDxp\TestFoundation\Container;
use Symfony\Bundle\FrameworkBundle\Controller\TemplateController;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

it('renders a registered controller', function () {
    $page = DocumentPageFactory::createOne();

    $html = Container::get(EditableHandler::class)->renderAction(
        TemplateController::class . '::templateAction',
        ['template' => 'http_cache/elements.html.twig', 'document_id' => $page->getId()],
    );

    expect($html)->toContain('document');
});

it('does not run a function that is not a controller', function () {
    $render = fn () => Container::get(EditableHandler::class)->renderAction('phpinfo');

    expect($render)->toThrow(BadRequestHttpException::class, 'Callable "phpinfo()" is not allowed as a controller');
});

it('does not render a page with a PHP function as controller', function () {
    $page = DocumentPageFactory::createOne(['controller' => 'phpinfo']);

    $render = fn () => Container::get(DocumentRendererInterface::class)->render($page);

    expect($render)->toThrow(BadRequestHttpException::class, 'Callable "phpinfo()" is not allowed as a controller');
});
