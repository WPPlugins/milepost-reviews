<?php
/**
 * Privacy tools: suggested policy text, personal data export and erase.
 *
 * @package MilepostReviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy integration.
 */
class MPVR_Privacy {

	/**
	 * Hook registration.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Suggested text for the site's privacy policy.
	 */
	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content  = '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text for sites that collect video reviews with Milepost Reviews. Adjust it to match your settings.', 'milepost-reviews' ) . '</p>';
		$content .= '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'milepost-reviews' ) . '</strong> ';
		$content .= esc_html__( 'When you record a video review on this site, we collect your name, email address, the video and audio you record, any written review you send with it, and basic information about your browser and device to help with technical problems. Your recording is kept in your browser on your own device until it has been sent, so you can finish sending it later. We use your review only as described in the permission box you check before sending. If your browser offers it, the words you speak may be written down by your browser\'s built-in speech recognition service while you record. You can ask us to send you, or delete, the reviews you have submitted.', 'milepost-reviews' );
		$content .= '</p>';
		wp_add_privacy_policy_content( __( 'Milepost Reviews', 'milepost-reviews' ), wp_kses_post( wpautop( $content, false ) ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['milepost-reviews'] = array(
			'exporter_friendly_name' => __( 'Video Reviews', 'milepost-reviews' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['milepost-reviews'] = array(
			'eraser_friendly_name' => __( 'Video Reviews', 'milepost-reviews' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Reviews submitted with an email address.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return WP_Post[]
	 */
	private static function find( $email, $page ) {
		return get_posts(
			array(
				'post_type'      => MPVR_Reviews::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 20,
				'paged'          => max( 1, (int) $page ),
				'meta_key'       => '_mpvr_email', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Needed to find a person's reviews by email.
				'meta_value'     => $email, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Needed to find a person's reviews by email.
			)
		);
	}

	/**
	 * Export a person's reviews.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		$posts = self::find( $email, $page );
		$items = array();
		foreach ( $posts as $p ) {
			$data    = array(
				array(
					'name'  => __( 'Name', 'milepost-reviews' ),
					'value' => $p->post_title,
				),
				array(
					'name'  => __( 'Email', 'milepost-reviews' ),
					'value' => $email,
				),
				array(
					'name'  => __( 'Submitted', 'milepost-reviews' ),
					'value' => get_date_from_gmt( $p->post_date_gmt ),
				),
				array(
					'name'  => __( 'Video length', 'milepost-reviews' ),
					'value' => MPVR_Reviews::format_length( (int) get_post_meta( $p->ID, '_mpvr_seconds', true ) ),
				),
				array(
					'name'  => __( 'Written review', 'milepost-reviews' ),
					'value' => (string) get_post_meta( $p->ID, '_mpvr_text', true ),
				),
				array(
					'name'  => __( 'Browser', 'milepost-reviews' ),
					'value' => (string) get_post_meta( $p->ID, '_mpvr_device', true ),
				),
			);
			$items[] = array(
				'group_id'    => 'mpvr-reviews',
				'group_label' => __( 'Video Reviews', 'milepost-reviews' ),
				'item_id'     => 'mpvr-review-' . $p->ID,
				'data'        => $data,
			);
		}
		return array(
			'data' => $items,
			'done' => count( $posts ) < 20,
		);
	}

	/**
	 * Erase a person's reviews (and videos stored on this site).
	 *
	 * @param string $email Email.
	 * @param int    $page  Page (always 1, because erased items disappear).
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) {
		unset( $page );
		$posts    = self::find( $email, 1 );
		$removed  = false;
		$messages = array();
		foreach ( $posts as $p ) {
			if ( 'drive' === get_post_meta( $p->ID, '_mpvr_storage', true ) ) {
				/* translators: %s: reviewer name. */
				$messages[] = sprintf( __( 'The video from %s is stored in Google Drive. Delete it there too.', 'milepost-reviews' ), $p->post_title );
			}
			if ( wp_delete_post( $p->ID, true ) ) {
				$removed = true;
			}
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => $messages,
			'done'           => count( $posts ) < 20,
		);
	}
}
