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

namespace OpenDxp\Tests\Application\Composer;

use OpenDxp\Composer\PackageInfo;

final class MockPackageInfo extends PackageInfo
{
    /**
     * @param list<array{name: string, type: string, extra?: array<string, mixed>}> $packages
     */
    public function __construct(private readonly array $packages = [])
    {
    }

    public function getInstalledPackages(array|string|null $type = null): array
    {
        if (null === $type) {
            return $this->packages;
        }

        return array_values(array_filter(
            $this->packages,
            static fn (array $package) => in_array($package['type'], (array) $type, true)
        ));
    }
}
