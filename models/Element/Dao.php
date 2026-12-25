<?php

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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Exception;
use OpenDxp\Cache\RuntimeCache;
use OpenDxp\Db\Helper;
use OpenDxp\Model;
use OpenDxp\Model\User;

/**
 * @internal
 *
 * @property Model\Document|Model\Asset|Model\DataObject\AbstractObject $model
 */
abstract class Dao extends Model\Dao\AbstractDao
{
    private const int MAX_KNOWN_LOCKS = 500;

    private const float KNOWN_LOCKS_LIFETIME = 1.0; // seconds

    /**
     * @return int[]
     *
     * @throws Exception
     */
    public function getParentIds(): array
    {
        // collect properties via parent - ids
        $parentIds = [1];
        $obj = $this->model->getParent();

        if ($obj) {
            while ($obj) {
                if ($obj->getId() == 1) {
                    break;
                }
                if (in_array($obj->getId(), $parentIds)) {
                    throw new Exception('detected infinite loop while resolving all parents from ' . $this->model->getId() . ' on ' . $obj->getId());
                }

                $parentIds[] = $obj->getId();
                $obj = $obj->getParent();
            }
        }

        return $parentIds;
    }

    protected function extractKeyAndPath(string $fullpath): array
    {
        $key = '';
        $path = $fullpath;
        if ($fullpath !== '/') {
            $lastPart = strrpos($fullpath, '/') + 1;
            $key = substr($fullpath, $lastPart);
            $path = substr($fullpath, 0, $lastPart);
        }

        return [
            'key' => $key,
            'path' => $path,
        ];
    }

    abstract public function getVersionCountForUpdate(): int;

    /**
     * @throws \Doctrine\DBAL\Exception
     */
    public function InheritingPermission(string $type, array $userIds, string $tableSuffix): int
    {
        $current = $this->model;

        if (!$current->getId()) {
            return 0;
        }
        $fullPath = $current->getPath() . $current->getKey();

        $sql = 'SELECT ' . $this->db->quoteIdentifier($type) . ' FROM users_workspaces_' . $tableSuffix . ' WHERE LOCATE(cpath, ?) = 1
        AND userId IN (?)
        ORDER BY LENGTH(cpath) DESC, FIELD(userId, ?) DESC, ' . $this->db->quoteIdentifier($type) . ' DESC LIMIT 1';

        return (int)$this->db->fetchOne(
            $sql,
            [$fullPath, $userIds, end($userIds)],
            [ParameterType::STRING, ArrayParameterType::INTEGER, ParameterType::INTEGER]
        );
    }

    /**
     * @param string[] $columns
     *
     * @return array<string, int>
     *
     * @internal
     */
    protected function permissionByTypes(array $columns, User $user, string $tableSuffix): array
    {
        $permissions = [];
        foreach ($columns as $type) {
            $permissions[$type] = 0;
        }

        $parentIds = $this->getParentIds();
        if ($id = $this->model->getId()) {
            $parentIds[] = $id;
        }

        $currentUserId = $user->getId();
        $userIds = $user->getRoles();
        $userIds[] = $currentUserId;

        $highestWorkspaceQuery = '
            SELECT userId,cid,`'. implode('`,`', $columns) .'` FROM users_workspaces_'.$tableSuffix.'
            WHERE cid IN (?) AND userId IN (?)
            ORDER BY LENGTH(cpath) DESC, FIELD(userId, ?) DESC LIMIT 1
        ';

        $highestWorkspace = $this->db->fetchAssociative(
            $highestWorkspaceQuery,
            [$parentIds, $userIds, $currentUserId],
            [ArrayParameterType::INTEGER, ArrayParameterType::INTEGER, ParameterType::INTEGER]
        );

        if ($highestWorkspace) {
            //if it's the current user, this is the permission that rules them all, no need to check others
            if ($highestWorkspace['userId'] == $currentUserId) {
                foreach ($columns as $type) {
                    $permissions[$type] = (int) $highestWorkspace[$type];
                }

                if ($permissions['list'] == 0) {
                    $permissions['list'] = $this->checkChildrenForPathTraversal($tableSuffix, $userIds);
                }

                return $permissions;
            }

            //if not found, having already the longest cpath from first query,
            //we either have role permission for the same object, or it could be any of its parents permission.

            $roleWorkspaceSql = '
             SELECT userId,`'. implode('`,`', $columns) .'` FROM users_workspaces_'.$tableSuffix.'
             WHERE cid = ? AND userId IN (?)
             ORDER BY FIELD(userId, ?) DESC
             ';
            $objectPermissions = $this->db->fetchAllAssociative(
                $roleWorkspaceSql,
                [$highestWorkspace['cid'], $userIds, $currentUserId],
                [ParameterType::INTEGER, ArrayParameterType::INTEGER, ParameterType::INTEGER]
            );

            //this performs the additive rule when conflicting rules with multiple roles,
            //breaks the loop when permission=1 is found and move on to check next permission type.
            foreach ($columns as $type) {
                foreach ($objectPermissions as $workspace) {
                    if ($workspace[$type] == 1) {
                        $permissions[$type] = 1;

                        break;
                    }
                }
            }
        }

        //when list=0, we look for any allowed children, so that can make possible to list the path of the folder in between
        //to reach that children by "exceptionally" turning list=0 to list=1
        if ($permissions['list']==0) {
            $permissions['list'] = $this->checkChildrenForPathTraversal($tableSuffix, $userIds);
        }

        return $permissions;
    }

