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

final class AccountFormTest extends TestCase {

    public function testAccountSessionListShowsCurrentSession(): \Generator {
        $player = yield $this->golem('GAccount' . bin2hex(random_bytes(4)));
        yield $this->waitUntil(
            fn(): bool => str_contains(implode("\n", $player->messages()), 'Please register with /register'),
            100,
            'the account form player to receive the registration prompt'
        );

        $this->assertTrue($player->command('register GolemAccount123 GolemAccount123'));
        yield $this->waitUntil(
            fn(): bool => str_contains(implode("\n", $player->messages()), 'You have successfully registered!'),
            100,
            'the account form player to register'
        );

        $this->assertTrue($player->command('account'));
        yield $this->waitUntil(
            fn(): bool => $player->form() !== null && ($player->formData()['title'] ?? null) === 'Account',
            100,
            'the account menu to open'
        );
        $player->clickButton('Manage Sessions');

        yield $this->waitUntil(
            function () use ($player): bool {
                $form = $player->form();
                if ($form === null) {
                    return false;
                }
                $data = $player->formData();
                return ($data['title'] ?? null) === 'Manage Sessions'
                    && str_contains(var_export($data, true), 'Active session');
            },
            100,
            'the session list to contain the active session'
        );

        $this->assertSame('Manage Sessions', $player->formData()['title'] ?? null);
        $this->assertTrue(str_contains(var_export($player->formData(), true), 'Active session'));
    }
}
