# Test API

OpenDXP ships factories and Pest expectations for the tests of projects and bundles, in the namespace
`OpenDxp\Test`. This page lists them. [Factories and Stories](./05_Factories_and_Stories.md) explains
how to use them and how to write factories of your own.

## Registration

Pest knows an expectation only after it is registered. Register the expectations in `tests/Pest.php`:

```php
use OpenDxp\Test\Expectation\Fields;
use OpenDxp\Test\Expectation\Redirects;

Fields::register();
Redirects::register();
```

`Redirects` needs `OpenDxpSeoBundle` in the test kernel. Leave it out if you do not test redirects.

## Factories

Every factory is in `OpenDxp\Test\Factory`. A factory fills every value a test leaves out with random
data.

| Factory                          | Builds                            |
|----------------------------------|-----------------------------------|
| `AssetArchiveFactory`            | `Asset\Archive`                   |
| `AssetAudioFactory`              | `Asset\Audio`                     |
| `AssetDocumentFactory`           | `Asset\Document`                  |
| `AssetFolderFactory`             | `Asset\Folder`                    |
| `AssetImageFactory`              | `Asset\Image`                     |
| `AssetTextFactory`               | `Asset\Text`                      |
| `AssetUnknownFactory`            | `Asset\Unknown`                   |
| `AssetVideoFactory`              | `Asset\Video`                     |
| `CustomReportFactory`            | `CustomReportsBundle\Tool\Config` |
| `DataObjectFolderFactory`        | `DataObject\Folder`               |
| `DocTypeFactory`                 | `Document\DocType`                |
| `DocumentEmailFactory`           | `Document\Email`                  |
| `DocumentFolderFactory`          | `Document\Folder`                 |
| `DocumentHardlinkFactory`        | `Document\Hardlink`               |
| `DocumentLinkFactory`            | `Document\Link`                   |
| `DocumentPageFactory`            | `Document\Page`                   |
| `DocumentSnippetFactory`         | `Document\Snippet`                |
| `EmailLogFactory`                | `Tool\Email\Log`                  |
| `GlossaryFactory`                | `Glossary`                        |
| `NotificationFactory`            | `Notification`                    |
| `PredefinedAssetMetadataFactory` | `Metadata\Predefined`             |
| `PredefinedPropertyFactory`      | `Property\Predefined`             |
| `QuantityValueUnitFactory`       | `QuantityValue\Unit`              |
| `RedirectFactory`                | `Redirect`                        |
| `SiteFactory`                    | `Site`                            |
| `StaticRouteFactory`             | `Staticroute`                     |
| `TagFactory`                     | `Element\Tag`                     |
| `ThumbnailConfigFactory`         | `Asset\Image\Thumbnail\Config`    |
| `TranslationFactory`             | `Translation`                     |
| `UserFactory`                    | `User`                            |
| `UserRoleFactory`                | `User\Role`                       |
| `VideoThumbnailConfigFactory`    | `Asset\Video\Thumbnail\Config`    |
| `WebsiteSettingFactory`          | `WebsiteSetting`                  |

`CustomReportFactory`, `GlossaryFactory`, `RedirectFactory` and `StaticRouteFactory` build models of the custom
reports, glossary, SEO and static routes bundles. They need that bundle in the kernel of your test application.

### Definitions for tests

OpenDXP ships definitions for tests in `lib/Test/Fixtures`: data object classes, an object brick, a
field collection and a classification store. Each class has a factory:

| Factory               | Builds                    | Shape                                                              |
|-----------------------|---------------------------|--------------------------------------------------------------------|
| `TestArticleFactory`  | `DataObject\TestArticle`  | URL slugs, localized and not, with `ArticleSlugGenerator`          |
| `TestCategoryFactory` | `DataObject\TestCategory` | a name and a localized title, as the target of relations           |
| `TestGuideFactory`    | `DataObject\TestGuide`    | blocks, also inside and around localized fields                    |
| `TestProductFactory`  | `DataObject\TestProduct`  | inheritance, localized fields, relations and the definitions below |

`TestProduct` also holds these definitions:

| Definition           | Kind                 | Field            |
|----------------------|----------------------|------------------|
| `TestDimensions`     | object brick         | `attributes`     |
| `TestFeature`        | field collection     | `features`       |
| `TestSpecifications` | classification store | `specifications` |

`ArticleSlugGenerator` in `OpenDxp\Test\DataObject` builds the slugs of `TestArticle`, such as `/de/articles/green-bike`.

A suite installs these definitions before it uses them. Set the parameter `opendxp-definitions` of the `InstallDefinitions` extension in `phpunit.xml.dist`:

```xml
<bootstrap class="OpenDxp\TestFoundation\PHPUnit\InstallDefinitions">
    <parameter name="opendxp-definitions" value="true"/>
</bootstrap>
```

The README of the test foundation explains the extension in
[Data object classes](https://github.com/open-dxp/test-foundation#data-object-classes).

### Base classes

A factory of your own extends one of these base classes and inherits its states:

| Base class                   | Builds                                  |
|------------------------------|-----------------------------------------|
| `AbstractSavingFactory`      | any model that is written with `save()` |
| `AbstractElementFactory`     | assets, documents and data objects      |
| `AbstractDocumentFactory`    | documents                               |
| `AbstractPageSnippetFactory` | pages, snippets and emails              |
| `AbstractDataObjectFactory`  | data objects of your own classes        |
| `AbstractUserRoleFactory`    | users and roles                         |

### Fixture files

The asset factories fill an asset with a file from `lib/Test/Fixtures`. The static method `fixture()`
returns its path:

| Factory                | File           |
|------------------------|----------------|
| `AssetArchiveFactory`  | `archive.zip`  |
| `AssetAudioFactory`    | `audio.mp3`    |
| `AssetDocumentFactory` | `document.pdf` |
| `AssetImageFactory`    | `image.jpg`    |
| `AssetTextFactory`     | `text.csv`     |
| `AssetUnknownFactory`  | `unknown.stp`  |
| `AssetVideoFactory`    | `video.mp4`    |

A file with the extension `stp` is an unknown asset to OpenDXP, whatever its content.

## States

A state returns the factory, so states chain. These states belong to a kind of model:

- Every factory: `unsaved()` builds the model without writing it.
- Assets, documents and data objects: `withParent()`, `withProperty()`, `withInheritableProperty()`, `withTags()`,
  `withNote()`, `withScheduledTask()`.
- Documents: `unpublished()`, `withLocale()`, `withTranslationOf()`, `withNavigationName()`.
- Pages, snippets and emails: `withController()`, `withContentMainDocument()`, `withEditables()`,
  `withBricks()`.
- Data objects: `unpublished()`, `withLocalizedValues()`, `withFieldcollection()`, `withObjectbrick()`,
  `withLocalizedObjectbrick()`, `withClassificationValues()`, `withLocalizedClassificationValues()`.
- Users and roles: `withPermissions()`, `withAssetWorkspace()`, `withDocumentWorkspace()`,
  `withObjectWorkspace()`.

These states belong to one factory:

- `AssetImageFactory`: `withMetadata()`.
- `AssetVideoFactory`: `convertedTo()`.
- `CustomReportFactory`: `withSqlDataSource()`.
- `DocTypeFactory`: `withController()`.
- `DocumentHardlinkFactory`: `withSource()`.
- `DocumentLinkFactory`: `withTarget()`.
- `EmailLogFactory`: `forDocument()`, `sentAt()`.
- `NotificationFactory`: `forRecipient()`, `withLinkedElement()`.
- `RedirectFactory`: `forDomain()`, `matching()`, `forSite()`, `toSite()`, `toDocument()`,
  `withStatusCode()`, `withPriority()`, `passingThroughPath()`, `passingThroughParameters()`,
  `protected()`, `inactive()`, `started()`, `scheduled()`, `expiring()`, `expired()`.
- `SiteFactory`: `withRoot()`, `withDomains()`, `withErrorDocument()`, `withLocalizedErrorDocuments()`,
  `withCustomSettings()`.
- `StaticRouteFactory`: `withController()`, `withPattern()`.
- `TagFactory`: `withParent()`, `assignedTo()`.
- `TestArticleFactory`: `withLocalizedSlug()`.
- `TestCategoryFactory`: `marked()`.
- `TestGuideFactory`: `withSections()`.
- `ThumbnailConfigFactory`: `scalingByWidth()`, `enlargingToWidth()`, `covering()`, `rotating()`.
- `TranslationFactory`: `withTranslations()`, `inAdminDomain()`.
- `UserFactory`: `admin()`, `withRoles()`, `withPassword()`, `withImage()`.
- `VideoThumbnailConfigFactory`: `scalingByWidth()`.
- `WebsiteSettingFactory`: `forSite()`, `inLanguage()`.

## Expectations

| Expectation                     | Registered by | Checks                                                                |
|---------------------------------|---------------|-----------------------------------------------------------------------|
| `toCarryField()`                | `Fields`      | A data object carries the value in the field.                         |
| `toCarryLocalizedField()`       | `Fields`      | A data object carries the value in one language of a localized field. |
| `toRedirectTo()`                | `Redirects`   | A response redirects to the location.                                 |
| `toBeAnsweredBy()`              | `Redirects`   | A redirect answered the request.                                      |
| `toBeAnsweredWithoutRedirect()` | `Redirects`   | No redirect answered the request.                                     |

## Installers

An installer creates a definition from a JSON file, or updates the definition if it exists:

```php
use OpenDxp\Test\ClassDefinitions;
use OpenDxp\Test\ClassificationStores;
use OpenDxp\Test\Fieldcollections;
use OpenDxp\Test\ObjectBricks;

ClassificationStores::install('PostFacts', $file);
Fieldcollections::install('PostLink', $file);
ClassDefinitions::install('Post', $file);
ObjectBricks::install('PostRating', $file);
```

You export a class, a field collection or an object brick from its editor. A classification store
has a file format of its own. The file describes the store, its groups and the keys of each
group. The type of a key is the name of a field type:

```json
{
    "description": "The store a post keeps its facts in.",
    "groups": {
        "facts": {
            "readingTime": {
                "type": "numeric",
                "description": "Minutes it takes to read the post."
            }
        }
    }
}
```

The test foundation installs the definitions in `tests/Fixtures` with these installers, as
[Data object classes](https://github.com/open-dxp/test-foundation#data-object-classes) describes.

## Helpers

| Helper                                        | What it does                                                                               |
|-----------------------------------------------|--------------------------------------------------------------------------------------------|
| `Elements::refresh($element)`                 | Clears the runtime cache and loads the element from the database again.                    |
| `Settings::override($settings)`               | Replaces system settings until the test ends.                                              |
| `Document\Brick`                              | The interface of a brick. `id()` names the areabrick, `editables()` returns its editables. |
| `Document\Areablocks::filledWith($name, ...)` | Returns the editables of an areablock that holds the given bricks.                         |
| `Document\Areablocks::addTo($document, $name, ...)` | Fills an areablock of a saved document and replaces what it held, for bricks that point at documents created after it. |
| `Serialization\UntrustedObject`               | No scope allows this class. `isUnserialized()` returns whether an instance was unserialized. Call `clear()` after each test. |

## Workflows

The service `OpenDxp\Test\Workflows` applies a transition of any workflow in the workflow registry. This covers the
workflows of OpenDXP elements and the Symfony workflows of bundles, such as the state machines of an order:

```php
use OpenDxp\Test\Workflows;

$workflows->apply($page, 'review', 'submit');
$workflows->can($page, 'review', 'publish');
```

A story gets the service through its constructor. A test reaches it through the container of the test case:

```php
use OpenDxp\TestFoundation\Container;

Container::get(Workflows::class)->apply($order, 'opendxp_ecommerce_order', 'create');
```

`apply()` changes the marking of the subject. A marking store that keeps the place in a field of the subject leaves the
saving to the test.

## Deprecated

| Class                         | Use instead                              |
|-------------------------------|------------------------------------------|
| `OpenDxp\Test\KernelTestCase` | `OpenDxp\TestFoundation\TestCase`        |
| `OpenDxp\Test\WebTestCase`    | `OpenDxp\TestFoundation\BrowserTestCase` |

Both are removed in OpenDXP 2.0.
