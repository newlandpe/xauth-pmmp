<?php

declare(strict_types=1);

namespace Newlandpe\XAuth\i18n;

use Newlandpe\Language\PluginTranslator;
use Newlandpe\Language\TranslatorInterface;
use pocketmine\command\CommandSender;
use function array_key_exists;

final class PrefixedTranslator implements TranslatorInterface {

    public function __construct(
        private readonly PluginTranslator $inner,
        private readonly string $prefixKey = 'prefix'
    ) {}

    /** @param array<string, mixed> $args */
    public function translateFor(?CommandSender $sender, string $key, array $args = []): string {
        if ($key !== $this->prefixKey && !array_key_exists($this->prefixKey, $args)) {
            $prefix = $this->inner->translateFor($sender, $this->prefixKey);
            if ($prefix === $this->prefixKey && !$this->inner->hasTranslation($this->inner->getDefaultLocale(), $this->prefixKey)) {
                $prefix = '';
            }
            $args[$this->prefixKey] = $prefix;
        }
        return $this->inner->translateFor($sender, $key, $args);
    }

    /** @param array<string, mixed> $args */
    public function translate(string $locale, string $key, array $args = [], ?CommandSender $sender = null): string {
        if ($key !== $this->prefixKey && !array_key_exists($this->prefixKey, $args)) {
            $hasPrefix = $this->inner->hasTranslation($locale, $this->prefixKey)
                || $this->inner->hasTranslation($this->inner->getDefaultLocale(), $this->prefixKey);
            $args[$this->prefixKey] = $hasPrefix
                ? $this->inner->translate($locale, $this->prefixKey, [], $sender)
                : '';
        }
        return $this->inner->translate($locale, $key, $args, $sender);
    }

    /** @return string[] */
    public function getLocales(): array {
        return $this->inner->getLocales();
    }

    public function hasLocale(string $locale): bool {
        return $this->inner->hasLocale($locale);
    }

    public function getDefaultLocale(): string {
        return $this->inner->getDefaultLocale();
    }

    public function hasTranslation(string $locale, string $key): bool {
        return $this->inner->hasTranslation($locale, $key);
    }
}
