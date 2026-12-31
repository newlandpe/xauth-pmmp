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
        $player = yield $this->golem('GReg' . bin2hex(random_bytes(4)));

        yield $this->waitUntil(
            fn(): bool => $this->hasMessage($player, 'Please register with /register'),
            100,
            'the new player to receive the registration prompt'
        );
        $this->assertReceivedMessage($player, 'Please register with /register');

        $this->assertTrue($player->command('register GolemPassword123 DifferentPassword123'));
        yield $this->waitUntil(
            fn(): bool => $this->hasMessage($player, 'Passwords do not match.'),
            40,
            'mismatched registration passwords to be rejected'
        );
        $this->assertReceivedMessage($player, 'Passwords do not match.');

        $player->chat('message before registration');
        yield $this->waitUntil(
            fn(): bool => $this->hasMessage($player, 'You must log in to chat.'),
            40,
            'chat to be blocked before registration'
        );
        $this->assertReceivedMessage($player, 'You must log in to chat.');

        $this->assertTrue($player->command('register GolemPassword123 GolemPassword123'));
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

    public function testReturningPlayerCanAutoLoginAndLogBackIn(): Generator {
        $username = 'GReturn' . bin2hex(random_bytes(4));
        $firstJoin = yield $this->golem($username);
        yield $this->waitUntil(
            fn(): bool => $this->hasMessage($firstJoin, 'Please register with /register'),
            100,
            'the returning player account to be created'
        );
        $this->assertTrue($firstJoin->command('register GolemPassword456 GolemPassword456'));
        yield $this->waitUntil(
            fn(): bool => $this->hasMessage($firstJoin, 'You have successfully registered!'),
            100,
            'the returning player account registration to succeed'
        );
        $this->assertReceivedMessage($firstJoin, 'You have successfully registered!');

        $firstJoin->quit();
        yield $this->waitUntil(
            fn(): bool => $firstJoin->disconnectReason() !== null,
            20,
            'the first player session to close'
        );

        $returning = yield $this->golem($username);
        yield $this->waitUntil(
            fn(): bool => $this->hasMessage($returning, 'You have been automatically logged in.'),
            100,
            'the returning player to log in automatically'
        );
        $this->assertReceivedMessage($returning, 'You have been automatically logged in.');

        $this->assertTrue($returning->command('logout'));
        yield $this->waitUntil(
            fn(): bool => $this->hasMessage($returning, 'You have been logged out.'),
            100,
            'the player to log out'
        );
        $this->assertReceivedMessage($returning, 'You have been logged out.');
        yield $this->waitUntil(
            fn(): bool => $this->hasMessage($returning, 'Please log in with /login'),
            100,
            'the login prompt to appear after logout'
        );

        $this->assertTrue($returning->command('login WrongPassword123'));
        yield $this->waitUntil(
            fn(): bool => $this->hasMessage($returning, 'Incorrect password.'),
            40,
            'an incorrect login password to be rejected'
        );
        $this->assertReceivedMessage($returning, 'Incorrect password.');

        $this->assertTrue($returning->command('login GolemPassword456'));
        yield $this->waitUntil(
            fn(): bool => $this->hasMessage($returning, 'You have successfully logged in!'),
            100,
            'the player to log in with their password'
        );
        $this->assertReceivedMessage($returning, 'You have successfully logged in!');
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
