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

namespace OpenDxp\Bundle\SimpleBackendSearchBundle\Model\Search\Backend\Data;

use Exception;
use OpenDxp\Bundle\SimpleBackendSearchBundle\Model\Search\Backend;
use OpenDxp\Db\Helper;
use OpenDxp\Logger;
use OpenDxp\Model;
use OpenDxp\Model\Dao\AbstractDao;

/**
 * @internal
 *
 * @property Backend\Data $model
 */
class Dao extends AbstractDao
{
    public function getForElement(Model\Element\ElementInterface $element): void
    {
        try {
            if ($element instanceof Model\Document) {
                $maintype = 'document';
            } elseif ($element instanceof Model\Asset) {
                $maintype = 'asset';
            } elseif ($element instanceof Model\DataObject\AbstractObject) {
                $maintype = 'object';
            } else {
                throw new Exception('unknown type of element with id [ '.$element->getId().' ] ');
            }

            $data = $this->db->fetchAssociative('SELECT * FROM search_backend_data WHERE id = ? AND maintype = ? ', [$element->getId(), $maintype]);
            if (is_array($data)) {
                unset($data['id']);
                $data['published'] = (bool) $data['published'];
                $this->assignVariablesToModel($data);
                $this->model->setId(new Backend\Data\Id($element));
            }
        } catch (Exception) {
        }
    }

    public function save(): void
    {
        $sql = 'SELECT fullpath FROM search_backend_data WHERE id = :id AND maintype = :type';
        $id = [
            'id' => $this->model->getId()->getId(),
            'type' => $this->model->getId()->getType(),
        ];
        $oldFullPath = $this->db->fetchOne($sql, $id);
        // for a missing row it would lock the gap, and workers that add elements would run into deadlocks
        if ($oldFullPath !== false) {
            $oldFullPath = $this->db->fetchOne($sql . ' FOR UPDATE', $id);
        }

        if ($oldFullPath && $oldFullPath !== $this->model->getFullPath()) {
            $childPathPattern = Helper::escapeLike($oldFullPath) . '/%';

            // fullpath is case-insensitive. The first LIKE uses the index, the binary LIKE drops paths in another case.
            $this->db->executeStatement(
                'UPDATE search_backend_data
                    SET fullpath = CONCAT(?, SUBSTRING(fullpath, CHAR_LENGTH(?) + 1))
                    WHERE fullpath LIKE ? AND fullpath LIKE CAST(? AS BINARY) AND maintype = ?',
                [
                    $this->model->getFullPath() . '/',
                    $oldFullPath . '/',
                    $childPathPattern,
                    $childPathPattern,
                    $this->model->getId()->getType(),
                ]
            );
        }

        $data = [
            'id' => $this->model->getId()->getId(),
            'key' => $this->model->getKey(),
            'index' => $this->model->getIndex(),
            'fullpath' => $this->model->getFullPath(),
            'maintype' => $this->model->getId()->getType(),
            'type' => $this->model->getType(),
            'subtype' => $this->model->getSubtype(),
            'published' => $this->model->isPublished(),
            'creationDate' => $this->model->getCreationDate(),
            'modificationDate' => $this->model->getmodificationDate(),
            'userOwner' => $this->model->getUserOwner(),
            'userModification' => $this->model->getUserModification(),
            'data' => $this->model->getData(),
            'properties' => $this->model->getProperties(),
        ];

        Helper::insertOrUpdateByPrimaryKey($this->db, 'search_backend_data', $data);
    }

    /**
     * Deletes from database
     */
    public function delete(): void
    {
        if ($this->model->getId() instanceof Backend\Data\Id) {
            $this->db->delete('search_backend_data', [
                'id' => $this->model->getId()->getId(),
                'maintype' => $this->model->getId()->getType(),
            ]);
        } else {
            Logger::alert('Cannot delete Search\\Backend\\Data, ID is empty');
        }
    }

    public function getMinWordLengthForFulltextIndex(): int
    {
        try {
            return (int) $this->db->fetchOne('SELECT @@innodb_ft_min_token_size');
        } catch (Exception) {
            return 3;
        }
    }

    public function getMaxWordLengthForFulltextIndex(): int
    {
        try {
            return (int) $this->db->fetchOne('SELECT @@innodb_ft_max_token_size');
        } catch (Exception) {
            return 84;
        }
    }
}
