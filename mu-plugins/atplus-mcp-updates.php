<?php
/**
 * Plugin Name: AT Plus MCP Updates
 * Description: Safe updates for atplus-mcp: lists core/plugin/theme updates, copies the current version aside before updating and puts it back on request. A one-time recovery token restores a backup even when the site no longer boots with its plugins. Records PHP fatal errors. Also reads and edits theme files (with a backup of every write, template-cache and page-cache purge, and detection of asset builds), and updates the AT Plus MCP must-use plugins themselves from files signed with the AT Plus release key.
 * Version: 1.2.0
 *
 * Must-use plugin, used together with atplus-mcp-abilities.php. Backups live in
 * wp-content/atplus-mcp-backups/ for ATPLUS_MCP_BACKUP_DAYS days. Files only: database
 * changes made by an update are not reverted.
 */

defined( 'ABSPATH' ) || exit;

const ATPLUS_MCP_BACKUP_DAYS = 7;
const ATPLUS_MCP_ITEM_PATTERN = '/^[A-Za-z0-9._-]+(\/[A-Za-z0-9._-]+)?$/';
const ATPLUS_MCP_THEME_PATTERN = '/^[A-Za-z0-9._-]{1,100}$/';
const ATPLUS_MCP_THEME_SEGMENT = '/^[A-Za-z0-9_][A-Za-z0-9._-]*$/';
const ATPLUS_MCP_THEME_EXT     = array( 'php', 'css', 'scss', 'less', 'js', 'mjs', 'json', 'html', 'htm', 'twig', 'txt', 'md', 'svg', 'xml' );
const ATPLUS_MCP_THEME_MAX     = 1048576;

// Fatal errors of any request are kept (last 20) so the MCP server can tell whether an update broke
// wp-admin, cron or AJAX even though the public pages still render.
register_shutdown_function(
	static function (): void {
		$error = error_get_last();
		if ( ! $error || ! in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ), true ) ) {
			return;
		}
		try {
			$log   = (array) get_option( 'atplus_mcp_fatals', array() );
			$log[] = array(
				'time'    => time(),
				'message' => substr( (string) strtok( (string) $error['message'], "\n" ), 0, 300 ),
				'file'    => str_replace( ABSPATH, '', (string) $error['file'] ),
				'line'    => (int) $error['line'],
				'uri'     => substr( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), 0, 200 ),
			);
			update_option( 'atplus_mcp_fatals', array_slice( $log, -20 ), false );
		} catch ( Throwable $e ) {
			return;
		}
	}
);

function atplus_mcp_backup_root(): string {
	return WP_CONTENT_DIR . '/atplus-mcp-backups';
}

function atplus_mcp_copy( string $from, string $to ): bool {
	if ( is_link( $from ) ) {
		return @symlink( (string) readlink( $from ), $to );
	}
	if ( is_file( $from ) ) {
		return @copy( $from, $to );
	}
	if ( ! is_dir( $to ) && ! @mkdir( $to, 0755, true ) ) {
		return false;
	}
	foreach ( (array) scandir( $from ) as $name ) {
		if ( '.' !== $name && '..' !== $name && ! atplus_mcp_copy( $from . '/' . $name, $to . '/' . $name ) ) {
			return false;
		}
	}
	return true;
}

function atplus_mcp_delete( string $path ): bool {
	if ( is_link( $path ) || is_file( $path ) ) {
		return @unlink( $path );
	}
	if ( ! is_dir( $path ) ) {
		return true;
	}
	foreach ( (array) scandir( $path ) as $name ) {
		if ( '.' !== $name && '..' !== $name ) {
			atplus_mcp_delete( $path . '/' . $name );
		}
	}
	return @rmdir( $path );
}

// rename() fails across filesystems (symlinked plugin directories), so fall back to copying.
function atplus_mcp_move( string $from, string $to ): bool {
	return @rename( $from, $to ) || ( atplus_mcp_copy( $from, $to ) && atplus_mcp_delete( $from ) );
}

// Directory (or single file) that holds a plugin or theme. The item is validated against
// ATPLUS_MCP_ITEM_PATTERN by every caller, so it cannot leave the plugins/themes directory.
function atplus_mcp_update_target( string $type, string $item ): string {
	if ( 'theme' === $type ) {
		return get_theme_root( $item ) . '/' . $item;
	}
	return WP_PLUGIN_DIR . '/' . ( '.' === dirname( $item ) ? $item : dirname( $item ) );
}

function atplus_mcp_installed_version( string $type, string $item ) {
	if ( 'core' === $type ) {
		require ABSPATH . WPINC . '/version.php';
		return $wp_version;
	}
	$file = 'theme' === $type ? atplus_mcp_update_target( $type, $item ) . '/style.css' : WP_PLUGIN_DIR . '/' . $item;
	if ( ! is_readable( $file ) ) {
		return null;
	}
	return get_file_data( $file, array( 'Version' => 'Version' ) )['Version'];
}

function atplus_mcp_read_manifest( string $id ) {
	if ( ! preg_match( '/^[a-f0-9]{32}$/', $id ) ) {
		return null;
	}
	$manifest = json_decode( (string) @file_get_contents( atplus_mcp_backup_root() . '/' . $id . '/manifest.json' ), true );
	if ( ! is_array( $manifest ) || ( $manifest['id'] ?? '' ) !== $id ) {
		return null;
	}
	if ( 'mcp-plugin' === ( $manifest['type'] ?? '' ) ) {
		foreach ( (array) ( $manifest['files'] ?? array() ) as $file ) {
			if ( ! preg_match( ATPLUS_MCP_SELF_PATTERN, (string) ( $file['name'] ?? '' ) ) ) {
				return null;
			}
		}
		return empty( $manifest['files'] ) ? null : $manifest;
	}
	if ( 'theme-file' === ( $manifest['type'] ?? '' ) ) {
		return preg_match( ATPLUS_MCP_THEME_PATTERN, (string) ( $manifest['item'] ?? '' ) ) && atplus_mcp_theme_path_ok( (string) ( $manifest['path'] ?? '' ) ) ? $manifest : null;
	}
	return ( 'core' === ( $manifest['type'] ?? '' ) || preg_match( ATPLUS_MCP_ITEM_PATTERN, (string) ( $manifest['item'] ?? '' ) ) ) ? $manifest : null;
}

function atplus_mcp_write_manifest( array $manifest ): bool {
	return false !== @file_put_contents( atplus_mcp_backup_root() . '/' . $manifest['id'] . '/manifest.json', wp_json_encode( $manifest ) );
}

function atplus_mcp_list_backups(): array {
	$out = array();
	foreach ( (array) @scandir( atplus_mcp_backup_root() ) as $id ) {
		$manifest = atplus_mcp_read_manifest( (string) $id );
		if ( $manifest ) {
			unset( $manifest['tokenHash'] );
			$out[] = $manifest;
		}
	}
	return $out;
}

function atplus_mcp_prune_backups(): void {
	$root = atplus_mcp_backup_root();
	foreach ( (array) @scandir( $root ) as $id ) {
		if ( ! preg_match( '/^[a-f0-9]{32}$/', (string) $id ) ) {
			continue;
		}
		$manifest = atplus_mcp_read_manifest( $id );
		if ( ( $manifest['created'] ?? (int) @filemtime( $root . '/' . $id ) ) < time() - ATPLUS_MCP_BACKUP_DAYS * DAY_IN_SECONDS ) {
			atplus_mcp_delete( $root . '/' . $id );
		}
	}
}

function atplus_mcp_create_backup( string $type, string $item, string $version, array $input ) {
	$root = atplus_mcp_backup_root();
	$id   = preg_match( '/^[a-f0-9]{32}$/', (string) ( $input['backupId'] ?? '' ) ) ? $input['backupId'] : bin2hex( random_bytes( 16 ) );
	$dir  = $root . '/' . $id;
	if ( file_exists( $dir ) || ! wp_mkdir_p( $dir . '/files' ) ) {
		return new WP_Error( 'atplus_mcp_backup', 'Cannot create the backup directory; nothing was updated.' );
	}
	if ( ! file_exists( $root . '/.htaccess' ) ) {
		@file_put_contents( $root . '/.htaccess', "Require all denied\n" );
		@file_put_contents( $root . '/index.php', "<?php\n" );
	}
	if ( 'core' !== $type ) {
		$target = atplus_mcp_update_target( $type, $item );
		if ( ! atplus_mcp_copy( $target, $dir . '/files/' . basename( $target ) ) ) {
			atplus_mcp_delete( $dir );
			return new WP_Error( 'atplus_mcp_backup', 'Cannot copy the current version (disk space or permissions); nothing was updated.' );
		}
	}
	$manifest = array(
		'id'        => $id,
		'type'      => $type,
		'item'      => $item,
		'version'   => $version,
		'locale'    => get_locale(),
		'active'    => 'plugin' === $type && in_array( $item, (array) get_option( 'active_plugins', array() ), true ),
		'created'   => time(),
		'restored'  => 0,
		'tokenHash' => preg_match( '/^[a-f0-9]{64}$/', (string) ( $input['tokenHash'] ?? '' ) ) ? $input['tokenHash'] : '',
	);
	if ( ! atplus_mcp_write_manifest( $manifest ) ) {
		atplus_mcp_delete( $dir );
		return new WP_Error( 'atplus_mcp_backup', 'Cannot write the backup manifest; nothing was updated.' );
	}
	return $manifest;
}

function atplus_mcp_updates_load_admin(): void {
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
}

function atplus_mcp_branch( string $version ): string {
	return implode( '.', array_slice( explode( '.', $version ), 0, 2 ) );
}

// Newest offers from WordPress.org: within the installed branch (minor) and beyond it (major).
function atplus_mcp_core_offers(): array {
	$current = atplus_mcp_installed_version( 'core', '' );
	$offers  = array( 'minor' => null, 'major' => null );
	$updates = get_site_transient( 'update_core' );
	foreach ( (array) ( $updates->updates ?? array() ) as $update ) {
		if ( ! in_array( $update->response ?? '', array( 'upgrade', 'autoupdate' ), true ) || empty( $update->packages->full ) || ! version_compare( $update->version, $current, '>' ) ) {
			continue;
		}
		$kind = atplus_mcp_branch( $update->version ) === atplus_mcp_branch( $current ) ? 'minor' : 'major';
		if ( ! $offers[ $kind ] || version_compare( $update->version, $offers[ $kind ]->version, '>' ) ) {
			$offers[ $kind ] = $update;
		}
	}
	return $offers;
}

