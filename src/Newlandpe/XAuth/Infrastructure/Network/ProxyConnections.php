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

namespace Newlandpe\XAuth\Infrastructure\Network;

use pocketmine\network\mcpe\NetworkSession;
use pocketmine\plugin\PluginBase;
use WeakMap;

/** Captured before WaterdogExtrasLoginPacketHandler replaces the peer IP. */
final class ProxyConnections {

    /** @var WeakMap<NetworkSession, string> */
    private WeakMap $fingerprints;

    private bool $enabled;

    public function __construct(PluginBase $plugin) {
        $this->fingerprints = new WeakMap();
        $config = $plugin->getConfig();
        $this->enabled = $config->getNested('xauthd.network_sessions.enabled', false) === true;
        if ($this->enabled && (
            $config->getNested('xauthd.network_sessions.provider', 'waterdogpe') !== 'waterdogpe'
            || $config->getNested('waterdog-fix.enabled') !== true
            || $config->getNested('waterdog-fix.force-players-to-waterdog') !== true
            || trim((string)$config->getNested('xauthd.rpc_secret', '')) === ''
        )) {
            $plugin->getLogger()->error('Network sessions disabled: require waterdogpe, forced Waterdog forwarding and xauthd.rpc_secret');
            $this->enabled = false;
        }
    }

    public function remember(NetworkSession $session, string $key): void {
        // WaterdogPE puts the same base64 public key in each downstream JWT.
        // Only accept a key from the configured proxy, never a client-supplied ID.
        if ($this->enabled && $key !== '' && base64_decode($key, true) !== false) {
            $this->fingerprints[$session] ??= hash('sha256', $key);
        }
    }

    public function get(NetworkSession $session): ?string {
        return $this->fingerprints[$session] ?? null;
    }
}
