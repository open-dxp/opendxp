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

namespace OpenDxp\Model\DataObject\ClassDefinition\Data;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Exception;
use OpenDxp;
use OpenDxp\Db;
use OpenDxp\Event\Model\DataObject\ClassDefinition\UrlSlugAvailableSitesEvent;
use OpenDxp\Event\Model\DataObject\ClassDefinition\UrlSlugEvent;
use OpenDxp\Event\Traits\RecursionBlockingEventDispatchHelperTrait;
use OpenDxp\Event\UrlSlugEvents;
use OpenDxp\Logger;
use OpenDxp\Model;
use OpenDxp\Model\DataObject;
use OpenDxp\Model\DataObject\ClassDefinition\Data;
use OpenDxp\Model\DataObject\ClassDefinition\Helper\UrlSlugGeneratorResolver;
use OpenDxp\Model\DataObject\ClassDefinition\UrlSlugContext;
use OpenDxp\Model\DataObject\ClassDefinition\UrlSlugGeneratorInterface;
use OpenDxp\Model\DataObject\Concrete;
use OpenDxp\Model\DataObject\Fieldcollection\Data\AbstractData;
use OpenDxp\Model\DataObject\Localizedfield;
use OpenDxp\Model\Site;
use OpenDxp\Normalizer\NormalizerInterface;
use OpenDxp\Tool;
use Override;
use Throwable;

class UrlSlug extends Data implements CustomResourcePersistingInterface, LazyLoadingSupportInterface, TypeDeclarationSupportInterface, EqualComparisonInterface, VarExporterInterface, NormalizerInterface, PreGetDataInterface, PreSetDataInterface, DataContainerAwareInterface, LayoutDefinitionEnrichmentInterface
{
    use DataObject\Traits\DataWidthTrait;
    use Model\DataObject\Traits\ContextPersistenceTrait;
    use RecursionBlockingEventDispatchHelperTrait;

    /**
     * @internal
     */
    public ?int $domainLabelWidth = null;

    /**
     * @internal
     */
    public string $action;

    /**
     * @internal
     *
     * @var null|int[]
     */
    public ?array $availableSites = null;

    /**
     * @internal
     */
    public ?string $slugGeneratorClass = null;

    /**
     * @internal
     */
    public bool $fillEmptySlug = false;

    /**
     * @internal
     */
    public bool $extendDuplicateSlugs = false;

    /**
     * @internal
     *
     * The language outside of localized fields is '' and the site of the fallback slug is 0.
     *
     * @var array<string, array<int, string|null>>|null
     */
    public ?array $slugPrefixes = null;

    /**
     * @internal
     *
     * Holds the ids of the available sites per language, or null for a language that is not available.
     *
     * @var array<string, int[]|null>|null
     */
    public ?array $slugSites = null;

    /**
     * @internal
     *
     * @var array<string, string[]>|null
     */
    public ?array $slugErrors = null;

    /**
     * @see Data::getDataForEditmode
     */
    public function getDataForEditmode(mixed $data, ?DataObject\Concrete $object = null, array $params = []): array
    {
        $result = [];
        if (is_array($data)) {
            foreach ($data as $slug) {
                if ($slug instanceof Model\DataObject\Data\UrlSlug) {
                    $siteId = $slug->getSiteId();
                    $site = null;
                    if ($siteId) {
                        $site = Model\Site::getById($siteId);
                    }

                    $resultItem = [
                        'slug' => $slug->getSlug(),
                        'siteId' => $slug->getSiteId(),
                        'domain' => $site ? $site->getMainDomain() : null,
                    ];

                    $result[$slug->getSiteId()] = $resultItem;
                }
            }
        }
        ksort($result);

        return array_values($result);
    }

    /**
     * @return Model\DataObject\Data\UrlSlug[]
     */
    public function getDataFromEditmode(mixed $data, ?DataObject\Concrete $object = null, array $params = []): array
    {
        $result = [];
        if (is_array($data)) {
            foreach ($data as $siteId => $item) {
                $siteId = $item[0];
                $slug = $item[1];
                $slug = new Model\DataObject\Data\UrlSlug($slug, (int) $siteId);

                if ($item[2]) {
                    $slug->setPreviousSlug($item[2]);
                }

                $result[] = $slug;
            }
        }

        return $result;
    }