function atplus_mcp_update_status( bool $refresh ): array {
	atplus_mcp_updates_load_admin();
	if ( $refresh ) {
		wp_version_check( array(), true );
		wp_update_plugins();
		wp_update_themes();
	}
	$offers    = atplus_mcp_core_offers();
	$installed = get_plugins();
	$active    = (array) get_option( 'active_plugins', array() );
	$plugins   = array();
	foreach ( (array) ( get_site_transient( 'update_plugins' )->response ?? array() ) as $file => $info ) {
		if ( isset( $installed[ $file ] ) ) {
			$plugins[] = array(
				'file'       => $file,
				'name'       => $installed[ $file ]['Name'],
				'version'    => $installed[ $file ]['Version'],
				'newVersion' => $info->new_version ?? null,
				'active'     => in_array( $file, $active, true ),
				'canUpdate'  => ! empty( $info->package ),
			);
		}
	}
	$all_themes = wp_get_themes();
	$themes     = array();
	foreach ( (array) ( get_site_transient( 'update_themes' )->response ?? array() ) as $stylesheet => $info ) {
		if ( isset( $all_themes[ $stylesheet ] ) ) {
			$themes[] = array(
				'stylesheet' => $stylesheet,
				'name'       => $all_themes[ $stylesheet ]->get( 'Name' ),
				'version'    => $all_themes[ $stylesheet ]->get( 'Version' ),
				'newVersion' => $info['new_version'] ?? null,
				'active'     => in_array( $stylesheet, array( get_stylesheet(), get_template() ), true ),
				'canUpdate'  => ! empty( $info['package'] ),
			);
		}
	}
	return array(
		'home'        => home_url( '/' ),
		'php'         => PHP_VERSION,
		'multisite'   => is_multisite(),
		'filesystem'  => get_filesystem_method(),
		'maintenance' => file_exists( ABSPATH . '.maintenance' ),
		'core'        => array(
			'version' => atplus_mcp_installed_version( 'core', '' ),
			'minor'   => $offers['minor']->version ?? null,
			'major'   => $offers['major']->version ?? null,
		),
		'plugins'     => $plugins,
		'themes'      => $themes,
		'versions'    => array(
			'plugins' => array_map( static fn( $plugin ) => $plugin['Version'], $installed ),
			'themes'  => array_map( static fn( $theme ) => $theme->get( 'Version' ), $all_themes ),
		),
		'fatals'      => array_values( (array) get_option( 'atplus_mcp_fatals', array() ) ),
		'backups'     => array_values( array_filter( atplus_mcp_list_backups(), static fn( $backup ) => 'theme-file' !== $backup['type'] ) ),
	);
}

function atplus_mcp_upgrade_error( $result, WP_Ajax_Upgrader_Skin $skin, string $item ) {
	if ( is_array( $result ) && array_key_exists( $item, $result ) ) {
		$result = $result[ $item ];
	}
	foreach ( array( $result, $skin->result ) as $value ) {
		if ( is_wp_error( $value ) ) {
			return $value->get_error_message();
		}
	}
	if ( $skin->get_errors()->has_errors() ) {
		return implode( '; ', $skin->get_errors()->get_error_messages() );
	}
	return false === $result || null === $result ? 'The update did not run (WordPress could not write its files or found no package).' : null;
}

function atplus_mcp_update_apply( array $input ) {
	$type = (string) $input['type'];
	$item = 'core' === $type ? '' : (string) ( $input['item'] ?? '' );
	if ( is_multisite() ) {
		return new WP_Error( 'atplus_mcp_multisite', 'Multisite is not supported.' );
	}
	if ( 'core' !== $type && ! preg_match( ATPLUS_MCP_ITEM_PATTERN, $item ) ) {
		return new WP_Error( 'atplus_mcp_item', 'Pass the plugin file (akismet/akismet.php) or the theme stylesheet (twentytwentyfive) as item.' );
	}
	atplus_mcp_updates_load_admin();
	if ( 'direct' !== get_filesystem_method() ) {
		return new WP_Error( 'atplus_mcp_filesystem', 'WordPress cannot write its own files on this hosting (it asks for FTP credentials), so it cannot be updated from here.' );
	}
	ignore_user_abort( true );
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 600 );
	}
	atplus_mcp_prune_backups();

	$offer = null;
	if ( 'core' === $type ) {
		wp_version_check();
		$offers = atplus_mcp_core_offers();
		$offer  = ! empty( $input['allowMajor'] ) && $offers['major'] ? $offers['major'] : $offers['minor'];
		if ( ! $offer ) {
			return new WP_Error( 'atplus_mcp_no_update', $offers['major'] ? 'Only a major WordPress update (' . $offers['major']->version . ') is available; pass allowMajor to install it.' : 'WordPress is up to date.' );
		}
	} else {
		$available = (array) ( get_site_transient( 'update_' . $type . 's' )->response ?? array() );
		if ( ! isset( $available[ $item ] ) ) {
			// A rollback drops the cached list of updates; ask WordPress.org again.
			'plugin' === $type ? wp_update_plugins() : wp_update_themes();
			$available = (array) ( get_site_transient( 'update_' . $type . 's' )->response ?? array() );
		}
		$package   = isset( $available[ $item ] ) ? ( (array) $available[ $item ] )['package'] ?? '' : '';
		if ( ! $package ) {
			return new WP_Error( 'atplus_mcp_no_update', isset( $available[ $item ] ) ? 'The update has no download package (a licence is probably required).' : 'No update is available for ' . $item . '.' );
		}
	}
	$from = atplus_mcp_installed_version( $type, $item );
	if ( null === $from ) {
		return new WP_Error( 'atplus_mcp_item', 'Not installed: ' . $item );
	}
	$manifest = atplus_mcp_create_backup( $type, $item, $from, $input );
	if ( is_wp_error( $manifest ) ) {
		return $manifest;
	}

	$skin   = new WP_Ajax_Upgrader_Skin();
	$result = null;
	$thrown = null;
	ob_start(); // Upgraders may print; stray output would corrupt the MCP response.
	try {
		if ( 'core' === $type ) {
			$result = ( new Core_Upgrader( $skin ) )->upgrade( $offer );
		} elseif ( 'plugin' === $type ) {
			// bulk_upgrade keeps an active plugin active (upgrade() would deactivate it).
			$result = ( new Plugin_Upgrader( $skin ) )->bulk_upgrade( array( $item ) );
		} else {
			$result = ( new Theme_Upgrader( $skin ) )->bulk_upgrade( array( $item ) );
		}
	} catch ( Throwable $e ) {
		$thrown = $e->getMessage();
	}
	ob_end_clean();

	$to    = atplus_mcp_installed_version( $type, $item );
	$error = $thrown ?? atplus_mcp_upgrade_error( $result, $skin, $item );
	if ( $to === $from ) {
		atplus_mcp_delete( atplus_mcp_backup_root() . '/' . $manifest['id'] );
	}
	return array(
		'ok'       => null !== $to && $to !== $from,
		'type'     => $type,
		'item'     => $item,
		'from'     => $from,
		'to'       => $to,
		'backupId' => $to === $from ? null : $manifest['id'],
		'error'    => $error ? substr( wp_strip_all_tags( $error ), 0, 500 ) : null,
		'messages' => array_slice( array_map( 'wp_strip_all_tags', $skin->get_upgrade_messages() ), -8 ),
	);
}

// Installs an exact WordPress release over the current files, the same way "Re-install" does.
function atplus_mcp_core_reinstall( string $version, string $locale ) {
	if ( ! preg_match( '/^\d+(\.\d+){1,2}$/', $version ) || ! preg_match( '/^[A-Za-z_]{2,10}$/', $locale ) ) {
		return new WP_Error( 'atplus_mcp_backup', 'Invalid core backup.' );
	}
	atplus_mcp_updates_load_admin();
	$package = 'https://downloads.wordpress.org/release/' . ( 'en_US' === $locale ? '' : $locale . '/' ) . 'wordpress-' . $version . '.zip';
	$offer   = (object) array(
		'response'        => 'reinstall',
		'download'        => $package,
		'locale'          => $locale,
		'current'         => $version,
		'version'         => $version,
		'php_version'     => PHP_VERSION,
		'mysql_version'   => '5.0',
		'new_bundled'     => '',
		'partial_version' => '',
		'packages'        => (object) array( 'full' => $package, 'no_content' => false, 'new_bundled' => false, 'partial' => false, 'rollback' => false ),
	);
	ob_start();
	try {
		$result = ( new Core_Upgrader( new WP_Ajax_Upgrader_Skin() ) )->upgrade( $offer );
	} catch ( Throwable $e ) {
		$result = new WP_Error( 'atplus_mcp_core', $e->getMessage() );
	}
	ob_end_clean();
	return $result;
}

function atplus_mcp_update_restore( array $manifest ) {
	if ( 'theme-file' === $manifest['type'] ) {
		return atplus_mcp_theme_file_restore( $manifest );
	}
	if ( 'mcp-plugin' === $manifest['type'] ) {
		return atplus_mcp_self_restore( $manifest );
	}
	$type = $manifest['type'];
	$item = (string) $manifest['item'];
	if ( empty( $manifest['restored'] ) ) {
		if ( 'core' === $type ) {
			$result = atplus_mcp_core_reinstall( (string) $manifest['version'], (string) $manifest['locale'] );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		} else {
			$target = atplus_mcp_update_target( $type, $item );
			$dir    = atplus_mcp_backup_root() . '/' . $manifest['id'];
			$source = $dir . '/files/' . basename( $target );
			if ( ! file_exists( $source ) ) {
				return new WP_Error( 'atplus_mcp_backup', 'The backup has no files.' );
			}
			if ( file_exists( $target ) && ! atplus_mcp_move( $target, $dir . '/replaced' ) ) {
				return new WP_Error( 'atplus_mcp_restore', 'Cannot move the updated version away (permissions).' );
			}
			if ( ! atplus_mcp_move( $source, $target ) ) {
				atplus_mcp_move( $dir . '/replaced', $target );
				return new WP_Error( 'atplus_mcp_restore', 'Cannot put the previous version back (permissions).' );
			}
			// A failed update may have deactivated the plugin; it was already activated before, so no hooks.
			$active = (array) get_option( 'active_plugins', array() );
			if ( ! empty( $manifest['active'] ) && ! in_array( $item, $active, true ) ) {
				$active[] = $item;
				sort( $active );
				update_option( 'active_plugins', $active );
			}
			delete_site_transient( 'update_' . $type . 's' );
		}
		@unlink( ABSPATH . '.maintenance' );
		if ( function_exists( 'opcache_reset' ) ) {
			@opcache_reset();
		}
		$manifest['restored'] = time();
		atplus_mcp_write_manifest( $manifest );
	}
	return array(
		'restored' => true,
		'type'     => $type,
		'item'     => $item,
		'version'  => atplus_mcp_installed_version( $type, $item ),
	);
}

// ---------------------------------------------------------------------------------------------
// Theme files. Every write keeps the previous content in atplus-mcp-backups/<id>/files/content.bak
// (".bak" so that a copy of a PHP file is never executed by a web server that ignores .htaccess).
// The MCP server checks the site after each write and restores the backup when it broke.

// Why theme files cannot be edited here, or null. edit_themes is removed by DISALLOW_FILE_EDIT
// and DISALLOW_FILE_MODS, so an owner's lock is respected.
function atplus_mcp_theme_lock_reason(): ?string {
	if ( is_multisite() ) {
		return 'Multisite is not supported.';
	}
	if ( ! current_user_can( 'edit_themes' ) ) {
		return 'File editing is disabled on this site (DISALLOW_FILE_EDIT or DISALLOW_FILE_MODS in wp-config.php).';
	}
	atplus_mcp_updates_load_admin();
	if ( 'direct' !== get_filesystem_method() ) {
		return 'WordPress cannot write its own files on this hosting (it asks for FTP credentials).';
	}
	return null;
}

function atplus_mcp_theme_path_ok( string $path ): bool {
	if ( '' === $path || strlen( $path ) > 300 ) {
		return false;
	}
	foreach ( explode( '/', $path ) as $segment ) {
		if ( ! preg_match( ATPLUS_MCP_THEME_SEGMENT, $segment ) || false !== strpos( $segment, '..' ) ) {
			return false;
		}
	}
	return in_array( strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ), ATPLUS_MCP_THEME_EXT, true );
}

