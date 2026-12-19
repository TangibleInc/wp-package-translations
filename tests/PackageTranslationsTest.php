<?php

use Tangible\PackageTranslations\PackageTranslations;

class PackageTranslationsTest extends WP_UnitTestCase {

  private array $files = [];

  public function set_up(): void {
    parent::set_up();
    PackageTranslations::reset();
  }

  public function tear_down(): void {
    PackageTranslations::reset();
    unset( $GLOBALS['l10n']['my-plugin'], $GLOBALS['l10n']['other-plugin'], $GLOBALS['l10n']['my-package'] );
    foreach ( $this->files as $file ) {
      if ( is_file( $file ) ) {
        unlink( $file );
      }
    }
    parent::tear_down();
  }

  private function translations( string $domain, array $entries ): void {
    $mo = new MO();
    foreach ( $entries as $entry ) {
      $mo->add_entry( new Translation_Entry( $entry ) );
    }
    $GLOBALS['l10n'][ $domain ] = $mo;
  }

  private function map( array $map ): string {
    $file = tempnam( sys_get_temp_dir(), 'i18n-map' );
    file_put_contents( $file, '<?php return ' . var_export( $map, true ) . ';' );
    $this->files[] = $file;
    return $file;
  }

  private function plugin_map( string $plugin = 'my-plugin', string $version = '1.0.0' ): string {
    return $this->map( [
      'domain'   => $plugin,
      'type'     => 'plugins',
      'packages' => [ 'my-package' => [ 'path' => 'jetpack_vendor/acme/my-package', 'ver' => $version ] ],
      'paths'    => [],
    ] );
  }

  public function test_without_an_alias_a_package_string_stays_english(): void {
    $this->translations( 'my-plugin', [ [ 'singular' => 'Colors', 'translations' => [ 'Farben' ] ] ] );

    $this->assertSame( 'Colors', __( 'Colors', 'my-package' ) );
  }

  public function test_a_package_string_translates_from_the_plugins_pack(): void {
    $this->translations( 'my-plugin', [
      [ 'singular' => 'Colors', 'translations' => [ 'Farben' ] ],
      [ 'singular' => 'Compact', 'context' => 'display density', 'translations' => [ 'Kompakt' ] ],
      [ 'singular' => '%d color', 'plural' => '%d colors', 'translations' => [ '%d Farbe', '%d Farben' ] ],
      [ 'singular' => '%d step', 'plural' => '%d steps', 'context' => 'radius', 'translations' => [ '%d Stufe', '%d Stufen' ] ],
    ] );

    PackageTranslations::register( $this->plugin_map() );

    $this->assertSame( 'Farben', __( 'Colors', 'my-package' ) );
    $this->assertSame( 'Kompakt', _x( 'Compact', 'display density', 'my-package' ) );
    $this->assertSame( '%d Farben', _n( '%d color', '%d colors', 3, 'my-package' ) );
    $this->assertSame( '%d Stufe', _nx( '%d step', '%d steps', 1, 'radius', 'my-package' ) );
  }

  public function test_the_packages_own_translation_wins(): void {
    $this->translations( 'my-plugin', [ [ 'singular' => 'Colors', 'translations' => [ 'Farben' ] ] ] );
    $this->translations( 'my-package', [ [ 'singular' => 'Colors', 'translations' => [ 'Couleurs' ] ] ] );

    PackageTranslations::register( $this->plugin_map() );

    $this->assertSame( 'Couleurs', __( 'Colors', 'my-package' ) );
  }

  public function test_an_untranslated_string_stays_english(): void {
    PackageTranslations::register( $this->plugin_map() );

    $this->assertSame( 'Colors', __( 'Colors', 'my-package' ) );
    $this->assertSame( '%d colors', _n( '%d color', '%d colors', 2, 'my-package' ) );
  }

  public function test_the_plugin_bundling_the_newest_copy_wins(): void {
    PackageTranslations::register( $this->plugin_map( 'my-plugin', '1.2.0' ) );
    PackageTranslations::register( $this->plugin_map( 'other-plugin', '1.1.0' ) );
    $this->assertSame( 'my-plugin', PackageTranslations::plugin_domain( 'my-package' ) );

    PackageTranslations::register( $this->plugin_map( 'other-plugin', '1.10.0' ) );
    $this->assertSame( 'other-plugin', PackageTranslations::plugin_domain( 'my-package' ) );
  }

  public function test_a_package_sharing_the_plugins_domain_is_left_alone(): void {
    PackageTranslations::register( $this->map( [
      'domain'   => 'my-plugin',
      'type'     => 'plugins',
      'packages' => [ 'my-plugin' => [ 'path' => '', 'ver' => '1.0.0' ] ],
    ] ) );

    $this->assertNull( PackageTranslations::plugin_domain( 'my-plugin' ) );
    $this->assertSame( 'Colors', __( 'Colors', 'my-plugin' ) );
  }

  public function test_a_missing_or_malformed_map_does_nothing(): void {
    PackageTranslations::register( '/nonexistent/i18n-map.php' );
    PackageTranslations::register( $this->map( [ 'packages' => [ 'my-package' => '1.0.0' ] ] ) );

    $this->assertNull( PackageTranslations::plugin_domain( 'my-package' ) );
  }

  public function test_the_old_map_shape_with_bare_versions_works(): void {
    PackageTranslations::register( $this->map( [ 'domain' => 'my-plugin', 'type' => 'plugins', 'packages' => [ 'my-package' => '1.0.0' ] ] ) );

    $this->assertSame( 'my-plugin', PackageTranslations::plugin_domain( 'my-package' ) );
  }

  public function test_a_script_reads_the_plugins_json_for_the_same_script(): void {
    PackageTranslations::register( $this->plugin_map() );
    $dir = WP_LANG_DIR . '/plugins';
    wp_mkdir_p( $dir );
    $suffix         = '-de_DE-' . md5( 'build/panel.js' ) . '.json';
    $plugin_file    = $dir . '/my-plugin' . $suffix;
    $this->files[]  = $plugin_file;
    file_put_contents( $plugin_file, '{}' );

    $asked = $dir . '/my-package' . $suffix;
    $this->assertSame( $plugin_file, apply_filters( 'load_script_translation_file', $asked, 'panel', 'my-package' ) );
  }

  public function test_a_script_keeps_its_own_file_or_the_original_path(): void {
    PackageTranslations::register( $this->plugin_map() );
    $dir = WP_LANG_DIR . '/plugins';
    wp_mkdir_p( $dir );
    $suffix = '-de_DE-' . md5( 'build/panel.js' ) . '.json';

    // Neither file exists: WordPress gets its own path back and finds nothing, as before.
    $asked = $dir . '/my-package' . $suffix;
    $this->assertSame( $asked, apply_filters( 'load_script_translation_file', $asked, 'panel', 'my-package' ) );

    // The package's own file exists: it wins.
    $this->files[] = $asked;
    file_put_contents( $asked, '{}' );
    $this->files[] = $dir . '/my-plugin' . $suffix;
    file_put_contents( $dir . '/my-plugin' . $suffix, '{}' );
    $this->assertSame( $asked, apply_filters( 'load_script_translation_file', $asked, 'panel', 'my-package' ) );

    // Another domain's script is not touched.
    $this->assertSame( '/x/other-de_DE-abc.json', apply_filters( 'load_script_translation_file', '/x/other-de_DE-abc.json', 'other', 'other' ) );
  }
}
