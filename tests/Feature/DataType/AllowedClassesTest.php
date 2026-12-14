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

namespace OpenDxp\Tests\Feature\DataType;

use OpenDxp\DataObject\ClassificationstoreDataMarshaller;
use OpenDxp\Marshaller\MarshallerInterface;
use OpenDxp\Model\DataObject\ClassDefinition\Data;
use OpenDxp\Model\DataObject\ClassDefinition\Data\AfterDecryptionUnmarshallerInterface;
use OpenDxp\Model\DataObject\ClassDefinition\Data\ResourcePersistenceAwareInterface;
use OpenDxp\Test\Factory\AssetImageFactory;
use OpenDxp\Test\Serialization\UntrustedObject;

afterEach(fn () => UntrustedObject::clear());

it('unserializes no disallowed class from a stored field', function (
    ResourcePersistenceAwareInterface $field,
    array|string $stored,
) {
    $field->getDataFromResource($stored);

    expect(UntrustedObject::isUnserialized())->toBeFalse();
})->with([
    'a video' => [
        fn () => new Data\Video(),
        fn () => serialize([
            'type' => 'youtube',
            'data' => null,
            'poster' => null,
            'title' => new UntrustedObject(),
        ]),
    ],
    'a table' => [
        fn () => new Data\Table(),
        fn () => serialize([[new UntrustedObject()]]),
    ],
    'a polygon' => [
        fn () => new Data\Geopolygon(),
        fn () => serialize([new UntrustedObject()]),
    ],
    'a polyline' => [
        fn () => new Data\Geopolyline(),
        fn () => serialize([new UntrustedObject()]),
    ],
    'a link' => [
        fn () => new Data\Link(),
        fn () => serialize(new UntrustedObject()),
    ],
    'an image with hotspots' => [
        fn () => (new Data\Hotspotimage())->setName('image'),
        fn () => [
            'image__image' => AssetImageFactory::createOne()->getId(),
            'image__hotspots' => serialize(['crop' => [new UntrustedObject()]]),
        ],
    ],
    'an image gallery' => [
        fn () => (new Data\ImageGallery())->setName('gallery'),
        fn () => [
            'gallery__images' => null,
            'gallery__hotspots' => serialize([new UntrustedObject()]),
        ],
    ],
]);

it('unserializes no disallowed class from a decrypted field', function (AfterDecryptionUnmarshallerInterface $field) {
    $field->unmarshalAfterDecryption(serialize([new UntrustedObject()]));

    expect(UntrustedObject::isUnserialized())->toBeFalse();
})->with([
    'a color' => [fn () => new Data\RgbaColor()],
    'a point' => [fn () => new Data\Geopoint()],
]);

it('unserializes no disallowed class from a classification store value', function (MarshallerInterface $marshaller) {
    $marshaller->unmarshal([
        'value' => serialize([new UntrustedObject()]),
        'value2' => null,
    ]);

    expect(UntrustedObject::isUnserialized())->toBeFalse();
})->with([
    'a table' => [fn () => new ClassificationstoreDataMarshaller\Table()],
    'a quantity value range' => [fn () => new ClassificationstoreDataMarshaller\QuantityValueRange()],
]);
