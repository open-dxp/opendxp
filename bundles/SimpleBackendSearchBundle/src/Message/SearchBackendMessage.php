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

namespace OpenDxp\Bundle\SimpleBackendSearchBundle\Message;

/**
 * @internal
 */
class SearchBackendMessage
{
    /**
     * Not promoted, so that messages from before an update get the default.
     *
     * @var list<int>
     */
    protected array $moreIds = [];

    /**
     * @param list<int> $moreIds further elements of the same type
     */
    public function __construct(
        protected string $type,
        protected int $id,
        array $moreIds = []
    ) {
        $this->moreIds = $moreIds;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getId(): int
    {
        return $this->id;
    }

    /**
     * @return non-empty-list<int>
     */
    public function getIds(): array
    {
        return [$this->id, ...$this->moreIds];
    }
}