function atplus_mcp_inside( string $path, string $dir ): bool {
	return $path === $dir || 0 === strpos( $path, rtrim( $dir, '/' ) . '/' );
}

// Canonical directory of an installed theme.
function atplus_mcp_theme_dir( string $theme ) {
	if ( ! preg_match( ATPLUS_MCP_THEME_PATTERN, $theme ) || '.' === $theme[0] || ! wp_get_theme( $theme )->exists() ) {
		return new WP_Error( 'atplus_mcp_theme', 'Theme not found: ' . $theme . '. Call atplus/theme-files for the list.' );
	}
	$dir = realpath( get_theme_root( $theme ) . '/' . $theme );
	if ( ! $dir || ! is_dir( $dir ) ) {
		return new WP_Error( 'atplus_mcp_theme', 'Theme directory is missing: ' . $theme );
	}
	return $dir;
}

// Absolute path of a file inside a theme. Parent directories that exist must not leave the theme
// (no symlinks); the file itself must be a regular file when it exists.
function atplus_mcp_theme_path( string $dir, string $path, bool $must_exist ) {
	if ( ! atplus_mcp_theme_path_ok( $path ) ) {
		return new WP_Error( 'atplus_mcp_theme_path', 'Use a relative path inside the theme with an allowed extension (' . implode( ', ', ATPLUS_MCP_THEME_EXT ) . '); no dot-files, no "..".' );
	}
	$abs    = $dir . '/' . $path;
	$parent = $dir;
	foreach ( array_slice( explode( '/', $path ), 0, -1 ) as $segment ) {
		$parent .= '/' . $segment;
		if ( ! file_exists( $parent ) && ! is_link( $parent ) ) {
			break;
		}
		if ( is_link( $parent ) || ! is_dir( $parent ) || ! atplus_mcp_inside( (string) realpath( $parent ), $dir ) ) {
			return new WP_Error( 'atplus_mcp_theme_path', 'The path goes through a link or a file: ' . $path );
		}
	}
	if ( is_link( $abs ) || ( file_exists( $abs ) && ! is_file( $abs ) ) ) {
		return new WP_Error( 'atplus_mcp_theme_path', 'Not a regular file: ' . $path );
	}
	if ( $must_exist && ! is_file( $abs ) ) {
		return new WP_Error( 'atplus_mcp_theme_missing', 'File does not exist: ' . $path );
	}
	return $abs;
}

// Files of a theme, without node_modules, vendor checkouts (.git) and dot-files. Links are not followed.
function atplus_mcp_theme_files( string $dir, int $limit = 3000 ): array {
	$files     = array();
	$truncated = false;
	$walk      = static function ( string $base, string $prefix ) use ( &$walk, &$files, &$truncated, $limit ): void {
		$names = @scandir( $base );
		foreach ( is_array( $names ) ? $names : array() as $name ) {
			if ( '.' === $name[0] || 'node_modules' === $name ) {
				continue;
			}
			if ( count( $files ) >= $limit ) {
				$truncated = true;
				return;
			}
			$abs = $base . '/' . $name;
			if ( is_link( $abs ) ) {
				continue;
			}
			if ( is_dir( $abs ) ) {
				$walk( $abs, $prefix . $name . '/' );
			} elseif ( is_file( $abs ) ) {
				$files[ $prefix . $name ] = array(
					'size'     => (int) @filesize( $abs ),
					'modified' => gmdate( 'c', (int) @filemtime( $abs ) ),
				);
			}
		}
	};
	$walk( $dir, '' );
	return array( $files, $truncated );
}

function atplus_mcp_theme_header( string $css, string $name ): string {
	return preg_match( '/^[ \t\/*#@]*' . preg_quote( $name, '/' ) . ':(.*)$/mi', substr( $css, 0, 8192 ), $m ) ? trim( preg_replace( '/\s*(?:\*\/|\?>).*/', '', $m[1] ) ) : '';
}

// Refuses content that would certainly break the site: PHP syntax errors, invalid JSON, a style.css
// that no longer declares the theme or changes its parent.
function atplus_mcp_theme_validate( string $path, string $content, ?string $old ) {
	if ( strlen( $content ) > ATPLUS_MCP_THEME_MAX ) {
		return new WP_Error( 'atplus_mcp_theme_content', 'File exceeds 1 MiB.' );
	}
	if ( false !== strpos( $content, "\0" ) || ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $content, 'UTF-8' ) ) ) {
		return new WP_Error( 'atplus_mcp_theme_content', 'Only UTF-8 text is accepted.' );
	}
	$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
	if ( 'php' === $ext ) {
		try {
			token_get_all( $content, TOKEN_PARSE );
		} catch ( Throwable $e ) {
			return new WP_Error( 'atplus_mcp_theme_syntax', 'PHP syntax error: ' . $e->getMessage() . ' on line ' . $e->getLine() . '. Nothing was written.' );
		}
	}
	if ( 'json' === $ext ) {
		json_decode( $content );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return new WP_Error( 'atplus_mcp_theme_syntax', 'Invalid JSON: ' . json_last_error_msg() . '. Nothing was written.' );
		}
	}
	if ( 'style.css' === $path ) {
		if ( '' === atplus_mcp_theme_header( $content, 'Theme Name' ) ) {
			return new WP_Error( 'atplus_mcp_theme_header', 'style.css must keep its "Theme Name:" header, otherwise WordPress no longer sees the theme. Nothing was written.' );
		}
		if ( null !== $old && atplus_mcp_theme_header( $content, 'Template' ) !== atplus_mcp_theme_header( $old, 'Template' ) ) {
			return new WP_Error( 'atplus_mcp_theme_header', 'Changing "Template:" in style.css switches the parent theme; do it in wp-admin. Nothing was written.' );
		}
	}
	return null;
}

// Writes next to the target and renames, so visitors never get half a file.
function atplus_mcp_theme_put( string $abs, string $content, int $mode ): bool {
	$tmp = dirname( $abs ) . '/.atplus-tmp-' . bin2hex( random_bytes( 6 ) );
	if ( false === @file_put_contents( $tmp, $content ) ) {
		@unlink( $tmp );
		return false;
	}
	@chmod( $tmp, $mode );
	if ( ! @rename( $tmp, $abs ) ) {
		@unlink( $tmp );
		return false;
	}
	if ( function_exists( 'opcache_invalidate' ) ) {
		@opcache_invalidate( $abs, true );
	}
	return true;
}

function atplus_mcp_theme_backup( string $theme, string $dir, string $path, string $abs, array $input ) {
	atplus_mcp_prune_backups();
	$root = atplus_mcp_backup_root();
	$id   = preg_match( '/^[a-f0-9]{32}$/', (string) ( $input['backupId'] ?? '' ) ) ? $input['backupId'] : bin2hex( random_bytes( 16 ) );
	$bak  = $root . '/' . $id;
	if ( file_exists( $bak ) || ! wp_mkdir_p( $bak . '/files' ) ) {
		return new WP_Error( 'atplus_mcp_backup', 'Cannot create the backup directory; nothing was written.' );
	}
	if ( ! file_exists( $root . '/.htaccess' ) ) {
		@file_put_contents( $root . '/.htaccess', "Require all denied\n" );
		@file_put_contents( $root . '/index.php', "<?php\n" );
	}
	$existed = is_file( $abs );
	if ( $existed && ! @copy( $abs, $bak . '/files/content.bak' ) ) {
		atplus_mcp_delete( $bak );
		return new WP_Error( 'atplus_mcp_backup', 'Cannot copy the current file (disk space or permissions); nothing was written.' );
	}
	$manifest = array(
		'id'        => $id,
		'type'      => 'theme-file',
		'item'      => $theme,
		'path'      => $path,
		'dir'       => $dir,
		'existed'   => $existed,
		'sha256'    => $existed ? hash_file( 'sha256', $abs ) : null,
		'mode'      => $existed ? ( fileperms( $abs ) & 0777 ) : 0644,
		'created'   => time(),
		'restored'  => 0,
		'tokenHash' => preg_match( '/^[a-f0-9]{64}$/', (string) ( $input['tokenHash'] ?? '' ) ) ? $input['tokenHash'] : '',
	);
	if ( ! atplus_mcp_write_manifest( $manifest ) ) {
		atplus_mcp_delete( $bak );
		return new WP_Error( 'atplus_mcp_backup', 'Cannot write the backup manifest; nothing was written.' );
	}
	return $manifest;
}

// Shared by the write, delete and restore abilities.
function atplus_mcp_theme_target( array $input, bool $must_exist ) {
	$reason = atplus_mcp_theme_lock_reason();
	if ( $reason ) {
		return new WP_Error( 'atplus_mcp_theme_locked', $reason );
	}
	$theme = (string) ( $input['theme'] ?? '' );
	$dir   = atplus_mcp_theme_dir( $theme );
	if ( is_wp_error( $dir ) ) {
		return $dir;
	}
	$path = (string) ( $input['path'] ?? '' );
	$abs  = atplus_mcp_theme_path( $dir, $path, $must_exist );
	if ( is_wp_error( $abs ) ) {
		return $abs;
	}
	$sha = is_file( $abs ) ? hash_file( 'sha256', $abs ) : null;
	if ( ( $input['expectedSha256'] ?? null ) !== $sha ) {
		return new WP_Error( 'atplus_mcp_theme_changed', null === $sha ? 'File does not exist yet; pass expectedSha256=null to create it.' : 'File changed since it was read (sha256 is now ' . $sha . '). Read it again.' );
	}
	return compact( 'theme', 'dir', 'path', 'abs', 'sha' );
}

function atplus_mcp_theme_file_write( array $input ) {
	$target = atplus_mcp_theme_target( $input, false );
	if ( is_wp_error( $target ) ) {
		return $target;
	}
	$content = base64_decode( (string) ( $input['contentBase64'] ?? '' ), true );
	if ( false === $content ) {
		return new WP_Error( 'atplus_mcp_theme_content', 'contentBase64 is not valid base64.' );
	}
	$old   = null === $target['sha'] ? null : (string) file_get_contents( $target['abs'] );
	$error = atplus_mcp_theme_validate( $target['path'], $content, $old );
	if ( $error ) {
		return $error;
	}
	if ( $old === $content ) {
		return new WP_Error( 'atplus_mcp_theme_same', 'The file already has this content.' );
	}
	$manifest = atplus_mcp_theme_backup( $target['theme'], $target['dir'], $target['path'], $target['abs'], $input );
	if ( is_wp_error( $manifest ) ) {
		return $manifest;
	}
	if ( ! is_dir( dirname( $target['abs'] ) ) && ! wp_mkdir_p( dirname( $target['abs'] ) ) ) {
		return new WP_Error( 'atplus_mcp_theme_write', 'Cannot create the folder (permissions); nothing was written.' );
	}
	if ( ! atplus_mcp_theme_put( $target['abs'], $content, (int) $manifest['mode'] ) ) {
		return new WP_Error( 'atplus_mcp_theme_write', 'Cannot write the file (permissions or disk space); it is unchanged.' );
	}
	delete_transient( atplus_mcp_build_key( $target['theme'] ) );
	return array(
		'backupId'     => $manifest['id'],
		'created'      => null === $target['sha'],
		'sha256Before' => $target['sha'],
		'sha256After'  => hash( 'sha256', $content ),
		'size'         => strlen( $content ),
		'kind'         => atplus_mcp_theme_kind( atplus_mcp_theme_build( $target['theme'], $target['dir'] ), $target['path'] ),
		'purge'        => false === ( $input['purge'] ?? true ) ? null : atplus_mcp_theme_purge( $target['theme'], array( $target['path'] ) ),
	);
}

