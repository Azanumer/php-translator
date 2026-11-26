# PHP Translator

A dependency-free translator (i18n) for PHP. Language files are plain PHP arrays — no gettext, no JSON, no build step.

## Usage

```php
require 'src/Translator.php';

use Azanumer\Translator\Translator;

// lang/en.php returns ['welcome' => 'Welcome, :name!', ...]
$tr = new Translator(__DIR__ . '/lang', 'en', ['en']);

echo $tr->trans('welcome', ['name' => 'Azan']); // Welcome, Azan!
echo $tr->trans('auth.login');                  // Log in

// Plural forms (CLDR categories: zero, one, two, few, many, other)
echo $tr->transChoice('apples', 1); // 1 apple
echo $tr->transChoice('apples', 5); // 5 apples

// Switch locale at runtime
$tr->setLocale('ur');
echo $tr->trans('welcome', ['name' => 'Azan']); // Azan، خوش آمدید!
```

## Language files

One file per locale, returning a nested array:

```php
<?php
// lang/en.php
return [
    'welcome' => 'Welcome, :name!',
    'auth' => [
        'login'  => 'Log in',
        'logout' => 'Log out',
    ],
    'apples' => [
        'one'   => ':count apple',
        'other' => ':count apples',
    ],
];
```

- **Dot keys** — `auth.login` reaches nested arrays.
- **Placeholders** — `:name` is replaced from the `$replace` array; `:count` is added automatically by `transChoice()`.
- **Plural rules** — CLDR-style rules for `en`, `ur`, `de` (one/other), `fr` (one for 0 and 1), `ar` (zero/one/two/few/many/other) and `ru` (one/few/many/other). Other locales use the English rule. A form that is missing falls back to `other`.
- **Fallbacks** — a key missing in the active locale is looked up in each fallback locale (default `['en']`); if still missing, the key itself is returned and the `onMissingKey($key, $locale)` handler fires (handy for logging untranslated strings).
- **Locales** — `en_US` / `en-US` are normalized to `en`; `availableLocales()` lists the files in the lang directory.

## API

| Method | Purpose |
|---|---|
| `trans($key, $replace = [], $locale = null)` | Translate a key. |
| `transChoice($key, $count, $replace = [], $locale = null)` | Translate with plural form. |
| `has($key, $locale = null)` | Does the key exist (locale or fallbacks)? |
| `setLocale($locale)` / `getLocale()` | Switch / read the active locale. |
| `onMissingKey($callable)` | Handler for untranslated keys. |
| `availableLocales()` | Locales with a language file. |

## Requirements

PHP 7.4+, no dependencies. Run the example with `php examples/translator-example.php`.

MIT licensed.
