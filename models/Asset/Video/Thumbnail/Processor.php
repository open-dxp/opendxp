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

namespace OpenDxp\Model\Asset\Video\Thumbnail;

use Exception;
use OpenDxp;
use OpenDxp\File;
use OpenDxp\Logger;
use OpenDxp\Messenger\VideoConvertMessage;
use OpenDxp\Model;
use OpenDxp\Model\Tool\TmpStore;
use OpenDxp\Tool\Storage;
use OpenDxp\Video\Adapter;
use Symfony\Component\Lock\LockFactory;

/**
 * @internal
 */
class Processor
{
    protected static array $argumentMapping = [
        'resize'            => ['width', 'height'],
        'scaleByWidth'      => ['width', 'forceResize'],
        'scaleByHeight'     => ['height', 'forceResize'],
        'cut'               => ['start', 'duration'],
        'setFramerate'      => ['fps'],
        'colorChannelMixer' => ['effect'],
        'mute'              => [],
    ];

    /**
     * @var \OpenDxp\Video\Adapter[]
     */
    protected array $queue = [];

    protected string $processId;

    protected int $assetId;

    protected Config $config;

    protected int $status;

    /**
     * @throws Exception
     */
    public static function process(Model\Asset\Video $asset, Config $config, array $onlyFormats = []): ?Processor
    {
        if (!\OpenDxp\Video::isAvailable()) {
            throw new Exception('No ffmpeg executable found, please configure the correct path in the system settings');
        }

        $storage = Storage::get('thumbnail');

        $instance = new self();
        $formats = $onlyFormats === [] ? ['mp4'] : $onlyFormats;
        $instance->setProcessId(uniqid('', false));
        $instance->setAssetId($asset->getId());
        $instance->setConfig($config);

        //create dash file(.mpd), if medias exists
        $medias = $config->getMedias();
        if (count($medias) > 0) {
            $formats[] = 'mpd';
        }

        // check for running or already created thumbnails
        $customSetting = $asset->getCustomSetting('thumbnails');
        $existingFormats = [];
        if (is_array($customSetting) && array_key_exists($config->getName(), $customSetting)) {
            if ($customSetting[$config->getName()]['status'] === 'inprogress') {
                if (TmpStore::get($instance->getJobStoreId($customSetting[$config->getName()]['processId']))) {
                    return null;
                }
            } elseif ($customSetting[$config->getName()]['status'] === 'finished') {
                // check if the files are there
                $formatsToConvert = [];
                foreach ($formats as $f) {
                    $format = $customSetting[$config->getName()]['formats'][$f] ?? null;
                    if (!$storage->fileExists($asset->getRealPath() . $format)) {
                        $formatsToConvert[] = $f;
                    } else {
                        $existingFormats[$f] = $customSetting[$config->getName()]['formats'][$f];
                    }
                }

                if ($formatsToConvert !== []) {
                    $formats = $formatsToConvert;
                } else {
                    return null;
                }
            } elseif ($customSetting[$config->getName()]['status'] === 'error') {
                throw new Exception('Unable to convert video, see logs for details.');
            }
        }

        foreach ($formats as $format) {
            $thumbDir = self::getThumbnailDirectory($asset, $config);
            $filename = preg_replace("/\." . preg_quote(pathinfo($asset->getFilename(), PATHINFO_EXTENSION), '/') . '/', '', $asset->getFilename()) . '.' . $format;
            $storagePath = $thumbDir . '/' . $filename;
            $tmpPath = File::getLocalTempFilePath($format);

            if ($converter = \OpenDxp\Video::getInstance()) {
                $converter->setAudioBitrate($config->getAudioBitrate());
                $converter->setVideoBitrate($config->getVideoBitrate());
                $converter->setFormat($format);
                $converter->setDestinationFile($tmpPath);
                $converter->setStorageFile($storagePath);

                //add media queries for mpd file generation
                if ($format === 'mpd') {
                    $medias = $config->getMedias();
                    foreach ($medias as $media => $transformations) {
                        //used just to generate arguments for medias
                        if ($subConverter = \OpenDxp\Video::getInstance()) {
                            self::applyTransformations($subConverter, $transformations);
                            $medias[$media]['converter'] = $subConverter;
                        }
                    }
                    $converter->setMedias($medias);
                }

                $transformations = $config->getItems();
                self::applyTransformations($converter, $transformations);

                $instance->queue[] = $converter;
            }
        }

        $customSetting = $asset->getCustomSetting('thumbnails');
        $customSetting = is_array($customSetting) ? $customSetting : [];
        $customSetting[$config->getName()] = [
            'status' => 'inprogress',
            'formats' => $existingFormats,
            'processId' => $instance->getProcessId(),
        ];

        $asset->setCustomSetting('thumbnails', $customSetting);

        self::saveWithoutVersion($asset);

        $instance->save();

        OpenDxp::getContainer()->get('messenger.bus.opendxp-core')->dispatch(
            new VideoConvertMessage($instance->getProcessId(), $asset->getId())
        );

        return $instance;
    }