function atplus_mcp_theme_file_delete( array $input ) {
	$target = atplus_mcp_theme_target( $input, true );
	if ( is_wp_error( $target ) ) {
		return $target;
	}
	$manifest = atplus_mcp_theme_backup( $target['theme'], $target['dir'], $target['path'], $target['abs'], $input );
	if ( is_wp_error( $manifest ) ) {
		return $manifest;
	}
	if ( ! @unlink( $target['abs'] ) ) {
		return new WP_Error( 'atplus_mcp_theme_write', 'Cannot delete the file (permissions); it is unchanged.' );
	}
	if ( function_exists( 'opcache_invalidate' ) ) {
		@opcache_invalidate( $target['abs'], true );
	}
	delete_transient( atplus_mcp_build_key( $target['theme'] ) );
	return array(
		'backupId'     => $manifest['id'],
		'deleted'      => true,
		'sha256Before' => $target['sha'],
		'purge'        => atplus_mcp_theme_purge( $target['theme'], array( $target['path'] ) ),
	);
}

// Also called by the recovery request, before plugins and the theme are loaded: it relies only on
// the manifest (the theme directory recorded at backup time must still lie inside wp-content).
function atplus_mcp_theme_file_restore( array $manifest ) {
	$dir = realpath( (string) $manifest['dir'] );
	if ( ! $dir || ! atplus_mcp_inside( $dir, (string) realpath( WP_CONTENT_DIR ) ) || basename( $dir ) !== $manifest['item'] ) {
		return new WP_Error( 'atplus_mcp_backup', 'The theme directory of this backup is gone.' );
	}
	$abs = atplus_mcp_theme_path( $dir, (string) $manifest['path'], false );
	if ( is_wp_error( $abs ) ) {
		return $abs;
	}
	if ( empty( $manifest['restored'] ) ) {
		if ( $manifest['existed'] ) {
			$content = @file_get_contents( atplus_mcp_backup_root() . '/' . $manifest['id'] . '/files/content.bak' );
			if ( false === $content ) {
				return new WP_Error( 'atplus_mcp_backup', 'The backup has no file.' );
			}
			if ( ! is_dir( dirname( $abs ) ) ) {
				wp_mkdir_p( dirname( $abs ) );
			}
			if ( ! atplus_mcp_theme_put( $abs, $content, (int) $manifest['mode'] ) ) {
				return new WP_Error( 'atplus_mcp_restore', 'Cannot put the previous file back (permissions).' );
			}
		} elseif ( is_file( $abs ) && ! @unlink( $abs ) ) {
			return new WP_Error( 'atplus_mcp_restore', 'Cannot remove the file created by the edit (permissions).' );
		} elseif ( function_exists( 'opcache_invalidate' ) ) {
			@opcache_invalidate( $abs, true );
		}
		$manifest['restored'] = time();
		atplus_mcp_write_manifest( $manifest );
		delete_transient( atplus_mcp_build_key( (string) $manifest['item'] ) );
	}
	return array(
		'restored'  => true,
		'type'      => 'theme-file',
		'item'      => $manifest['item'],
		'theme'     => $manifest['item'],
		'path'      => $manifest['path'],
		'existsNow' => is_file( $abs ),
		'sha256'    => is_file( $abs ) ? hash_file( 'sha256', $abs ) : null,
		'purge'     => atplus_mcp_theme_purge( (string) $manifest['item'], array( (string) $manifest['path'] ), $dir ),
	);
}

function atplus_mcp_theme_backups(): array {
	$out = array();
	foreach ( atplus_mcp_list_backups() as $backup ) {
		if ( 'theme-file' === $backup['type'] ) {
			$out[] = array(
				'backupId' => $backup['id'],
				'theme'    => $backup['item'],
				'path'     => $backup['path'],
				'existed'  => $backup['existed'],
				'created'  => gmdate( 'c', (int) $backup['created'] ),
				'restored' => $backup['restored'] ? gmdate( 'c', (int) $backup['restored'] ) : null,
			);
		}
	}
	usort( $out, static fn( $a, $b ) => strcmp( $b['created'], $a['created'] ) );
	return $out;
}

// ---------------------------------------------------------------------------------------------
// Build and cache detection: what a visitor actually gets may come from a compiled template cache,
// a build output, a CSS file compiled on the site, or a page/asset cache.

const ATPLUS_MCP_CACHE_PLUGINS = array(
	'wp-rocket'               => array( 'WP Rocket', 'page' ),
	'litespeed-cache'         => array( 'LiteSpeed Cache', 'page' ),
	'w3-total-cache'          => array( 'W3 Total Cache', 'page' ),
	'wp-super-cache'          => array( 'WP Super Cache', 'page' ),
	'wp-fastest-cache'        => array( 'WP Fastest Cache', 'page' ),
	'autoptimize'             => array( 'Autoptimize', 'assets' ),
	'sg-cachepress'           => array( 'SiteGround Optimizer', 'page' ),
	'hummingbird-performance' => array( 'Hummingbird', 'page' ),
	'wp-hummingbird'          => array( 'Hummingbird', 'page' ),
	'breeze'                  => array( 'Breeze', 'page' ),
	'cache-enabler'           => array( 'Cache Enabler', 'page' ),
	'swift-performance'       => array( 'Swift Performance', 'page' ),
	'swift-performance-lite'  => array( 'Swift Performance', 'page' ),
	'elementor'               => array( 'Elementor', 'css-files' ),
);

function atplus_mcp_active_plugin_dirs(): array {
	return array_map( static fn( $file ) => dirname( (string) $file ), (array) get_option( 'active_plugins', array() ) );
}

// Directories holding compiled templates of Twig (Timber) or Blade (Sage/Acorn), inside wp-content.
function atplus_mcp_template_cache( string $dir, array $files ): ?array {
	$twig  = (bool) preg_grep( '/\.twig$/', $files );
	$blade = (bool) preg_grep( '/\.blade\.php$/', $files );
	if ( ! $twig && ! $blade ) {
		return null;
	}
	$engine     = $twig ? 'twig' : 'blade';
	$candidates = array();
	if ( $twig ) {
		$filtered = apply_filters( 'timber/cache/location', null );
		if ( is_string( $filtered ) ) {
			$candidates[] = $filtered;
		}
		array_push( $candidates, WP_CONTENT_DIR . '/cache/timber', $dir . '/cache', $dir . '/vendor/timber/timber/cache/twig', WP_PLUGIN_DIR . '/timber-library/cache/twig', WP_CONTENT_DIR . '/vendor/timber/timber/cache/twig' );
	} else {
		if ( function_exists( 'config' ) && class_exists( 'Roots\Acorn\Application' ) ) {
			try {
				$compiled = config( 'view.compiled' );
				if ( is_string( $compiled ) ) {
					$candidates[] = $compiled;
				}
			} catch ( Throwable $e ) {
				unset( $e );
			}
		}
		array_push( $candidates, WP_CONTENT_DIR . '/cache/acorn/framework/views', $dir . '/storage/framework/views' );
	}
	$content = (string) realpath( WP_CONTENT_DIR );
	foreach ( $candidates as $candidate ) {
		$real = realpath( $candidate );
		if ( $real && is_dir( $real ) && atplus_mcp_inside( $real, $content ) ) {
			return array(
				'engine'     => $engine,
				'dir'        => str_replace( $content, 'wp-content', $real ),
				'abs'        => $real,
				'files'      => count( (array) glob( $real . '/{*,*/*,*/*/*}.php', GLOB_BRACE ) ),
				'autoReload' => 'twig' === $engine && class_exists( 'Timber\Timber' ) ? ! empty( Timber\Timber::$auto_reload ?? null ) : null,
			);
		}
	}
	return array( 'engine' => $engine, 'dir' => null, 'abs' => null, 'files' => 0, 'autoReload' => null );
}

// Pairs "source -> output" from source maps (sources inside the theme) and same-named scss/less -> css.
function atplus_mcp_asset_build( string $dir, array $files ): array {
	$tool     = array();
	$scripts  = array();
	$package  = $dir . '/package.json';
	if ( is_file( $package ) && filesize( $package ) <= 262144 ) {
		$json    = json_decode( (string) file_get_contents( $package ), true );
		$scripts = array_values( array_intersect( array_keys( (array) ( $json['scripts'] ?? array() ) ), array( 'build', 'dev', 'watch', 'production', 'prod', 'start' ) ) );
		$deps    = array_keys( array_merge( (array) ( $json['dependencies'] ?? array() ), (array) ( $json['devDependencies'] ?? array() ) ) );
		foreach ( array( 'vite', 'webpack', 'laravel-mix', 'gulp', 'sass', 'node-sass', 'less', 'postcss', 'tailwindcss', 'esbuild', 'rollup', 'parcel', '@wordpress/scripts' ) as $name ) {
			if ( in_array( $name, $deps, true ) ) {
				$tool[] = $name;
			}
		}
	}
	$manifests = array_values( array_filter( array( 'mix-manifest.json', 'dist/manifest.json', 'public/manifest.json', 'build/manifest.json', 'assets/manifest.json', 'webpack.config.js', 'vite.config.js', 'vite.config.ts', 'gulpfile.js' ), static fn( $f ) => is_file( $dir . '/' . $f ) ) );
	$pairs     = array();
	// Vite writes <outDir>/.vite/manifest.json (a dot-folder, so not in $files): source (relative to the
	// theme root) -> hashed output file and the CSS it imports. Only these outputs are current; older
	// hashed copies left in outDir are plain files.
	$dirs = array( '' => true );
	foreach ( $files as $file ) {
		$parts = explode( '/', $file );
		for ( $depth = 1; $depth < min( count( $parts ), 4 ); $depth++ ) {
			$dirs[ implode( '/', array_slice( $parts, 0, $depth ) ) ] = true;
		}
	}
	foreach ( array_keys( $dirs ) as $out ) {
		$manifest = $dir . '/' . ( '' === $out ? '' : $out . '/' ) . '.vite/manifest.json';
		if ( count( $manifests ) >= 20 || ! is_file( $manifest ) || is_link( $manifest ) || filesize( $manifest ) > 1048576 ) {
			continue;
		}
		$manifests[] = ( '' === $out ? '' : $out . '/' ) . '.vite/manifest.json';
		foreach ( (array) json_decode( (string) file_get_contents( $manifest ), true ) as $key => $entry ) {
			$source = (string) ( $entry['src'] ?? $key );
			if ( ! is_array( $entry ) || ! in_array( $source, $files, true ) ) {
				continue;
			}
			foreach ( array_merge( array( (string) ( $entry['file'] ?? '' ) ), array_map( 'strval', (array) ( $entry['css'] ?? array() ) ) ) as $output ) {
				$output = ( '' === $out ? '' : $out . '/' ) . $output;
				if ( '' !== $output && $output !== $source && in_array( $output, $files, true ) ) {
					$pairs[ $source . '>' . $output ] = array( 'source' => $source, 'output' => $output );
				}
			}
		}
	}
	$maps      = 0;
	foreach ( $files as $file ) {
		if ( ! preg_match( '/\.(css|js|mjs)$/', $file ) || $maps >= 200 ) {
			continue;
		}
		$map = is_file( $dir . '/' . $file . '.map' ) ? $file . '.map' : null;
		if ( ! $map ) {
			$tail = (string) @file_get_contents( $dir . '/' . $file, false, null, max( 0, (int) @filesize( $dir . '/' . $file ) - 512 ) );
			if ( preg_match( '/sourceMappingURL=([A-Za-z0-9._\/-]+\.map)/', $tail, $m ) ) {
				$candidate = ltrim( dirname( $file ) . '/' . $m[1], './' );
				$map       = in_array( $candidate, $files, true ) ? $candidate : null;
			}
		}
		if ( ! $map || @filesize( $dir . '/' . $map ) > 262144 ) {
			continue;
		}
		++$maps;
		$data = json_decode( (string) @file_get_contents( $dir . '/' . $map ), true );
		foreach ( array_slice( (array) ( $data['sources'] ?? array() ), 0, 50 ) as $source ) {
			$source = preg_replace( '#^(webpack://[^/]*/|webpack:///|vite://|file://)#', '', (string) $source );
			$source = preg_replace( '#\?.*$#', '', $source );
			$real   = realpath( dirname( $dir . '/' . $map ) . '/' . ( (string) ( $data['sourceRoot'] ?? '' ) ) . '/' . $source ) ?: realpath( $dir . '/' . ltrim( $source, './' ) );
			if ( $real && atplus_mcp_inside( $real, $dir ) && is_file( $real ) ) {
				$relative = substr( $real, strlen( $dir ) + 1 );
				if ( $relative !== $file && false === strpos( $relative, 'node_modules/' ) ) {
					$pairs[ $relative . '>' . $file ] = array( 'source' => $relative, 'output' => $file );
				}
			}
		}
	}
	$css = array();
	foreach ( $files as $file ) {
		if ( preg_match( '/\.css$/', $file ) ) {
			$css[ basename( $file, '.css' ) ][] = $file;
		}
	}
	// Same name counts only where builds put it: the same folder, a parallel folder (scss/ -> css/,
	// dist/, build/), or a top-level sass|scss|less folder compiled into the theme root (_s: sass/style.scss
	// -> style.css). Otherwise every block's style.scss would "produce" the theme's style.css.
	foreach ( $files as $file ) {
		if ( ! preg_match( '/(^|\/)([^_\/][^\/]*)\.(scss|less)$/', $file, $m ) ) {
			continue;
		}
		$from = '.' === dirname( $file ) ? '' : dirname( $file );
		$dirs = array( $from, preg_replace( '#(^|/)(scss|sass|less|styles?)(/|$)#', '$1css$3', $from ) );
		foreach ( array( 'css', 'dist', 'build', 'dist/css', 'build/css', 'assets/css', 'public/css' ) as $out ) {
			$dirs[] = preg_replace( '#(^|/)(scss|sass|less|src)(/.*)?$#', '$1' . $out, $from );
		}
		if ( preg_match( '#^(assets/)?(scss|sass|less)$#', $from ) ) {
			$dirs[] = '';
		}
		foreach ( $css[ $m[2] ] ?? array() as $output ) {
			if ( in_array( '.' === dirname( $output ) ? '' : dirname( $output ), $dirs, true ) ) {
				$pairs[ $file . '>' . $output ] = array( 'source' => $file, 'output' => $output );
			}
		}
	}
	return array(
		'tool'      => $tool,
		'scripts'   => $scripts,
		'manifests' => $manifests,
		'pairs'     => array_values( array_slice( $pairs, 0, 200 ) ),
	);
}

