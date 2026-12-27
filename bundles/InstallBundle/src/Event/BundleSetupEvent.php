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

namespace OpenDxp\Bundle\InstallBundle\Event;

use Symfony\Contracts\EventDispatcher\Event;

class BundleSetupEvent extends Event
{
    private array $required = [];

    private array $excludeFromBundlesPhp = [];

    /**
     * @var list<class-string>
     */
    private array $composerBundles;

    /**
     * @param list<class-string> $composerBundles
     */
    public function __construct(
        private array $bundles,
        private array $recommendations,
        array $composerBundles = []
    ) {
        $this->composerBundles = array_values(array_unique($composerBundles));
    }

    public function getBundles(): array
    {
        return $this->bundles;
    }

    public function getRecommendedBundles(): array
    {
        return $this->recommendations;
    }

    /**
     * @return array<string, class-string>
     */
    public function getComposerBundles(): array
    {
        $classes = array_values(array_diff($this->composerBundles, $this->bundles, $this->required));
        $shortNames = array_map(self::getShortName(...), $classes);
        $shortNameCounts = array_count_values($shortNames);

        $composerBundles = [];
        foreach ($classes as $index => $class) {
            $shortName = $shortNames[$index];
            $isShortNameFree = 1 === $shortNameCounts[$shortName]
                && !isset($this->bundles[$shortName])
                && !isset($this->required[$shortName]);
            $composerBundles[$isShortNameFree ? $shortName : $class] = $class;
        }

        return $composerBundles;
    }

    public function addInstallableBundle(string $key, string $class, bool $recommend = false): void
    {
        $this->bundles[$key] = $class;
        if ($recommend) {
            $this->addRecommendedBundle($key);
        }
    }

    public function addRecommendedBundle(string $keyOrClass): void
    {
        if (!in_array($keyOrClass, $this->recommendations, true)) {
            $this->recommendations[] = $keyOrClass;
        }
    }

    public function removeInstallableBundle(string $key): void
    {
        $resolvedKey = $this->findBundleKey($key) ?? $key;
        $removedNames = array_filter([
            $key,
            $resolvedKey,
            $this->bundles[$resolvedKey] ?? null,
            $this->getComposerBundles()[$resolvedKey] ?? null,
        ]);
        unset($this->bundles[$resolvedKey]);
        $isKept = static fn (string $bundle) => !in_array($bundle, $removedNames, true);
        $this->composerBundles = array_values(array_filter($this->composerBundles, $isKept));
        $this->recommendations = array_values(array_filter($this->recommendations, $isKept));
    }

    public function addRequiredBundle(string $key, string $class, bool $excludeFromBundlesPhp = false): void
    {
        $this->required[$key] = $class;
        if ($excludeFromBundlesPhp) {
            $this->excludeFromBundlesPhp[$key] = $class;
        }
    }

    public function getInstallableBundles(array $bundles): array
    {
        // merge the required bundles and make sure they are unique

        return array_unique([...array_keys($this->required), ...$bundles]);
    }

    public function getAvailableBundles(): array
    {
        return array_unique([...$this->required, ...$this->bundles, ...$this->getComposerBundles()]);
    }

    public function getExcludeBundlesFromPhpBundles(): array
    {
        return $this->excludeFromBundlesPhp;
    }

    public function findBundleKey(string $keyOrClass): ?string
    {
        $availableBundles = $this->getAvailableBundles();
        if (isset($availableBundles[$keyOrClass])) {
            return $keyOrClass;
        }

        $key = array_search($keyOrClass, $availableBundles, true);

        return false === $key ? null : (string) $key;
    }

    /**
     * Used for the demos e.g. to skip bundle installation question
     * You can also use it to build your own bundle list and recommendations
     */
    public function clearBundlesAndRecommendations(): void
    {
        $this->bundles = [];
        $this->composerBundles = [];
        $this->recommendations = [];
    }

    private static function getShortName(string $class): string
    {
        $namespaceEnd = strrpos($class, '\\');

        return false === $namespaceEnd ? $class : substr($class, $namespaceEnd + 1);
    }
}
