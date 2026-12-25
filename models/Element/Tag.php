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

namespace OpenDxp\Model\Element;

use Exception;
use InvalidArgumentException;
use OpenDxp\Cache\RuntimeCache;
use OpenDxp\Event\Model\TagEvent;
use OpenDxp\Event\TagEvents;
use OpenDxp\Event\Traits\RecursionBlockingEventDispatchHelperTrait;
use OpenDxp\Model;
use OpenDxp\Model\Element\Tag\Dao;
use OpenDxp\Model\Exception\NotFoundException;
use Stringable;

/**
 * @method \OpenDxp\Model\Element\Tag\Dao getDao()
 */
final class Tag extends Model\AbstractModel implements Stringable
{
    use RecursionBlockingEventDispatchHelperTrait;

    /**
     * @internal
     */
    protected ?int $id = null;

    /**
     * @internal
     */
    protected string $name;

    /**
     * @internal
     */
    protected int $parentId = 0;

    /**
     * @internal
     */
    protected string $idPath = '';

    /**
     * @internal
     *
     * @var Tag[]|null
     */
    protected ?array $children = null;

    /**
     * @internal
     */
    protected ?Tag $parent = null;

    public static function getById(int $id): ?Tag
    {
        $cacheKey = 'tags_' . $id;

        try {
            $tag = RuntimeCache::get($cacheKey);
        } catch (Exception) {
            try {
                $tag = new self();
                $tag->getDao()->getById($id);
                RuntimeCache::set($cacheKey, $tag);
            } catch (NotFoundException) {
                return null;
            }
        }

        return $tag;
    }

    /**
     * returns all assigned tags for element
     *
     * @return Tag[]
     */
    public static function getTagsForElement(string $cType, int $cId): array
    {
        $tag = new Tag();

        return $tag->getDao()->getTagsForElement($cType, $cId);
    }

    /**
     * adds given tag to element
     */
    public static function addTagToElement(string $cType, int $cId, Tag $tag): void
    {
        $event = new TagEvent($tag, [
            'elementType' => $cType,
            'elementId' => $cId,
        ]);
        $tag->dispatchEvent($event, TagEvents::PRE_ADD_TO_ELEMENT);

        $tag->getDao()->addTagToElement($cType, $cId);

        $tag->dispatchEvent($event, TagEvents::POST_ADD_TO_ELEMENT);
    }

    /**
     * removes given tag from element
     */
    public static function removeTagFromElement(string $cType, int $cId, Tag $tag): void
    {
        $event = new TagEvent($tag, [
            'elementType' => $cType,
            'elementId' => $cId,
        ]);
        $tag->dispatchEvent($event, TagEvents::PRE_REMOVE_FROM_ELEMENT);

        $tag->getDao()->removeTagFromElement($cType, $cId);

        $tag->dispatchEvent($event, TagEvents::POST_REMOVE_FROM_ELEMENT);
    }

    /**
     * sets given tags to element and removes all other tags
     * to remove all tags from element, provide empty array of tags
     *
     * @param Tag[] $tags
     */
    public static function setTagsForElement(string $cType, int $cId, array $tags): void
    {
        $tagIds = array_map(static fn (Tag $tag): int => $tag->getId(), $tags);

        self::changeAssignments(
            $cType,
            [$cId],
            $tagIds,
            true,
            static fn (Dao $dao) => $dao->setTagsForElement($cType, $cId, $tags),
        );
    }

    public static function batchAssignTagsToElement(string $cType, array $cIds, array $tagIds, bool $replace = false): void
    {
        self::changeAssignments(
            $cType,
            $cIds,
            $tagIds,
            $replace,
            static fn (Dao $dao) => $dao->batchAssignTagsToElement($cType, $cIds, $tagIds, $replace),
        );
    }

    /**
     * Dispatches the add and remove events only for the assignments that change.
     * The events of one element follow each other.
     *
     * @param int[] $cIds
     * @param int[] $tagIds
     * @param callable(Dao): void $write
     */
    private static function changeAssignments(string $cType, array $cIds, array $tagIds, bool $replace, callable $write): void
    {
        $dao = (new Tag())->getDao();
        $cIds = array_unique(array_map(intval(...), $cIds));
        $tagIds = array_unique(array_map(intval(...), $tagIds));
        $assignedTagIds = $dao->getTagIdsForElements($cType, $cIds);

        /** @var list<array{TagEvent, bool}> $changes the event and whether the tag is added */
        $changes = [];
        foreach ($cIds as $cId) {
            $currentTagIds = $assignedTagIds[$cId] ?? [];
            $removedTagIds = $replace ? array_diff($currentTagIds, $tagIds) : [];
            $addedTagIds = array_diff($tagIds, $currentTagIds);

            foreach ($removedTagIds as $tagId) {
                $event = self::createAssignmentEvent($cType, $cId, $tagId);
                if ($event) {
                    $changes[] = [$event, false];
                }
            }

            foreach ($addedTagIds as $tagId) {
                $event = self::createAssignmentEvent($cType, $cId, $tagId);
                if ($event) {
                    $changes[] = [$event, true];
                }
            }
        }

        foreach ($changes as [$event, $added]) {
            $event->getTag()->dispatchEvent($event, $added ? TagEvents::PRE_ADD_TO_ELEMENT : TagEvents::PRE_REMOVE_FROM_ELEMENT);
        }

        $write($dao);

        foreach ($changes as [$event, $added]) {
            $event->getTag()->dispatchEvent($event, $added ? TagEvents::POST_ADD_TO_ELEMENT : TagEvents::POST_REMOVE_FROM_ELEMENT);
        }
    }

