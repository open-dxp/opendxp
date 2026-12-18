<?php

declare(strict_types=1);

use OpenDxp\Bootstrap;
use OpenDxp\Event\SystemEvents;

require $argv[1] . '/vendor/autoload.php';

Bootstrap::startupCli()->getContainer()->get('event_dispatcher')->addListener(
    SystemEvents::SHUTDOWN,
    static fn () => throw new RuntimeException('The shutdown listener failed.'),
);

echo 'done';