    /**
     * @return Model\DataObject\Data\UrlSlug[]
     */
    public function getDataFromGridEditor(float $data, ?Concrete $object = null, array $params = []): array
    {
        return $this->getDataFromEditmode($data, $object, $params);
    }

    #[Override]
    public function checkValidity(mixed $data, bool $omitMandatoryCheck = false, array $params = []): void
    {
        if ($data && !is_array($data)) {
            throw new Model\Element\ValidationException('Invalid slug data');
        }
        $foundSlug = false;
        if (is_array($data)) {
            /** @var Model\DataObject\Data\UrlSlug $item */
            foreach ($data as $item) {
                $matches = [];
                $slug = htmlspecialchars($item->getSlug());
                $foundSlug = true;

                if ($slug !== '') {
                    $document = Model\Document::getByPath($slug);
                    if ($document) {
                        throw new Model\Element\ValidationException('Slug must be unique. Found conflict with document path "' . $slug . '"');
                    }

                    if (strlen($slug) < 2 || $slug[0] !== '/') {
                        throw new Model\Element\ValidationException('Slug must be at least 2 characters long and start with slash');
                    }

                    if (preg_match_all('([?#])', $item->getSlug(), $matches)) {
                        throw new Model\Element\ValidationException('Slug contains reserved characters! [' . implode(' ', array_unique($matches[0])) . ']');
                    }
                }
            }
        }

        if (!$omitMandatoryCheck && $this->getMandatory() && !$foundSlug) {
            throw new Model\Element\ValidationException('Mandatory check failed');
        }

        parent::checkValidity($data, $omitMandatoryCheck);
    }

    public function getAction(): string
    {
        return $this->action;
    }

    /**
     * @return $this
     */
    public function setAction(?string $action): static
    {
        $this->action = $action;

        return $this;
    }

    public function save(Localizedfield|AbstractData|\OpenDxp\Model\DataObject\Objectbrick\Data\AbstractData|Concrete $object, array $params = []): void
    {
        $untouched = $params['isUntouchable'] ?? false;

        if ($untouched && !$this->fillEmptySlug) {
            return;
        }

        $db = Db::get();
        $data = $untouched ? null : $this->getDataFromObjectParam($object, $params);

        // An unchanged field arrives without data, and an empty slug in it still has to be filled.
        if ($data === null && $this->fillEmptySlug) {
            $loaded = $this->load($object, $params);
            $data = $this->applyDefaultSlug($loaded, $object, $params);

            if ($data === $loaded) {
                return;
            }
        }

        if ($data !== null) {
            $data = $this->applyDefaultSlug($data, $object, $params);

            // delete rows first
            $deleteDescriptor = [
                'fieldname' => $this->getName(),
            ];
            $this->enrichDataRow($object, $params, $classId, $deleteDescriptor, 'objectId');
            [$conditionParts, $sqlParams] = Model\DataObject\Service::buildConditionPartsFromDescriptor($deleteDescriptor);
            $db->executeStatement(
                sprintf('DELETE FROM %s WHERE %s', Model\DataObject\Data\UrlSlug::TABLE_NAME, implode(' AND ', $conditionParts)),
                $sqlParams
            );

            if ($this->extendDuplicateSlugs) {
                foreach ($data as $item) {
                    if ($item->getSlug()) {
                        $item->setSlug($this->getUniqueSlug($item->getSlug(), $item->getSiteId() ?? 0));
                    }
                }
            }

            $slugs = $this->prepareDataForPersistence($data, $object, $params);

            // now save the new data
            if (is_array($slugs)) {
                foreach ($slugs as $slug) {
                    if (!$slug['slug']) {
                        continue;
                    }

                    $this->enrichDataRow($object, $params, $classId, $slug, 'objectId');

                    // relation needs to be an array with src_id, dest_id, type, fieldname
                    try {
                        $db->insert(Model\DataObject\Data\UrlSlug::TABLE_NAME, $slug);
                    } catch (Exception $e) {
                        Logger::error((string)$e);
                        if ($e instanceof UniqueConstraintViolationException) {
                            // check if the slug action can be resolved.

                            $existingSlug = Model\DataObject\Data\UrlSlug::resolveSlug($slug['slug'], $slug['siteId']);
                            if ($existingSlug) {
                                // this will also remove an invalid slug and throw an exception.
                                // retrying the transaction should success the next time
                                try {
                                    $existingSlug->getAction();
                                } catch (Exception $e) {
                                    $db->insert(Model\DataObject\Data\UrlSlug::TABLE_NAME, $slug);

                                    return;
                                }

                                // if now exception is thrown then the slug is owned by a diffrent object/field
                                throw new Exception('Unique constraint violated. Slug "' . $slug['slug'] . '" is already used by object '
                                    . $existingSlug->getObjectId() . ', fieldname: ' . $existingSlug->getFieldname(), $e->getCode(), $e);
                            }
                        }

                        throw $e;
                    }
                }
            }
        }
        $event = new UrlSlugEvent($this, $data);
        $this->dispatchEvent($event, UrlSlugEvents::POST_SAVE);
    }

