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

use jojoe77777\FormAPI\SimpleForm;

/** A SimpleForm button icon, expressed as an empty value, resource-pack path, or HTTP(S) URL. */
final class ButtonIcon {

    public const NONE = -1;
    public const PATH = 0;
    public const URL = 1;

    private function __construct(private readonly string $value) {}

    public static function fromString(string $value): self {
        return new self(trim($value));
    }

    public function isEmpty(): bool {
        return $this->value === '';
    }

    public function addButton(SimpleForm $form, string $text): void {
        $form->addButton($text, $this->formApiType(), $this->data());
    }

    public function formApiType(): int {
        if ($this->isEmpty()) {
            return self::NONE;
        }
        return preg_match('#^https?://#i', $this->value) === 1 ? self::URL : self::PATH;
    }

    public function data(): string {
        return $this->value;
    }
}
