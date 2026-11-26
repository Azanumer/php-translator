<?php
/**
 * Dependency-free translator (i18n) for PHP.
 *
 * Loads plain PHP-array language files from a directory:
 *
 *     lang/en.php  -> return ['welcome' => 'Welcome, :name!', ...];
 *     lang/ur.php  -> return ['welcome' => ':name، خوش آمدید!', ...];
 *
 * Features: dot-notation keys, :placeholder replacement, plural forms
 * with CLDR-style rules for en/ur/ar/fr/de/ru (and a safe default),
 * locale fallback chain, and a missing-key callback.
 *
 * PHP 7.4+, no dependencies.
 */

declare(strict_types=1);

namespace Azanumer\Translator;

class Translator
{
    /** @var string Directory holding <locale>.php files. */
    private $langPath;

    /** @var string Current locale, e.g. 'en'. */
    private $locale;

    /** @var string[] Fallback locales tried in order. */
    private $fallbacks;

    /** @var array<string, array> Loaded language arrays, keyed by locale. */
    private $loaded = array();

    /** @var callable|null Called as ($key, $locale) when a key is missing. */
    private $missingKeyHandler;

    /**
     * @param string   $langPath  Directory with <locale>.php files.
     * @param string   $locale    Default locale.
     * @param string[] $fallbacks Fallback locales, e.g. ['en'].
     */
    public function __construct($langPath, $locale = 'en', array $fallbacks = array('en'))
    {
        $this->langPath  = rtrim($langPath, '/\\');
        $this->locale    = $this->normalizeLocale($locale);
        $this->fallbacks = array_map(array($this, 'normalizeLocale'), $fallbacks);
    }

    /**
     * Change the active locale.
     *
     * @return $this
     */
    public function setLocale($locale)
    {
        $this->locale = $this->normalizeLocale($locale);
        return $this;
    }

    /** @return string */
    public function getLocale()
    {
        return $this->locale;
    }

    /** @return string[] */
    public function getFallbacks()
    {
        return $this->fallbacks;
    }

    /**
     * Set a handler called as ($key, $locale) when a key cannot be found
     * in any locale. Useful for logging untranslated strings.
     *
     * @return $this
     */
    public function onMissingKey(callable $handler)
    {
        $this->missingKeyHandler = $handler;
        return $this;
    }

    /**
     * Translate a key.
     *
     * @param string $key     Dot-notation key, e.g. 'auth.login.title'.
     * @param array  $replace Placeholder replacements (':name' => 'Azan').
     * @param string $locale  Override locale for this call.
     * @return string The translated string, or the key itself when missing.
     */
    public function trans($key, array $replace = array(), $locale = null)
    {
        $locale = $locale !== null ? $this->normalizeLocale($locale) : $this->locale;
        $line = $this->getLine($key, $locale);
        if ($line === null) {
            if ($this->missingKeyHandler !== null) {
                call_user_func($this->missingKeyHandler, $key, $locale);
            }
            return $key;
        }
        if (is_array($line)) {
            // A plural-forms array was passed to trans(): use 'other'.
            $line = isset($line['other']) ? $line['other'] : (string) reset($line);
        }
        return $this->replacePlaceholders((string) $line, $replace);
    }

    /**
     * Translate a key that has plural forms.
     *
     * Language files declare plural forms as an array keyed by CLDR
     * category: zero, one, two, few, many, other.
     *
     *     'apples' => [
     *         'one'   => ':count apple',
     *         'other' => ':count apples',
     *     ],
     *
     * @param string $key     Dot-notation key.
     * @param int    $count   The number that picks the plural form.
     * @param array  $replace Placeholder replacements (':count' is added automatically).
     * @param string $locale  Override locale for this call.
     * @return string
     */
    public function transChoice($key, $count, array $replace = array(), $locale = null)
    {
        $locale = $locale !== null ? $this->normalizeLocale($locale) : $this->locale;
        $line = $this->getLine($key, $locale);
        if ($line === null) {
            if ($this->missingKeyHandler !== null) {
                call_user_func($this->missingKeyHandler, $key, $locale);
            }
            return $key;
        }
        if (!is_array($line)) {
            return $this->replacePlaceholders((string) $line, array_merge(array('count' => $count), $replace));
        }
        $form = $this->pluralForm($locale, (int) $count);
        $text = isset($line[$form]) ? $line[$form] : (isset($line['other']) ? $line['other'] : (string) reset($line));
        return $this->replacePlaceholders((string) $text, array_merge(array('count' => $count), $replace));
    }

