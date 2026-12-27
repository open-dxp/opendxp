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

namespace OpenDxp\Bundle\InstallBundle\BundleConfig;

/**
 * @internal
 */
final class BundleReader
{
    public function __construct(private readonly string $bundlesPhpFile = OPENDXP_PROJECT_ROOT . '/config/bundles.php')
    {
    }

    public function getBundlesPhpFile(): string
    {
        return $this->bundlesPhpFile;
    }

    /**
     * @return array<class-string, array<string, bool>>
     */
    public function read(): array
    {
        $bundles = is_file($this->bundlesPhpFile) ? include $this->bundlesPhpFile : [];

        return is_array($bundles) ? $bundles : [];
    }

    /**
     * @return list<class-string>
     */
    public function getRegisteredBundles(): array
    {
        return array_keys($this->read());
    }
}