    /**
     * @param Model\DataObject\Data\UrlSlug[] $slugs
     *
     * @return Model\DataObject\Data\UrlSlug[]
     */
    private function applyDefaultSlug(array $slugs, Localizedfield|AbstractData|Model\DataObject\Objectbrick\Data\AbstractData|Concrete $container, array $params): array
    {
        if (!$this->fillEmptySlug) {
            return $slugs;
        }

        $owner = $container instanceof Concrete ? $container : $container->getObject();
        $language = $container instanceof Localizedfield ? $params['language'] : null;
        $sites = $this->resolveAvailableSites($owner, $language);

        if ($sites === null) {
            return $slugs;
        }

        $sitesById = [];

        foreach ($sites as $site) {
            $sitesById[$site->getId()] = $site;
        }

        $filled = [];

        foreach ($this->addMissingSlugs($slugs, $owner, $language, $sitesById) as $slug) {
            $slug = $slug->getSlug() ? $slug : $this->fillSlug($slug, $owner, $language, $sitesById);

            if ($slug->getSlug()) {
                $filled[] = $slug;
            }
        }

        if ($filled === $slugs) {
            return $slugs;
        }

        if ($container instanceof Localizedfield) {
            $container->setLocalizedValue($this->getName(), $filled, $language, false);
        } else {
            $container->setObjectVar($this->getName(), $filled);
        }

        return $filled;
    }

    /**
     * Adds an empty fallback slug when there is none. A site whose prefix differs from the prefix of the fallback
     * slug needs a slug of its own, so it gets an empty slug as well.
     *
     * @param Model\DataObject\Data\UrlSlug[] $slugs
     * @param array<int, Site> $sitesById
     *
     * @return Model\DataObject\Data\UrlSlug[]
     */
    private function addMissingSlugs(array $slugs, Concrete $owner, ?string $language, array $sitesById): array
    {
        $siteIdsWithSlug = array_map(static fn ($slug): int => $slug->getSiteId() ?? 0, $slugs);

        if (!in_array(0, $siteIdsWithSlug, true)) {
            array_unshift($slugs, new Model\DataObject\Data\UrlSlug(null, 0));
        }

        $sitesWithoutSlug = array_filter(
            $sitesById,
            static fn (Site $site): bool => !in_array($site->getId(), $siteIdsWithSlug, true),
        );

        if ($sitesWithoutSlug === []) {
            return $slugs;
        }

        $fallbackPrefix = $this->getPrefix(new UrlSlugContext($owner, $this, $language, null));

        foreach ($sitesWithoutSlug as $site) {
            if ($this->getPrefix(new UrlSlugContext($owner, $this, $language, $site)) !== $fallbackPrefix) {
                $slugs[] = new Model\DataObject\Data\UrlSlug(null, $site->getId());
            }
        }

        return $slugs;
    }

