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

namespace Newlandpe\XAuth\Tests;

use Golem\TestCase;
use pocketmine\block\VanillaBlocks;

final class RestrictionTest extends TestCase {

    public function testUnauthenticatedPlayerCannotBreakBlocks(): \Generator {
        $player = yield $this->golem('GRestrict' . bin2hex(random_bytes(4)));
        $position = $player->position()->floor()->add(1, 0, 0);
        $world = $player->player()->getWorld();
        $world->setBlockAt((int)$position->x, (int)$position->y, (int)$position->z, VanillaBlocks::STONE());

        $this->assertFalse($player->breakBlock($position));
        $this->assertSame(
            VanillaBlocks::STONE()->getTypeId(),
            $world->getBlockAt((int)$position->x, (int)$position->y, (int)$position->z)->getTypeId()
        );
    }
}