    /**
     * Does a key exist in the active locale or any fallback?
     *
     * @param string $key    Dot-notation key.
     * @param string $locale Override locale.
     * @return bool
     */
    public function has($key, $locale = null)
    {
        $locale = $locale !== null ? $this->normalizeLocale($locale) : $this->locale;
        return $this->getLine($key, $locale) !== null;
    }

    /**
     * Locales that have a language file in the lang directory.
     *
     * @return string[]
     */
    public function availableLocales()
    {
        $locales = array();
        if (!is_dir($this->langPath)) {
            return $locales;
        }
        foreach (glob($this->langPath . '/*.php') as $file) {
            $locales[] = basename($file, '.php');
        }
        sort($locales);
        return $locales;
    }

    // -- internals -------------------------------------------------------

    private function normalizeLocale($locale)
    {
        // 'en_US' / 'en-US' -> 'en'. Region-specific files are not loaded;
        // the base language is the lookup key.
        $locale = strtolower(str_replace('_', '-', trim($locale)));
        $parts  = explode('-', $locale);
        return $parts[0];
    }

    /**
     * Find a key in the locale, then each fallback.
     *
     * @return mixed|null
     */
    private function getLine($key, $locale)
    {
        $locales = array_merge(array($locale), $this->fallbacks);
        $locales = array_values(array_unique($locales));
        foreach ($locales as $try) {
            $lines = $this->load($try);
            $value = $this->arrayGet($lines, $key);
            if ($value !== null) {
                return $value;
            }
        }
        return null;
    }

    private function load($locale)
    {
        if (isset($this->loaded[$locale])) {
            return $this->loaded[$locale];
        }
        $file = $this->langPath . '/' . $locale . '.php';
        $lines = array();
        if (is_file($file)) {
            $data = require $file;
            if (is_array($data)) {
                $lines = $data;
            }
        }
        $this->loaded[$locale] = $lines;
        return $lines;
    }

    /**
     * Dot-notation array lookup. Returns null for a missing key; a key
     * whose value is literally null is treated as missing too.
     *
     * @return mixed|null
     */
    private function arrayGet(array $array, $key)
    {
        if (array_key_exists($key, $array)) {
            return $array[$key];
        }
        $segments = explode('.', $key);
        $current = $array;
        foreach ($segments as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return null;
            }
            $current = $current[$segment];
        }
        return $current;
    }

    private function replacePlaceholders($text, array $replace)
    {
        foreach ($replace as $name => $value) {
            $text = str_replace(':' . $name, (string) $value, $text);
        }
        return $text;
    }

    /**
     * CLDR plural category for a locale and count.
     *
     * Rules implemented: en, ur, de (one/other); fr (one for 0 and 1);
     * ar (zero/one/two/few/many/other); ru (one/few/many/other).
     * Any other locale falls back to the English rule.
     *
     * @return string one of: zero, one, two, few, many, other
     */
    private function pluralForm($locale, $count)
    {
        switch ($locale) {
            case 'ar':
                if ($count === 0) {
                    return 'zero';
                }
                if ($count === 1) {
                    return 'one';
                }
                if ($count === 2) {
                    return 'two';
                }
                $mod100 = $count % 100;
                if ($mod100 >= 3 && $mod100 <= 10) {
                    return 'few';
                }
                if ($mod100 >= 11 && $mod100 <= 99) {
                    return 'many';
                }
                return 'other';
            case 'ru':
                $mod10  = $count % 10;
                $mod100 = $count % 100;
                if ($mod10 === 1 && $mod100 !== 11) {
                    return 'one';
                }
                if ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) {
                    return 'few';
                }
                if ($mod10 === 0 || ($mod10 >= 5 && $mod10 <= 9) || ($mod100 >= 11 && $mod100 <= 14)) {
                    return 'many';
                }
                return 'other';
            case 'fr':
                return ($count === 0 || $count === 1) ? 'one' : 'other';
            case 'en':
            case 'ur':
            case 'de':
            default:
                return $count === 1 ? 'one' : 'other';
        }
    }
}
