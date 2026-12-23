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

namespace OpenDxp\Bundle\SeoBundle\Model;

use Exception;
use InvalidArgumentException;
use OpenDxp;
use OpenDxp\Bundle\SeoBundle\Event\Model\RedirectEvent;
use OpenDxp\Bundle\SeoBundle\Event\RedirectEvents;
use OpenDxp\Bundle\SeoBundle\Redirect\RedirectCache;
use OpenDxp\Event\Traits\RecursionBlockingEventDispatchHelperTrait;
use OpenDxp\Logger;
use OpenDxp\Model\AbstractModel;
use OpenDxp\Model\Document;
use OpenDxp\Model\Exception\NotFoundException;
use OpenDxp\Model\Site;
use Symfony\Component\HttpFoundation\Request;

/**
 * @method \OpenDxp\Bundle\SeoBundle\Model\Redirect\Dao getDao()
 */
final class Redirect extends AbstractModel
{
    use RecursionBlockingEventDispatchHelperTrait;

    public const string TYPE_ENTIRE_URI = 'entire_uri';

    public const string TYPE_PATH_QUERY = 'path_query';

    public const string TYPE_PATH = 'path';

    public const string TYPE_AUTO_CREATE = 'auto_create';

    /**
     * Matches every request to the host in the source, whatever its path.
     */
    public const string TYPE_DOMAIN = 'domain';

    public const array TYPES = [
        self::TYPE_ENTIRE_URI,
        self::TYPE_PATH_QUERY,
        self::TYPE_PATH,
        self::TYPE_AUTO_CREATE,
        self::TYPE_DOMAIN,
    ];

    protected ?int $id = null;

    protected string $type = self::TYPE_PATH;

    protected ?string $source = null;

    protected ?int $sourceSite = null;

    protected bool $passThroughParameters = false;

    protected ?string $target = null;

    protected ?int $targetSite = null;

    protected int $statusCode = 301;

    protected int $priority = 1;

    protected ?bool $regex = null;

    protected bool $active = true;

    protected ?int $expiry = null;

    protected ?int $validFrom = null;

    /**
     * A domain redirect appends the path of the request to its target.
     */
    protected bool $passThroughPath = false;

    /**
     * A domain redirect also applies to every subdomain of its host.
     */
    protected bool $includeSubdomains = false;

    /**
     * Only users with the permission redirects_protected see and change a protected redirect. It comes before every
     * redirect that is not protected.
     */
    protected bool $protected = false;

    protected ?int $creationDate = null;

    protected ?int $modificationDate = null;

    /**
     * ID of the owner user
     */
    protected ?int $userOwner = null;

    /**
     * ID of the user who make the latest changes
     */
    protected ?int $userModification = null;

    public static function getById(int $id): ?Redirect
    {
        try {
            $redirect = new self();
            $redirect->getDao()->getById($id);

            return $redirect;
        } catch (NotFoundException) {
            return null;
        }
    }

    /**
     * @internal
     */
    public static function getByExactMatch(Request $request, ?Site $site = null, bool $override = false): ?self
    {
        try {
            $redirect = new self();
            $redirect->getDao()->getByExactMatch($request, $site, $override);

            return $redirect;
        } catch (NotFoundException) {
            return null;
        }
    }

