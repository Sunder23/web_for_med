<?php
/**
 * Plugin Name: AT Plus MCP Recovery
 * Description: Undoes an AT Plus MCP plugin update that broke the site. Must-use plugins load in file name order, so this file runs before the other atplus-*.php files: POST with "X-Atplus-Recovery: <backupId>.<token>" puts back the files saved by atplus/mcp-plugin-update even when one of them fails on every request. The token was chosen by the MCP server; only its hash is stored on the site. Backups of other kinds are restored by atplus-mcp-updates.php.
 * Version: 1.0.0
 *
 * Kept small and without dependencies on purpose: it must keep working whatever the other files do.
 */

defined( 'ABSPATH' ) || exit;

if ( isset( $_SERVER['HTTP_X_ATPLUS_RECOVERY'] ) && 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && preg_match( '/^([a-f0-9]{32})\.([a-f0-9]{64})$/', (string) $_SERVER['HTTP_X_ATPLUS_RECOVERY'], $atplus_recovery_match ) ) {
	( static function ( string $id, string $token ): void {
		$bak      = WP_CONTENT_DIR . '/atplus-mcp-backups/' . $id;
		$manifest = json_decode( (string) @file_get_contents( $bak . '/manifest.json' ), true );
		if ( ! is_array( $manifest ) || 'mcp-plugin' !== ( $manifest['type'] ?? '' ) ) {
			return;
		}
		$respond = static function ( int $code, array $body ): void {
			http_response_code( $code );
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Cache-Control: no-store' );
			echo json_encode( $body );
			exit;
		};
		if ( ( $manifest['id'] ?? '' ) !== $id || empty( $manifest['tokenHash'] ) || ! hash_equals( (string) $manifest['tokenHash'], hash( 'sha256', $token ) ) || (int) ( $manifest['created'] ?? 0 ) < time() - 7 * 86400 ) {
			http_response_code( 403 );
			exit;
		}
		$dir = rtrim( (string) ( realpath( WPMU_PLUGIN_DIR ) ?: WPMU_PLUGIN_DIR ), '/' );
		if ( (string) realpath( (string) ( $manifest['dir'] ?? '' ) ) !== $dir ) {
			$respond( 500, array( 'restored' => false, 'error' => 'The mu-plugins directory of this backup is gone.' ) );
		}
		$files  = array_filter( (array) ( $manifest['files'] ?? array() ), static fn( $f ) => preg_match( '/^atplus-[a-z0-9-]{1,60}\.php$/', (string) ( $f['name'] ?? '' ) ) );
		$failed = array();
		if ( empty( $manifest['restored'] ) ) {
			foreach ( $files as $file ) {
				$abs = $dir . '/' . $file['name'];
				if ( ! empty( $file['existed'] ) ) {
					$content = @file_get_contents( $bak . '/files/' . $file['name'] . '.bak' );
					$tmp     = $dir . '/.atplus-tmp-' . bin2hex( random_bytes( 6 ) );
					if ( false === $content || false === @file_put_contents( $tmp, $content ) ) {
						@unlink( $tmp );
						$failed[] = $file['name'];
						continue;
					}
					@chmod( $tmp, (int) ( $file['mode'] ?? 0644 ) );
					if ( ! @rename( $tmp, $abs ) ) {
						@unlink( $tmp );
						$failed[] = $file['name'];
						continue;
					}
				} elseif ( is_file( $abs ) && ! @unlink( $abs ) ) {
					$failed[] = $file['name'];
					continue;
				}
				if ( function_exists( 'opcache_invalidate' ) ) {
					@opcache_invalidate( $abs, true );
				}
			}
			if ( $failed ) {
				$respond( 500, array( 'restored' => false, 'error' => 'Cannot put back ' . implode( ', ', $failed ) . ' (permissions). Copies: wp-content/atplus-mcp-backups/' . $id . '/files/<name>.bak' ) );
			}
			$manifest['restored'] = time();
			@file_put_contents( $bak . '/manifest.json', json_encode( $manifest ) );
		}
		$versions = array();
		foreach ( $files as $file ) {
			$abs                        = $dir . '/' . $file['name'];
			$versions[ $file['name'] ] = is_file( $abs ) && preg_match( '/^[ \t\/*#@]*Version:\s*([0-9][0-9A-Za-z.+-]*)/mi', (string) file_get_contents( $abs, false, null, 0, 8192 ), $m ) ? $m[1] : null;
		}
		$respond( 200, array( 'restored' => true, 'type' => 'mcp-plugin', 'item' => 'mu-plugins', 'files' => $versions, 'by' => 'atplus-0-recovery' ) );
	} )( $atplus_recovery_match[1], $atplus_recovery_match[2] );
}
