<?php
/**
 * Email notifications.
 *
 * @package MilepostReviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends the "new review" email and the optional thank-you email.
 */
class MPVR_Notify {

	/**
	 * Notify the site owner(s) about a new review.
	 *
	 * @param int $post_id Review ID.
	 */
	public static function new_review( $post_id ) {
		$s = MPVR_Settings::all();
		if ( empty( $s['notify_enabled'] ) || '' === trim( (string) $s['notify_emails'] ) ) {
			return;
		}
		$name    = get_the_title( $post_id );
		$email   = (string) get_post_meta( $post_id, '_mpvr_email', true );
		$text    = (string) get_post_meta( $post_id, '_mpvr_text', true );
		$storage = get_post_meta( $post_id, '_mpvr_storage', true );
		$drive   = (string) get_post_meta( $post_id, '_mpvr_drive_url', true );
		$admin   = admin_url( 'post.php?post=' . $post_id . '&action=edit' );

		$rows  = '<p><strong>' . esc_html__( 'Name:', 'milepost-reviews' ) . '</strong> ' . esc_html( $name ) . '<br>';
		$rows .= '<strong>' . esc_html__( 'Email:', 'milepost-reviews' ) . '</strong> ' . esc_html( $email ) . '<br>';
		$rows .= '<strong>' . esc_html__( 'Length:', 'milepost-reviews' ) . '</strong> ' . esc_html( MPVR_Reviews::format_length( (int) get_post_meta( $post_id, '_mpvr_seconds', true ) ) ) . '<br>';
		$rows .= '<strong>' . esc_html__( 'Browser:', 'milepost-reviews' ) . '</strong> ' . esc_html( (string) get_post_meta( $post_id, '_mpvr_device', true ) ) . '<br>';
		$rows .= '<strong>' . esc_html__( 'Permission to share publicly:', 'milepost-reviews' ) . '</strong> ' . esc_html__( 'Yes', 'milepost-reviews' ) . '</p>';

		$links = '<p><a href="' . esc_url( $admin ) . '">' . esc_html__( 'View this review on your site', 'milepost-reviews' ) . '</a>';
		if ( 'drive' === $storage && $drive ) {
			$links .= ' &nbsp;|&nbsp; <a href="' . esc_url( $drive ) . '">' . esc_html__( 'Watch in Google Drive', 'milepost-reviews' ) . '</a>';
		}
		$links .= '</p>';

		if ( '' !== trim( $text ) ) {
			$written = '<p><strong>' . esc_html__( 'Their written review:', 'milepost-reviews' ) . '</strong></p><blockquote style="margin:0 0 16px;padding:12px 16px;border-left:4px solid #c9a54c;background:#faf7ee">' . nl2br( esc_html( $text ) ) . '</blockquote>';
		} else {
			$written = '<p><strong>' . esc_html__( 'Written review:', 'milepost-reviews' ) . '</strong> ' . esc_html__( 'None was included.', 'milepost-reviews' ) . '</p>';
		}

		$body = '<div style="font-family:Arial,sans-serif;font-size:16px;line-height:1.6;color:#222">'
			. '<p>' . esc_html__( 'A new video review was just submitted on your website.', 'milepost-reviews' ) . '</p>'
			. $rows . $links . $written . '</div>';

		$to = array_map( 'trim', explode( ',', $s['notify_emails'] ) );
		/* translators: %s: reviewer name. */
		$subject = sprintf( __( 'New video review from %s', 'milepost-reviews' ), $name );
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( is_email( $email ) ) {
			$headers[] = 'Reply-To: ' . sanitize_text_field( $name ) . ' <' . $email . '>';
		}
		wp_mail( $to, $subject, $body, $headers );
	}

	/**
	 * Optional thank-you email to the person who left the review.
	 *
	 * @param int $post_id Review ID.
	 */
	public static function thank_reviewer( $post_id ) {
		if ( ! MPVR_Settings::get( 'reviewer_email' ) ) {
			return;
		}
		$email = (string) get_post_meta( $post_id, '_mpvr_email', true );
		if ( ! is_email( $email ) ) {
			return;
		}
		$business = MPVR_Settings::get( 'business_name' );
		/* translators: %s: business name. */
		$subject = sprintf( __( 'Thank you for your review of %s', 'milepost-reviews' ), $business );
		$body    = '<div style="font-family:Arial,sans-serif;font-size:16px;line-height:1.6;color:#222">'
			/* translators: %s: reviewer name. */
			. '<p>' . esc_html( sprintf( __( 'Hi %s,', 'milepost-reviews' ), get_the_title( $post_id ) ) ) . '</p>'
			. '<p>' . nl2br( esc_html( MPVR_Settings::get( 'done_message' ) ) ) . '</p>'
			. '<p>' . esc_html( $business ) . '</p></div>';
		wp_mail( $email, $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
}