    private static function applyTransformations(Adapter $converter, array $transformations): void
    {
        foreach ($transformations as $transformation) {
            if (!empty($transformation)) {
                $arguments = [];
                $mapping = self::$argumentMapping[$transformation['method']];

                if (is_array($transformation['arguments'])) {
                    foreach ($transformation['arguments'] as $key => $value) {
                        $position = array_search($key, $mapping);
                        if ($position !== false) {
                            $arguments[$position] = $value;
                        }
                    }
                }

                ksort($arguments);
                if (method_exists($converter, $transformation['method'])) {
                    call_user_func_array([$converter, $transformation['method']], $arguments);
                } else {
                    Logger::error(sprintf('Video Transform failed: unknown method `%s`', $transformation['method']));
                }
            }
        }
    }

    public static function execute(string $processId, ?int $assetId = null): void
    {
        $instance = new self();
        $instance->setProcessId($processId);

        $instanceItem = TmpStore::get($instance->getJobStoreId($processId));

        if (!$instanceItem instanceof TmpStore) {
            Logger::error('Video conversion job with processId "' . $processId . '" not found in TmpStore.');
            if ($assetId) {
                $asset = Model\Asset::getById($assetId);
                if (!$asset instanceof Model\Asset\Video) {
                    return;
                }
                $customSetting = $asset->getCustomSetting('thumbnails');
                $customSetting = is_array($customSetting) ? $customSetting : [];
                $changed = false;
                foreach ($customSetting as $configName => $setting) {
                    if (($setting['processId'] ?? null) === $processId && $setting['status'] === 'inprogress') {
                        $customSetting[$configName]['status'] = 'error';
                        $changed = true;
                    }
                }
                if ($changed) {
                    $asset->setCustomSetting('thumbnails', $customSetting);
                    self::saveWithoutVersion($asset);
                }
            }

            return;
        }

        /**
         * @var self $instance
         */
        $instance = $instanceItem->getData();

        $formats = [];
        $conversionStatus = 'finished';

        // check if there is already a transcoding process running, wait if so ...
        $lock = OpenDxp::getContainer()->get(LockFactory::class)->createLock('video-transcoding', 7200);
        $lock->acquire(true);

        $asset = Model\Asset::getById($instance->getAssetId());
        $workerSourceFile = $asset->getTemporaryFile();

        // start converting
        foreach ($instance->queue as $converter) {
            try {
                $converter->load($workerSourceFile, ['asset' => $asset]);

                Logger::info('start video ' . $converter->getFormat() . ' to ' . $converter->getDestinationFile());
                $success = $converter->save();
                Logger::info('finished video ' . $converter->getFormat() . ' to ' . $converter->getDestinationFile());

                if ($success) {
                    // The video can move while it converts, so the file goes to the folder it is in now.
                    $currentAsset = Model\Asset::getById($instance->getAssetId(), ['force' => true]);
                    $currentAsset = $currentAsset instanceof Model\Asset\Video ? $currentAsset : $asset;
                    $storageFile = sprintf(
                        '%s/%s',
                        self::getThumbnailDirectory($currentAsset, $instance->getConfig()),
                        basename($converter->getStorageFile())
                    );

                    $source = fopen($converter->getDestinationFile(), 'rb');
                    if (false === $source) {
                        $conversionStatus = 'error';
                        Logger::info('could not open stream resource at path "' . $converter->getDestinationFile() . '" for Video conversion.');

                        continue;
                    }

                    Storage::get('thumbnail')->writeStream($storageFile, $source);

                    fclose($source);

                    unlink($converter->getDestinationFile());

                    if ($converter->getFormat() === 'mpd') {
                        $streamFilesPath = str_replace('.mpd', '-stream*.mp4', $converter->getDestinationFile());
                        $streams = glob($streamFilesPath);
                        $parentPath = dirname($storageFile);

                        foreach ($streams as $steam) {
                            $storagePath = $parentPath.'/'.basename($steam);
                            $source = fopen($steam, 'rb');
                            Storage::get('thumbnail')->writeStream($storagePath, $source);

                            if (is_resource($source)) {
                                fclose($source);
                            }
                        }
                    }

                    $formats[$converter->getFormat()] = preg_replace(
                        '/'.preg_quote($currentAsset->getRealPath(), '/').'/',
                        '',
                        $storageFile,
                        1
                    );
                } else {
                    $conversionStatus = 'error';
                }

                $converter->destroy();
            } catch (Exception $e) {
                Logger::error((string) $e);
            }
        }

        $lock->release();

        // Another process can save the asset during conversion.
        $storedAsset = Model\Asset::getById($instance->getAssetId(), ['force' => true]);
        $configName = $instance->getConfig()->getName();
        $customSetting = $storedAsset?->getCustomSetting('thumbnails');
        $jobProcessId = $customSetting[$configName]['processId'] ?? null;

        // A new upload or a newer job replaces the state of this job.
        if ($storedAsset instanceof Model\Asset\Video && $jobProcessId === $instance->getProcessId()) {
            $storedFormats = $customSetting[$configName]['formats'] ?? null;
            if (is_array($storedFormats)) {
                $formats = [...$storedFormats, ...$formats];
            }

            $customSetting[$configName] = [
                'status' => $conversionStatus,
                'formats' => $formats,
            ];

            $storedAsset->setCustomSetting('thumbnails', $customSetting);
            self::saveWithoutVersion($storedAsset);

            // With a sync transport the caller reads the thumbnails from its own instance.
            $asset->setCustomSetting('thumbnails', $customSetting);
        }

        @unlink($workerSourceFile);

        TmpStore::delete($instance->getJobStoreId());
    }