    /**
     * Returns the slug filled with the suggestion of the generator, or the slug as it is when there is none.
     *
     * @param array<int, Site> $sitesById
     */
    private function fillSlug(
        Model\DataObject\Data\UrlSlug $slug,
        Concrete $owner,
        ?string $language,
        array $sitesById,
    ): Model\DataObject\Data\UrlSlug {
        $siteId = $slug->getSiteId() ?? 0;

        if ($siteId !== 0 && !isset($sitesById[$siteId])) {
            return $slug;
        }

        $suggestion = $this->getDefaultSlug(new UrlSlugContext($owner, $this, $language, $sitesById[$siteId] ?? null));

        return $suggestion === null ? $slug : new Model\DataObject\Data\UrlSlug($suggestion, $siteId);
    }

    /**
     * The field removed its own rows before, so a slug that exists belongs to someone else.
     */
    private function getUniqueSlug(string $slug, int $siteId): string
    {
        $query = sprintf('SELECT 1 FROM %s WHERE slug = ? AND siteId = ?', Model\DataObject\Data\UrlSlug::TABLE_NAME);
        $candidate = $slug;
        $number = 0;

        while (Db::get()->fetchOne($query, [$candidate, $siteId]) || Model\Document::getByPath($candidate)) {
            $candidate = $slug . '-' . ++$number;
        }

        return $candidate;
    }

    public function prepareDataForPersistence(mixed $data, Localizedfield|AbstractData|Model\DataObject\Objectbrick\Data\AbstractData|Concrete|null $object = null, array $params = []): ?array
    {
        $return = [];

        if ($object instanceof Model\DataObject\Localizedfield) {
            $object = $object->getObject();
        } elseif ($object instanceof Model\DataObject\Objectbrick\Data\AbstractData || $object instanceof Model\DataObject\Fieldcollection\Data\AbstractData) {
            $object = $object->getObject();
        }

        if ($data && !is_array($data)) {
            throw new Exception('Slug data not valid');
        }

        if (is_array($data) && count($data) > 0) {
            foreach ($data as $slugItem) {
                if ($slugItem instanceof Model\DataObject\Data\UrlSlug) {
                    $return[] = [
                        'objectId' => $object->getId(),
                        'classId' => $object->getClassId(),
                        'fieldname' => $this->getName(),
                        'slug' => $slugItem->getSlug(),
                        'siteId' => $slugItem->getSiteId() ?? 0,
                    ];
                } else {
                    throw new Exception('expected instance of UrlSlug');
                }
            }

            return $return;
        }

        return null;
    }

    public function load(Localizedfield|AbstractData|\OpenDxp\Model\DataObject\Objectbrick\Data\AbstractData|Concrete $object, array $params = []): array
    {
        $rawResult = [];
        if ($object instanceof Model\DataObject\Concrete) {
            $rawResult = $object->retrieveSlugData(['fieldname' => $this->getName(), 'ownertype' => 'object']);
        } elseif ($object instanceof Model\DataObject\Fieldcollection\Data\AbstractData) {
            $rawResult = $object->getObject()->retrieveSlugData(['fieldname' => $this->getName(), 'ownertype' => 'fieldcollection', 'ownername' => $object->getFieldname(), 'position' => $object->getIndex()]);
        } elseif ($object instanceof Model\DataObject\Localizedfield) {
            $context = $params['context'] ?? null;
            if (isset($context['containerType']) && (($context['containerType'] === 'fieldcollection' || $context['containerType'] === 'objectbrick'))) {
                $fieldname = $context['fieldname'] ?? null;
                if ($context['containerType'] === 'fieldcollection') {
                    $index = $context['index'] ?? null;
                    $filter = '/' . $context['containerType'] . '~' . $fieldname . '/' . $index . '/%';
                } else {
                    $filter = '/' . $context['containerType'] . '~' . $fieldname . '/%';
                }
                $rawResult = $object->getObject()->retrieveSlugData(['fieldname' => $this->getName(), 'ownertype' => 'localizedfield', 'ownername' => $filter, 'position' => $params['language']]);
            } else {
                $rawResult = $object->getObject()->retrieveSlugData(['fieldname' => $this->getName(), 'ownertype' => 'localizedfield', 'position' => $params['language']]);
            }
        } elseif ($object instanceof Model\DataObject\Objectbrick\Data\AbstractData) {
            $rawResult = $object->getObject()->retrieveSlugData(['fieldname' => $this->getName(), 'ownertype' => 'objectbrick', 'ownername' => $object->getFieldname(), 'position' => $object->getType()]);
        }

        $result = [];
        foreach ($rawResult as $rawItem) {
            $slug = Model\DataObject\Data\UrlSlug::createFromDataRow($rawItem);
            $result[] = $slug;
        }

        return $result;
    }

