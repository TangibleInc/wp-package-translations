<?php

namespace Tangible\PackageTranslations;

/**
 * Translates a bundled package's strings from the language pack of the plugin that bundles it.
 *
 * A shared package keeps its own text domain (`__( 'Colors', 'tangible-wp-appearance' )`), so
 * every plugin can bundle the same copy. translate.wordpress.org has no project for that domain:
 * it imports the package's strings into the bundling plugin's project instead. So the
 * translations arrive in the plugin's language pack, under the plugin's domain, and WordPress
 * never looks there for the package's domain. This class points it there.
 *
 * - PHP: a lookup in the package's domain that finds nothing tries the plugin's domain.
 * - JavaScript: a script registered with the package's domain
 *   (`wp_set_script_translations( $handle, 'tangible-wp-appearance' )`) reads the plugin's JSON
 *   file for that script, when the package's own file doesn't exist.
 *
 * When several plugins bundle the same package, the plugin bundling the newest version wins. That
 * is the copy the Jetpack Autoloader serves, so its language pack holds the strings in use.
 */
final class PackageTranslations {

  public const VERSION = '0.1.0';

  /**
   * Package domain => [ plugin domain, language pack type, package version ].
   *
   * @var array<string, array{0: string, 1: string, 2: string}>
   */
  private static array $aliases = [];

  private static bool $hooked_scripts = false;

  /**
   * Alias every package in a map written by automattic/jetpack-composer-plugin
   * (`jetpack_vendor/i18n-map.php`). Call it once, from the plugin's main file, after the
   * autoloader. A missing or malformed map does nothing.
   */
  public static function register( string $map_file ): void {
    if ( ! is_readable( $map_file ) ) {
      return;
    }
    $map = require $map_file;
    if ( ! is_array( $map ) || empty( $map['domain'] ) || ! is_array( $map['packages'] ?? null ) ) {
      return;
    }
    $type = (string) ( $map['type'] ?? 'plugins' );
    foreach ( $map['packages'] as $package_domain => $package ) {
      $version = is_array( $package ) ? (string) ( $package['ver'] ?? '0' ) : (string) $package;
      self::alias( (string) $package_domain, (string) $map['domain'], $type, $version );
    }
  }

  /**
   * Translate `$package_domain`'s strings from `$plugin_domain`'s language pack.
   *
   * @param string $type    Where the plugin's language pack lives: 'plugins', 'themes' or 'core'.
   * @param string $version The package's version, so the newest bundled copy wins.
   */
  public static function alias( string $package_domain, string $plugin_domain, string $type, string $version ): void {
    if ( $package_domain === '' || $package_domain === $plugin_domain ) {
      return;
    }
    $known = self::$aliases[ $package_domain ] ?? null;
    if ( $known && version_compare( $version, $known[2], '<=' ) ) {
      return;
    }
    if ( ! $known ) {
      add_filter( "gettext_{$package_domain}", [ self::class, 'gettext' ], 10, 3 );
      add_filter( "gettext_with_context_{$package_domain}", [ self::class, 'gettext_with_context' ], 10, 4 );
      add_filter( "ngettext_{$package_domain}", [ self::class, 'ngettext' ], 10, 5 );
      add_filter( "ngettext_with_context_{$package_domain}", [ self::class, 'ngettext_with_context' ], 10, 6 );
    }
    if ( ! self::$hooked_scripts ) {
      add_filter( 'load_script_translation_file', [ self::class, 'script_translation_file' ], 10, 3 );
      self::$hooked_scripts = true;
    }
    self::$aliases[ $package_domain ] = [ $plugin_domain, $type, $version ];
  }

  /**
   * The plugin domain a package domain reads from, or null.
   */
  public static function plugin_domain( string $package_domain ): ?string {
    return self::$aliases[ $package_domain ][0] ?? null;
  }

  /**
   * Forget every alias and unhook. For tests.
   */
  public static function reset(): void {
    foreach ( array_keys( self::$aliases ) as $domain ) {
      remove_filter( "gettext_{$domain}", [ self::class, 'gettext' ], 10 );
      remove_filter( "gettext_with_context_{$domain}", [ self::class, 'gettext_with_context' ], 10 );
      remove_filter( "ngettext_{$domain}", [ self::class, 'ngettext' ], 10 );
      remove_filter( "ngettext_with_context_{$domain}", [ self::class, 'ngettext_with_context' ], 10 );
    }
    remove_filter( 'load_script_translation_file', [ self::class, 'script_translation_file' ], 10 );
    self::$aliases        = [];
    self::$hooked_scripts = false;
  }

  /** @internal */
  public static function gettext( $translation, $text, $domain ) {
    if ( $translation !== $text || ! isset( self::$aliases[ $domain ] ) ) {
      return $translation;
    }
    // The plugin's translations directly, not __(): its filters stay its own, and nothing recurses.
    return get_translations_for_domain( self::$aliases[ $domain ][0] )->translate( $text );
  }

  /** @internal */
  public static function gettext_with_context( $translation, $text, $context, $domain ) {
    if ( $translation !== $text || ! isset( self::$aliases[ $domain ] ) ) {
      return $translation;
    }
    return get_translations_for_domain( self::$aliases[ $domain ][0] )->translate( $text, $context );
  }

  /** @internal */
  public static function ngettext( $translation, $single, $plural, $number, $domain ) {
    if ( ( $translation !== $single && $translation !== $plural ) || ! isset( self::$aliases[ $domain ] ) ) {
      return $translation;
    }
    return get_translations_for_domain( self::$aliases[ $domain ][0] )->translate_plural( $single, $plural, $number );
  }

  /** @internal */
  public static function ngettext_with_context( $translation, $single, $plural, $number, $context, $domain ) {
    if ( ( $translation !== $single && $translation !== $plural ) || ! isset( self::$aliases[ $domain ] ) ) {
      return $translation;
    }
    return get_translations_for_domain( self::$aliases[ $domain ][0] )->translate_plural( $single, $plural, $number, $context );
  }

  /**
   * WordPress names a script's translation file `{domain}-{locale}-{md5 of the script's path}.json`.
   * The plugin's language pack holds that file under the plugin's domain, with the same hash,
   * because the script ships at the same path in the plugin.
   *
   * @internal
   * @param string|false $file
   */
  public static function script_translation_file( $file, $handle, $domain ) {
    if ( ! is_string( $file ) || ! isset( self::$aliases[ $domain ] ) || is_readable( $file ) ) {
      return $file;
    }
    $name = basename( $file );
    if ( strpos( $name, $domain . '-' ) !== 0 ) {
      return $file;
    }
    [ $plugin_domain, $type ] = self::$aliases[ $domain ];
    $candidate = WP_LANG_DIR . ( $type === 'core' ? '/' : "/{$type}/" ) . $plugin_domain . substr( $name, strlen( $domain ) );
    return is_readable( $candidate ) ? $candidate : $file;
  }
}
