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

/** Icons for the account and session management forms. */
final class AccountMenuIcons {

    private function __construct(
        public readonly ButtonIcon $changePassword,
        public readonly ButtonIcon $twoFactor,
        public readonly ButtonIcon $endSessions,
        public readonly ButtonIcon $endAllSessions,
        public readonly ButtonIcon $session,
        public readonly ButtonIcon $activeSession,
        public readonly ButtonIcon $endSession,
        public readonly ButtonIcon $back,
    ) {}

    /** @param mixed $config the "button-icons" section of config.yml */
    public static function fromConfig(mixed $config): self {
        $config = is_array($config) ? $config : [];

        return new self(
            self::icon($config, 'account-change-password', 'textures/newland/icons/key'),
            self::icon($config, 'account-two-factor', 'textures/newland/icons/shield'),
            self::icon($config, 'account-end-sessions', 'textures/newland/icons/users_remove'),
            self::icon($config, 'account-end-all-sessions', 'textures/newland/icons/users_remove'),
            self::icon($config, 'account-session', 'textures/newland/icons/user'),
            self::icon($config, 'account-active-session', 'textures/newland/icons/user'),
            self::icon($config, 'account-end-session', 'textures/newland/icons/user_remove'),
            self::icon($config, 'account-back', 'textures/newland/icons/back'),
        );
    }

    /** @param array<string, mixed> $config */
    private static function icon(array $config, string $key, string $default): ButtonIcon {
        $value = $config[$key] ?? null;
        return ButtonIcon::fromString(is_string($value) ? $value : $default);
    }
}