    public static function create(): Redirect
    {
        $redirect = new self();
        $redirect->save();

        return $redirect;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSource(): ?string
    {
        return $this->source;
    }

    /**
     * Target as string, can be target path or document id
     */
    public function getTarget(): ?string
    {
        return $this->target;
    }

    /**
     * resolved target path with handling for document ids as `target`
     *   - tries to resolve the target as document by id and take its full path
     *   - if no document can be found the target is used as target path
     *   - ensures a slash at the beginning of the target string
     */
    public function getTargetPath(): string
    {
        $redirectTarget = $this->target;
        $targetDocument = null;

        if (is_numeric($this->target)) {
            $targetDocument = Document::getById((int) $this->target);
        } elseif (is_string($this->target)) {
            $targetDocument = Document::getByPath($this->target);
        }

        $targetDocumentPath = $targetDocument?->getFullPath();
        $resolvedPath = ($targetDocumentPath ?? $redirectTarget) ?? '';

        if (!str_starts_with($resolvedPath, '/')) {
            return '/'.$resolvedPath;
        }

        return $resolvedPath;
    }

    public function setId(int $id): static
    {
        $this->id = $id;

        return $this;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        if (!empty($type) && !in_array($type, self::TYPES)) {
            throw new InvalidArgumentException(sprintf('Invalid type "%s"', $type));
        }

        $this->type = $type;
    }

    public function setSource(?string $source): static
    {
        $this->source = $source;

        return $this;
    }

    public function setTarget(?string $target): static
    {
        $this->target = $target;

        return $this;
    }

    public function setPriority(int $priority): static
    {
        if ($priority) {
            $this->priority = $priority;
        }

        return $this;
    }

    public function getPriority(): int
    {
        return $this->priority;
    }

    public function setStatusCode(int $statusCode): static
    {
        if ($statusCode) {
            $this->statusCode = $statusCode;
        }

        return $this;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getHttpStatus(): string
    {
        $statusCode = $this->getStatusCode();
        if (empty($statusCode)) {
            $statusCode = '301';
        }

        return 'HTTP/1.1 ' . $statusCode . ' ' . self::getStatusCodes()[$statusCode];
    }

    public function clearDependentCache(): void
    {
        // this is mostly called in Redirect\Dao not here
        try {
            OpenDxp::getContainer()->get(RedirectCache::class)->clear();
        } catch (Exception $e) {
            Logger::crit((string) $e);
        }
    }

    public function setExpiry(int|string|null $expiry): static
    {
        if (is_string($expiry)) {
            $expiry = is_numeric($expiry) ? (int) $expiry : (strtotime($expiry) ?: null);
        }
        $this->expiry = $expiry ?: null;

        return $this;
    }

    public function getExpiry(): ?int
    {
        return $this->expiry;
    }

    public function setValidFrom(int|string|null $validFrom): static
    {
        if (is_string($validFrom)) {
            $validFrom = is_numeric($validFrom) ? (int) $validFrom : (strtotime($validFrom) ?: null);
        }
        $this->validFrom = $validFrom ?: null;

        return $this;
    }

    public function getValidFrom(): ?int
    {
        return $this->validFrom;
    }

    public function setPassThroughPath(bool $passThroughPath): static
    {
        $this->passThroughPath = $passThroughPath;

        return $this;
    }

    public function getPassThroughPath(): bool
    {
        return $this->passThroughPath;
    }

    public function setIncludeSubdomains(bool $includeSubdomains): static
    {
        $this->includeSubdomains = $includeSubdomains;

        return $this;
    }

    public function getIncludeSubdomains(): bool
    {
        return $this->includeSubdomains;
    }

    public function setProtected(bool $protected): static
    {
        $this->protected = $protected;

        return $this;
    }

    public function isProtected(): bool
    {
        return $this->protected;
    }

    public function getRegex(): ?bool
    {
        return $this->regex;
    }

    /**
     * Returns whether the source compiles as a regular expression.
     *
     * @internal
     */
    public function hasValidRegex(): bool
    {
        // An invalid pattern raises a warning. Here the warning is the expected answer, so no error handler may see it.
        set_error_handler(static fn (): bool => true);

        try {
            return preg_match((string) $this->getSource(), '') !== false;
        } finally {
            restore_error_handler();
        }
    }

    public function isRegex(): bool
    {
        return (bool)$this->regex;
    }

    public function setRegex(?bool $regex): static
    {
        $this->regex = $regex;

        return $this;
    }

    public function getActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function setSourceSite(?int $sourceSite): static
    {
        $this->sourceSite = $sourceSite;

        return $this;
    }

    public function getSourceSite(): ?int
    {
        return $this->sourceSite;
    }

    public function setTargetSite(?int $targetSite): static
    {
        $this->targetSite = $targetSite;

        return $this;
    }

    public function getTargetSite(): ?int
    {
        return $this->targetSite;
    }

    public function setPassThroughParameters(bool $passThroughParameters): static
    {
        $this->passThroughParameters = $passThroughParameters;

        return $this;
    }

    public function getPassThroughParameters(): bool
    {
        return $this->passThroughParameters;
    }

    public function setModificationDate(int $modificationDate): static
    {
        $this->modificationDate = $modificationDate;

        return $this;
    }

    public function getModificationDate(): ?int
    {
        return $this->modificationDate;
    }

    public function setCreationDate(int $creationDate): static
    {
        $this->creationDate = $creationDate;

        return $this;
    }

    public function getCreationDate(): ?int
    {
        return $this->creationDate;
    }

    public function getUserOwner(): ?int
    {
        return $this->userOwner;
    }

    public function setUserOwner(?int $userOwner): void
    {
        $this->userOwner = $userOwner;
    }

    public function getUserModification(): ?int
    {
        return $this->userModification;
    }

    public function setUserModification(int $userModification): void
    {
        $this->userModification = $userModification;
    }

    public function save(): void
    {
        $this->dispatchEvent(new RedirectEvent($this), RedirectEvents::PRE_SAVE);
        $this->getDao()->save();
        $this->dispatchEvent(new RedirectEvent($this), RedirectEvents::POST_SAVE);
        $this->clearDependentCache();
    }

    public function delete(): void
    {
        $this->dispatchEvent(new RedirectEvent($this), RedirectEvents::PRE_DELETE);
        $this->getDao()->delete();
        $this->dispatchEvent(new RedirectEvent($this), RedirectEvents::POST_DELETE);
        $this->clearDependentCache();
    }

    /**
     * @return string[]
     */
    public static function getStatusCodes(): array
    {
        $opendxp_seo_redirects = OpenDxp::getContainer()->getParameter('opendxp_seo.redirects');

        return $opendxp_seo_redirects['status_codes'];
    }
}