    public function save(): bool
    {
        TmpStore::add($this->getJobStoreId(), $this, 'video-job');

        return true;
    }

    private static function getThumbnailDirectory(Model\Asset\Video $asset, Config $config): string
    {
        return $asset->getRealPath().'/'.$asset->getId().'/video-thumb__'.$asset->getId().'__'.$config->getName();
    }

    private static function saveWithoutVersion(Model\Asset $asset): void
    {
        Model\Version::withDisabledVersioning($asset->save(...));
    }

    protected function getJobStoreId(?string $processId = null): string
    {
        if (!$processId) {
            $processId = $this->getProcessId();
        }

        return 'video-job-' . $processId;
    }

    public function setProcessId(string $processId): static
    {
        $this->processId = $processId;

        return $this;
    }

    public function getProcessId(): string
    {
        return $this->processId;
    }

    public function setAssetId(int $assetId): static
    {
        $this->assetId = $assetId;

        return $this;
    }

    public function getAssetId(): int
    {
        return $this->assetId;
    }

    public function setConfig(Config $config): static
    {
        $this->config = $config;

        return $this;
    }

    public function getConfig(): Config
    {
        return $this->config;
    }

    public function setQueue(array $queue): static
    {
        $this->queue = $queue;

        return $this;
    }

    public function getQueue(): array
    {
        return $this->queue;
    }
}