// CSS compiled by PHP while the site runs.
function atplus_mcp_runtime_compilers( string $dir ): array {
	$plugins = atplus_mcp_active_plugin_dirs();
	$uploads = wp_upload_dir( null, false );
	$base    = (string) ( $uploads['basedir'] ?? WP_CONTENT_DIR . '/uploads' );
	$out     = array();
	if ( in_array( 'wp-scss', $plugins, true ) ) {
		$options = (array) get_option( 'wpscss_options', array() );
		$out[]   = array( 'name' => 'WP-SCSS', 'outputDir' => ! empty( $options['css_dir'] ) ? $dir . '/' . trim( (string) $options['css_dir'], '/' ) : null );
	}
	if ( in_array( 'wp-less', $plugins, true ) ) {
		$out[] = array( 'name' => 'WP-LESS', 'outputDir' => $base . '/wp-less' );
	}
	if ( ! $out && ( class_exists( 'ScssPhp\ScssPhp\Compiler' ) || class_exists( 'scssc' ) || is_dir( $dir . '/vendor/scssphp' ) ) ) {
		$out[] = array( 'name' => 'scssphp', 'outputDir' => null );
	}
	if ( in_array( 'elementor', $plugins, true ) ) {
		$out[] = array( 'name' => 'Elementor', 'outputDir' => $base . '/elementor/css' );
	}
	if ( in_array( 'kirki', $plugins, true ) || class_exists( 'Kirki' ) ) {
		$out[] = array( 'name' => 'Kirki', 'outputDir' => $base . '/kirki-css' );
	}
	if ( in_array( 'redux-framework', $plugins, true ) || class_exists( 'Redux' ) ) {
		$out[] = array( 'name' => 'Redux', 'outputDir' => $base . '/redux' );
	}
	$content = (string) realpath( WP_CONTENT_DIR );
	foreach ( $out as &$compiler ) {
		$real                  = $compiler['outputDir'] ? realpath( $compiler['outputDir'] ) : false;
		$compiler['outputDir'] = $real && atplus_mcp_inside( $real, $content ) ? $real : null;
	}
	return $out;
}

function atplus_mcp_caches(): array {
	$out = array();
	if ( defined( 'WP_CACHE' ) && WP_CACHE && is_file( WP_CONTENT_DIR . '/advanced-cache.php' ) ) {
		$out['advanced-cache'] = array( 'name' => 'advanced-cache.php (WP_CACHE)', 'kind' => 'page', 'purgeable' => false );
	}
	if ( is_file( WP_CONTENT_DIR . '/object-cache.php' ) ) {
		$out['object-cache'] = array( 'name' => 'Object cache (object-cache.php)', 'kind' => 'object', 'purgeable' => true );
	}
	foreach ( atplus_mcp_active_plugin_dirs() as $slug ) {
		if ( isset( ATPLUS_MCP_CACHE_PLUGINS[ $slug ] ) ) {
			list( $name, $kind ) = ATPLUS_MCP_CACHE_PLUGINS[ $slug ];
			$out[ $slug ]        = array( 'name' => $name, 'kind' => $kind, 'purgeable' => true );
		}
	}
	// A page-cache drop-in is purged through its plugin; the drop-in alone is reported only.
	if ( isset( $out['advanced-cache'] ) && count( array_filter( $out, static fn( $c ) => 'page' === $c['kind'] ) ) > 1 ) {
		unset( $out['advanced-cache'] );
	}
	return array_values( $out );
}

// A new version of this plugin may detect more, so its file time is part of the key.
function atplus_mcp_build_key( string $theme ): string {
	return 'atplus_mcp_build_' . md5( $theme . '|' . (int) @filemtime( __FILE__ ) );
}

function atplus_mcp_theme_build( string $theme, string $dir ): array {
	$key    = atplus_mcp_build_key( $theme );
	$cached = get_transient( $key );
	if ( is_array( $cached ) && ( $cached['dir'] ?? '' ) === $dir ) {
		return $cached;
	}
	list( $files ) = atplus_mcp_theme_files( $dir );
	$names         = array_keys( $files );
	$build         = array(
		'dir'              => $dir,
		'templateCache'    => atplus_mcp_template_cache( $dir, $names ),
		'assetBuild'       => atplus_mcp_asset_build( $dir, $names ),
		'runtimeCompilers' => atplus_mcp_runtime_compilers( $dir ),
		'caches'           => atplus_mcp_caches(),
	);
	set_transient( $key, $build, 10 * MINUTE_IN_SECONDS );
	return $build;
}

// plain | source | compiled | template, and the file it is built from / into.
function atplus_mcp_theme_kind( array $build, string $path ): array {
	if ( preg_match( '/(\.twig|\.blade\.php)$/', $path ) ) {
		return array( 'kind' => 'template', 'pair' => null );
	}
	foreach ( $build['assetBuild']['pairs'] as $pair ) {
		if ( $pair['output'] === $path ) {
			return array( 'kind' => 'compiled', 'pair' => $pair['source'] );
		}
	}
	foreach ( $build['assetBuild']['pairs'] as $pair ) {
		if ( $pair['source'] === $path ) {
			return array( 'kind' => 'source', 'pair' => $pair['output'] );
		}
	}
	if ( preg_match( '/\.(scss|less)$/', $path ) ) {
		return array( 'kind' => 'source', 'pair' => null );
	}
	return array( 'kind' => 'plain', 'pair' => null );
}

function atplus_mcp_public_build( array $build ): array {
	unset( $build['dir'] );
	if ( $build['templateCache'] ) {
		unset( $build['templateCache']['abs'] );
	}
	$content = (string) realpath( WP_CONTENT_DIR );
	foreach ( $build['runtimeCompilers'] as &$compiler ) {
		$compiler['outputDir'] = $compiler['outputDir'] ? str_replace( $content, 'wp-content', $compiler['outputDir'] ) : null;
	}
	return $build;
}

// Removes PHP files (compiled templates) or CSS files (runtime compiler output) inside a directory.
function atplus_mcp_clear_dir( ?string $dir, string $pattern ): int {
	$content = (string) realpath( WP_CONTENT_DIR );
	if ( ! $dir || ! atplus_mcp_inside( $dir, $content ) || $dir === $content || ! is_dir( $dir ) ) {
		return 0;
	}
	$count = 0;
	$items = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $items as $item ) {
		if ( ! $item->isFile() || $item->isLink() || ! preg_match( $pattern, $item->getFilename() ) ) {
			continue;
		}
		// Twig/Blade recompile into the same file name, so OPcache would keep serving the old template.
		if ( function_exists( 'opcache_invalidate' ) && '.php' === substr( $item->getFilename(), -4 ) ) {
			@opcache_invalidate( $item->getPathname(), true );
		}
		if ( @unlink( $item->getPathname() ) ) {
			++$count;
		}
	}
	return $count;
}

