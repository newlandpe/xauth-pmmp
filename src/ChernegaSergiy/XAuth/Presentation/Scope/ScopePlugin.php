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

namespace ChernegaSergiy\XAuth\Presentation\Scope;

use ChernegaSergiy\XAuth\Domain\Event\FetchScopesEvent;
use ChernegaSergiy\XAuth\Domain\Scope\ScopeMap;
use pocketmine\event\Listener;
use pocketmine\plugin\PluginBase;

abstract class ScopePlugin extends PluginBase implements Listener {

    protected ScopeMap $scopes;

    /**
     * Returns default mappings of logical config keys to OAuth2 scope names.
     *
     * @return array<string, string>
     */
    abstract protected function getDefaultScopes(): array;

    /**
     * Called only when at least one enabled scope mapped by this plugin is requested.
     */
    abstract protected function resolveScopes(FetchScopesEvent $event): void;

    /**
     * Hook executed before config loading and event registration.
     * Return false to abort enabling (for example when a dependency is unavailable).
     */
    protected function onScopeEnable(): bool {
        return true;
    }

    protected function onEnable(): void {
        if (!$this->onScopeEnable()) {
            return;
        }

        $this->saveDefaultConfig();
        $this->scopes = ScopeMap::fromConfig($this->getConfig(), $this->getDefaultScopes());

        $this->getServer()->getPluginManager()->registerEvents($this, $this);
    }

    final public function onFetchScopes(FetchScopesEvent $event): void {
        if (!$this->scopes->hasAnyRequested($event)) {
            return;
        }

        $this->resolveScopes($event);
    }
}
