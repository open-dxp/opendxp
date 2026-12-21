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

namespace OpenDxp\Bundle\InstallBundle\Command;

use OpenDxp\Bundle\InstallBundle\BundleConfig\BundleReader;
use OpenDxp\Bundle\InstallBundle\Event\BundleSetupEvent;
use OpenDxp\Bundle\InstallBundle\Event\InstallerStepEvent;
use OpenDxp\Bundle\InstallBundle\Event\InstallEvents;
use OpenDxp\Bundle\InstallBundle\Installer;
use OpenDxp\Console\ConsoleOutputDecorator;
use OpenDxp\Console\Style\OpenDxpStyle;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * @method Application getApplication()
 *
 * @internal
 */
#[AsCommand(
    name: 'opendxp:install',
    description: 'Installs OpenDxp with the given parameters. Every parameter will be prompted interactively or can also be set via env vars'
)]
class InstallCommand extends Command
{
    private OpenDxpStyle $io;

    private ?array $options = null;

    public function __construct(
        private readonly Installer $installer,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly BundleReader $bundleReader
    ) {
        parent::__construct();
    }

    private function getOptions(): array
    {
        if (null !== $this->options) {
            return $this->options;
        }

        $options = [

            'admin-username' => [
                'description' => 'Admin username',
                'mode' => InputOption::VALUE_REQUIRED,
                'insecure' => true,
            ],
            'admin-password' => [
                'description' => 'Admin password',
                'mode' => InputOption::VALUE_REQUIRED,
                'insecure' => true,
                'hidden-input' => true,
            ],
            'mysql-host-socket' => [
                'description' => 'MySQL Host or Socket',
                'mode' => InputOption::VALUE_REQUIRED,
                'default' => 'localhost',
                'group' => 'db_credentials',
            ],
            'mysql-username' => [
                'description' => 'MySQL username',
                'mode' => InputOption::VALUE_REQUIRED,
                'insecure' => true,
                'group' => 'db_credentials',
            ],
            'mysql-password' => [
                'description' => 'MySQL password',
                'mode' => InputOption::VALUE_OPTIONAL,
                'insecure' => true,
                'hidden-input' => true,
                'group' => 'db_credentials',
            ],
            'mysql-database' => [
                'description' => 'MySQL database',
                'mode' => InputOption::VALUE_REQUIRED,
                'group' => 'db_credentials',
            ],
            'mysql-port' => [
                'description' => 'MySQL Port (will be omitted if socket is set)',
                'mode' => InputOption::VALUE_REQUIRED,
                'default' => 3306,
                'group' => 'db_credentials',
            ],
            'mysql-ssl-cert-path' => [
                'description' => 'MySQL SSL certificate path (if empty non-ssl connection assumed)',
                'mode' => InputOption::VALUE_OPTIONAL,
                'default' => '',
                'group' => 'db_credentials',
            ],
            'install-bundles' => [
                'description' => sprintf('Comma separated bundles to install, by key or by fully qualified class name: installable bundles (%s) or composer bundles', $this->generateBundleDescription()),
                'mode' => InputOption::VALUE_OPTIONAL,
                'default' => false,
                'group' => 'bundles',
            ],
            'with-installable-bundles' => [
                'description' => 'Install all installable bundles',
                'mode' => InputOption::VALUE_NONE,
                'group' => 'bundles',
            ],
            'with-composer-bundles' => [
                'description' => 'Install all composer bundles: the bundles listed in "extra.opendxp.bundles" of installed composer packages of type "opendxp-bundle"',
                'mode' => InputOption::VALUE_NONE,
                'group' => 'bundles',
            ],
        ];

        foreach (array_keys($options) as $name) {
            $options[$name]['env'] = 'OPENDXP_INSTALL_' . strtoupper(str_replace('-', '_', $name));
        }

        $this->options = $options;

        return $options;
    }

