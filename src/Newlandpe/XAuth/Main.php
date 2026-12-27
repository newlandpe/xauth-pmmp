<?php

/*
 *
 *  _          _   _     __  __  ____ _      __  __    _         _   _
 * | |   _   _| |_| |__ |  \/  |/ ___( )___  \ \/ /   / \  _   _| |_| |__
 * | |  | | | | __| '_ \| |\/| | |   |// __|  \  /   / _ \| | | | __| '_ \
 * | |__| |_| | |_| | | | |  | | |___  \__ \  /  \  / ___ \ |_| | |_| | | |
 * |_____\__,_|\__|_| |_|_|  |_|\____| |___/ /_/\_\/_/   \_\__,_|\__|_| |_|
 *
 * This program is free software: you can redistribute and/or modify
 * it under the terms of the CSSM Unlimited License v2.0.
 *
 * This license permits unlimited use, modification, and distribution
 * for any purpose while maintaining authorship attribution.
 *
 * The software is provided "as is" without warranty of any kind.
 *
 * @author LuthMC
 * @author Serhii Cherneha
 * @link https://chernega.eu.org/
 *
 *
 */

declare(strict_types=1);

namespace Newlandpe\XAuth;

use bStats\PocketmineMp\Metrics;
use Newlandpe\XAuth\Application\XAuthAPI;
use Newlandpe\XAuth\Infrastructure\Container;
use pocketmine\plugin\PluginBase;
use Throwable;

class Main extends PluginBase {

    private static ?self $instance = null;

    private ?Container $container = null;

    public static function getInstance(): ?self {
        return self::$instance;
    }

    public function onEnable(): void {
        $this->container = new Container($this);

        try {
            $this->container->boot();
            $this->container->registerFramework();
            self::$instance = $this;
            try {
                new Metrics($this, 36307);
            } catch (Throwable $e) {
                $this->getLogger()->warning("Failed to initialize bStats metrics: " . $e->getMessage());
            }
        } catch (Throwable $e) {
            $this->getLogger()->error("Failed to initialize: " . $e->getMessage());
            $this->getServer()->getPluginManager()->disablePlugin($this);
        }
    }

    public function onDisable(): void {
        self::$instance = null;
        $this->container?->close();
    }

    public function getApi(): ?XAuthAPI {
        return $this->container?->getApi();
    }

    public function getContainer(): ?Container {
        return $this->container;
    }
}