    public function delete(Localizedfield|AbstractData|\OpenDxp\Model\DataObject\Objectbrick\Data\AbstractData|Concrete $object, array $params = []): void
    {
        if (!isset($params['isUpdate']) || !$params['isUpdate']) {
            $db = Db::get();
            $db->delete(Model\DataObject\Data\UrlSlug::TABLE_NAME, ['objectId' => $object->getId()]);
        }
    }

    #[Override]
    public function getUnique(): bool
    {
        return true;
    }

    /**
     * @param Model\DataObject\ClassDefinition\Data\UrlSlug $mainDefinition
     */
    #[Override]
    public function synchronizeWithMainDefinition(Model\DataObject\ClassDefinition\Data $mainDefinition): void
    {
        $this->action = $mainDefinition->action;
    }

    #[Override]
    public function getDataForSearchIndex(Localizedfield|AbstractData|\OpenDxp\Model\DataObject\Objectbrick\Data\AbstractData|Concrete $object, array $params = []): string
    {
        return '';
    }

    public function isEqual(mixed $oldValue, mixed $newValue): bool
    {
        $oldData = [];
        $newData = [];

        if (is_array($oldValue)) {
            /** @var Model\DataObject\Data\UrlSlug $item */
            foreach ($oldValue as $item) {
                $oldData[] = [$item->getSlug(), $item->getSiteId()];
            }
        } else {
            $oldData = $oldValue;
        }

        if (is_array($newValue)) {
            /** @var Model\DataObject\Data\UrlSlug $item */
            foreach ($newValue as $item) {
                $newData[] = [$item->getSlug(), $item->getSiteId()];
            }
        } else {
            $newData = $newValue;
        }

        $oldData = json_encode($oldData);
        $newData = json_encode($newData);

        return $oldData === $newData;
    }

    #[Override]
    public function supportsDirtyDetection(): bool
    {
        return true;
    }

    #[Override]
    public function isEmpty(mixed $data): bool
    {
        if (is_array($data)) {
            foreach ($data as $item) {
                if ($item instanceof Model\DataObject\Data\UrlSlug && $item->getSlug()) {
                    return false;
                }
            }
        }

        return true;
    }

    protected function getPreviewData(?array $data, ?Concrete $object = null, array $params = [], string $lineBreak = '<br />'): ?string
    {
        if (is_array($data) && count($data) > 0) {
            $pathes = [];

            foreach ($data as $e) {
                if ($e instanceof Model\DataObject\Data\UrlSlug) {
                    $line = htmlspecialchars((string) $e->getSlug(), ENT_QUOTES, 'UTF-8');
                    if ($e->getSiteId()) {
                        $line .= ' : ' . $e->getSiteId();
                    }
                    $pathes[] = $line;
                }
            }

            return implode($lineBreak, $pathes);
        }

        return null;
    }

    #[Override]
    public function getVersionPreview(mixed $data, ?Model\DataObject\Concrete $object = null, array $params = []): string
    {
        return $this->getPreviewData($data, $object, $params) ?? '';
    }

    public function getDiffVersionPreview(mixed $data, ?Model\DataObject\Concrete $object = null, array $params = []): array
    {
        return [
            'html' => $this->getVersionPreview($data, $object, $params),
            'type' => 'html',
        ];
    }

