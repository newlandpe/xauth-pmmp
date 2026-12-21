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

namespace ChernegaSergiy\XAuth\Domain\Scope;

use ChernegaSergiy\XAuth\Domain\Event\FetchScopesEvent;
use pocketmine\utils\Config;

use function array_values;
use function is_bool;
use function is_string;

final class ScopeMap {

    /**
     * @param array<string, string> $enabledScopes Maps logical config keys to OAuth2 scope names.
     */
    public function __construct(
        private readonly array $enabledScopes,
    ) {}

    /**
     * Builds a ScopeMap from a plugin Config using the structure:
     * `<rootKey>.<key>.enabled` (bool, default true) and `<rootKey>.<key>.name` (string).
     *
     * @param array<string, string> $defaults
     */
    public static function fromConfig(Config $config, array $defaults, string $rootKey = "scopes"): self {
        /** @var array<string, string> $enabledScopes */
        $enabledScopes = [];
        foreach ($defaults as $key => $defaultName) {
            $rawEnabled = $config->getNested("$rootKey.$key.enabled", true);
            $enabled = is_bool($rawEnabled) ? $rawEnabled : true;
            if (!$enabled) {
                continue;
            }

            $rawName = $config->getNested("$rootKey.$key.name", $defaultName);
            $enabledScopes[$key] = is_string($rawName) && $rawName !== "" ? $rawName : $defaultName;
        }

        return new self($enabledScopes);
    }

    /**
     * @return list<string>
     */
    public function getEnabledScopeNames(): array {
        return array_values($this->enabledScopes);
    }

    public function isEnabled(string $key): bool {
        return isset($this->enabledScopes[$key]);
    }

    public function getName(string $key): ?string {
        return $this->enabledScopes[$key] ?? null;
    }

    public function isRequested(FetchScopesEvent $event, string $key): bool {
        $name = $this->enabledScopes[$key] ?? null;
        return $name !== null && $event->hasRequestedScope($name);
    }

    public function hasAnyRequested(FetchScopesEvent $event): bool {
        foreach ($this->enabledScopes as $name) {
            if ($event->hasRequestedScope($name)) {
                return true;
            }
        }
        return false;
    }

    public function set(FetchScopesEvent $event, string $key, mixed $value): void {
        $name = $this->enabledScopes[$key] ?? null;
        if ($name !== null && $event->hasRequestedScope($name)) {
            $event->setScopeValue($name, $value);
        }
    }
}