// After a change of theme files: drop compiled templates, runtime-compiled CSS of edited sources and
// every page/asset/object cache that can be purged from PHP. Before plugins are loaded (recovery
// request) only file-based caches of known plugins are removed; purgedPartially tells the server to
// call atplus/theme-cache-purge again once the site answers.
function atplus_mcp_theme_purge( string $theme, array $paths, ?string $dir = null ): array {
	$result   = array( 'purged' => array(), 'failed' => array(), 'clearedTemplateCache' => 0, 'clearedCompilerOutput' => 0 );
	$recovery = ! did_action( 'plugins_loaded' );
	try {
		$dir = $dir ?: ( $recovery ? null : atplus_mcp_theme_dir( $theme ) );
		if ( is_string( $dir ) ) {
			$build = $recovery ? null : atplus_mcp_theme_build( $theme, $dir );
			$kinds = $build ? array_map( static fn( $p ) => atplus_mcp_theme_kind( $build, $p )['kind'], $paths ) : array();
			if ( $build && ( ! $paths || in_array( 'template', $kinds, true ) ) && ! empty( $build['templateCache']['abs'] ) ) {
				$result['clearedTemplateCache'] = atplus_mcp_clear_dir( $build['templateCache']['abs'], '/\.php$/' );
				if ( class_exists( 'Timber\Loader' ) && method_exists( 'Timber\Loader', 'clear_cache_twig' ) ) {
					( new Timber\Loader() )->clear_cache_twig();
				}
			}
			if ( $build && in_array( 'source', $kinds, true ) ) {
				foreach ( $build['runtimeCompilers'] as $compiler ) {
					if ( 'Elementor' !== $compiler['name'] ) {
						$result['clearedCompilerOutput'] += atplus_mcp_clear_dir( $compiler['outputDir'], '/\.css(\.map)?$/' );
					}
				}
			}
		}
	} catch ( Throwable $e ) {
		$result['failed'][] = 'template cache: ' . substr( $e->getMessage(), 0, 200 );
	}
	if ( $recovery ) {
		$host = (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_HOST );
		$base = WP_CONTENT_DIR . '/cache';
		foreach ( array( 'WP Rocket' => $base . '/wp-rocket/' . $host, 'WP Super Cache' => $base . '/supercache/' . $host, 'WP Fastest Cache' => $base . '/all', 'Cache Enabler' => $base . '/cache-enabler/' . $host ) as $name => $path ) {
			$real = realpath( $path );
			if ( $host && $real && atplus_mcp_inside( $real, (string) realpath( $base ) ) && atplus_mcp_delete( $real ) ) {
				$result['purged'][] = $name . ' (files)';
			}
		}
		$result['purgedPartially'] = true;
		return $result;
	}
	$purgers = array(
		'WP Rocket'            => static function () {
			if ( ! function_exists( 'rocket_clean_domain' ) ) {
				return false;
			}
			rocket_clean_domain();
			if ( function_exists( 'rocket_clean_minify' ) ) {
				rocket_clean_minify();
			}
			return true;
		},
		'LiteSpeed Cache'      => static fn() => ( defined( 'LSCWP_V' ) || class_exists( 'LiteSpeed\Core' ) ) && ( do_action( 'litespeed_purge_all' ) || true ),
		'W3 Total Cache'       => static fn() => function_exists( 'w3tc_flush_all' ) && ( w3tc_flush_all() || true ),
		'WP Super Cache'       => static fn() => function_exists( 'wp_cache_clear_cache' ) && ( wp_cache_clear_cache() || true ),
		'WP Fastest Cache'     => static fn() => class_exists( 'WpFastestCache' ) && ( do_action( 'wpfc_clear_all_cache', true ) || true ),
		'Autoptimize'          => static fn() => class_exists( 'autoptimizeCache' ) && ( autoptimizeCache::clearall() || true ),
		'SiteGround Optimizer' => static function () {
			if ( function_exists( 'sg_cachepress_purge_everything' ) ) {
				sg_cachepress_purge_everything();
				return true;
			}
			return function_exists( 'sg_cachepress_purge_cache' ) && ( sg_cachepress_purge_cache() || true );
		},
		'Hummingbird'          => static fn() => ( defined( 'WPHB_VERSION' ) || class_exists( 'WP_Hummingbird' ) ) && ( do_action( 'wphb_clear_page_cache' ) || true ),
		'Breeze'               => static fn() => defined( 'BREEZE_VERSION' ) && ( do_action( 'breeze_clear_all_cache' ) || true ),
		'Cache Enabler'        => static fn() => class_exists( 'Cache_Enabler' ) && ( do_action( 'cache_enabler_clear_complete_cache' ) || true ),
		'Swift Performance'    => static fn() => class_exists( 'Swift_Performance_Cache' ) && method_exists( 'Swift_Performance_Cache', 'clear_all_cache' ) && ( Swift_Performance_Cache::clear_all_cache() || true ),
		'Elementor'            => static function () {
			if ( ! class_exists( 'Elementor\Plugin' ) || empty( Elementor\Plugin::$instance->files_manager ) ) {
				return false;
			}
			Elementor\Plugin::$instance->files_manager->clear_cache();
			return true;
		},
		'Object cache'         => static fn() => wp_using_ext_object_cache() && ( wp_cache_flush() || true ),
	);
	foreach ( $purgers as $name => $purge ) {
		try {
			if ( $purge() ) {
				$result['purged'][] = $name;
			}
		} catch ( Throwable $e ) {
			$result['failed'][] = $name . ': ' . substr( $e->getMessage(), 0, 200 );
		}
	}
	return $result;
}

// ---------------------------------------------------------------------------------------------
// Updates of the AT Plus MCP must-use plugins themselves (wp-content/mu-plugins/atplus-*.php).
// Only files signed with the AT Plus release key are written: an application password alone cannot
// put arbitrary PHP on the site. The signature covers file name, version and sha256; a file is never
// replaced by an older version. Every write keeps the previous files in atplus-mcp-backups/<id>/files/
// as <name>.bak; atplus/update-rollback and the recovery request put them back.
// Runs also where DISALLOW_FILE_MODS / DISALLOW_FILE_EDIT lock wp-admin edits (owner's choice
// 2026-12-14: the MCP plugin must stay updatable from the chat); define ATPLUS_MCP_SELF_UPDATE as
// false in wp-config.php to switch it off.

const ATPLUS_MCP_SELF_PATTERN = '/^atplus-[a-z0-9-]{1,60}\.php$/';
const ATPLUS_MCP_SIGNING_KEYS = array( '7noZKEm9r9BJcsPC5xsu04DxDtobLa2Z1fJDREqxHOs=' ); // Ed25519 public keys, base64.

function atplus_mcp_self_dir(): string {
	return rtrim( (string) ( realpath( WPMU_PLUGIN_DIR ) ?: WPMU_PLUGIN_DIR ), '/' );
}

function atplus_mcp_self_version( string $content ): string {
	return preg_match( '/^[ \t\/*#@]*Version:\s*([0-9][0-9A-Za-z.+-]*)/mi', substr( $content, 0, 8192 ), $m ) ? $m[1] : '';
}

function atplus_mcp_sodium(): bool {
	if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) && is_file( ABSPATH . WPINC . '/sodium_compat/autoload.php' ) ) {
		require_once ABSPATH . WPINC . '/sodium_compat/autoload.php';
	}
	return function_exists( 'sodium_crypto_sign_verify_detached' );
}

function atplus_mcp_self_signed( string $name, string $version, string $sha, string $signature ): bool {
	$signature = base64_decode( $signature, true );
	if ( false === $signature || 64 !== strlen( $signature ) || ! atplus_mcp_sodium() ) {
		return false;
	}
	$message = "atplus-mcp-plugin\n" . $name . "\n" . $version . "\n" . $sha;
	foreach ( ATPLUS_MCP_SIGNING_KEYS as $key ) {
		try {
			if ( sodium_crypto_sign_verify_detached( $signature, $message, (string) base64_decode( $key ) ) ) {
				return true;
			}
		} catch ( Throwable $e ) {
			continue;
		}
	}
	return false;
}

function atplus_mcp_self_lock_reason(): ?string {
	if ( defined( 'ATPLUS_MCP_SELF_UPDATE' ) && ! ATPLUS_MCP_SELF_UPDATE ) {
		return 'MCP plugin updates are switched off on this site (ATPLUS_MCP_SELF_UPDATE in wp-config.php).';
	}
	if ( ! atplus_mcp_sodium() ) {
		return 'This PHP cannot check signatures (no sodium); upload the files over FTP.';
	}
	if ( ! is_dir( WPMU_PLUGIN_DIR ) || ! wp_is_writable( WPMU_PLUGIN_DIR ) ) {
		return 'PHP cannot write wp-content/mu-plugins on this hosting; upload the files over FTP.';
	}
	return null;
}

function atplus_mcp_self_status(): array {
	$dir   = atplus_mcp_self_dir();
	$files = array();
	foreach ( (array) @scandir( $dir ) as $name ) {
		$abs = $dir . '/' . $name;
		if ( ! preg_match( ATPLUS_MCP_SELF_PATTERN, (string) $name ) || is_link( $abs ) || ! is_file( $abs ) ) {
			continue;
		}
		$content = (string) @file_get_contents( $abs );
		$files[] = array(
			'name'     => $name,
			'version'  => atplus_mcp_self_version( $content ),
			'sha256'   => hash( 'sha256', $content ),
			'size'     => strlen( $content ),
			'modified' => gmdate( 'c', (int) @filemtime( $abs ) ),
			'writable' => wp_is_writable( $abs ),
		);
	}
	$backups = array();
	foreach ( atplus_mcp_list_backups() as $backup ) {
		if ( 'mcp-plugin' === $backup['type'] ) {
			$backups[] = array(
				'backupId' => $backup['id'],
				'files'    => array_column( $backup['files'], 'version', 'name' ),
				'created'  => gmdate( 'c', (int) $backup['created'] ),
				'restored' => $backup['restored'] ? gmdate( 'c', (int) $backup['restored'] ) : null,
			);
		}
	}
	usort( $backups, static fn( $a, $b ) => strcmp( $b['created'], $a['created'] ) );
	$reason = atplus_mcp_self_lock_reason();
	return array(
		'selfUpdate'   => ! $reason,
		'lockedReason' => $reason,
		'muPluginsDir' => str_replace( ABSPATH, '', $dir ),
		'files'        => $files,
		'backups'      => $backups,
		'php'          => PHP_VERSION,
	);
}

// Puts the previous files back (a file that did not exist before is removed). Also called by the
// recovery request; relies only on the manifest.
function atplus_mcp_self_restore( array $manifest ) {
	$dir = atplus_mcp_self_dir();
	if ( (string) realpath( (string) $manifest['dir'] ) !== $dir ) {
		return new WP_Error( 'atplus_mcp_backup', 'The mu-plugins directory of this backup is gone.' );
	}
	if ( empty( $manifest['restored'] ) ) {
		$failed = array();
		foreach ( $manifest['files'] as $file ) {
			$abs = $dir . '/' . $file['name'];
			if ( $file['existed'] ) {
				$content = @file_get_contents( atplus_mcp_backup_root() . '/' . $manifest['id'] . '/files/' . $file['name'] . '.bak' );
				if ( false === $content || ! atplus_mcp_theme_put( $abs, $content, (int) $file['mode'] ) ) {
					$failed[] = $file['name'];
				}
			} elseif ( is_file( $abs ) && ! @unlink( $abs ) ) {
				$failed[] = $file['name'];
			} elseif ( function_exists( 'opcache_invalidate' ) ) {
				@opcache_invalidate( $abs, true );
			}
		}
		if ( $failed ) {
			return new WP_Error( 'atplus_mcp_restore', 'Cannot put back ' . implode( ', ', $failed ) . ' (permissions). Copies: wp-content/atplus-mcp-backups/' . $manifest['id'] . '/files/<name>.bak' );
		}
		$manifest['restored'] = time();
		atplus_mcp_write_manifest( $manifest );
	}
	$versions = array();
	foreach ( $manifest['files'] as $file ) {
		$abs                        = $dir . '/' . $file['name'];
		$versions[ $file['name'] ] = is_file( $abs ) ? atplus_mcp_self_version( (string) file_get_contents( $abs ) ) : null;
	}
	return array(
		'restored' => true,
		'type'     => 'mcp-plugin',
		'item'     => 'mu-plugins',
		'files'    => $versions,
	);
}

