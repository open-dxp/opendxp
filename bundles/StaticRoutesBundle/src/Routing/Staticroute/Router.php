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

namespace OpenDxp\Bundle\StaticRoutesBundle\Routing\Staticroute;

use OpenDxp\Bundle\StaticRoutesBundle\Model\Staticroute;
use OpenDxp\Config;
use OpenDxp\Http\Request\Host\GeneralHostResolver;
use OpenDxp\Model\Site;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Symfony\Cmf\Component\Routing\VersatileGeneratorInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Matcher\RequestMatcherInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

/**
 * @internal
 *
 * A custom router implementation handling OpenDXP static routes.
 */
final class Router implements RouterInterface, RequestMatcherInterface, VersatileGeneratorInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * @var Staticroute[]|null
     */
    protected ?array $staticRoutes = null;

    /**
     * @var string[]|null
     */
    protected ?array $supportedNames = null;

    /**
     * Params which are treated as _locale if no _locale attribute is set
     */
    protected array $localeParams = [];

    public function __construct(
        protected RequestContext $context,
        protected Config $config,
        protected GeneralHostResolver $generalHostResolver,
    ) {
    }

    public function setContext(RequestContext $context): void
    {
        $this->context = $context;
    }

    public function getContext(): RequestContext
    {
        return $this->context;
    }

    public function getLocaleParams(): array
    {
        return $this->localeParams;
    }

    public function setLocaleParams(array $localeParams): void
    {
        $this->localeParams = $localeParams;
    }

    public function getRouteCollection(): RouteCollection
    {
        return new RouteCollection();
    }

    public function getRouteDebugMessage(string $name, array $parameters = []): string
    {
        return $name;
    }

    public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
    {
        if (!in_array($name, $this->getSupportedNames())) {
            throw new RouteNotFoundException('Not supported name');
        }
        // ABSOLUTE_URL = http://example.com
        // NETWORK_PATH = //example.com
        $needsHostname = self::ABSOLUTE_URL === $referenceType || self::NETWORK_PATH === $referenceType;

        $siteId = null;
        if (Site::isSiteRequest()) {
            $siteId = Site::getCurrentSite()->getId();
        }

        // check for a site in the options, if valid remove it from the options
        $hostname = null;
        if (isset($parameters['site'])) {
            $site = $parameters['site'];

            if (!empty($site)) {
                if ($site = Site::getBy($site)) {
                    unset($parameters['site']);
                    $hostname = $site->getMainDomain();

                    if ($site->getId() !== $siteId) {
                        $needsHostname = true;
                        $siteId = $site->getId();
                    }
                } else {
                    $this->logger->warning('The site {site} does not exist for route {route}', [
                        'site' => $siteId,
                        'route' => $name,
                    ]);
                }
            } elseif ($needsHostname) {
                $hostname = $this->generalHostResolver->resolve();
            }
        }

        if (null === $hostname && $needsHostname) {
            $hostname = $this->context->getHost();
        }

        if ($name && $route = Staticroute::getByName($name, $siteId)) {
            $encode = isset($parameters['encode']) ? (bool)$parameters['encode'] : true;
            unset($parameters['encode']);
            // assemble the route / url in Staticroute::assemble()
            $url = $route->assemble($parameters, $encode);
            $port = '';
            $scheme = $this->context->getScheme();

            if ('http' === $scheme && 80 !== $this->context->getHttpPort()) {
                $port = ':'.$this->context->getHttpPort();
            } elseif ('https' === $scheme && 443 !== $this->context->getHttpsPort()) {
                $port = ':'.$this->context->getHttpsPort();
            }

            $schemeAuthority = self::NETWORK_PATH === $referenceType || '' === $scheme ? '//' : "$scheme://";
            $schemeAuthority .= $hostname.$port;

            if ($needsHostname) {
                $url = $schemeAuthority.$this->context->getBaseUrl().$url;
            } elseif (self::RELATIVE_PATH === $referenceType) {
                $url = UrlGenerator::getRelativePath($this->context->getPathInfo(), $url);
            } else {
                $url = $this->context->getBaseUrl().$url;
            }

            return $url;
        }

        throw new RouteNotFoundException(sprintf(
            'Could not generate URL for route %s as the static route wasn\'t found',
            $name
        ));
    }

    public function matchRequest(Request $request): array
    {
        return $this->doMatch($request->getPathInfo(), $request);
    }

    public function match(string $pathinfo): array
    {
        return $this->doMatch($pathinfo);
    }

    protected function doMatch(string $pathinfo, ?Request $request = null): array
    {
        $pathinfo = urldecode($pathinfo);

        $params = $this->context->getParameters();

        // Symfony's LocaleListener puts the default locale into the router context before routing.
        // Kept here, it would override the document locale on every static route without a _locale variable.
        unset($params['_locale']);

        foreach ($this->getStaticRoutes() as $route) {
            if ($request instanceof \Symfony\Component\HttpFoundation\Request && 0 !== count($route->getMethods())) {
                $method = $request->getMethod();

                if (!in_array($method, $route->getMethods(), true)) {
                    continue;
                }
            }

            if ($routeParams = $route->match($pathinfo, $params)) {
                Staticroute::setCurrentRoute($route);

                // add the route object also as parameter to the request object, this is needed in
                // OpenDxp_Controller_Action_Frontend::getRenderScript()
                // to determine if a call to an action was made through a staticroute or not
                // more on that infos see OpenDxp_Controller_Action_Frontend::getRenderScript()
                $routeParams['opendxp_request_source'] = 'staticroute';
                $routeParams['_route'] = $route->getName();

                return $this->processRouteParams($routeParams);
            }
        }

        throw new ResourceNotFoundException(sprintf('No routes found for "%s".', $pathinfo));
    }

    protected function processRouteParams(array $routeParams): array
    {
        $keys = [
            'module',
            'controller',
            'action',
        ];

        $controllerParams = [];
        foreach ($keys as $key) {
            $value = null;

            if (isset($routeParams[$key])) {
                $value = $routeParams[$key];
            }

            $controllerParams[$key] = $value;
        }

        $routeParams['_controller'] = $controllerParams['controller'];
        $routeParams['_check_controller_is_allowed'] = true;

        // map common language properties (e.g. language) to _locale if not set
        if (!isset($routeParams['_locale'])) {
            foreach ($this->localeParams as $localeParam) {
                if (isset($routeParams[$localeParam])) {
                    $routeParams['_locale'] = $routeParams[$localeParam];

                    break;
                }
            }
        }

        return $routeParams;
    }

    /**
     * @return Staticroute[]
     */
    protected function getStaticRoutes(): array
    {
        if (null === $this->staticRoutes) {
            $list = new Staticroute\Listing();

            $list->setOrder(function ($a, $b) {
                // give site ids a higher priority
                if ($a->getSiteId() && !$b->getSiteId()) {
                    return -1;
                }
                if (!$a->getSiteId() && $b->getSiteId()) {
                    return 1;
                }

                return $b->getPriority() <=> $a->getPriority();
            });

            $this->staticRoutes = $list->load();
        }

        return $this->staticRoutes;
    }

    /**
     * @return string[]
     */
    protected function getSupportedNames(): array
    {
        if (null === $this->supportedNames) {
            $supportedNames = [];

            foreach ($this->getStaticRoutes() as $route) {
                $supportedNames[] = $route->getName();
            }

            $this->supportedNames = array_unique($supportedNames);
        }

        return $this->supportedNames;
    }
}
