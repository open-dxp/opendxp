# Restrict Deserialization Classes

OpenDXP stores some data with PHP's `serialize()`. Reconstructing an arbitrary class from such data is a known
PHP security risk (object injection), so OpenDXP restricts `unserialize()` to known classes.

Most places store a fixed set of classes and allow nothing else. Versions, the recycle bin, encrypted fields and the
WebDAV delete log allow every class, because only OpenDXP itself writes their data.

Some places also store the classes of a project. These places read their allowed classes from a scope under
`opendxp.serialization`:

```yaml
opendxp:
    serialization:
        authentication:
            allowed_classes:
                App\Security\MyCustomToken: true
        tmp_store:
            allowed_classes:
                App\Model\MyStoredObject: true
        block:
            allowed_classes:
                App\Model\MyBlockValue: true
        editable:
            allowed_classes:
                App\Model\MyEditableValue: true
        asset_custom_settings:
            allowed_classes:
                App\Model\MyAssetSetting: true
```

Each scope allows its built-in classes. A project adds its own classes here. An entry with `false` removes a class,
even a built-in one.

Without `opendxp.serialization.strict`, the scopes `block`, `editable` and `asset_custom_settings` load every class
and report each disallowed class as a deprecation.

## Scopes

| Scope               | Config key              | Add a class when                                                                              |
|---------------------|-------------------------|-----------------------------------------------------------------------------------------------|
| Authentication      | `authentication`        | A custom authenticator or two-factor provider of the admin firewall uses its own token class. |
| TmpStore            | `tmp_store`             | You store an object through `\OpenDxp\Model\Tool\TmpStore::add()` or `set()`.                  |
| Block               | `block`                 | A custom field type, normalizer or block marshaller stores an object in a block field.        |
| Editable            | `editable`              | A custom document editable stores an object.                                                  |
| AssetCustomSettings | `asset_custom_settings` | You store an object through `\OpenDxp\Model\Asset::setCustomSetting()`.                        |

The scopes `authentication` and `tmp_store` treat data with a disallowed class as an entry that does not exist.

## Find disallowed classes

The deprecation names the class and its scope:

```text
Since open-dxp/opendxp 1.5.9: Unserializing "App\Model\MyBlockValue" in scope "block" without allowing it is
deprecated and will throw an exception in 2.0. Add it to "opendxp.serialization.block.allowed_classes".
```

The deprecation appears in the log and in the profiler like every other deprecation.

Element classes, `Localizedfield`, `Property` and `ElementDescriptor` in scope `block` or `editable` come from old
hotspot markers. Save the object or document again instead of allowing them.

## Reject disallowed classes

Set `opendxp.serialization.strict` to `true` once the deprecations are gone:

```yaml
opendxp:
    serialization:
        strict: true
```

The scopes `block`, `editable` and `asset_custom_settings` then throw `\OpenDxp\Tool\ClassNotAllowedException` for a
disallowed class instead of loading it.

## In code

`\OpenDxp\Tool\Serialize::unserialize()` takes the options of PHP's `unserialize()`. Set `allowed_classes` to
`false` for data without objects. Pass a class list for data with objects. Every other class becomes a
`__PHP_Incomplete_Class`:

```php
use OpenDxp\Model\DataObject\Data\Link;
use OpenDxp\Tool\Serialize;

$rows = Serialize::unserialize($data, ['allowed_classes' => false]);
$link = Serialize::unserialize($data, ['allowed_classes' => [Link::class]]);
```

`\OpenDxp\Tool\Serialize::unserializeWithScope()` restricts `unserialize()` to the classes of a scope. Use it when
projects add their own classes to the data:

```php
use OpenDxp\Tool\SerializationScope;
use OpenDxp\Tool\Serialize;

$value = Serialize::unserializeWithScope(SerializationScope::TmpStore, $data);
```