// input files: [{ name, version, contentBase64, signature }]. Checks everything before writing anything.
function atplus_mcp_self_update( array $input ) {
	$reason = atplus_mcp_self_lock_reason();
	if ( $reason ) {
		return new WP_Error( 'atplus_mcp_self_locked', $reason );
	}
	$dir      = atplus_mcp_self_dir();
	$prepared = array();
	$same     = array();
	foreach ( (array) ( $input['files'] ?? array() ) as $file ) {
		$name    = (string) ( $file['name'] ?? '' );
		$version = (string) ( $file['version'] ?? '' );
		$content = base64_decode( (string) ( $file['contentBase64'] ?? '' ), true );
		if ( ! preg_match( ATPLUS_MCP_SELF_PATTERN, $name ) || isset( $prepared[ $name ] ) || in_array( $name, $same, true ) ) {
			return new WP_Error( 'atplus_mcp_self_file', 'Invalid or repeated file name: ' . $name . '. Nothing was written.' );
		}
		if ( false === $content || '' === $version || atplus_mcp_self_version( $content ) !== $version ) {
			return new WP_Error( 'atplus_mcp_self_file', $name . ': content or Version header does not match. Nothing was written.' );
		}
		$sha = hash( 'sha256', $content );
		if ( ! atplus_mcp_self_signed( $name, $version, $sha, (string) ( $file['signature'] ?? '' ) ) ) {
			return new WP_Error( 'atplus_mcp_self_signature', $name . ': not signed with the AT Plus release key. Nothing was written.' );
		}
		$abs = $dir . '/' . $name;
		if ( is_link( $abs ) || ( file_exists( $abs ) && ! is_file( $abs ) ) ) {
			return new WP_Error( 'atplus_mcp_self_file', $name . ' is not a regular file on the site. Nothing was written.' );
		}
		$old = is_file( $abs ) ? (string) file_get_contents( $abs ) : null;
		if ( null !== $old && hash( 'sha256', $old ) === $sha ) {
			$same[] = $name;
			continue;
		}
		$from = null === $old ? null : atplus_mcp_self_version( $old );
		if ( $from && version_compare( $version, $from, '<' ) ) {
			return new WP_Error( 'atplus_mcp_self_older', $name . ': the site has ' . $from . ', newer than ' . $version . '. Nothing was written.' );
		}
		try {
			token_get_all( $content, TOKEN_PARSE );
		} catch ( Throwable $e ) {
			return new WP_Error( 'atplus_mcp_self_syntax', $name . ': PHP syntax error on line ' . $e->getLine() . ' for PHP ' . PHP_VERSION . ': ' . $e->getMessage() . '. Nothing was written.' );
		}
		$prepared[ $name ] = compact( 'name', 'version', 'content', 'sha', 'abs', 'old', 'from' );
	}
	if ( ! $prepared ) {
		return array( 'backupId' => null, 'files' => array(), 'unchanged' => $same );
	}

	atplus_mcp_prune_backups();
	$root = atplus_mcp_backup_root();
	$id   = preg_match( '/^[a-f0-9]{32}$/', (string) ( $input['backupId'] ?? '' ) ) ? $input['backupId'] : bin2hex( random_bytes( 16 ) );
	$bak  = $root . '/' . $id;
	if ( file_exists( $bak ) || ! wp_mkdir_p( $bak . '/files' ) ) {
		return new WP_Error( 'atplus_mcp_backup', 'Cannot create the backup directory; nothing was written.' );
	}
	if ( ! file_exists( $root . '/.htaccess' ) ) {
		@file_put_contents( $root . '/.htaccess', "Require all denied\n" );
		@file_put_contents( $root . '/index.php', "<?php\n" );
	}
	$files = array();
	foreach ( $prepared as $p ) {
		if ( null !== $p['old'] && false === @file_put_contents( $bak . '/files/' . $p['name'] . '.bak', $p['old'] ) ) {
			atplus_mcp_delete( $bak );
			return new WP_Error( 'atplus_mcp_backup', 'Cannot copy ' . $p['name'] . ' (disk space or permissions); nothing was written.' );
		}
		$files[] = array(
			'name'    => $p['name'],
			'existed' => null !== $p['old'],
			'version' => $p['from'],
			'sha256'  => null === $p['old'] ? null : hash( 'sha256', $p['old'] ),
			'mode'    => null === $p['old'] ? 0644 : ( fileperms( $p['abs'] ) & 0777 ),
		);
	}
	$manifest = array(
		'id'        => $id,
		'type'      => 'mcp-plugin',
		'item'      => 'mu-plugins',
		'dir'       => $dir,
		'files'     => $files,
		'created'   => time(),
		'restored'  => 0,
		'tokenHash' => preg_match( '/^[a-f0-9]{64}$/', (string) ( $input['tokenHash'] ?? '' ) ) ? $input['tokenHash'] : '',
	);
	if ( ! atplus_mcp_write_manifest( $manifest ) ) {
		atplus_mcp_delete( $bak );
		return new WP_Error( 'atplus_mcp_backup', 'Cannot write the backup manifest; nothing was written.' );
	}
	$out = array();
	foreach ( array_values( $prepared ) as $i => $p ) {
		if ( ! atplus_mcp_theme_put( $p['abs'], $p['content'], (int) $files[ $i ]['mode'] ) ) {
			$back = atplus_mcp_self_restore( $manifest );
			return new WP_Error( 'atplus_mcp_self_write', 'Cannot write ' . $p['name'] . ' (permissions or disk space). ' . ( is_wp_error( $back ) ? $back->get_error_message() : 'Files written before it were put back.' ) );
		}
		$out[] = array(
			'name'         => $p['name'],
			'from'         => $p['from'],
			'to'           => $p['version'],
			'created'      => null === $p['old'],
			'sha256Before' => $files[ $i ]['sha256'],
			'sha256After'  => $p['sha'],
		);
	}
	return array( 'backupId' => $id, 'files' => $out, 'unchanged' => $same );
}

// Recovery: POST / with "X-Atplus-Recovery: <backupId>.<token>". The token was chosen by the MCP
// server before the update and only its hash is stored here; it can do nothing but restore that one
// backup. Must-use plugins load before regular plugins and the theme, so this still works when one of
// them throws a fatal error on every request.
function atplus_mcp_recovery_respond( $result ): void {
	http_response_code( is_wp_error( $result ) ? 500 : 200 );
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Cache-Control: no-store' );
	echo json_encode( is_wp_error( $result ) ? array( 'restored' => false, 'error' => $result->get_error_message() ) : $result );
	exit;
}

if ( isset( $_SERVER['HTTP_X_ATPLUS_RECOVERY'] ) && 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
	$atplus_mcp_recovery = null;
	if ( preg_match( '/^([a-f0-9]{32})\.([a-f0-9]{64})$/', (string) $_SERVER['HTTP_X_ATPLUS_RECOVERY'], $atplus_mcp_match ) ) {
		$atplus_mcp_recovery = atplus_mcp_read_manifest( $atplus_mcp_match[1] );
		if ( $atplus_mcp_recovery && ( empty( $atplus_mcp_recovery['tokenHash'] ) || ! hash_equals( $atplus_mcp_recovery['tokenHash'], hash( 'sha256', $atplus_mcp_match[2] ) ) || $atplus_mcp_recovery['created'] < time() - ATPLUS_MCP_BACKUP_DAYS * DAY_IN_SECONDS ) ) {
			$atplus_mcp_recovery = null;
		}
	}
	if ( ! $atplus_mcp_recovery ) {
		http_response_code( 403 );
		exit;
	}
	if ( 'core' !== $atplus_mcp_recovery['type'] ) {
		atplus_mcp_recovery_respond( atplus_mcp_update_restore( $atplus_mcp_recovery ) );
	}
	// Reinstalling core needs a booted WordPress: finish loading it without plugins and without a theme.
	add_filter( 'pre_option_active_plugins', '__return_empty_array' );
	add_filter( 'pre_option_template', static fn() => 'atplus-mcp-recovery' );
	add_filter( 'pre_option_stylesheet', static fn() => 'atplus-mcp-recovery' );
	add_action( 'init', static fn() => atplus_mcp_recovery_respond( atplus_mcp_update_restore( $atplus_mcp_recovery ) ), 0 );
}

