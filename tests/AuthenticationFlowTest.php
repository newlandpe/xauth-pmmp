<?php

/*
 *
 *  _          _   _     __  __  ____ _      __  __    _         _   _
 * | |   _   _| |_| |__ |  \/  |/ ___( )___  \/ /   / \  _   _| |_| |__
 * | |  | | | | __| '_ \| |\/| |/ ___|// __|  \  /  / _ \| | | | __| '_ \
 * | |__| |_| | |_| | | | | |___  \__ \  /  \  / ___ \ |_| | |_| | | |
 * |_____/\__,_|\__|_| |_|_|\____| |___/ /_/\_\/_/   \_\__,_|\__|_| |_|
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

use Generator;
use Golem\Golem;
use Golem\TestCase;
use Newlandpe\XAuth\Main;

final class AuthenticationFlowTest extends TestCase {

    public function testNewPlayerMustRegisterBeforeUsingChat(): Generator {
        $player = yield $this->golem('GolemRegister');

        yield $this->waitUntil(
            fn(): bool => $this->hasMessage($player, 'Please register with /register'),
            100,
            'the new player to receive the registration prompt'
        );
        $this->assertReceivedMessage($player, 'Please register with /register');

        $player->chat('message before registration');
        yield $this->waitUntil(
            fn(): bool => $this->hasMessage($player, 'You must log in to chat.'),
            40,
            'chat to be blocked before registration'
        );
        $this->assertReceivedMessage($player, 'You must log in to chat.');

        $player->chat('/register GolemPassword123 GolemPassword123');
        yield $this->waitUntil(
            fn(): bool => $this->hasMessage($player, 'You have successfully registered!'),
            100,
            'the account registration to succeed'
        );
        $this->assertReceivedMessage($player, 'You have successfully registered!');

        $plugin = $this->plugin();
        $this->assertTrue($plugin instanceof Main);
        $this->assertTrue($plugin->getApi()?->isAuthenticated($player->player()) ?? false);
    }

    private function hasMessage(Golem $player, string $text): bool {
        foreach ($player->messages() as $message) {
            if (str_contains($message, $text)) {
                return true;
            }
        }
        return false;
    }
}
