<?php
/**
 * php-translator example.
 *
 * Run: php examples/translator-example.php
 */

require __DIR__ . '/../src/Translator.php';

use Azanumer\Translator\Translator;

$tr = new Translator(__DIR__ . '/../lang', 'en', array('en'));
$tr->onMissingKey(function ($key, $locale) {
    echo "[missing: {$key} in {$locale}]\n";
});

echo $tr->trans('welcome', array('name' => 'Azan')), PHP_EOL;
echo $tr->trans('auth.login'), PHP_EOL;
echo $tr->transChoice('apples', 1), PHP_EOL;
echo $tr->transChoice('apples', 5), PHP_EOL;
echo $tr->transChoice('comments', 0), PHP_EOL;

echo "--- Urdu ---\n";
$tr->setLocale('ur');
echo $tr->trans('welcome', array('name' => 'Azan')), PHP_EOL;
echo $tr->transChoice('apples', 1), PHP_EOL;
echo $tr->transChoice('apples', 5), PHP_EOL;

// Missing key: falls back to the key itself (and fires the handler).
echo $tr->trans('does.not.exist'), PHP_EOL;

// Missing locale: falls back to English.
echo $tr->trans('welcome', array('name' => 'Azan'), 'de'), PHP_EOL;

echo 'Available locales: ', implode(', ', $tr->availableLocales()), PHP_EOL;
