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

namespace OpenDxp\Http;

use Composer\CaBundle\CaBundle;
use GuzzleHttp\Client;
use GuzzleHttp\RequestOptions;
use OpenDxp\Config;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * @internal
 */
class ClientFactory
{
    public function __construct(protected Config $config)
    {
    }

    public function createClient(array $config = []): Client
    {
        $guzzleConfig = [
            RequestOptions::TIMEOUT => 3600,
            RequestOptions::VERIFY => CaBundle::getSystemCaRootBundlePath(),
        ];

        $protocol = 'tcp';
        if (function_exists('curl_exec')) {
            // curl reaches an HTTP proxy only with the http scheme.
            $protocol = 'http';
        }

        $proxyUri = $this->getProxyUri($protocol);
        if ($proxyUri !== null) {
            $guzzleConfig[RequestOptions::PROXY] = $proxyUri;
        }

        $guzzleConfig = [...$guzzleConfig, ...$config];

        return new Client($guzzleConfig);
    }

    public function createPublicNetworkClient(): HttpClientInterface
    {
        $proxyUri = $this->getProxyUri('http');

        return new NoPrivateNetworkHttpClient(HttpClient::create($proxyUri === null ? [] : ['proxy' => $proxyUri]));
    }

    private function getProxyUri(string $protocol): ?string
    {
        $settings = $this->config['httpclient'];
        if (($settings['adapter'] ?? null) !== 'Proxy') {
            return null;
        }

        $authorization = '';
        if (!empty($settings['proxy_user'])) {
            $authorization = $settings['proxy_user'] . ':' . $settings['proxy_pass'] . '@';
        }

        return sprintf(
            '%s://%s%s:%s',
            $protocol,
            $authorization,
            $settings['proxy_host'] ?? '',
            $settings['proxy_port'] ?? '',
        );
    }
}