    protected function configure(): void
    {
        $options = $this->getOptions();

        $envVars = array_values(array_map(fn ($config) => $config['env'], $options));

        $description = 'Installs OpenDxp with the given parameters. Every parameter will be prompted interactively or can also be set via env vars';

        $help = $description . ".\nAvailable env vars are:\n";
        foreach ($envVars as $envVar) {
            $help .= "\n" . sprintf('  <comment>*</comment> %s', $envVar);
        }

        $this
            ->addOption(
                'skip-database-config',
                null,
                InputOption::VALUE_NONE,
                'Do not write a database config file: <comment>database.yaml</comment>'
            )->addOption(
                'skip-database-structure',
                null,
                InputOption::VALUE_NONE,
                'Skip creation of database structure during install'
            )->addOption(
                'skip-database-data',
                null,
                InputOption::VALUE_NONE,
                'Skip importing of any data into database'
            )->addOption(
                'skip-database-data-dump',
                null,
                InputOption::VALUE_NONE,
                'Skipping importing of provided data dumps into database (if available). Only imports needed base data.'
            )->addOption(
                'only-steps',
                null,
                InputOption::VALUE_OPTIONAL,
                'Specify a comma separated limited list of steps that should run. Available steps: ' . implode(', ', $this->installer->getRunInstallSteps())
            );

        foreach ($this->getOptions() as $name => $config) {
            $shortcut = $config['shortcut'] ?? null;
            $mode = $config['mode'] ?? null;
            $description = $config['description'] ?? '';
            $default = $config['default'] ?? null;

            $this->addOption($name, $shortcut, $mode, $description, $default);
        }
    }

    protected function initialize(InputInterface $input, OutputInterface $output): void
    {
        if ($onlySteps = $input->getOption('only-steps')) {
            $onlySteps = array_map(trim(...), explode(',', $onlySteps));
            $this->installer->setRunInstallSteps($onlySteps);
        }

        if ($input->getOption('skip-database-config')) {
            $this->installer->setSkipDatabaseConfig(true);
        }

        //check skipping database creation or database data
        if ($input->getOption('skip-database-structure')) {
            $this->installer->setCreateDatabaseStructure(false);
        }
        if ($input->getOption('skip-database-data')) {
            $this->installer->setImportDatabaseData(false);
        }
        if ($input->getOption('skip-database-data-dump')) {
            $this->installer->setImportDatabaseDataDump(false);
        }
        $this->io = new OpenDxpStyle($input, $output);

        foreach ($this->getOptions() as $name => $config) {
            $value = $input->getOption($name);
            $isDefaultValue = isset($config['default']) && $value === $config['default'];

            // show warning for insecure options
            if ($value && ($config['insecure'] ?? false)) {
                $this->io->writeln([
                    sprintf(
                        '<comment>[WARNING]</comment> Using sensitive options (<comment>--%s</comment>) on the command line interface can be insecure.',
                        $name
                    ),
                    sprintf(
                        'Consider using the interactive prompt or the <comment>%s</comment> environment variable instead.',
                        $config['env']
                    ),
                ]);

                $this->io->newLine();
            }

            // set option values from env vars
            if ((!$value || $isDefaultValue) && $env = getenv($config['env'])) {
                $input->setOption($name, InputOption::VALUE_NONE === $config['mode'] ? filter_var($env, FILTER_VALIDATE_BOOL) : $env);
            }
        }

        if (!$input->isInteractive()) {
            $this->selectBundles($input, false);
        }
    }

    /**
     * Prompt options which are not set interactively
     *
     * {@inheritdoc}
     */
    protected function interact(InputInterface $input, OutputInterface $output): void
    {
        foreach ($this->getOptions() as $name => $config) {
            if (!$this->installerNeedsOption($config)) {
                continue;
            }

            $value = $input->getOption($name);
            $isDefaultValue = isset($config['default']) && $value === $config['default'];
            if ($value) {
                continue;
            }
            if ($isDefaultValue) {
                continue;
            }

            $question = $config['prompt'] ?? $config['description'];

            if (isset($config['choices'])) {
                $value = $this->io->choice(
                    $question,
                    $config['choices'],
                    $value
                );
            } else {
                $validator = function ($answer) use ($name) {
                    if (empty($answer)) {
                        throw new RuntimeException(sprintf('%s cannot be empty', $name));
                    }

                    return $answer;
                };

                if ($config['hidden-input'] ?? false) {
                    $question .= ' (input will be hidden)';
                    $value = $this->io->askHidden($question, $validator);
                } else {
                    $value = $this->io->ask($question, $value, $validator);
                }
            }

            $input->setOption($name, $value);
        }

        $this->selectBundles($input, true);
    }

