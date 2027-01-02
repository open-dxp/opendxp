# Changelog

## 1.6.0
- [BUGFIX] Email address fields support quoted names such as `"Doe, John" <john@example.org>`
- [BUGFIX] Disabling the maintenance mode and clearing the Symfony cache work in maintenance mode
- [BUGFIX] Lazy blocks in localized fields load without error
- [BUGFIX] Hardening: Version previews, the quick search and the object merger escape field values, option labels and field titles of data objects instead of printing them as markup. WYSIWYG texts and calculated values of the type `html` keep their markup
- [BUGFIX] Hardening: `StructuredTable::getHtmlTable()` escapes its labels and cells instead of returning them as markup
- [ENHANCEMENT] `Tag::setTagsForElement()` and `Tag::batchAssignTagsToElement()` dispatch the tag events for every assignment that changes. Deleting an asset dispatches the remove events of its tags after the asset is deleted
- [BUGFIX] A deadlock while saving an element inside a transaction of the project reaches the project. So do a lock wait timeout without `use_savepoints` and a missing language table of a data object. The save repeated its write before, and the project only saw its own commit fail
- [BUGFIX] A deadlock while saving or deleting an element in a nested transaction with `use_savepoints` throws the deadlock and restores the transaction level. Later transactions of the process ran inside the lost transaction before
- [BUGFIX] An `Error` in a listener while saving or deleting an element closes its transaction. The transaction stayed open before
- [BUGFIX] Notifications and job runs throw the original error when their transaction fails. A failed rollback replaced it before
- [BUGFIX] Sanity checks after deleting an element no longer overwrite changes saved in the meantime
- [BUGFIX] Saving an element no longer fails once after a dropped database connection
- [NEW FEATURE] [MIGRATION] Domain redirects can include the subdomains of their host
- [ENHANCEMENT] The redirect grid shows refused values at their field and warnings at the source. The redirect editor explains the type, the source site and priority 99
- [ENHANCEMENT] Adding a redirect opens the redirect editor with all its fields
- [BUGFIX] Redirects refuse a path source without a leading slash, which never matched a request
- [BUGFIX] A protected redirect wins over a domain redirect that is not protected
- [BUGFIX] Importing an older CSV export keeps the values of an existing redirect in the columns the file lacks
- [NEW FEATURE] `opendxp:user:reset-2fa` resets the two-factor authentication of a user. See [Two Factor Authentication](doc/18_Tools_and_Features/40_Two_Factor_Authentication.md)
- [BUGFIX] The maintenance tasks for low quality image previews and full-text index optimization run once in 48 hours and once a week. A messenger consumer ran them on every maintenance run before
- [BUGFIX] Moving a top-level tag keeps valid paths for its child tags. Filters with child tags missed elements before
- [BUGFIX] Tags can no longer be moved below themselves or their child tags. The request ran into the memory or time limit before
- [ENHANCEMENT] Object bricks, field collections and many-to-many relations without metadata load with fewer database queries
- [NEW FEATURE] The installer offers the bundles listed in `extra.opendxp.bundles` of installed `opendxp-bundle` packages, see [Advanced Installation Topics](doc/01_Getting_Started/02_Advanced_Installation_Topics/README.md#installing-bundles)
- [NEW FEATURE] `--with-installable-bundles` and `--with-composer-bundles` install all bundles of their list
- [NEW FEATURE] Subscribers of `BundleSetupEvent` can read, recommend, hide and look up composer bundles
- [ENHANCEMENT] The installer preselects the bundles that `config/bundles.php` registers
- [BUGFIX] The installer reads `OPENDXP_INSTALL_INSTALL_BUNDLES`
- [BUGFIX] The installer warns about unknown bundles in `--install-bundles`
- [BUGFIX] `opendxp:bundle:install` warns about a bundle without an installer
- [ENHANCEMENT] Saving data objects needs fewer database queries
- [BUGFIX] Object, asset and document listings ignore `setOrder()` without `setOrderKey()`
- [BUGFIX] Installing on MySQL always marks the core migrations as executed
- [BUGFIX] Addresses on the email blocklist no longer receive emails
- [ENHANCEMENT] `Mail::wasBlocked()` and `Mail::isOnBlocklist()` query the email blocklist. See [OpenDXP Mail](doc/19_Development_Tools_and_Details/25_Email_Framework/01_OpenDxp_Mail.md)
- [BUGFIX] Saving a new data object fails with a validation error if another object has its unique localized value
- [BUGFIX] The email log keeps the text of emails sent without HTML
- [BUGFIX] Listings and filters find an object and its children by an object brick that moved to another field
- [BUGFIX] Textarea editables without a value no longer throw an error
- [ENHANCEMENT] Saving a class, object brick or field collection needs fewer database statements
- [BUGFIX] Indexed class fields can become text fields on MySQL
- [BUGFIX] Changes to classes, field collections, object bricks and select options apply right after saving
- [BUGFIX] Documents and data objects can no longer be moved below their own children or a deleted parent
- [BUGFIX] Class fields can become text fields when their composite index is removed at the same time
- [BUGFIX] Deleted classes, object bricks and field collections can be created again in the same process
- [BUGFIX] Classes, field collections and custom layouts load with their latest changes in the same process
- [BUGFIX] Asset folders with files can be moved and renamed on object storages such as S3
- [BUGFIX] Moved assets keep their thumbnails on object storages such as S3
- [BUGFIX] Asset folders can no longer be moved into their own subfolders
- [BUGFIX] Assets keep their files when saving fails after a move
- [BUGFIX] Moved documents and data objects stay in their folder when an older version or open draft is published
- [BUGFIX] Elements keep their lock and sort order when an older version or open draft is published

## 1.5.10
- [BUGFIX] An exception at the end of a request, such as a failing cache write, is logged and no longer printed. In debug mode its output was appended to a response that was already sent
- [BUGFIX] Deleting a class removes the class from its object bricks. The bricks kept the deleted class before
- [BUGFIX] Deleting a class or running `opendxp:locale:delete-unused-tables` no longer drops tables of another class. Deleting the class `ACC` dropped tables of the class `ACC_de` before
- [BUGFIX] Links to data objects of a class without link generator no longer fail
- [BUGFIX] Relation filters (`getBy<Field>`, `filterBy<Field>`) on classes without inheritance look up the relation table without a `UNION`, so MySQL uses a semi-join instead of checking every object of the class. A lookup on 1.2 million objects took up to 40 seconds before
- [BUGFIX] Renaming a class renames it in the object bricks that name it, also when only the case changes. The bricks kept the old name before and could no longer be saved
- [BUGFIX] Select options that a select field in a block or an encrypted field uses can no longer be deleted. Deleting them broke the object editor of the class before
- [BUGFIX] Select options whose enum cannot be built are no longer stored. They broke `opendxp:deployment:classes-rebuild` before
- [BUGFIX] Thumbnails of SVGs and other vector graphics without a resolution have the size of their configuration. They kept the size of the graphic before, and a cover crop of a small graphic ended as a 1x1 image
- [BUGFIX] Versions and drafts store new passwords encrypted
- [ENHANCEMENT] `Mail::addSensitiveValues()` hides tokens and codes in the email log. See [OpenDXP Mail](doc/19_Development_Tools_and_Details/25_Email_Framework/01_OpenDxp_Mail.md)
- [SECURITY] [OPENDXP-SA-2026-081] SQL sources of custom reports run a single SELECT and no longer read or write files on the database server
- [SECURITY] [OPENDXP-SA-2026-083] The Xliff export skips elements the user may not view. The Xliff import skips elements the user may not save, and imports into a new version of a published element the user may not publish

## 1.5.9
- [BUGFIX] Object editor, version comparison and grid export no longer expose password hashes
- [BUGFIX] [FOLLOW-UP] Password fields in blocks and classification stores store a hash
  1. Save objects with passwords in blocks or classification stores with `DataObject::disableDirtyDetection()`.
- [BUGFIX] Workflow permissions of higher priority workflows override those of lower ones
- [BUGFIX] Scheduled tasks publish only versions of their own element and no longer run for deleted users
- [BUGFIX] Restoring from the recycle bin checks the publish permission before it writes anything
- [BUGFIX] Ghostscript reads PDFs with parentheses in their filename and runs in SAFER mode
- [BUGFIX] WebDAV refuses inactive users
- [BUGFIX] WebDAV opens only assets with list permission
- [BUGFIX] WebDAV locks need publish permission
- [BUGFIX] WebDAV moves into another folder need settings permission on the asset and create permission on the folder
- [SECURITY] [OPENDXP-SA-2026-076] Glossary replaces terms only in text and renders no link for a URL that runs a script
- [SECURITY] [OPENDXP-SA-2026-077] Preview and editmode parameters show pages of other sites only to logged-in backend users
- [SECURITY] [OPENDXP-SA-2026-077] Backend sessions waiting for the second factor no longer count as logged in
- [SECURITY] [OPENDXP-SA-2026-077] The `v` parameter shows only public versions of the requested page
- [SECURITY] [FOLLOW-UP] [OPENDXP-SA-2026-078] Static pages are stored only for plain requests without query or session. The static page router serves no page of another site
  1. Only if your project uses the static page generator: run `bin/console opendxp:documents:generate-static-pages` to replace the pages stored before.
- [SECURITY] [OPENDXP-SA-2026-079] Paths behind `/app.php` redirect only to the same host
- [BUGFIX] Previews of unpublished pages need the view permission. Version previews need the versions permission and a version of the same page
- [BUGFIX] Installations without sites no longer load the site list on every request
- [BUGFIX] Select, number, multiselect and table editables escape their values in the frontend. Video editables accept only plain YouTube and Dailymotion IDs
- [BUGFIX] Wysiwyg editables and fields remove scripts from text that comes from the editor, also for drafts
- [BUGFIX] Link documents and navigation pages render no script URL. Navigation properties of link documents are escaped
- [BUGFIX] Thumbnail URLs only accept the extensions of allowed thumbnail formats
- [BUGFIX] Thumbnail background images and masks are only read from the web root and the project root
- [BUGFIX] Class, object brick and select options definitions write only plain names, types and texts into generated code and SQL
- [BUGFIX] Saving an object brick no longer deletes files outside its class folder
- [BUGFIX] [FOLLOW-UP] Pages, snippets, renderlets, static routes and object slugs run only registered controllers
  1. Only if one of these uses a controller that neither extends `AbstractController` nor is a service tagged `controller.service_arguments`: add `#[AsController]` to the class.
- [BUGFIX] Navigation page types must extend `Page`, and select field options need a data object class. Other classes are no longer constructed
- [BUGFIX] Pasting the contents of an object into another one replaces its relations instead of adding to them, and both objects keep their own scheduled tasks. The tasks of the source moved to the target before
- [BUGFIX] Pasting the contents of an object into another one keeps the published state, the position, the type, the sort of the children, the owner, the creation date and the lock of the target. A published target went offline when the source was unpublished before
- [BUGFIX] Static route links work while the router loads its routes. They failed with "Not supported name" for the rest of the process before
- [BUGFIX] A moved element keeps its own properties over inherited ones of the same name, and a moved document no longer rewrites the properties of assets and objects under the same path. Pages below a moved site root find their site without a cache clear
- [BUGFIX] Moving an element changes only the path prefix of its children
- [BUGFIX] Changes saved to a video during conversion are no longer lost
- [BUGFIX] A video moved during conversion finds its converted files. The conversion wrote them to the old folder before
- [DEPRECATION] [FOLLOW-UP] Unserializing classes outside `opendxp.serialization` in blocks, editables and asset custom settings is deprecated. 2.0 rejects them
  1. Search the log for `opendxp.serialization` deprecations.
  2. Element classes, `Localizedfield`, `Property` and `ElementDescriptor` in scope `block` or `editable` come from old hotspot markers. Save the object or document again instead of allowing them.
  3. Add every other reported class to `allowed_classes` of the reported scope.
- [ENHANCEMENT] [OPT-IN] `opendxp.serialization.strict` rejects classes not allowed in `opendxp.serialization` with an exception
  1. Resolve the `opendxp.serialization` deprecations.
  2. Set `opendxp.serialization.strict: true`.
- [DEPRECATION] Calling `Serialize::unserialize()` without the `allowed_classes` option is deprecated. 2.0 allows no classes by default
- [ENHANCEMENT] Test API adds `UntrustedObject`. No scope allows this class. See [Test API](doc/19_Development_Tools_and_Details/29_Testing/07_Test_API.md)
- [BUGFIX] Sites, field types and classification store values unserialize only their own classes
- [BUGFIX] Hotspot markers hold their element as ID
- [BUGFIX] Elements in markers of image editables count as dependencies and add their cache tags
- [BUGFIX] WebDAV restores deleted assets only from its own delete log
- [BUGFIX] A workflow without `label` and a transition without `options` work. They failed with an error before
- [BUGFIX] `opendxp_url()` keeps an `object` value from the query string, such as a class name or a list, as a plain parameter of the link. It failed with an error before
- [CHORE] OpenDXP supports MariaDB 10.11 and newer, MySQL 8.0 and newer and Percona Server 8.0 and newer. `extra.opendxp.database` in `composer.json` declares the versions

## 1.5.8
- [SECURITY] [FOLLOW-UP] [OPENDXP-SA-2026-060] Mails fetch remote stylesheets from public hosts only
  1. Only if your project sends mails through a proxy with a private address and links remote stylesheets in them: load these stylesheets from a local path.
- [BUGFIX] Copied objects and blocks from cache keep date range as CarbonPeriod
- [BUGFIX] Numeric and quantity value fields reject decimal scale larger than precision with their own message. They named the range of the scale before

## 1.5.7
- [BUGFIX] A kernel booted after another one in the same process reads its own system settings and languages. It read those of the first kernel before
- [BUGFIX] Alt+R opens redirects. The SeoBundle registers the key binding. It failed with an error before
- [BUGFIX] A Vimeo video whose id is a number renders without a deprecation
- [BUGFIX] Grid filter on checkbox keys of classification stores
- [BUGFIX] Xliff import writes translations into elements again. It skipped every element since 1.2.0
- [BUGFIX] Xliff import and export reject file ids with path characters. Import sets only localized fields of objects and title, description and key of pages
- [DEPRECATION] `OpenDxp\Security\User\User::eraseCredentials()` is deprecated and will be removed in 2.0
- [BUGFIX] Object dependencies of a user include objects that name the user in only one of several user fields
- [ENHANCEMENT] Users and roles declare `hasChildren()`. The Symfony property accessor and PHPStan see it
- [BUGFIX] Grid filters on input, select, multiselect and color fields match `_` and `%` literally
- [BUGFIX] A data object folder in a many-to-many relation inside a block opens as a folder. It failed with `element_not_found` before
- [ENHANCEMENT] The test API fills an areablock of a saved document, for bricks that point at pages created after it. See [Test API](doc/19_Development_Tools_and_Details/29_Testing/07_Test_API.md)
- [BUGFIX] The HTTP error log shows the path of an error as text
- [ENHANCEMENT] The test API creates every kind of data OpenDXP stores and applies workflow transitions. See [Test API](doc/19_Development_Tools_and_Details/29_Testing/07_Test_API.md)

## 1.5.6
- [BUGFIX] A translation that is missing in a language falls back to the fallback language on the first call. It returned the key until the next request before
- [BUGFIX] The first request after a cache clear shows the translations of the database. It showed some of their keys before
- [BUGFIX] Deleting a site removes its content from every site declaration, also from the disabled ones. It stayed in the settings store before
- [BUGFIX] The slug of a data object resolves to its route without a request on the stack, such as in a worker or on the command line
- [ENHANCEMENT] `OpenDxp\Routing\DynamicRouteProvider` is public API

## 1.5.5
- [SECURITY] The TinymceBundle ships TinyMCE 8.10.1 instead of 6.8.4, which has known vulnerabilities (CVE-2026-47759, CVE-2026-47760, CVE-2026-47761, CVE-2026-47762). A project with its own TinyMCE plugins or options checks them against the [TinyMCE migration guide](https://www.tiny.cloud/docs/tinymce/latest/migration-from-6x-to-8x/)
- [SECURITY] [OPENDXP-SA-2026-032] A mail renders its params only once. Sending no longer runs a param value as a template in the text part, the logged subject or a second send
- [ENHANCEMENT] An admin user who is deactivated or changes the password is logged out of every other session. A deleted user is logged out instead of causing an error
- [ENHANCEMENT] [OPT-IN] A thumbnail configuration can render the pages of a PDF inside their CropBox, the visible page area, instead of their MediaBox, see [Document Thumbnails](doc/04_Assets/03_Working_with_Thumbnails/05_Document_Thumbnails.md#render-only-the-visible-page-area-cropbox)
  1. Only if the PDF thumbnails of your project should leave out the margins, bleed or crop marks around the CropBox: add `useCropBox: true` to their thumbnail configuration.

## 1.5.4
- [SECURITY] [OPENDXP-SA-2026-024] A configuration that is stored as a file is only written into its own directory
- [SECURITY] [OPENDXP-SA-2026-025] A link escapes its URL and its attributes, and renders nothing for a URL that runs a script. The free attributes of an object link drop every event handler
- [SECURITY] [FOLLOW-UP] [OPENDXP-SA-2026-026] An embed renders only a single web URL and only the HTML of its provider. A URL without a provider is shown as text
  1. Run `bin/console opendxp:cache:clear`.
- [BUGFIX] A YouTube video in the video editable also plays when the page sends a strict `Referrer-Policy`, such as `same-origin`
- [BUGFIX] The diff data of localized fields, used by the object merger, handles a language that holds only some of the fields, such as a new object with only its title set
- [BUGFIX] A WYSIWYG field keeps the alignment of a heading and the size of an image after saving
- [BUGFIX] The link editable renders only the attributes of the template and of the link dialog, no longer its internal data such as `path` or `linktype`
- [BUGFIX] An object link without a URL renders nothing instead of an empty `<a>` tag
- [CHORE] Check code and commits for security issues

## 1.5.3
- [NEW FEATURE] `OpenDxp\Test` ships the classes `TestArticle`, `TestCategory`, `TestGuide` and `TestProduct` with their factories, the brick `TestDimensions`, the field collection `TestFeature` and the store `TestSpecifications`, see [Test API](doc/19_Development_Tools_and_Details/29_Testing/07_Test_API.md#definitions-for-tests)
- [BUGFIX] A block item with an unknown original index throws instead of taking the data of another item
- [BUGFIX] A missing translation that is created on lookup is stored with empty texts and no longer with its key. Only a lookup that asks for the key gets it back as text

## 1.5.2
- [BUGFIX] In debug mode, the admin session is no longer lost when a deprecation occurs while its token is unserialized
- [BUGFIX] A stored slug of a language that the requested site does not offer returns 404
- [BUGFIX] An unset field of a new object is stored as null when the field has no default value
- [BUGFIX] `Input::setDefaultValue()` accepts null

## 1.5.1
- [SECURITY] [OPENDXP-SA-2026-008] A field collection or an object brick loads its definition only for a valid key
- [ENHANCEMENT] `UrlSlugEvents::AVAILABLE_SITES` narrows the sites of a slug field for each language, or takes a language out of the field
- [ENHANCEMENT] "Fill an empty slug" also fills the empty slug of a site, with the prefix of that site. A site whose prefix differs from the prefix of the fallback slug gets a slug of its own
- [BUGFIX] The object editor opens when a slug generator throws an exception, and shows its message at the slug field
- [BUGFIX] A listener that throws an exception no longer stops later dispatches of the same event
- [BUGFIX] A worker finds a website setting or a static route by its name after another process deleted and created it again
- [BUGFIX] Hide empty job run menu in sidebar

## 1.5.0
- [SECURITY] [OPENDXP-SA-2026-004] The drill-down filter of a custom report reads its field only as the name of a column
- [SECURITY] [OPENDXP-SA-2026-006] Mail placeholders and dynamic layout texts no longer read the file of an asset or a password
- [ENHANCEMENT] A data object listing reads the field name of a field collection only as a value
- [SECURITY] [OPENDXP-SA-2026-005] The deprecated `NotificationServiceFilterParser` filters only by title and date
- [BUGFIX] The "Edit Site" dialog opens for a site with an empty entry in its domains [#265](https://github.com/open-dxp/opendxp/issues/265)
- [SECURITY] [OPENDXP-SA-2026-007] The simple backend search opens a workspace only for its own path and the paths below it. A workspace on `/shop` does not open `/shopping`, and a workspace on `/shop_de` does not open `/shopXde` [#261](https://github.com/open-dxp/opendxp/pull/261)
- [NEW FEATURE] `GeneralHostProviderInterface::CONTEXT_SOURCE` names the `source` key of the general host context, which holds the request. See [Domain and Host Handling](doc/02_MVC/04_Routing_and_URLs/06_Domain_and_Host_Handling.md)
- [NEW FEATURE] `TrustedHosts` knows the general domain, the site domains and `opendxp.security.trusted_hosts`. `opendxp.security.enforce_trusted_hosts: true` answers every request to another host with 400. See [Domain and Host Handling](doc/02_MVC/04_Routing_and_URLs/06_Domain_and_Host_Handling.md#trusted-hosts) [#234](https://github.com/open-dxp/opendxp/pull/234)
- [NEW FEATURE] [HIGHLIGHT] [OPT-IN] Site declarations serve robots.txt, security.txt, ads.txt, app-ads.txt and llms.txt per site. Only robots.txt is enabled after the update. See [Site Declarations](doc/18_Tools_and_Features/38_Site_Declarations.md) [#84](https://github.com/open-dxp/opendxp/issues/84)
  > Serve robots.txt, security.txt, ads.txt, app-ads.txt and llms.txt for each site, straight from OpenDXP. Only robots.txt is enabled by default. The others are opt-in.
  1. Enable a site declaration under `opendxp_seo.site_declarations`, for example `security_txt: true`.
- [CHORE] robots.txt needs the SeoBundle. A project without it answers `/robots.txt` with 404.
- [CHORE] Remove the internal `PublicServicesController::robotsTxtAction()`, `OpenDxp\Bundle\SeoBundle\Config` and the admin routes `opendxp_bundle_seo_settings_robotstxtget` and `opendxp_bundle_seo_settings_robotstxtput`.
- [CHORE] [FOLLOW-UP] The full page cache keeps old entries of `/robots.txt` after the update
  1. Run `bin/console opendxp:cache:clear --tags=output,output_lifetime`.
- [DEPRECATION] The permission `robots.txt`. It stays until 2.0 because of BC reasons. Use `site_declarations` instead. A migration grants it to every user and role with `robots.txt`.
- [NEW FEATURE] The redirects, the custom reports and the application log use the unified grid export of the admin bundle.
- [CHORE] Remove the old export routes of the redirects and the custom reports.
- [CHORE] Remove `OpenDxp\Bundle\SeoBundle\Redirect\Csv::createExportWriter()`.
- [CHORE] Require `open-dxp/admin-bundle` ^1.5
- [NEW FEATURE] The test API adds `CustomReportFactory`.
- [NEW FEATURE] The test API adds `EmailLogFactory` and `AssetImageFactory::withMetadata()`.
- [CHORE] Remove `chrome-php/chrome` and `behat/gherkin` from `require-dev`.
- [CHORE] Replace Codeception with Pest and `open-dxp/test-foundation`. See [Testing](doc/19_Development_Tools_and_Details/29_Testing/README.md).
- [DEPRECATION] Every class under `OpenDxp\Tests\Support`. They stay until 2.0 because of BC reasons. Use `open-dxp/test-foundation` and the factories in `OpenDxp\Test\Factory` instead.
- [DEPRECATION] `OpenDxp\Test\KernelTestCase` and `OpenDxp\Test\WebTestCase`. They stay until 2.0 because of BC reasons. Use `OpenDxp\TestFoundation\TestCase` instead of `KernelTestCase` and `OpenDxp\TestFoundation\BrowserTestCase` instead of `WebTestCase`.
- [ENHANCEMENT] Allow `symfony/process` 8.
- [BUGFIX] Moving a page with a pretty URL no longer creates a redirect for its former path in the document tree. Visitors reach the page under its pretty URL, which stays the same [#194](https://github.com/open-dxp/opendxp/issues/194)
- [ENHANCEMENT] Redirects no longer cost a database query on every request. A URL looks up its redirect only when no document or route answers it, or when a redirect with priority 99 exists [#151](https://github.com/open-dxp/opendxp/issues/151)
- [NEW FEATURE] Count how often each redirect answers a request, and when it did last. Switch it off with `opendxp_seo.redirects.count_hits: false` [#151](https://github.com/open-dxp/opendxp/issues/151)
- [NEW FEATURE] Domain redirects send every request to a host somewhere else, optionally with the path of the request. They run before the redirect to the main domain [#151](https://github.com/open-dxp/opendxp/issues/151)
- [NEW FEATURE] Redirects can be valid from a date, in addition to the expiry [#151](https://github.com/open-dxp/opendxp/issues/151)
- [NEW FEATURE] Protected redirects are visible only to users with the new permission `redirects_protected`. They win over every redirect that is not protected, and nobody without the permission can take over their source [#151](https://github.com/open-dxp/opendxp/issues/151)
- [ENHANCEMENT] The redirect editor refuses invalid regular expressions, redirects to their own source, domain redirects that would stay on their domain and an expiry before the start. It warns about duplicate sources and chains. It saves only the fields an editor may set, and a field left empty keeps its current value. The CSV import applies the same checks and skips the rows that fail them [#151](https://github.com/open-dxp/opendxp/issues/151)
- [ENHANCEMENT] `410 Gone` is one of the default redirect status codes [#151](https://github.com/open-dxp/opendxp/issues/151)
- [NEW FEATURE] [HIGHLIGHT] The redirect editor shows the hits of each redirect, edits all fields of a redirect in a window, narrows the grid to a view like "no hit for 90 days" and changes the redirects selected by their checkbox at once [#151](https://github.com/open-dxp/opendxp/issues/151)
  > See how often each redirect is hit and filter the grid by views such as "no hits in 90 days". Edit a redirect in a dialog, or update all selected redirects at once.
- [NEW FEATURE] Create a redirect from a URL in the HTTP error log [#151](https://github.com/open-dxp/opendxp/issues/151)
- [ENHANCEMENT] The CSV export of redirects adds the columns `validFrom`, `passThroughPath` and `protected`. Older files still import [#151](https://github.com/open-dxp/opendxp/issues/151)
- [NEW FEATURE] [HIGHLIGHT] `OpenDxp\Test` holds the test API for projects and bundles. `OpenDxp\Test\Factory` has Foundry factories for the models of OpenDXP, with base classes for factories of your own. `OpenDxp\Test\Expectation\Fields` registers the Pest expectations `toCarryField()` and `toCarryLocalizedField()`. `OpenDxp\Test\Expectation\Redirects` registers `toRedirectTo()`, `toBeAnsweredBy()` and `toBeAnsweredWithoutRedirect()`. `ClassDefinitions`, `Fieldcollections`, `ObjectBricks` and `ClassificationStores` install definitions from JSON files. `Settings::override()` changes the system configuration for one test. `OpenDxp\Test\Document\Brick` describes one instance of an areabrick, and the page, snippet and email factories place bricks with `withBricks()`. `OpenDxp\Test\Document\Areablocks::filledWith()` fills an areablock inside a brick. See [Testing](doc/19_Development_Tools_and_Details/29_Testing/README.md).
  > Test your projects and bundles with the OpenDXP test API: Foundry factories for every model, Pest expectations for fields and redirects, and areabricks filled in a single call.
- [ENHANCEMENT] The HTTP error log and the redirect hits are written after the response has been sent. Repeated errors of one URI are counted in a single row, also under concurrent requests. A URL that a redirect answers is no longer logged [#151](https://github.com/open-dxp/opendxp/issues/151)
- [NEW FEATURE] [HIGHLIGHT] A URL slug field takes a slug generator. It builds the prefix in front of the slug, formats what an editor types and fills an empty slug. Duplicate slugs can be extended with `-1`, `-2` [#159](https://github.com/open-dxp/opendxp/issues/159)
  > URL slug fields now support slug generators. A service of your own sets the prefix, formats what editors type and  fills in empty slugs. Duplicate slugs optionally get a `-1` or `-2` suffix.
- [BUGFIX] Saving a class checks the fields inside localized fields.
- [BUGFIX] Moving a page or a hardlink without a backend user, for example in a command, no longer fails in the redirect listener.
- [BUGFIX] A long-running process, such as a Messenger worker, caches items with a tag again after an earlier request cleared that tag. Before, `CoreCacheHandler::reset()` kept the cleared tags, and the process refused to cache them until it restarted.
- [BUGFIX] The `Cache` facade uses the cache handler of the current kernel. After a kernel reboot in the same process, it kept talking to the handler of the old kernel.
- [CHORE] The console no longer calls the deprecated `Application::add()` of Symfony 7.4.
- [BUGFIX] Removing the focal point of an image clears its thumbnails.
- [BUGFIX] A cover thumbnail respects a focal point on the left edge of an image.
- [CHORE] Require `league/csv` ^9.27
- [NEW FEATURE] `SettingsStoreAwareInstaller::updateEntitySchema()` brings the entity tables of a bundle to their mapping. See [Installers](doc/20_Extending_OpenDxp/13_Bundle_Developers_Guide/05_OpenDxp_Bundles/01_Installers.md).
- [NEW FEATURE] `SettingsStoreAwareInstaller::markMigrationsAsExecuted()` and `markMigrationsAsNotExecuted()` mark the migrations of a bundle during install and uninstall. See [Installers](doc/20_Extending_OpenDxp/13_Bundle_Developers_Guide/05_OpenDxp_Bundles/01_Installers.md).
- [DEPRECATION] `SettingsStoreAwareInstaller::getLastMigrationVersionClassName()`. It stays until 2.0 because of BC reasons. Call `markMigrationsAsExecuted()` in `install()` instead.
- [BUGFIX] Deleting an element removes the dependencies on it [#116](https://github.com/open-dxp/opendxp/issues/116)
- [BUGFIX] The dependency views list existing elements only [#116](https://github.com/open-dxp/opendxp/issues/116)
- [BUGFIX] Filtering "Required By" by path finds elements of every type [#116](https://github.com/open-dxp/opendxp/issues/116)
- [SECURITY] [FOLLOW-UP] [OPENDXP-SA-2026-006] Mail placeholders and dynamic layout texts may only read objects
  1. Only if a placeholder or a layout text of your project reads anything else: allow it with `readable_classes` and `methods` in `opendxp.templating_engine.twig.sandbox_security_policy`.
  2. Only if a placeholder or a layout text of your project calls a function that is not listed in [Sandbox Restrictions](doc/19_Development_Tools_and_Details/25_Email_Framework/README.md#sandbox-restrictions): allow it with `functions` in the same policy.
- [SECURITY] [OPENDXP-SA-2026-006] Mail placeholders and dynamic layout texts can no longer call `opendxp_dump`.
- [CHORE] Require `twig/twig` ^3.29
- [BUGFIX] A mail placeholder that breaks the sandbox policy names what is not allowed.
- [BUGFIX] Saving a classification store key checks its definition. A key whose definition names an invalid field is not saved.
- [BUGFIX] Saving a classification store key writes the name of the key into its definition, so the key name follows the rule for field names too.
- [BUGFIX] A messenger worker sends the HTTP cache invalidations after each message, so a page that a scheduled task publishes reaches the proxy right away.
- [BUGFIX] A Twig placeholder in a link of the WYSIWYG editor keeps its spaces, for example `mailto:{{ email }}`. A link that already holds `{{%20email%20}}` is repaired the next time its editor is saved.
- [CHORE] Remove the Studio flag of notifications. `OpenDxp\Model\Notification::isStudio()` and `setIsStudio()` are gone.
- [NEW FEATURE] The Generic Execution Engine tracks the background work of a project as job runs. See [Track Background Work](doc/19_Development_Tools_and_Details/08_Generic_Execution_Engine/01_Jobs_and_Jobruns/03_Track_Background_Work.md).
- [NEW FEATURE] A job run hands over a result with files. An execution context with `disposable: true` deletes its job runs once their result is picked up. See [Configuration](doc/19_Development_Tools_and_Details/08_Generic_Execution_Engine/02_Configuration/02_Configuration.md).
- [NEW FEATURE] The maintenance deletes ended job runs after `delete_job_runs_older_than` and fails silent job runs after `fail_inactive_job_runs_after`. Both are off by default.
- [ENHANCEMENT] `stop_on_first_error` fails only the job run with the error. It no longer stops every Messenger worker.
- [NEW FEATURE] [HIGHLIGHT] The admin lists job runs under "Extras" > "Background Jobs". Users with the permission see the own job runs, cancel them and download their files.
  > OpenDXP tracks background work as job runs. The admin lists them under "Extras" > "Background Jobs", where users see their own runs, cancel them and download their files.
- [ENHANCEMENT] A step of a job also waits for the messages of its handlers, when they implement `JobRunMessageInterface`.
- [BUGFIX] Parallel workers no longer lose the progress of a job step.
- [BUGFIX] A message that its step condition skips counts once.
- [BUGFIX] `JobExecutionAgentInterface::rerunJobRun()` starts the job in the execution context of the old job run.
- [BUGFIX] A job run without owner no longer breaks `JobRunStateChangedEvent`.
- [BUGFIX] `JobRunErrorLogRepository::getLogsByJobRunId()` returns the logs of the given step.
- [BUGFIX] The engine sends a job message without routing to its own transport. The message no longer runs in the request.
- [DEPRECATION] `JobExecutionAgentInterface::continueJobMessageExecution()`. The engine counts the messages of a job run itself.
- [ENHANCEMENT] Every log entry names the user, the route and the console command. See [Logging](doc/19_Development_Tools_and_Details/07_Logging.md#context-of-a-log-entry) [#232](https://github.com/open-dxp/opendxp/issues/232)
- [ENHANCEMENT] When an element cannot be saved, the error says which element it is and why, for example `Object /products/shoe (ID 123) cannot be saved. Its parent 4711 does not exist.` See [Error Messages](doc/19_Development_Tools_and_Details/12_Error_Messages.md) [#232](https://github.com/open-dxp/opendxp/issues/232)
- [CHORE] [FOLLOW-UP] [MIGRATION] The update marks running job runs of the Generic Execution Engine as failed
  1. Only if your project uses the Generic Execution Engine: wait until no job run is running before you update.
  2. Run the migrations of the Generic Execution Engine after the update. See [Updating OpenDXP](doc/23_Installation_and_Upgrade/07_Updating_OpenDxp/README.md).
- [NEW FEATURE] A data type can split its value into several grid columns with `GridColumnsInterface`. See [Grid Columns](doc/20_Extending_OpenDxp/13_Bundle_Developers_Guide/11_Adding_Object_Datatypes.md#grid-columns) [#253](https://github.com/open-dxp/opendxp/pull/253)
- [BUGFIX] A grid filtered by a column of a classification store counts its objects again [#253](https://github.com/open-dxp/opendxp/pull/253)
- [NEW FEATURE] `OpenDxp\Test\Elements::refresh()` loads an element again in a test. See [Writing Tests](doc/19_Development_Tools_and_Details/29_Testing/03_Writing_Tests.md#refresh-an-element) [#254](https://github.com/open-dxp/opendxp/pull/254)

## 1.4.3
- [BUGFIX] Static routes without their own `_locale` now use the language of the nearest document. Before, they used the default locale, so translations and generated links could be in the wrong language. This became visible with Symfony 7.4.17 [#197](https://github.com/open-dxp/opendxp/issues/197)
- [BUGFIX] An explicit `_locale` of a static route is no longer overwritten by the language of the nearest document [#199](https://github.com/open-dxp/opendxp/pull/199)
- [CHORE] Remove the abandoned `doctrine/annotations` dependency. If your project uses it directly, add it to your own composer.json [#196](https://github.com/open-dxp/opendxp/issues/196)

## 1.4.2
- [SECURITY] [OPENDXP-SA-2026-001] Validate DataObject field names against a strict identifier pattern and quote identifiers when building DDL, closing a SQL injection path via crafted class definition field names.
- [SECURITY] [OPENDXP-SA-2026-001] Anchor the class definition name/ID validation and quote table names built from a class ID, closing a SQL injection path in `Block` field loading.
- [ENHANCEMENT] `Asset\WebDAV\Tree::move()` and `Element\Service::getElementFromSession()` now verify what a deserialized element actually is before using it, instead of trusting it implicitly.
- [ENHANCEMENT] Restrict which classes the admin session token and `TmpStore` may deserialize into. Custom authenticators and objects stored via `TmpStore` may need a config entry after this update, see [Restrict Deserialization Classes](doc/19_Development_Tools_and_Details/10_Security_Authentication/06_Restrict_Deserialization_Classes.md).
- [BUGFIX] [MIGRATION] `JobRun#context` is now mapped as `json` instead of `text`, matching its `array` property type [#182](https://github.com/open-dxp/opendxp/issues/182)
- [BUGFIX] `PermissionService` reads the session on the first permission check instead of in its constructor, which broke requests that had already closed the session

## 1.4.1
- [BUGFIX] Fix NULL writes into NOT NULL columns in classificationstore configs [#179](https://github.com/open-dxp/opendxp/pull/179)
- [BUGFIX] [MIGRATION] Fix application log archive growing with duplicate rows [#185](https://github.com/open-dxp/opendxp/pull/185)
- [BUGFIX] Only resolve pretty URLs for documents that are still pages [#186](https://github.com/open-dxp/opendxp/pull/186)
- [BUGFIX] Fix pretty URL resolving to a document from another site [#187](https://github.com/open-dxp/opendxp/pull/187)
- [BUGFIX] Ignore pretty URLs when checking whether a document path exists [#188](https://github.com/open-dxp/opendxp/pull/188)

## 1.4.0
- [NEW FEATURE] Tag-based http cache invalidation [#153](https://github.com/open-dxp/opendxp/pull/153)
- [NEW FEATURE] Introduce Permission Voters (User / Element) [#171](https://github.com/open-dxp/opendxp/pull/171)
- [ENHANCEMENT] Add indexed relation lookup as opt-in fast path, keep LIKE fallback unchanged [#169](https://github.com/open-dxp/opendxp/pull/169)
- [ENHANCEMENT] Performance: reduce queries and allocations in element loading and caching [@Cruiser13](https://github.com/open-dxp/opendxp/pull/162)
- [BUGFIX] Make thumbnail generation errors in PublicServicesController more actionable by logging additional information [@NiklasBr](https://github.com/open-dxp/opendxp/pull/161)
- [BUGFIX] Nack failed asset preview thumbnail generation instead of silent ack [@Cruiser13](https://github.com/open-dxp/opendxp/pull/163)
- [BUGFIX] Recycle Bin: Avoid rmdir on storage root [#167](https://github.com/open-dxp/opendxp/pull/167)
- [BUGFIX] `ImageThumbnailInterface::getAsset()` and `ImageThumbnailTrait::getAsset()` now declare a nullable return type (`?Asset` instead of `Asset`), matching the already-nullable `$asset` property. A thumbnail built without a backing asset (e.g. from a raw path reference) previously threw a `TypeError` because `getAsset()` returned `null` while promising a non-nullable `Asset`. Note: this widens the return type of a public API method to nullable — callers must now handle a possible `null` return value [@blankse](https://github.com/open-dxp/opendxp/pull/166)
- [BUGFIX] Make invisible fields in field-collections editable [@Simon-Drohsen](https://github.com/open-dxp/opendxp/pull/175)
- [BUGFIX] Restore ReverseObjectRelation `ownerClassId` on definition import [@alexloetscher95](https://github.com/open-dxp/opendxp/pull/177)
- [CHORE] Deprecate NotificationServiceFilterParser class [#164](https://github.com/open-dxp/opendxp/pull/164)

## 1.3.3
- [CHORE] Fix infinite-loop typo and stale routing docblock [#156](https://github.com/open-dxp/opendxp/pull/156)
- [CHORE] Refactor composite index generation, permission checks, and serialization handling [#155](https://github.com/open-dxp/opendxp/pull/155)
- [CHORE] Optimized composite index handling with static callbacks and safer query parameterization
- [CHORE] Improved WebDAV asset permission checks for rename, move, and overwrite actions
- [CHORE] Standardized serialization/unserialization with Serialize utility throughout the codebase
- [CHORE] Introduced InvalidQueryException for safer query validation in custom reports
- [CHORE] Added isAllowedForUser validation for report configuration access
- [CHORE] Enhanced CustomReportController with reusable loadReport and isValidConfigName methods, reducing duplicate logic

## 1.3.2
- [ENHANCEMENT] `UnmanagedTablesSchemaFilter` (formally `IgnoreCoreTablesFilterListener`) is now disabled by default and only activates during `doctrine:schema:update`, `doctrine:schema:validate`, and commands implementing `ExcludesUnmanagedTablesInterface`
- [NEW FEATURE] If `ExcludesUnmanagedTablesInterface` is implemented on any console command that calls `SchemaTool::updateSchema()` directly to prevent unintended DROP TABLE statements for non-ORM tables, see [docs](doc/19_Development_Tools_and_Details/06_Doctrine_Schema_Filter.md)
- [ENHANCEMENT] Add `forceResize` parameter to video scaling methods
- [ENHANCEMENT] Update `Ffmpeg` processing for improved format handling and codec support
- [ENHANCEMENT] Migrate Twig extensions to attributes
- [BUGFIX] Return exact language match before null-language fallback in `Asset::getMetadata()`
- [ENHANCEMENT] Collect Dateformats and centalize them in a single location with documentation

## 1.3.1
- [BUGFIX] Centralize brickPrefix handling in RelationFilterConditionParser [#120](https://github.com/open-dxp/opendxp/pull/120)
- [BUGFIX] Fix translation caching bugs and deprecate unused listing methods [#123](https://github.com/open-dxp/opendxp/pull/123)
- [ENHANCEMENT] PHP 8.5 support added
- [ENHANCEMENT] Remove more deprecated code usages [#112](https://github.com/open-dxp/opendxp/pull/112), [#113](https://github.com/open-dxp/opendxp/pull/113)
- [ENHANCEMENT] Refactor findForbiddenPaths to improve performance, combining user and role queries into a single optimized query [#115](https://github.com/open-dxp/opendxp/pull/115)
- [ENHANCEMENT] Compatibility fix with Symfony UX TwigComponent/LiveComponent
- [ENHANCEMENT] Improve path and key validation with explicit encoding and tests [#128](https://github.com/open-dxp/opendxp/pull/128)
- [ENHANCEMENT] Use Request Context for improved URL handling [#127](https://github.com/open-dxp/opendxp/pull/127)
- [ENHANCEMENT] Remove POEditor support and normalize translation files [#129](https://github.com/open-dxp/opendxp/pull/129)
- [ENHANCEMENT] Fix cross-site document path resolution in hardlink context [#132](https://github.com/open-dxp/opendxp/pull/132)

## 1.3.0
- [BUGFIX] Fix Video Processor when TmpStore is missing
- [ENHANCEMENT] Use try-finally for disable/enable versioning
- [ENHANCEMENT] Refactor SQL queries: enforce parameterized bindings and consistent style
- [ENHANCEMENT] Refactor constants
- [NEW FEATURE] [MIGRATION] Add site custom settings
- [NEW FEATURE] Introduce `GeneralHostResolver` service for centralized domain resolution, see [docs](doc/02_MVC/04_Routing_and_URLs/06_Domain_and_Host_Handling.md)

## 1.2.2
- [BUGFIX] Update upgrade notes and handle migration cleanup in CoreBundle
- [BUGFIX] Update IgnoreCoreTablesFilterListener

## 1.2.1
- [BUGFIX] [MIGRATION] The HTTP error log no longer stores the POST parameters, the cookies and the server variables of a request
- [ENHANCEMENT] DataObject\Listing: Add missing PhpDocs
- [BUGFIX] Snippets will be cached with wrong links
- [BUGFIX] Make translations sortable by dates
- [ENHANCEMENT] `Translator::checkForEmptyTranslation()` - getValidLanguages needs to accept domain parameter
- [ENHANCEMENT] Use preferred tile.openstreetmap.org URL
- [ENHANCEMENT] Add IgnoreCoreTablesFilterListener
- [ENHANCEMENT] Improve Generic Execution Engine Entities & Manager
- [ENHANCEMENT] [ApplicationLogger] standardize quotes and improve code readability in js files
- [ENHANCEMENT] Update FOSJsRoutingBundle routing resource to use PHP configuration
- [ENHANCEMENT] Replace deprecated Doctrine DBAL query introspection methods
- [ENHANCEMENT] Update version references

## 1.2.0
- [ENHANCEMENT] Symfony 7.4 compatibility (bumped minimum required version to `^7.4`)
- [ENHANCEMENT] Code cleanup, performance improvements & modernized code style.
- [DEPRECATION] `lib/helper-functions.php`. Use static helpers from `OpenDxp\Helper\*` instead.
- [ENHANCEMENT] AdminBundle: Various UI refinements like colors, icons and some general styling
- [ENHANCEMENT] AdminBundle: Symfony 7.4 compatibility
- [ENHANCEMENT] AdminBundle: Code cleanup, performance improvements & modernized code style.
- [NEW FEATURE] AdminBundle: Added poster image, title and description for every video type (video overlay)

## 1.1.5
- [CHORE] Remove outdated images from documentation [#30](https://github.com/open-dxp/opendxp/pull/30)
- [CHORE] Remove outdated book reference from documentation [#31](https://github.com/open-dxp/opendxp/pull/31)
- [ENHANCEMENT] Improve error-handling during json class-import [#32](https://github.com/open-dxp/opendxp/pull/32)
- [CHORE] Updated to 11.5.12 [#33](https://github.com/open-dxp/opendxp/pull/33)

## 1.1.4
- [CHORE] Docs: add some further upgrade notes [#27](https://github.com/open-dxp/opendxp/pull/27)
- [BUGFIX] Correct value for `OpenDxp\Version::MAJOR_VERSION` [#28](https://github.com/open-dxp/opendxp/pull/28)
- [ENHANCEMENT] Improve env variable based domain check [#29](https://github.com/open-dxp/opendxp/pull/29)

## 1.1.3
- [ENHANCEMENT] BlockElement: Add SetNullFilter for '_owner' property in DeepCopy configuration to improve performance.

## 1.1.2
- [CHORE] Updated from base 11.5.10 [#24](https://github.com/open-dxp/opendxp/pull/24)

## 1.1.1
- [CHORE] Update branch aliases [#17](https://github.com/open-dxp/opendxp/pull/17)
- [CHORE] Update `admin-ui-classic-bundle` references [#18](https://github.com/open-dxp/opendxp/pull/18)
- [CHORE] Update readme [#22](https://github.com/open-dxp/opendxp/pull/22)
- [CHORE] Updated from base 11.5.9 [#23](https://github.com/open-dxp/opendxp/pull/23)

## 1.1.0
- [CHORE] Added `open-dxp/admin-bundle` as core dependency since this is currently the only backend UI available.
- [CHORE] [FOLLOW-UP] AdminBundle: Renamed `open-dxp/admin-ui-classic-bundle` to `open-dxp/admin-bundle`. The PHP namespace has not changed.
  1. Only if your composer.json requires `open-dxp/admin-ui-classic-bundle`: replace it with `open-dxp/admin-bundle`.
- [CHORE] AdminBundle: Abandoned composer package `open-dxp/admin-ui-classic-bundle`.
- [ENHANCEMENT] SeoBundle: Performance improvements for redirect resolving in `RoutingListener`.

## 1.0.0
- [NEW FEATURE] Initial release
- [CHORE] Phpstan: remove 8.1 support [#1](https://github.com/open-dxp/opendxp/pull/1)
- [CHORE] Fix issue templates, start migration documentation [#2](https://github.com/open-dxp/opendxp/pull/2)
- [CHORE] Adopt latest changes from base [#3](https://github.com/open-dxp/opendxp/pull/3)
- [ENHANCEMENT] PHP 8.4 & Symfony 7.3 [#4](https://github.com/open-dxp/opendxp/pull/4)
- [CHORE] Improve doc, add layout adoptions [#5](https://github.com/open-dxp/opendxp/pull/5)
- [BUGFIX] Fixes [#6](https://github.com/open-dxp/opendxp/pull/6)
- [CHORE] Adjust test matrix [#7](https://github.com/open-dxp/opendxp/pull/7)
- [CHORE] Adjust docs [#8](https://github.com/open-dxp/opendxp/pull/8)
