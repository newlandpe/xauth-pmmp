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

namespace Newlandpe\XAuth\Presentation\Form;

/** Icons for the buttons in the account menu. */
final class AccountMenuIcons {

    private function __construct(
        public readonly ButtonIcon $changePassword,
        public readonly ButtonIcon $twoFactor,
        public readonly ButtonIcon $endSessions,
    ) {}

    /** @param mixed $config the "button-icons" section of config.yml */
    public static function fromConfig(mixed $config): self {
        $config = is_array($config) ? $config : [];

        return new self(
            ButtonIcon::fromString(is_string($config['account-change-password'] ?? null) ? $config['account-change-password'] : 'textures/newland/icons/key'),
            ButtonIcon::fromString(is_string($config['account-two-factor'] ?? null) ? $config['account-two-factor'] : 'textures/newland/icons/shield'),
            ButtonIcon::fromString(is_string($config['account-end-sessions'] ?? null) ? $config['account-end-sessions'] : 'textures/newland/icons/users_remove'),
        );
    }
}