add_action(
	'wp_abilities_api_init',
	static function (): void {
		if ( ! function_exists( 'atplus_mcp_meta' ) ) {
			return;
		}
		$backup_id = array( 'type' => 'string', 'pattern' => '^[a-f0-9]{32}$' );

		wp_register_ability(
			'atplus/update-status',
			array(
				'label'               => 'Available updates',
				'description'         => 'Lists available WordPress core (minor and major), plugin and theme updates, installed versions, recent PHP fatal errors and the backups kept by atplus/update-apply. refresh=false skips asking WordPress.org.',
				'category'            => 'atplus-admin',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array( 'refresh' => array( 'type' => 'boolean', 'default' => true ) ),
					'additionalProperties' => false,
				),
				'execute_callback'    => static fn( $input ) => atplus_mcp_update_status( (bool) ( $input['refresh'] ?? true ) ),
				'permission_callback' => 'atplus_mcp_can_manage',
				'meta'                => atplus_mcp_meta( true, false ),
			)
		);

		wp_register_ability(
			'atplus/update-apply',
			array(
				'label'               => 'Update core, a plugin or a theme',
				'description'         => 'Copies the current version to wp-content/atplus-mcp-backups, then updates one plugin (item = plugin file), one theme (item = stylesheet) or WordPress core (minor release; allowMajor for the next major). Returns the versions and a backupId for atplus/update-rollback. Does not check that the site still works: the MCP server tool wp_update does that and rolls back automatically.',
				'category'            => 'atplus-admin',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'type'       => array( 'type' => 'string', 'enum' => array( 'core', 'plugin', 'theme' ) ),
						'item'       => array( 'type' => 'string', 'maxLength' => 200 ),
						'allowMajor' => array( 'type' => 'boolean' ),
						'backupId'   => $backup_id,
						'tokenHash'  => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
					),
					'required'             => array( 'type' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => static fn( $input ) => atplus_mcp_update_apply( (array) $input ),
				'permission_callback' => 'atplus_mcp_can_manage',
				'meta'                => atplus_mcp_meta( false, true ),
			)
		);

		wp_register_ability(
			'atplus/update-rollback',
			array(
				'label'               => 'Roll back an update',
				'description'         => 'Puts back the plugin or theme files saved by atplus/update-apply, or reinstalls the previous WordPress release for a core backup. Files only; database changes made by the update stay.',
				'category'            => 'atplus-admin',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array( 'backupId' => $backup_id ),
					'required'             => array( 'backupId' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => static function ( $input ) {
					$manifest = atplus_mcp_read_manifest( (string) $input['backupId'] );
					if ( ! $manifest ) {
						return new WP_Error( 'atplus_mcp_backup', 'Backup not found (backups are kept for ' . ATPLUS_MCP_BACKUP_DAYS . ' days).' );
					}
					ignore_user_abort( true );
					if ( function_exists( 'set_time_limit' ) ) {
						@set_time_limit( 600 );
					}
					return atplus_mcp_update_restore( $manifest );
				},
				'permission_callback' => 'atplus_mcp_can_manage',
				'meta'                => atplus_mcp_meta( false, true ),
			)
		);
		$can_edit = static fn() => atplus_mcp_can_manage() && current_user_can( 'edit_themes' );
		$theme    = array( 'type' => 'string', 'pattern' => '^[A-Za-z0-9._-]{1,100}$' );
		$path     = array( 'type' => 'string', 'maxLength' => 300 );
		$sha      = array( 'type' => array( 'string', 'null' ), 'pattern' => '^[a-f0-9]{64}$' );
		$token    = array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' );
		// default: some MCP Adapter copies (the one bundled with WooCommerce) pass a call without
		// parameters as null, which fails "input is not of type object" unless a default fills it in.
		$schema   = static fn( array $properties, array $required ) => array(
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => $properties,
			'required'             => $required,
			'additionalProperties' => false,
		);

		wp_register_ability(
			'atplus/theme-files',
			array(
				'label'               => 'Theme files',
				'description'         => 'Without theme: installed themes (stylesheet, name, version, parent, active), whether theme files can be edited here (lockedReason) and the recent theme-file backups. With theme: its files (path, size, modified, kind = plain|source|compiled|template, pair = the file it is built from/into) and build = template cache (Twig/Blade), asset build (sass/vite/webpack… with source->output pairs), CSS compiled on the site, page/asset/object caches.',
				'category'            => 'atplus-admin',
				'input_schema'        => $schema( array( 'theme' => $theme ), array() ),
				'execute_callback'    => static function ( $input ) {
					$reason = atplus_mcp_theme_lock_reason();
					if ( empty( $input['theme'] ) ) {
						$themes = array();
						foreach ( wp_get_themes() as $stylesheet => $info ) {
							$themes[] = array(
								'stylesheet' => $stylesheet,
								'name'       => $info->get( 'Name' ),
								'version'    => $info->get( 'Version' ),
								'parent'     => $info->get_template() !== $stylesheet ? $info->get_template() : null,
								'active'     => get_stylesheet() === $stylesheet ? 'active' : ( get_template() === $stylesheet ? 'parent of active' : null ),
								'writable'   => wp_is_writable( $info->get_stylesheet_directory() ),
							);
						}
						return array( 'editable' => ! $reason, 'lockedReason' => $reason, 'themes' => $themes, 'backups' => atplus_mcp_theme_backups() );
					}
					$dir = atplus_mcp_theme_dir( (string) $input['theme'] );
					if ( is_wp_error( $dir ) ) {
						return $dir;
					}
					list( $files, $truncated ) = atplus_mcp_theme_files( $dir );
					$build                     = atplus_mcp_theme_build( (string) $input['theme'], $dir );
					$list                      = array();
					foreach ( $files as $file => $info ) {
						$list[] = array( 'path' => $file ) + $info + atplus_mcp_theme_kind( $build, $file ) + array( 'editable' => atplus_mcp_theme_path_ok( $file ) );
					}
					return array( 'theme' => $input['theme'], 'editable' => ! $reason, 'lockedReason' => $reason, 'files' => $list, 'truncated' => $truncated, 'build' => atplus_mcp_public_build( $build ) );
				},
				'permission_callback' => 'atplus_mcp_can_manage',
				'meta'                => atplus_mcp_meta( true, false ),
			)
		);

		wp_register_ability(
			'atplus/theme-build-info',
			array(
				'label'               => 'Theme build and caches',
				'description'         => 'How the theme output is produced: template cache (Twig/Blade engine, cache directory), asset build (package.json tools, manifests, source->output pairs from source maps and scss/less names), CSS compiled on the site (WP-SCSS, WP-LESS, scssphp, Elementor, Kirki, Redux) and caches that are purged after theme edits.',
				'category'            => 'atplus-admin',
				'input_schema'        => $schema( array( 'theme' => $theme ), array( 'theme' ) ),
				'execute_callback'    => static function ( $input ) {
					$dir = atplus_mcp_theme_dir( (string) $input['theme'] );
					return is_wp_error( $dir ) ? $dir : atplus_mcp_public_build( atplus_mcp_theme_build( (string) $input['theme'], $dir ) );
				},
				'permission_callback' => 'atplus_mcp_can_manage',
				'meta'                => atplus_mcp_meta( true, false ),
			)
		);

		wp_register_ability(
			'atplus/theme-file-read',
			array(
				'label'               => 'Read a theme file',
				'description'         => 'Returns a theme file (at most 1 MiB) as base64 with its sha256 (pass it as expectedSha256 when writing) and kind/pair. Works also where editing is disabled.',
				'category'            => 'atplus-admin',
				'input_schema'        => $schema( array( 'theme' => $theme, 'path' => $path ), array( 'theme', 'path' ) ),
				'execute_callback'    => static function ( $input ) {
					$dir = atplus_mcp_theme_dir( (string) $input['theme'] );
					$abs = is_wp_error( $dir ) ? $dir : atplus_mcp_theme_path( $dir, (string) $input['path'], true );
					if ( is_wp_error( $abs ) ) {
						return $abs;
					}
					if ( filesize( $abs ) > ATPLUS_MCP_THEME_MAX ) {
						return new WP_Error( 'atplus_mcp_theme_content', 'File exceeds 1 MiB.' );
					}
					$content = (string) file_get_contents( $abs );
					return array(
						'theme'         => $input['theme'],
						'path'          => $input['path'],
						'sha256'        => hash( 'sha256', $content ),
						'size'          => strlen( $content ),
						'modified'      => gmdate( 'c', (int) filemtime( $abs ) ),
						'contentBase64' => base64_encode( $content ),
					) + atplus_mcp_theme_kind( atplus_mcp_theme_build( (string) $input['theme'], $dir ), (string) $input['path'] );
				},
				'permission_callback' => 'atplus_mcp_can_manage', // Reading is allowed where DISALLOW_FILE_EDIT blocks editing.
				'meta'                => atplus_mcp_meta( true, false ),
			)
		);

		wp_register_ability(
			'atplus/theme-file-write',
			array(
				'label'               => 'Write a theme file',
				'description'         => 'Creates or replaces one theme file. expectedSha256 = sha256 from atplus/theme-file-read (null for a new file). PHP syntax, JSON and the style.css header are checked first; the previous content is backed up; then template caches and page caches are purged. Does not check the site: use the MCP server tool wp_theme_file_write, which does and rolls back.',
				'category'            => 'atplus-admin',
				'input_schema'        => $schema( array( 'theme' => $theme, 'path' => $path, 'contentBase64' => array( 'type' => 'string' ), 'expectedSha256' => $sha, 'backupId' => $backup_id, 'tokenHash' => $token, 'purge' => array( 'type' => 'boolean' ) ), array( 'theme', 'path', 'contentBase64', 'expectedSha256' ) ),
				'execute_callback'    => static fn( $input ) => atplus_mcp_theme_file_write( (array) $input ),
				'permission_callback' => $can_edit,
				'meta'                => atplus_mcp_meta( false, false ),
			)
		);

		wp_register_ability(
			'atplus/theme-file-delete',
			array(
				'label'               => 'Delete a theme file',
				'description'         => 'Deletes one theme file after backing it up (atplus/theme-file-restore brings it back), then purges caches.',
				'category'            => 'atplus-admin',
				'input_schema'        => $schema( array( 'theme' => $theme, 'path' => $path, 'expectedSha256' => $sha, 'backupId' => $backup_id, 'tokenHash' => $token ), array( 'theme', 'path', 'expectedSha256' ) ),
				'execute_callback'    => static fn( $input ) => atplus_mcp_theme_file_delete( (array) $input ),
				'permission_callback' => $can_edit,
				'meta'                => atplus_mcp_meta( false, true ),
			)
		);

		wp_register_ability(
			'atplus/theme-file-restore',
			array(
				'label'               => 'Restore a theme file',
				'description'         => 'Puts back the content a theme file had before the write/delete that made the backup (a file that did not exist then is removed), then purges caches.',
				'category'            => 'atplus-admin',
				'input_schema'        => $schema( array( 'backupId' => $backup_id ), array( 'backupId' ) ),
				'execute_callback'    => static function ( $input ) {
					$manifest = atplus_mcp_read_manifest( (string) $input['backupId'] );
					if ( ! $manifest || 'theme-file' !== $manifest['type'] ) {
						return new WP_Error( 'atplus_mcp_backup', 'Theme file backup not found (backups are kept for ' . ATPLUS_MCP_BACKUP_DAYS . ' days).' );
					}
					$reason = atplus_mcp_theme_lock_reason();
					return $reason ? new WP_Error( 'atplus_mcp_theme_locked', $reason ) : atplus_mcp_theme_file_restore( $manifest );
				},
				'permission_callback' => $can_edit,
				'meta'                => atplus_mcp_meta( false, false ),
			)
		);

		wp_register_ability(
			'atplus/theme-cache-purge',
			array(
				'label'               => 'Purge theme caches',
				'description'         => 'Purges page, asset and object caches of known cache plugins and Elementor CSS. With paths (theme files that changed) also removes compiled Twig/Blade templates and CSS compiled on the site from those sources; without paths the whole template cache is cleared.',
				'category'            => 'atplus-admin',
				'input_schema'        => $schema( array( 'theme' => $theme, 'paths' => array( 'type' => 'array', 'items' => $path, 'maxItems' => 20 ) ), array() ),
				'execute_callback'    => static fn( $input ) => atplus_mcp_theme_purge( (string) ( $input['theme'] ?? get_stylesheet() ), array_values( array_filter( (array) ( $input['paths'] ?? array() ), 'atplus_mcp_theme_path_ok' ) ) ),
				'permission_callback' => 'atplus_mcp_can_manage',
				'meta'                => atplus_mcp_meta( false, false ),
			)
		);

		wp_register_ability(
			'atplus/mcp-plugin-status',
			array(
				'label'               => 'AT Plus MCP plugin files',
				'description'         => 'The AT Plus MCP must-use plugins installed here (wp-content/mu-plugins/atplus-*.php): name, version, sha256; whether they can be updated from the MCP server (lockedReason) and the backups of earlier plugin updates.',
				'category'            => 'atplus-admin',
				'input_schema'        => array( 'type' => 'object', 'default' => array(), 'additionalProperties' => false ),
				'execute_callback'    => static fn() => atplus_mcp_self_status(),
				'permission_callback' => 'atplus_mcp_can_manage',
				'meta'                => atplus_mcp_meta( true, false ),
			)
		);

		wp_register_ability(
			'atplus/mcp-plugin-update',
			array(
				'label'               => 'Update the AT Plus MCP plugin',
				'description'         => 'Writes new versions of AT Plus MCP must-use plugin files. Only files signed with the AT Plus release key are accepted, never an older version; the previous files are backed up (atplus/update-rollback puts them back). Does not check the site: use the MCP server tool wp_mcp_plugin_update, which does and rolls back.',
				'category'            => 'atplus-admin',
				'input_schema'        => $schema(
					array(
						'files'     => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => 30,
							'items'    => array(
								'type'                 => 'object',
								'properties'           => array(
									'name'          => array( 'type' => 'string', 'pattern' => '^atplus-[a-z0-9-]{1,60}\\.php$' ),
									'version'       => array( 'type' => 'string', 'maxLength' => 40 ),
									'contentBase64' => array( 'type' => 'string' ),
									'signature'     => array( 'type' => 'string', 'maxLength' => 100 ),
								),
								'required'             => array( 'name', 'version', 'contentBase64', 'signature' ),
								'additionalProperties' => false,
							),
						),
						'backupId'  => $backup_id,
						'tokenHash' => $token,
					),
					array( 'files' )
				),
				'execute_callback'    => static function ( $input ) {
					ignore_user_abort( true );
					return atplus_mcp_self_update( (array) $input );
				},
				'permission_callback' => 'atplus_mcp_can_manage',
				'meta'                => atplus_mcp_meta( false, false ),
			)
		);
	}
);