    private function installerNeedsOption(array $config): bool
    {
        if ('db_credentials' === ($config['group'] ?? null) && !$this->installer->needsDbCredentials()) {
            return false;
        }

        return 'bundles' !== ($config['group'] ?? null);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->isInteractive() && !$this->io->confirm('This will install OpenDxp with the given settings. Do you want to continue?')) {
            return 0;
        }

        $params = [];
        $missing = [];

        foreach ($this->getOptions() as $name => $config) {
            if (!$this->installerNeedsOption($config)) {
                continue;
            }

            $value = $input->getOption($name);

            // Empty MySQL password allowed, empty ssl cert path means it is not used
            if ($value || $name === 'mysql-password' || $name === 'mysql-ssl-cert-path' || $config['mode'] === InputOption::VALUE_NONE) {
                $param = str_replace('-', '_', $name);
                $params[$param] = $value;
            } else {
                $missing[] = $name;
            }
        }

        if (count($missing) > 0) {
            $this->io->error('The following parameters are missing');
            $this->io->listing($missing);

            return 1;
        }

        $checkErrors = $this->installer->checkPrerequisites();
        $this->io->newLine();

        if (count($checkErrors) > 0) {
            $this->io->error('The following prerequisites failed');
            $this->io->listing($checkErrors);

            return 2;
        }

        $this->io->writeln(sprintf(
            'Running installation. You can find a detailed install log in <comment>var/installer/log/%s.log</comment>',
            $this->getApplication()->getKernel()->getEnvironment()
        ));

        $this->io->newLine();

        $progressBar = new ProgressBar($output, $this->installer->getStepEventCount());
        $progressBar->setMessage('Starting the install process...');
        $progressBar->setFormat("<info>%message%</info>\n\n %current%/%max% [%bar%] %percent:3s%%\n");
        $progressBar->start();

        $this->eventDispatcher->addListener(
            InstallEvents::EVENT_NAME_STEP,
            function (InstallerStepEvent $event) use ($progressBar): void {
                $progressBar->setMessage($event->getMessage());
                $progressBar->advance();
            }
        );

        // catch installer output in a buffered output and write results after progress bar is finished
        $installerOutput = new BufferedOutput($output->getVerbosity(), $output->isDecorated(), $output->getFormatter());
        $installerErrorOutput = new BufferedOutput($output->getVerbosity(), $output->isDecorated(), $output->getFormatter());

        $this->installer->setCommandLineOutput(new OpenDxpStyle(
            $input,
            new ConsoleOutputDecorator($installerOutput, $installerErrorOutput)
        ));

        $installErrors = $this->installer->install($params);

        if (0 === count($installErrors)) {
            $progressBar->finish();
        }

        $this->io->newLine(2);

        $this->writeInstallerOutputResults($installerOutput, $installerErrorOutput);

        if (count($installErrors) > 0) {
            $this->io->error('The following errors were encountered during installation');
            $this->io->listing($installErrors);

            return 2;
        }

        $this->io->success('OpenDxp was successfully installed');