    /**
     * @param null|Model\DataObject\Data\UrlSlug[] $data
     */
    public function getDataForGrid(?array $data, ?Concrete $object = null, array $params = []): array
    {
        return $this->getDataForEditmode($data, $object, $params);
    }

    #[Override]
    public function isFilterable(): bool
    {
        return true;
    }

    /**
     * returns sql query statement to filter according to this data types value(s)
     */
    #[Override]
    public function getFilterCondition(mixed $value, string $operator, array $params = []): string
    {
        $params['name'] = 'slug';

        return $this->getFilterConditionExt(
            $value,
            $operator,
            $params
        );
    }

    /**
     * @return int[]|null
     */
    public function getAvailableSites(): ?array
    {
        return $this->availableSites;
    }

    /**
     * @param int[]|null $availableSites
     *
     * @return $this
     */
    public function setAvailableSites(?array $availableSites): static
    {
        $this->availableSites = $availableSites;

        return $this;
    }

    public function getDomainLabelWidth(): ?int
    {
        return $this->domainLabelWidth;
    }

    /**
     * @return $this
     */
    public function setDomainLabelWidth(?int $domainLabelWidth): static
    {
        $this->domainLabelWidth = $domainLabelWidth;

        return $this;
    }

    public function getSlugGeneratorClass(): ?string
    {
        return $this->slugGeneratorClass;
    }

    /**
     * @return $this
     */
    public function setSlugGeneratorClass(?string $slugGeneratorClass): static
    {
        $this->slugGeneratorClass = $slugGeneratorClass ?: null;

        return $this;
    }

    public function getSlugGenerator(): ?UrlSlugGeneratorInterface
    {
        return $this->slugGeneratorClass
            ? UrlSlugGeneratorResolver::resolveGenerator($this->slugGeneratorClass)
            : null;
    }

    public function getFillEmptySlug(): bool
    {
        return $this->fillEmptySlug;
    }

    /**
     * @return $this
     */
    public function setFillEmptySlug(bool $fillEmptySlug): static
    {
        $this->fillEmptySlug = $fillEmptySlug;

        return $this;
    }

    public function getExtendDuplicateSlugs(): bool
    {
        return $this->extendDuplicateSlugs;
    }

    /**
     * @return $this
     */
    public function setExtendDuplicateSlugs(bool $extendDuplicateSlugs): static
    {
        $this->extendDuplicateSlugs = $extendDuplicateSlugs;

        return $this;
    }

    /**
     * @return array<string, array<int, string|null>>|null
     */
    public function getSlugPrefixes(): ?array
    {
        return $this->slugPrefixes;
    }

    /**
     * @return array<string, int[]|null>|null
     */
    public function getSlugSites(): ?array
    {
        return $this->slugSites;
    }

    /**
     * @return array<string, string[]>|null
     */
    public function getSlugErrors(): ?array
    {
        return $this->slugErrors;
    }

    public function getPrefix(UrlSlugContext $context): ?string
    {
        $prefix = $this->getSlugGenerator()?->getPrefix($context);

        if ($prefix === null || trim($prefix, '/') === '') {
            return null;
        }

        return '/' . trim($prefix, '/');
    }

    public function formatSlug(string $text, UrlSlugContext $context): string
    {
        $generator = $this->getSlugGenerator();

        return trim($generator ? $generator->formatSlug($text, $context) : $text, '/');
    }

    public function getDefaultSlug(UrlSlugContext $context): ?string
    {
        $text = $this->getSlugGenerator()?->getDefaultSlug($context);
        $part = $text === null ? '' : $this->formatSlug($text, $context);

        if ($part === '') {
            return null;
        }

        $prefix = $this->getPrefix($context);

        return $prefix === null ? '/' . $part : $prefix . '/' . $part;
    }

