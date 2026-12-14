<?php

declare(strict_types=1);

namespace OpenDxp\Tests\Application\Controller;

use OpenDxp\Model\Document\Page;
use Symfony\Cmf\Bundle\RoutingBundle\Routing\DynamicRouter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;

#[AsController]
final class DocumentController
{
    public function titleAction(Request $request): Response
    {
        $document = $request->attributes->get(DynamicRouter::CONTENT_KEY);

        return new Response($document instanceof Page ? (string) $document->getTitle() : '');
    }
}
