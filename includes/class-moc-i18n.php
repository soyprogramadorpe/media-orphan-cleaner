<?php

if (!defined('ABSPATH')) {
    exit;
}

final class MOC_I18n {
    public static function is_spanish(): bool {
        $locale = function_exists('determine_locale') ? determine_locale() : get_locale();
        return strpos((string) $locale, 'es_') === 0 || (string) $locale === 'es';
    }

    public static function text(string $spanish, string $english): string {
        return self::is_spanish() ? $spanish : $english;
    }
}
