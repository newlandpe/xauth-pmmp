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

namespace ChernegaSergiy\XAuth\Infrastructure\Daemon\Protocol;

/**
 * Mirrors xauth.v1.AuthErrorCode from xauthd.
 */
final class AuthErrorCode {
    public const AUTH_ERROR_NONE = 0;
    public const AUTH_ERROR_INVALID_PASSWORD = 1;
    public const AUTH_ERROR_USER_ALREADY_EXISTS = 2;
    public const AUTH_ERROR_INVALID_TOTP = 3;
    public const AUTH_ERROR_ACCOUNT_LOCKED = 4;
    public const AUTH_ERROR_RATE_LIMITED_IP = 5;
    public const AUTH_ERROR_RATE_LIMITED_USERNAME = 6;
    public const AUTH_ERROR_INVALID_STEP = 7;

    private function __construct() {}
}
