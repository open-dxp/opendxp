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

namespace OpenDxp\Tests\Feature\Schema;

use OpenDxp\Bundle\CoreBundle\OptionsProvider\SelectOptionsOptionsProvider;
use OpenDxp\Model\DataObject\ClassDefinition;
use OpenDxp\Model\DataObject\ClassDefinition\Data\Block;
use OpenDxp\Model\DataObject\ClassDefinition\Data\EncryptedField;
use OpenDxp\Model\DataObject\ClassDefinition\Data\Localizedfields;
use OpenDxp\Model\DataObject\ClassDefinition\Data\OptionsProviderInterface;
use OpenDxp\Model\DataObject\ClassDefinition\Data\Select;
use OpenDxp\Model\DataObject\ClassDefinition\Layout\Panel;
use OpenDxp\Model\DataObject\SelectOptions\Config;
use OpenDxp\Model\DataObject\SelectOptions\Data\SelectOption;
use OpenDxp\Model\Tool\SettingsStore;
use RuntimeException;

function probeColorField(): Select
{
    $select = new Select();
    $select->setName('color');
    $select->setOptionsProviderType(OptionsProviderInterface::TYPE_SELECT_OPTIONS);
    $select->setOptionsProviderClass(SelectOptionsOptionsProvider::class);
    $select->setOptionsProviderData('ProbeColors');

    return $select;
}

afterEach(function () {
    ClassDefinition::getById('SOPROBE')?->delete();
    SettingsStore::delete('ProbeColors', 'opendxp_select_options');
    unlink((new Config())->setId('ProbeColors')->getPhpClassFile());
});

it('refuses to delete select options that a select field still uses', function (callable $field) {
    $config = (new Config())->setId('ProbeColors')->setSelectOptions(new SelectOption('red', 'Red'));
    $config->save();
    $layout = new Panel();
    $layout->setName('layout');
    $layout->addChild($field());
    $class = new ClassDefinition();
    $class->setId('SOPROBE');
    $class->setName('SelectOptionsProbe');
    $class->setLayoutDefinitions($layout);
    $class->save();

    expect(fn () => $config->delete())->toThrow(RuntimeException::class);
})->with([
    'at the top level' => [fn () => probeColorField()],
    'in a block' => [function () {
        $block = new Block();
        $block->setName('block');
        $block->addChild(probeColorField());

        return $block;
    }],
    'in localized fields of a block' => [function () {
        $localizedFields = new Localizedfields();
        $localizedFields->setName('localizedfields');
        $localizedFields->addChild(probeColorField());
        $block = new Block();
        $block->setName('block');
        $block->addChild($localizedFields);

        return $block;
    }],
    'encrypted' => [function () {
        $encrypted = new EncryptedField();
        $encrypted->setName('color');
        $encrypted->setDelegateDatatype('select');
        $encrypted->setDelegate(probeColorField());

        return $encrypted;
    }],
]);
