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

namespace OpenDxp\Mail;

/**
 * @internal
 */
final class SensitiveValues
{
    /**
     * @var string[]
     */
    private array $values;

    /**
     * @param string[] $values
     */
    public function __construct(array $values)
    {
        $values = array_unique($values);
        // str_replace() replaces in array order. A shorter value inside a longer one would leave the rest visible.
        usort($values, fn (string $first, string $second): int => strlen($second) <=> strlen($first));

        $this->values = $values;
    }

    public function replaceInString(string $content): string
    {
        return str_replace($this->values, '***', $content);
    }

    public function replaceInParams(array $params): array
    {
        $replacedParams = [];
        foreach ($params as $key => $param) {
            if (is_array($param)) {
                $param = $this->replaceInParams($param);
            } elseif (is_string($param)) {
                $param = $this->replaceInString($param);
            } elseif (is_int($param) && in_array((string) $param, $this->values, true)) {
                $param = '***';
            }

            $replacedParams[$key] = $param;
        }

        return $replacedParams;
    }
}