    /**
     * for "path traversal" intending the list=1 on parent folder (with list=0) when there are nested children allowed
     */
    private function checkChildrenForPathTraversal(string $tableSuffix, array $userIds): int
    {
        $path = $this->model->getId() == 1 ? '/' : $this->model->getRealFullPath() . '/';

        $permissionsChildren = $this->db->fetchOne('
            SELECT list FROM users_workspaces_'.$tableSuffix.' as uw
            WHERE cpath LIKE ? AND userId IN (?) AND list = 1
            AND NOT EXISTS( SELECT list FROM users_workspaces_'.$tableSuffix.' WHERE cid = uw.cid AND list = 0 AND userId = ?)
            LIMIT 1',
            [Helper::escapeLike($path) . '%', $userIds, end($userIds)],
            [ParameterType::STRING, ArrayParameterType::INTEGER, ParameterType::INTEGER]);

        return (int)$permissionsChildren;
    }

    /**
     * Lists ask for the lock of every element, so all locks are read at once and kept for a moment.
     *
     * @param 'asset'|'document'|'object' $type
     *
     * @return bool|null null if the locks are not kept and the element has to ask for its own
     */
    protected function isLockedByKnownLocks(string $type): ?bool
    {
        // The locks a transaction sees can disappear with a rollback.
        if (!RuntimeCache::isEnabled() || $this->db->isTransactionActive()) {
            return null;
        }

        $locks = $this->getKnownLocks($type);
        if ($locks === null) {
            return null;
        }

        $path = $this->model->getRealFullPath() . '/';
        $propagated = [];
        foreach ($locks as $lock) {
            if (str_starts_with($lock['path'], $path)) {
                return true;
            }
            if ($lock['locked'] === 'propagate') {
                $propagated[] = (int) $lock['id'];
            }
        }

        return $propagated !== [] && array_intersect($propagated, $this->getParentIds()) !== [];
    }

    /**
     * @return list<array{id: int|string, path: string, locked: string}>|null null if there are too many locks to keep
     */
    private function getKnownLocks(string $type): ?array
    {
        $cacheKey = 'tree_locks_' . $type;
        $known = RuntimeCache::isRegistered($cacheKey) ? RuntimeCache::get($cacheKey) : null;

        // Other processes change locks too, a long running one has to see that.
        if ($known === null || microtime(true) - $known['time'] > self::KNOWN_LOCKS_LIFETIME) {
            $locks = $this->db->fetchAllAssociative(sprintf(
                'SELECT elements.id, elements.path, tree_locks.locked FROM tree_locks
                    INNER JOIN %ss elements ON tree_locks.id = elements.id
                    WHERE tree_locks.type = ? AND tree_locks.locked IS NOT NULL AND tree_locks.locked != "" AND elements.path IS NOT NULL
                    LIMIT %d',
                $type,
                self::MAX_KNOWN_LOCKS + 1,
            ), [$type]);
            $known = ['time' => microtime(true), 'locks' => count($locks) > self::MAX_KNOWN_LOCKS ? null : $locks];
            RuntimeCache::set($cacheKey, $known);
        }

        return $known['locks'];
    }

    /**
     * @param 'asset'|'document'|'object' $type
     */
    protected function forgetLocks(string $type): void
    {
        RuntimeCache::getInstance()->offsetUnset('tree_locks_' . $type);
    }
}
