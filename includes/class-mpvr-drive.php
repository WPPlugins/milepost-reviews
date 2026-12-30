<?php
/**
 * Google Drive storage through a small Google Apps Script that the site owner
 * deploys in their own Google account. Video data is sent from this server to
 * that script; nothing goes to any third-party service run by the plugin author.
 *
 * @package MilepostReviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Google Drive bridge client.
 */
class MPVR_Drive {

	/**
	 * Bytes sent to Drive per request. Must be a multiple of 256 KB.
	 */
	const SLICE = 8388608;

	/**
	 * Call the site owner's Apps Script web app.
	 *
	 * @param array $body Request body (secret is added here).
	 * @param int   $timeout Seconds.
	 * @return array|WP_Error
	 */
	public static function call( $body, $timeout = 60 ) {
		$url = MPVR_Settings::get( 'drive_url' );
		if ( ! $url ) {
			return new WP_Error( 'mpvr_drive', __( 'Google Drive is not connected.', 'milepost-reviews' ) );
		}
		$body['secret'] = MPVR_Settings::ensure_secret();
		$res            = wp_remote_post(
			$url,
			array(
				'timeout'     => $timeout,
				'redirection' => 5,
				'headers'     => array( 'Content-Type' => 'text/plain; charset=utf-8' ),
				'body'        => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'mpvr_drive', __( 'Google Drive gave an unexpected answer. Check that the web app is deployed with access set to "Anyone".', 'milepost-reviews' ) );
		}
		if ( empty( $data['ok'] ) ) {
			return new WP_Error( 'mpvr_drive', isset( $data['error'] ) ? sanitize_text_field( $data['error'] ) : __( 'Google Drive refused the request.', 'milepost-reviews' ) );
		}
		return $data;
	}

	/**
	 * Start a Drive upload for a token.
	 *
	 * @param array $state Upload state.
	 * @return array|WP_Error Updated state.
	 */
	public static function start( $state ) {
		$r = self::call(
			array(
				'action'      => 'init',
				'name'        => $state['file_name'],
				'mimeType'    => $state['mime'],
				'size'        => $state['size'],
				'description' => $state['description'],
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$state['drive_id']   = sanitize_text_field( $r['id'] );
		$state['drive_sent'] = 0;
		return $state;
	}

	/**
	 * Send whatever has arrived to Drive, in full slices (or the final piece).
	 *
	 * @param string $token Token.
	 * @param array  $state Upload state.
	 * @param bool   $is_last True when the whole file has arrived.
	 * @return array|WP_Error Updated state.
	 */
	public static function pump( $token, $state, $is_last ) {
		$received = MPVR_Storage::received( $token );
		if ( ! $is_last && $received - (int) ( $state['drive_sent'] ?? 0 ) < self::SLICE ) {
			return $state;
		}
		if ( empty( $state['drive_id'] ) ) {
			$state = self::start( $state );
			if ( is_wp_error( $state ) ) {
				return $state;
			}
			MPVR_Storage::put_state( $token, $state );
		}
		$sent     = (int) $state['drive_sent'];
		$deadline = time() + 20;
		while ( empty( $state['drive_file_id'] ) ) {
			$left = $received - $sent;
			if ( $left <= 0 || ( ! $is_last && $left < self::SLICE ) || time() > $deadline ) {
				break;
			}
			$len  = $is_last ? min( self::SLICE, $left ) : self::SLICE;
			$data = MPVR_Storage::read( $token, $sent, $len );
			$r    = self::call(
				array(
					'action' => 'chunk',
					'id'     => $state['drive_id'],
					'start'  => $sent,
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary video data must be base64 encoded to send as JSON.
					'data'   => base64_encode( $data ),
				),
				90
			);
			if ( is_wp_error( $r ) ) {
				$state['drive_sent'] = $sent;
				MPVR_Storage::put_state( $token, $state );
				return $r;
			}
			if ( ! empty( $r['done'] ) ) {
				$state['drive_file_id'] = sanitize_text_field( $r['fileId'] );
				$sent                   = $received;
			} else {
				$sent = (int) $r['next'];
			}
			$state['drive_sent'] = $sent;
			MPVR_Storage::put_state( $token, $state );
		}
		return $state;
	}

	/**
	 * Finish: save the written review next to the video and get its link.
	 *
	 * @param array  $state Upload state.
	 * @param string $text  Written review.
	 * @param string $note  Extra details for the file description.
	 * @return array|WP_Error
	 */
	public static function finish( $state, $text, $note ) {
		return self::call(
			array(
				'action' => 'finish',
				'id'     => $state['drive_id'],
				'text'   => $text,
				'note'   => $note,
			)
		);
	}

	/**
	 * Check the connection from the settings page.
	 *
	 * @return array|WP_Error
	 */
	public static function ping() {
		return self::call( array( 'action' => 'ping' ), 30 );
	}

	/**
	 * The Apps Script code the site owner pastes into script.google.com.
	 *
	 * @return string
	 */
	public static function script_code() {
		$folder = MPVR_Settings::get( 'drive_folder_id' );
		$secret = MPVR_Settings::ensure_secret();
		$code   = file_get_contents( MPVR_DIR . 'includes/drive-bridge.gs.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a bundled local file.
		return str_replace(
			array( '{{FOLDER_ID}}', '{{SECRET}}' ),
			array( $folder ? $folder : 'PASTE_YOUR_FOLDER_ID_HERE', $secret ),
			(string) $code
		);
	}
}
