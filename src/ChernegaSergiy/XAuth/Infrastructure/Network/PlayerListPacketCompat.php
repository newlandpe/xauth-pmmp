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

namespace ChernegaSergiy\XAuth\Infrastructure\Network;

use Closure;
use pocketmine\network\mcpe\protocol\PlayerListPacket;
use pocketmine\network\mcpe\protocol\types\PlayerListEntry;
use function array_values;
use function count;
use function get_object_vars;
use function is_callable;
use function method_exists;

final class PlayerListPacketCompat {

    /**
     * @param PlayerListEntry[] $entries
     */
    public static function add(array $entries): PlayerListPacket {
        $factory = [PlayerListPacket::class, 'add'];
        if (is_callable($factory)) {
            /** @var callable(PlayerListEntry[]): PlayerListPacket $factory */
            return $factory($entries);
        }

        return self::create($entries);
    }

    /**
     * @param PlayerListEntry[] $entries
     */
    public static function remove(array $entries): PlayerListPacket {
        $factory = [PlayerListPacket::class, 'remove'];
        if (is_callable($factory)) {
            /** @var callable(PlayerListEntry[]): PlayerListPacket $factory */
            return $factory($entries);
        }

        return self::create($entries);
    }

    /**
     * Filters TYPE_ADD entries from a PlayerListPacket while preserving TYPE_REMOVE entries.
     * Returns the original packet if unchanged, null if all entries were removed, or a new packet.
     *
     * @param Closure(PlayerListEntry): bool $shouldKeepAddEntry
     */
    public static function filterAdditions(PlayerListPacket $packet, Closure $shouldKeepAddEntry): ?PlayerListPacket {
        if (method_exists($packet, 'getEntries')) {
            /** @var callable(): PlayerListEntry[] $getter */
            $getter = [$packet, 'getEntries'];
            $entries = $getter();

            $filtered = [];
            $hasChanges = false;
            foreach ($entries as $entry) {
                $entryType = get_object_vars($entry)['type'] ?? null;
                if ($entryType === PlayerListPacket::TYPE_ADD && !$shouldKeepAddEntry($entry)) {
                    $hasChanges = true;
                    continue;
                }
                $filtered[] = $entry;
            }

            if (!$hasChanges) {
                return $packet;
            }

            return $filtered === [] ? null : self::create($filtered);
        }

        $vars = get_object_vars($packet);
        if (($vars['type'] ?? null) !== PlayerListPacket::TYPE_ADD) {
            return $packet;
        }

        /** @var PlayerListEntry[] $entries */
        $entries = $vars['entries'] ?? [];
        $filtered = [];
        foreach ($entries as $entry) {
            if ($shouldKeepAddEntry($entry)) {
                $filtered[] = $entry;
            }
        }

        if (count($filtered) === count($entries)) {
            return $packet;
        }

        return $filtered === [] ? null : self::add(array_values($filtered));
    }

    /**
     * @param PlayerListEntry[] $entries
     */
    private static function create(array $entries): PlayerListPacket {
        /** @var callable(PlayerListEntry[]): PlayerListPacket $factory */
        $factory = [PlayerListPacket::class, 'create'];
        return $factory($entries);
    }
}