        return 0;
    }

    private function writeInstallerOutputResults(BufferedOutput $output, BufferedOutput $errorOutput): void
    {
        $outputResults = $output->fetch();
        if (!empty($outputResults)) {
            $this->io->write($outputResults);
        }

        $errorResults = $errorOutput->fetch();
        if (!empty($errorResults)) {
            $this->io->getErrorStyle()->write($errorResults);
            $this->io->getErrorStyle()->newLine(2);
        }
    }

    private function generateBundleDescription(): string
    {
        return implode(',', array_keys(Installer::INSTALLABLE_BUNDLES));
    }

    private function selectBundles(InputInterface $input, bool $askForUncoveredLists): void
    {
        $bundleList = $input->getOption('install-bundles');
        $hasBundleList = false !== $bundleList;
        $withInstallableBundles = (bool) $input->getOption('with-installable-bundles');
        $withComposerBundles = (bool) $input->getOption('with-composer-bundles');
        $hasBundleOption = $hasBundleList || $withInstallableBundles || $withComposerBundles;
        $askForBundles = $askForUncoveredLists && !$hasBundleList;

        if (!$hasBundleOption && !$askForBundles) {
            return;
        }

        $bundleSetupEvent = $this->installer->dispatchBundleSetupEvent();
        $recommendedBundles = array_filter(array_map(
            $bundleSetupEvent->findBundleKey(...),
            $bundleSetupEvent->getRecommendedBundles()
        ));

        $bundles = [];
        if ($withInstallableBundles) {
            array_push($bundles, ...array_keys($bundleSetupEvent->getBundles()));
        } elseif ($askForBundles) {
            array_push($bundles, ...$this->askForBundles('installable bundles', $bundleSetupEvent->getBundles(), $recommendedBundles));
        }

        if ($withComposerBundles) {
            array_push($bundles, ...array_keys($bundleSetupEvent->getComposerBundles()));
        } elseif ($askForBundles) {
            array_push($bundles, ...$this->askForBundles('composer bundles', $bundleSetupEvent->getComposerBundles(), $recommendedBundles));
        }

        if (is_string($bundleList)) {
            array_push($bundles, ...$this->getKnownBundles($bundleSetupEvent, $bundleList));
        }

        if ($hasBundleOption || $bundles !== []) {
            $this->setBundlesToInstall($bundleSetupEvent, $bundles);
        }
    }

    /**
     * @return list<string>
     */
    private function getKnownBundles(BundleSetupEvent $bundleSetupEvent, string $bundleList): array
    {
        $knownBundles = [];
        $unknownBundles = [];
        foreach (array_filter(array_map(trim(...), explode(',', $bundleList))) as $requestedBundle) {
            $key = $bundleSetupEvent->findBundleKey($requestedBundle);
            if (null === $key) {
                $unknownBundles[] = $requestedBundle;
            } else {
                $knownBundles[] = $key;
            }
        }

        if ($unknownBundles !== []) {
            $this->io->warning(sprintf('Ignoring unknown bundles: %s', implode(', ', $unknownBundles)));
        }

        return $knownBundles;
    }

    private function askForBundles(string $list, array $bundles, array $recommendedBundles): array
    {
        $choices = array_keys($bundles);
        $preselectedBundles = [...$recommendedBundles, ...array_keys(array_intersect($bundles, $this->bundleReader->getRegisteredBundles()))];
        $preselectedChoices = implode(',', array_keys(array_intersect($choices, $preselectedBundles)));

        if ($bundles === [] || !$this->io->confirm(sprintf('Do you want to install %s? %d available.', $list, count($bundles)), '' !== $preselectedChoices)) {
            return [];
        }

        if ('' === $preselectedChoices) {
            return $this->io->choice(sprintf('Which %s do you want to install? You can choose multiple e.g. 0,1,2,3', $list), $choices, null, true);
        }

        return $this->io->choice(sprintf('Which %s do you want to install? You can choose multiple e.g. 0,1,2,3 or just hit enter to install the preselected ones', $list), $choices, $preselectedChoices, true);
    }

    private function setBundlesToInstall(BundleSetupEvent $bundleSetupEvent, array $bundles): void
    {
        $this->installer->setBundlesToInstall(
            $bundleSetupEvent->getInstallableBundles($bundles),
            $bundleSetupEvent->getAvailableBundles(),
            $bundleSetupEvent->getExcludeBundlesFromPhpBundles()
        );
    }
}
