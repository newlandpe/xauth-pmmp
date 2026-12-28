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
use WeakMap;

/** Captured before WaterdogExtrasLoginPacketHandler replaces the peer IP. */
final class ProxyConnections {

    /** @var WeakMap<NetworkSession, string> */
    private WeakMap $fingerprints;

    public function __construct() {
        $this->fingerprints = new WeakMap();
    }

    public function remember(NetworkSession $session, string $key): void {
        // WaterdogPE puts the same base64 public key in each downstream JWT.
        // Only accept a key from the configured proxy, never a client-supplied ID.
        if ($key !== '' && base64_decode($key, true) !== false) {
            $this->fingerprints[$session] ??= hash('sha256', $key);
        }
    }

    public function get(NetworkSession $session): ?string {
        return $this->fingerprints[$session] ?? null;
    }
}
