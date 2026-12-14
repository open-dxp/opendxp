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

namespace OpenDxp\Routing\Dynamic;

use Exception;
use OpenDxp\Http\Request\Resolver\SiteResolver;
use OpenDxp\Http\RequestHelper;
use OpenDxp\Model\DataObject;
use OpenDxp\Model\Site;
use OpenDxp\Routing\DataObjectRoute;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\RouteCollection;

/**
 * @internal
 */
final readonly class DataObjectRouteHandler implements DynamicRouteHandlerInterface
{
    public function __construct(
        private SiteResolver $siteResolver,
        private RequestHelper $requestHelper
    ) {
    }

    public function getRouteByName(string $name): DataObjectRoute
    {
        if (preg_match('/^data_object_(\d+)_(\d+)_(.*)$/', $name, $match)) {
            $slug = DataObject\Data\UrlSlug::resolveSlug($match[3], (int) $match[2]);
            if ($slug && $slug->getObjectId() == $match[1]) {
                $object = DataObject::getById((int) $match[1]);
                if ($object instanceof DataObject\Concrete && $object->isPublished()) {
                    return $this->buildRouteForFromSlug($slug, $object, Site::getById((int) $match[2]));
                }
            }
        }

        throw new RouteNotFoundException(sprintf("Route for name '%s' was not found", $name));
    }

    public function matchRequest(RouteCollection $collection, DynamicRequestContext $context): void
    {
        $site = $this->siteResolver->getSite($context->getRequest());
        $slug = DataObject\Data\UrlSlug::resolveSlug($context->getOriginalPath(), $site ? $site->getId() : 0);
        if ($slug) {
            $object = DataObject::getById($slug->getObjectId());

            if ($object instanceof DataObject\Concrete && $this->isAvailable($slug, $object, $site)) {
                $doBuildRoute = $object->isPublished() || $this->requestHelper->isObjectPreviewRequestByAdmin($context->getRequest());

                if ($doBuildRoute) {
                    $route = $this->buildRouteForFromSlug($slug, $object, $site);
                    $collection->add($route->getRouteKey(), $route);
                }
            }
        }
    }

    /**
     * Keeps a slug without field definition, so that getAction() removes it.
     */
    private function isAvailable(DataObject\Data\UrlSlug $slug, DataObject\Concrete $object, ?Site $site): bool
    {
        $language = $slug->getOwnertype() === 'localizedfield' ? $slug->getPosition() : null;

        return $slug->getFieldDefinition()?->isAvailable($object, $language, $site) ?? true;
    }

    /**
     * @throws Exception
     */
    private function buildRouteForFromSlug(
        DataObject\Data\UrlSlug $slug,
        DataObject\Concrete $object,
        ?Site $site
    ): DataObjectRoute {
        $route = new DataObjectRoute($slug->getSlug());
        $route->setOption('utf8', true);
        $route->setObject($object);
        $route->setSlug($slug);
        $route->setSite($site);
        $route->setDefault('_controller', $slug->getAction());
        $route->setDefault('_check_controller_is_allowed', true);
        $route->setDefault('object', $object);
        $route->setDefault('urlSlug', $slug);

        if ($slug->getOwnertype() === 'localizedfield') {
            $route->setDefault('_locale', $slug->getPosition());
        }

        return $route;
    }
}