    public function enrichLayoutDefinition(?Concrete $object, array $context = []): static
    {
        $this->slugPrefixes = null;
        $this->slugSites = null;
        $this->slugErrors = null;

        if (!$object instanceof Concrete) {
            return $this;
        }

        $localized = ($context['ownerType'] ?? null) === 'localizedfield'
            || ($context['subContainerType'] ?? null) === 'localizedfield';
        $languages = $localized ? Tool::getValidLanguages() : [null];
        $availableSites = $this->loadAvailableSites();

        foreach ($languages as $language) {
            $key = $language ?? '';

            try {
                $sites = $this->dispatchAvailableSites($object, $language, $availableSites);
            } catch (Throwable $exception) {
                $this->slugSites[$key] = $this->collectSiteIds($availableSites);
                $this->slugErrors[$key][] = $exception->getMessage();

                continue;
            }

            $this->slugSites[$key] = $sites === null ? null : $this->collectSiteIds($sites);

            if ($sites === null || !$this->getSlugGenerator()) {
                continue;
            }

            $prefixes = [];

            foreach ([null, ...$sites] as $site) {
                $siteId = $site?->getId() ?? 0;

                try {
                    $prefixes[$siteId] = $this->getPrefix(new UrlSlugContext($object, $this, $language, $site));
                } catch (Throwable $exception) {
                    $prefixes[$siteId] = null;
                    $this->slugErrors[$key][] = $exception->getMessage();
                }
            }

            $this->slugPrefixes[$key] = $prefixes;
        }

        return $this;
    }

    /**
     * Returns the sites a slug of the language can belong to, or null when the language is not available.
     * The language is null outside of localized fields.
     *
     * @return Site[]|null
     */
    public function resolveAvailableSites(Concrete $object, ?string $language): ?array
    {
        return $this->dispatchAvailableSites($object, $language, $this->loadAvailableSites());
    }

    /**
     * Returns true when a slug of the language may lead to the object on the site. The site is null for a request
     * without a site.
     */
    public function isAvailable(Concrete $object, ?string $language, ?Site $site): bool
    {
        $sites = $this->dispatchAvailableSites($object, $language, $site === null ? [] : [$site]);

        return $sites !== null && ($site === null || $sites !== []);
    }

    /**
     * @param Site[] $sites
     *
     * @return int[]
     */
    private function collectSiteIds(array $sites): array
    {
        return array_map(static fn (Site $site): int => $site->getId(), $sites);
    }

    /**
     * @return Site[]
     */
    private function loadAvailableSites(): array
    {
        return array_values(array_filter(
            (new Site\Listing())->getSites(),
            fn (Site $site): bool => !$this->availableSites || in_array($site->getId(), $this->availableSites),
        ));
    }

    /**
     * @param Site[] $sites
     *
     * @return Site[]|null
     */
    private function dispatchAvailableSites(Concrete $object, ?string $language, array $sites): ?array
    {
        $event = new UrlSlugAvailableSitesEvent($object, $this, $language, $sites);
        $this->dispatchEvent($event, UrlSlugEvents::AVAILABLE_SITES);

        return $event->isLanguageAvailable() ? $event->getSites() : null;
    }

    public function preSave(mixed $containerDefinition, array $params = []): void
    {
        $class = $this->slugGeneratorClass;

        if ($class === null) {
            if ($this->fillEmptySlug) {
                throw new Exception(sprintf('Field %s: Filling an empty slug needs a slug generator.', $this->getName()));
            }

            return;
        }

        $exists = str_starts_with($class, '@')
            ? OpenDxp::getContainer()->has(substr($class, 1))
            : class_exists($class);

        if (!$exists || !$this->getSlugGenerator()) {
            throw new Exception(sprintf(
                'Field %s: %s is no slug generator. Enter a class or a public service that implements %s.',
                $this->getName(),
                $class,
                UrlSlugGeneratorInterface::class,
            ));
        }
    }

    public function postSave(mixed $containerDefinition, array $params = []): void
    {
    }

    #[Override]
    public function resolveBlockedVars(): array
    {
        return [
            ...parent::resolveBlockedVars(),
            'slugPrefixes',
            'slugSites',
            'slugErrors',
        ];
    }

