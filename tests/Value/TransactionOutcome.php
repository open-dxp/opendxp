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

namespace OpenDxp\Tests\Value;

use Throwable;

/**
 * A process of Concurrency::run() hands this back, because the test can only check what the process returns.
 */
final readonly class TransactionOutcome
{
    /**
     * @param class-string<Throwable>|null $exception
     */
    public function __construct(
        public ?string $exception,
        public int $level,
        public ?int $versionSaves = null,
    ) {
    }
}