    private static function createAssignmentEvent(string $cType, int $cId, int $tagId): ?TagEvent
    {
        $tag = self::getById($tagId);
        if (!$tag) {
            return null;
        }

        return new TagEvent($tag, [
            'elementType' => $cType,
            'elementId' => $cId,
        ]);
    }

    /**
     * Retrieves all elements that have a specific tag or one of its child tags assigned
     *
     * @param Tag    $tag               The tag to search for
     * @param string $type              The type of elements to search for: 'document', 'asset' or 'object'
     * @param array  $subtypes          Filter by subtypes, eg. page, object, email, folder etc.
     * @param array $classNames        For objects only: filter by classnames
     * @param bool $considerChildTags Look for elements having one of $tag's children assigned
     */
    public static function getElementsForTag(
        Tag $tag,
        string $type,
        array $subtypes = [],
        array $classNames = [],
        bool $considerChildTags = false
    ): array {
        return $tag->getDao()->getElementsForTag($tag, $type, $subtypes, $classNames, $considerChildTags);
    }

    /**
     * @param string $path name path of tags
     */
    public static function getByPath(string $path): ?Tag
    {
        try {
            return (new self)->getDao()->getByPath($path);
        } catch (Exception) {
            return null;
        }
    }

    public function save(): void
    {
        $isUpdate = $this->exists();

        if ($isUpdate) {
            $this->dispatchEvent(new TagEvent($this), TagEvents::PRE_UPDATE);
        } else {
            $this->dispatchEvent(new TagEvent($this), TagEvents::PRE_ADD);
        }

        $this->correctPath();
        $this->getDao()->save();

        if ($isUpdate) {
            $this->dispatchEvent(new TagEvent($this), TagEvents::POST_UPDATE);
        } else {
            $this->dispatchEvent(new TagEvent($this), TagEvents::POST_ADD);
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @return $this
     */
    public function setId(?int $id): static
    {
        $this->id = $id;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return $this
     */
    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getParentId(): int
    {
        return $this->parentId;
    }

    /**
     * @return $this
     *
     * @throws InvalidArgumentException if the parent is the tag itself or one of its descendants
     */
    public function setParentId(int $parentId): static
    {
        $this->checkParent($parentId);

        $this->parentId = $parentId;
        $this->parent = null;
        $this->correctPath();

        return $this;
    }

    public function getParent(): ?Tag
    {
        if (!$this->parent instanceof \OpenDxp\Model\Element\Tag && $parentId = $this->getParentId()) {
            $this->parent = self::getById($parentId);
        }

        return $this->parent;
    }

    public function getIdPath(): string
    {
        return $this->idPath;
    }

    public function getFullIdPath(): string
    {
        return $this->getIdPath() . $this->getId() . '/';
    }

    public function getNamePath(bool $includeOwnName = true): string
    {
        //set id path to correct value
        $parentNames = [];
        if ($includeOwnName) {
            $parentNames[] = $this->getName();
        }
        $parent = $this->getParent();
        while ($parent) {
            $parentNames[] = $parent->getName();
            $parent = $parent->getParent();
        }

        $parentNames = array_reverse($parentNames);

        return '/' . implode('/', $parentNames);
    }

    public function __toString(): string
    {
        return $this->getNamePath();
    }

    /**
     * @return Tag[]
     */
    public function getChildren(): array
    {
        if ($this->children === null) {
            if ($this->getId()) {
                $listing = new Tag\Listing();
                $listing->setCondition('parentId = ?', $this->getId());
                $listing->setOrderKey('name');
                $this->children = $listing->load();
            } else {
                $this->children = [];
            }
        }

        return $this->children;
    }

    public function hasChildren(): bool
    {
        if ($this->children) {
            return true;
        }

        //skip getTotalCount if array is empty
        if (is_array($this->children)) {
            return false;
        }

        $listing = new Tag\Listing();
        $listing->setCondition('parentId = ?', $this->getId());

        return $listing->getTotalCount() > 0;
    }

    public function correctPath(): void
    {
        //set id path to correct value
        $parentIds = [];
        $parent = $this->getParent();
        while ($parent) {
            $parentIds[] = $parent->getId();
            $parent = $parent->getParent();
        }

        $parentIds = array_reverse($parentIds);
        $this->idPath = $parentIds ? '/' . implode('/', $parentIds) . '/' : '/';
    }

    /**
     * Deletes a tag
     *
     * @throws Exception
     */
    public function delete(): void
    {
        $this->dispatchEvent(new TagEvent($this), TagEvents::PRE_DELETE);

        $deletedTagIds = $this->getDao()->delete();

        foreach ($deletedTagIds as $removeId) {
            $cacheKey = 'tags_' . $removeId;
            if (RuntimeCache::isRegistered($cacheKey)) {
                RuntimeCache::getInstance()->offsetUnset($cacheKey);
            }
        }

        $this->dispatchEvent(new TagEvent($this), TagEvents::POST_DELETE);
    }

    public function exists(): bool
    {
        return $this->getDao()->exists();
    }

    private function checkParent(int $parentId): void
    {
        if ($this->id === null || $parentId === 0) {
            return;
        }

        $ancestor = self::getById($parentId);
        while ($ancestor) {
            if ($ancestor->getId() === $this->id) {
                throw new InvalidArgumentException(sprintf(
                    'Tag %d cannot be moved below tag %d, which is the tag itself or one of its descendants.',
                    $this->id,
                    $parentId,
                ));
            }

            $ancestor = $ancestor->getParent();
        }
    }
}