    public function preGetData(mixed $container, array $params = []): mixed
    {
        $data = null;
        if ($container instanceof Model\DataObject\Concrete) {
            $data = $container->getObjectVar($this->getName());
            if ($this->getLazyLoading() && !$container->isLazyKeyLoaded($this->getName())) {
                $data = $this->load($container);

                $container->setObjectVar($this->getName(), $data);
                $this->markLazyloadedFieldAsLoaded($container);
                $container->markFieldDirty($this->getName(), false);
            }
        } elseif ($container instanceof Model\DataObject\Localizedfield) {
            $data = $params['data'];
        } elseif ($container instanceof Model\DataObject\Fieldcollection\Data\AbstractData) {
            if ($this->getLazyLoading() && $container->getObject()) {
                $subContainer = $container->getObject()->getObjectVar($container->getFieldname());
                if ($subContainer instanceof Model\DataObject\Fieldcollection) {
                    $subContainer->loadLazyField($container->getObject(), $container->getType(), $container->getFieldname(), $container->getIndex(), $this->getName());
                } else {
                    // if container is not available we assume that it is a newly set item
                    $container->markLazyKeyAsLoaded($this->getName());
                }
            }

            $data = $container->getObjectVar($this->getName());
        } elseif ($container instanceof Model\DataObject\Objectbrick\Data\AbstractData) {
            if ($this->getLazyLoading() && $container->getObject()) {
                $brickGetter = 'get' . ucfirst($container->getFieldname());
                $subContainer = $container->getObject()->$brickGetter();
                if ($subContainer instanceof Model\DataObject\Objectbrick) {
                    $subContainer->loadLazyField($container->getType(), $container->getFieldname(), $this->getName());
                } else {
                    $container->markLazyKeyAsLoaded($this->getName());
                }
            }

            $data = $container->getObjectVar($this->getName());
        }

        return is_array($data) ? $data : [];
    }

    public function preSetData(mixed $container, mixed $data, array $params = []): mixed
    {
        if ($data === null) {
            $data = [];
        }

        $this->markLazyloadedFieldAsLoaded($container);

        return $data;
    }

    public function getLazyLoading(): bool
    {
        return true;
    }

    #[Override]
    public function getForCsvExport(DataObject\Localizedfield|DataObject\Fieldcollection\Data\AbstractData|DataObject\Objectbrick\Data\AbstractData|DataObject\Concrete $object, array $params = []): string
    {
        $result = [];
        $data = $this->getDataFromObjectParam($object, $params);
        if (is_array($data)) {
            foreach ($data as $slug) {
                if ($slug instanceof Model\DataObject\Data\UrlSlug) {
                    $result[] = $slug->getSlug() . ':' . $slug->getSiteId();
                }
            }
        }

        return implode(',', $result);
    }

    #[Override]
    public function supportsInheritance(): bool
    {
        return false;
    }

    public function getParameterTypeDeclaration(): ?string
    {
        return '?array';
    }

    public function getReturnTypeDeclaration(): ?string
    {
        return '?array';
    }

    public function getPhpdocInputType(): ?string
    {
        return '\\' . Model\DataObject\Data\UrlSlug::class . '[]';
    }

    public function getPhpdocReturnType(): ?string
    {
        return '\\' . Model\DataObject\Data\UrlSlug::class . '[]';
    }

    public function normalize(mixed $value, array $params = []): ?array
    {
        if (is_array($value)) {
            $result = [];
            /** @var Model\DataObject\Data\UrlSlug $slug */
            foreach ($value as $slug) {
                $result[] = [
                    'slug' => $slug->getSlug(),
                    'siteId' => $slug->getSiteId(),
                ];
            }

            return $result;
        }

        return null;
    }

    public function denormalize(mixed $value, array $params = []): ?array
    {
        if (is_array($value)) {
            $result = [];
            foreach ($value as $slugData) {
                $slug = new Model\DataObject\Data\UrlSlug($slugData['slug'], $slugData['siteId']);
                $result[] = $slug;
            }

            return $result;
        }

        return null;
    }

    public function getFieldType(): string
    {
        return 'urlSlug';
    }
}
