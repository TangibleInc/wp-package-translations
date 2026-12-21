# wp-package-translations

`tangible/wp-package-translations` translates the strings of Composer packages bundled in a WordPress plugin, using that plugin's own language pack.

## The problem

A package shared between plugins keeps its own text domain, so every plugin can bundle the same copy:

```php
__( 'Colors', 'tangible-wp-appearance' );
```

translate.wordpress.org has no project for `tangible-wp-appearance`. It imports every string in a plugin's zip into that plugin's project, whatever the domain (only `vendor/` is skipped, so packages install to `jetpack_vendor/`). The translations arrive in the plugin's language pack, under the plugin's domain, and WordPress never looks there for the package's domain. So the package's strings stay English on every translated site.

## What it does

- **PHP:** a lookup in a package's domain that finds nothing is tried in the plugin's domain. A translation the package has under its own domain still wins.
- **JavaScript:** a script registered with a package's domain (`wp_set_script_translations( $handle, 'tangible-wp-appearance' )`) reads the plugin's JSON file for that script when the package's own file doesn't exist. WordPress names that file after a hash of the script's path in the plugin, so the plugin's pack has it under the same hash.
- **Several plugins, one package:** the plugin bundling the newest version of a package wins. That's the copy the Jetpack Autoloader serves, so its language pack holds the strings in use.

It registers no scripts, prints nothing, and needs no particular WordPress version.

This is the part of `automattic/jetpack-assets`' `alias_textdomains_from_file()` that a plugin needs for translations, without the rest of that package, which registers scripts on every page.

## Use in a plugin

```sh
composer require automattic/jetpack-composer-plugin tangible/wp-package-translations
```

Set the plugin's slug, which is also its text domain:

```json
"extra": {
  "wp-plugin-slug": "my-plugin"
}
```

`automattic/jetpack-composer-plugin` installs every `jetpack-library` package into `jetpack_vendor/` and writes `jetpack_vendor/i18n-map.php`, which lists each package's domain against the plugin's. Pass that map in from the plugin's main file, after the autoloader:

```php
\Tangible\PackageTranslations\PackageTranslations::register( __DIR__ . '/jetpack_vendor/i18n-map.php' );
```

A missing or malformed map does nothing. `PackageTranslations::alias( $package_domain, $plugin_domain, 'plugins', $version )` adds one alias by hand. `PackageTranslations::plugin_domain( $package_domain )` returns the plugin domain a package domain reads from, or null.

## Use by a package

- Set `"type": "jetpack-library"` and `extra.textdomain` in the package's composer.json.
- Use that domain as a string literal in every `__()` call, PHP and JavaScript, so the strings can be extracted. Keep them literal through the JS build, too.
- Ship the built script at a fixed path inside the package's folder, or let the plugin bundle it, and register it with the package's domain.

Plugin Check reports the package's domain as `TextDomainMismatch`. That's expected with this pattern.

## Development

```sh
composer install
WP_TESTS_DB_HOST=127.0.0.1 WP_TESTS_DB_USER=root WP_TESTS_DB_PASSWORD= composer test
```

The tests need an empty MySQL or MariaDB database, `wp_package_translations_test` by default. Every table in it is dropped on each run. CI runs PHP 7.4 on WordPress 7.1 and PHP 8.3 on WordPress 7.2.

## License

GPL-2.0-or-later.
