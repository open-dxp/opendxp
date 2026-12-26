# External System Interaction

Whenever interaction with other systems is required, data objects are the vital components of data exchange. 
OpenDXP data objects can be created, filled and listed programmatically in order to realize batch imports and exports 
with only very few lines of code.

Therefore the recommended way of interacting with external systems is using the PHP API of OpenDXP and create a 
interaction layer with your custom PHP code. This interaction layer can be within a [OpenDXP plugin](../20_Extending_OpenDxp/13_Bundle_Developers_Guide/README.md), a library component,
 a custom web service, a [CLI Command](../19_Development_Tools_and_Details/11_Console_CLI.md) or just a simple CLI script - you have the full flexibility.

To keep things simple, we're using simple CLI scripts in the following example, although we're recommending the use of [CLI Commands](../19_Development_Tools_and_Details/11_Console_CLI.md).

## Import
The following example indicates the creation of a new object of the class `myclass`. 
Put the following script into the file `/bin/example.php` (or any other PHP file).

```php
<?php

namespace App\Command;

use OpenDxp\Console\AbstractCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use OpenDxp\Model\DataObject;

#[AsCommand(
    name: 'app:awesome',
    description: 'Awesome command'
)]
class AwesomeCommand extends AbstractCommand
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        //create single object
        $object = new DataObject\Myclass();
        $object->setKey(1);
        $object->setParentId(1);
        $object->setPublished(true);
        $object->setMyattribute("This is a test");
        $object->save();


        // or create multiple objects
        for ($i = 0; $i < 60; $i++) {
            $o = new DataObject\News();
            $o->setKey(uniqid() . "-" . $i);
            $o->setParentId(1);
            $o->setPublished(true);
            $o->save();

            $output->writeln("Created object " . $o->getFullPath() . "\n");
        }
    }
}
```

Thus, with very few lines of codes importer scripts can be implemented to populate data objects. Please have a look at 
OpenDxp\Console how to integrate your custom CLI scripts to the [OpenDXP console](../19_Development_Tools_and_Details/11_Console_CLI.md).

### Saving many objects at once
Each `save()` waits until the database has written its transaction to disk. An import is much faster if it saves many
objects in one transaction with `SaveBatch`:

```php
use OpenDxp\Model\DataObject;
use OpenDxp\Model\Element\SaveBatch;

foreach (array_chunk($rows, 100) as $chunk) {
    SaveBatch::run(function () use ($chunk) {
        foreach ($chunk as $row) {
            $o = DataObject\News::getByPath('/news/' . $row['key']) ?? new DataObject\News();
            // set the values
            $o->save();
        }
    });

    \OpenDxp::collectGarbage();
}
```

- If an exception leaves the callback, no object of the batch is saved. If the callback catches the exception of a
  `save()`, only that object is missing.
- After a deadlock the whole batch is lost and every further `save()` in it throws. Load the objects again and repeat the
  batch.
- `POST_ADD` and `POST_UPDATE` events run before the batch is committed, so another system cannot read the new data yet.
- You can add assets in a batch, but not delete or move them or give them new data, because a failed batch cannot bring
  their files back.
- After you add a language, save one object outside of a batch first. This creates the tables of the language, which would
  commit a part of the batch.

## Export
Export of data objects can be achieved programmatically similar to imports by using object listings and writing just a
few lines of code.
 
 ```php
 
 $file = fopen("export.csv","w");
 
 $entries = new DataObject\Myclassname\Listing();
 $entries->setCondition("name LIKE ?", "%bernie%");
  
 foreach($entries as $entry) { 
    fputcsv($file, [
        'id' => $entry->getId(),
        'name' => $entry->getName()
    ]);
 }
 
 fclose($file);
 
 ```

For simple CSV exports, OpenDXP backend interface provides a CSV export functionality.
 
 
## Memory Issues
If you're using / creating very much objects you should call the OpenDXP garbage collector after several cycles to prevent memory issues

```php
// just call this static method
\OpenDxp::collectGarbage();
```
Or use `RuntimeCache::disable()` before iterate many objects to avoid excesive memory usage.

**WARNING:** This will flush the entire internal registry!

To avoid this, you can pass an array with keys (indexes) which should stay in the registry eg. 

```php
\OpenDxp::collectGarbage(["myImportantKey", "myConfig"]);

// You can also add items to the static list of globally protected keys by passing them to
$longRunningHelper = \OpenDxp::getContainer()->get(\OpenDxp\Helper\LongRunningHelper::class);
$longRunningHelper->addOpenDxpRuntimeCacheProtectedItems(["myVeryImportantKey", "mySuperImportKey", "..."]);

// This list is maintained as long as the process exists. You can remove protected keys again by calling
$longRunningHelper->removeOpenDxpRuntimeCacheProtectedItems(["myVeryImportantKey", "mySuperImportKey", "..."]);

```
You can pass in a string instead of an array if you only want to supply a single key.

## Temporary files

Temporary files which get created during processing are usually deleted when the current process finishes. In some cases this may be a problem when thousands of temporary files get created within a process. If you want to clear temporary files before the script ends, you can call
```php
\OpenDxp::deleteTemporaryFiles();
```
