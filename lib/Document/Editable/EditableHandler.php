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
 * @copyright  Copyright (c) Pimcore GmbH (https://pimcore.com)
 * @copyright  Modification Copyright (c) OpenDXP (https://www.opendxp.io)
 * @license    https://www.gnu.org/licenses/gpl-3.0.html  GNU General Public License version 3 (GPLv3)
 */

namespace OpenDxp\Document\Editable;

use Exception;
use OpenDxp\Extension\Document\Areabrick\AreabrickInterface;
use OpenDxp\Extension\Document\Areabrick\AreabrickManagerInterface;
use OpenDxp\Extension\Document\Areabrick\EditableDialogBoxInterface;
use OpenDxp\Extension\Document\Areabrick\Exception\ConfigurationException;
use OpenDxp\Extension\Document\Areabrick\PreviewAwareInterface;
use OpenDxp\Extension\Document\Areabrick\TemplateAreabrickInterface;
use OpenDxp\Http\Request\Resolver\EditmodeResolver;
use OpenDxp\Http\RequestHelper;
use OpenDxp\Http\ResponseStack;
use OpenDxp\HttpKernel\BundleLocator\BundleLocatorInterface;
use OpenDxp\HttpKernel\WebPathResolver;
use OpenDxp\Model\Document\Editable;
use OpenDxp\Model\Document\Editable\Area\Info;
use OpenDxp\Model\Document\PageSnippet;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Symfony\Bridge\Twig\Extension\HttpKernelRuntime;
use Symfony\Cmf\Bundle\RoutingBundle\Routing\DynamicRouter;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Controller\ControllerReference;
use Symfony\Component\HttpKernel\Fragment\FragmentRendererInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;

/**
 * @internal
 */
class EditableHandler implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * @var array<string, string>
     */
    protected array $brickTemplateCache = [];

    public const string ATTRIBUTE_AREABRICK_INFO = '_opendxp_areabrick_info';

    public function __construct(
        protected AreabrickManagerInterface $brickManager,
        protected Environment $templating,
        protected BundleLocatorInterface $bundleLocator,
        protected WebPathResolver $webPathResolver,
        protected RequestHelper $requestHelper,
        protected TranslatorInterface $translator,
        protected ResponseStack $responseStack,
        protected EditmodeResolver $editmodeResolver,
        protected HttpKernelRuntime $httpKernelRuntime,
        protected FragmentRendererInterface $fragmentRenderer,
        protected RequestStack $requestStack
    ) {
    }

    public function getAvailableAreablockAreas(Editable\Areablock $editable, array $options): array
    {
        $areas = [];
        foreach ($this->brickManager->getBricks() as $brick) {
            if (!empty($options['allowed']) && !in_array($brick->getId(), $options['allowed'])) {
                continue;
            }

            $name = $brick->getName();
            $desc = $brick->getDescription();
            $icon = $brick->getIcon();
            $limit = $options['limits'][$brick->getId()] ?? null;

            $hasDialogBoxConfiguration = $brick instanceof EditableDialogBoxInterface;

            // autoresolve icon as <bundleName>/Resources/public/areas/<id>/icon.png or <bundleName>/public/areas/<id>/icon.png
            if (null === $icon) {
                $bundle = null;

                try {
                    $bundle = $this->bundleLocator->getBundle($brick);

                    // check if file exists
                    $publicDir = is_dir($bundle->getPath().'/Resources/public') ? $bundle->getPath().'/Resources/public' : $bundle->getPath().'/public';
                    $iconPath = sprintf('%s/areas/%s/icon.png', $publicDir, $brick->getId());
                    if (file_exists($iconPath)) {
                        // build URL to icon
                        $icon = $this->webPathResolver->getPath($bundle, 'areas/' . $brick->getId(), 'icon.png');
                    }
                } catch (Exception) {
                    $icon = '';
                }
            }

            $previewHtml = $brick instanceof PreviewAwareInterface
                ? $brick->getPreviewHtml()
                : null;

            if ($this->editmodeResolver->isEditmode()) {
                $name = $this->translator->trans($name);
                $desc = $this->translator->trans($desc);
            }

            $areas[$brick->getId()] = [
                'name' => $name,
                'description' => $desc,
                'type' => $brick->getId(),
                'icon' => $icon,
                'previewHtml' => $previewHtml,
                'limit' => $limit,
                'needsReload' => $brick->needsReload(),
                'hasDialogBoxConfiguration' => $hasDialogBoxConfiguration,
            ];
        }

        return $areas;
    }

    /**
     * @throws SyntaxError
     * @throws RuntimeError
     * @throws LoaderError
     */
    public function renderAreaFrontend(Info $info, array $templateParams = []): string
    {
        $brick = $this->brickManager->getBrick($info->getId());

        $request = $this->requestHelper->getCurrentRequest();
        $brickInfoRestoreValue = $request->attributes->get(self::ATTRIBUTE_AREABRICK_INFO);
        $request->attributes->set(self::ATTRIBUTE_AREABRICK_INFO, $info);

        $info->setRequest($request);

        // call action
        $this->handleBrickActionResult($brick->action($info));

        $params = $info->getParams();
        $params['brick'] = $info;
        $params['info'] = $info;
        $params['instance'] = $brick;

        // check if view template exists and throw error before open tag is rendered
        $viewTemplate = $this->resolveBrickTemplate($brick);
        if (!$this->templating->getLoader()->exists($viewTemplate)) {
            $e = new ConfigurationException(sprintf(
                'The view template "%s" for areabrick "%s" does not exist',
                $viewTemplate,
                $brick->getId()
            ));

            $this->logger->error($e->getMessage());

            throw $e;
        }

        // general parameters
        $editmode = $this->editmodeResolver->isEditmode();

        if (!isset($templateParams['isAreaBlock'])) {
            $templateParams['isAreaBlock'] = false;
        }

        // render complete areabrick
        // passing the engine interface is necessary otherwise rendering a
        // php template inside the twig template returns the content of the php file
        // instead of actually parsing the php template
        $html = $this->templating->render('@OpenDxpCore/Areabrick/wrapper.html.twig', ['brick' => $brick, 'info' => $info, 'editmode' => $editmode, 'viewTemplate' => $viewTemplate, 'viewParameters' => $params, ...$templateParams]);

        if ($brickInfoRestoreValue === null) {
            $request->attributes->remove(self::ATTRIBUTE_AREABRICK_INFO);
        } else {
            $request->attributes->set(self::ATTRIBUTE_AREABRICK_INFO, $brickInfoRestoreValue);
        }

        // call post render
        $this->handleBrickActionResult($brick->postRenderAction($info));

        return $html;
    }

    protected function handleBrickActionResult(?Response $result): void
    {
        // if the action result is a response object, push it onto the
        // response stack. this response will be used by the ResponseStackListener
        // and sent back to the client
        if ($result instanceof Response) {
            $this->responseStack->push($result);
        }
    }

    /**
     * Try to get the brick template from getTemplate() method. If method returns null and brick implements
     * TemplateAreabrickInterface, fall back to auto-resolving the template reference. See interface for examples.
     */
    protected function resolveBrickTemplate(AreabrickInterface $brick): ?string
    {
        $cacheKey = sprintf('%s.view', $brick->getId());
        if (isset($this->brickTemplateCache[$cacheKey])) {
            return $this->brickTemplateCache[$cacheKey];
        }

        if ($template = $brick->getTemplate()) {
            return $this->brickTemplateCache[$cacheKey] = $template;
        }

        if ($brick instanceof TemplateAreabrickInterface) {
            return $this->brickTemplateCache[$cacheKey] = $this->buildBrickTemplateReference($brick);
        }

        $e = new ConfigurationException(sprintf(
            'Brick "%s" is configured to have a view template, but does not return a template path and does not implement %s',
            $brick->getId(),
            TemplateAreabrickInterface::class
        ));

        $this->logger->error($e->getMessage());

        throw $e;
    }

    /**
     * Return either bundle or global (= app/Resources) template reference
     */
    protected function buildBrickTemplateReference(TemplateAreabrickInterface $brick): string
    {
        if ($brick->getTemplateLocation() === TemplateAreabrickInterface::TEMPLATE_LOCATION_GLOBAL) {
            return sprintf(
                'areas/%s/view.%s',
                $brick->getId(),
                $brick->getTemplateSuffix()
            );
        }

        $bundleName = $this->bundleLocator->getBundle($brick)->getName();
        if (str_ends_with($bundleName, 'Bundle')) {
            $bundleName = substr($bundleName, 0, -6);
        }

        foreach (['areas', 'Areas'] as $folderName) {
            $templateReference = sprintf(
                '@%s/%s/%s/view.%s',
                $bundleName,
                $folderName,
                $brick->getId(),
                $brick->getTemplateSuffix()
            );

            if ($this->templating->getLoader()->exists($templateReference)) {
                return $templateReference;
            }
        }

        // return the last reference, even we know that it doesn't exist -> let care the templating engine
        return $templateReference;
    }

    public function renderAction(string $controller, array $attributes = [], array $query = []): string|Response
    {
        $document = $attributes['document'] ?? null;
        if ($document && $document instanceof PageSnippet) {
            unset($attributes['document']);
            $attributes = $this->addDocumentAttributes($document, $attributes);
        }

        $attributes['_check_controller_is_allowed'] = true;

        $uri = new ControllerReference($controller, $attributes, $query);

        if ($this->requestHelper->hasCurrentRequest()) {
            return $this->httpKernelRuntime->renderFragment($uri, $attributes);
        }
        // this case could happen when rendering on CLI, e.g. search-reindex ...
        $request = $this->requestHelper->createRequestWithContext();
        $this->requestStack->push($request);

        try {
            return $this->fragmentRenderer->render($uri, $request, $attributes);
        } finally {
            $this->requestStack->pop();
        }
    }

    public function addDocumentAttributes(PageSnippet $document, array $attributes = []): array
    {
        // The CMF dynamic router sets the 2 attributes contentDocument and contentTemplate to set
        // a route's document and template. Those attributes are later used by controller listeners to
        // determine what to render. By injecting those attributes into the sub-request we can rely on
        // the same rendering logic as in the routed request.
        $attributes[DynamicRouter::CONTENT_KEY] = $document;

        if ($document->getTemplate()) {
            $attributes[DynamicRouter::CONTENT_TEMPLATE] = $document->getTemplate();
        }

        if ($language = $document->getProperty('language')) {
            $attributes['_locale'] = $language;
        }

        return $attributes;
    }
}
