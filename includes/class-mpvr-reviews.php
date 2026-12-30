<?php
/**
 * Submitted reviews: a private post type with an admin list and detail screen.
 *
 * @package MilepostReviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Review records.
 */
class MPVR_Reviews {

	const POST_TYPE = 'mpvr_review';

	/**
	 * Hook registration.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column_value' ), 10, 2 );
		add_action( 'add_meta_boxes_' . self::POST_TYPE, array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save_text' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'delete_files' ) );
		add_action( 'admin_notices', array( __CLASS__, 'trash_notice' ) );
		add_action( 'admin_post_mpvr_stream', array( __CLASS__, 'stream' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
	}

	/**
	 * Register the private post type.
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'               => __( 'Video Reviews', 'milepost-reviews' ),
					'singular_name'      => __( 'Video Review', 'milepost-reviews' ),
					'menu_name'          => __( 'Video Reviews', 'milepost-reviews' ),
					'all_items'          => __( 'All Reviews', 'milepost-reviews' ),
					'edit_item'          => __( 'Review Details', 'milepost-reviews' ),
					'search_items'       => __( 'Search Reviews', 'milepost-reviews' ),
					'not_found'          => __( 'No reviews yet. Add the [milepost_reviews] shortcode to a page to start collecting them.', 'milepost-reviews' ),
					'not_found_in_trash' => __( 'No reviews in the trash.', 'milepost-reviews' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => true,
				'menu_icon'       => 'dashicons-video-alt2',
				'menu_position'   => 26,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'capabilities'    => array(
					'create_posts'       => 'do_not_allow',
					'edit_post'          => 'manage_options',
					'read_post'          => 'manage_options',
					'delete_post'        => 'manage_options',
					'edit_posts'         => 'manage_options',
					'edit_others_posts'  => 'manage_options',
					'delete_posts'       => 'manage_options',
					'publish_posts'      => 'manage_options',
					'read_private_posts' => 'manage_options',
				),
				'map_meta_cap'    => false,
				'rewrite'         => false,
				'query_var'       => false,
			)
		);
	}

	/**
	 * Save a new review record.
	 *
	 * @param array $data Review data.
	 * @return int|WP_Error Post ID.
	 */
	public static function create( $data ) {
		$id = wp_insert_post(
			array(
				'post_type'    => self::POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => $data['name'],
				'post_content' => '',
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		foreach ( array( 'email', 'seconds', 'size', 'mime', 'storage', 'local_path', 'drive_url', 'drive_text_url', 'device', 'consent' ) as $key ) {
			if ( isset( $data[ $key ] ) ) {
				update_post_meta( $id, '_mpvr_' . $key, $data[ $key ] );
			}
		}
		update_post_meta( $id, '_mpvr_text', $data['text'] );
		return $id;
	}

	/**
	 * Admin list columns.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function columns( $cols ) {
		return array(
			'cb'           => $cols['cb'],
			'title'        => __( 'Reviewer', 'milepost-reviews' ),
			'mpvr_email'   => __( 'Email', 'milepost-reviews' ),
			'mpvr_length'  => __( 'Length', 'milepost-reviews' ),
			'mpvr_written' => __( 'Written review', 'milepost-reviews' ),
			'mpvr_storage' => __( 'Saved to', 'milepost-reviews' ),
			'date'         => __( 'Date', 'milepost-reviews' ),
		);
	}

	/**
	 * Admin list values.
	 *
	 * @param string $col     Column.
	 * @param int    $post_id Post ID.
	 */
	public static function column_value( $col, $post_id ) {
		switch ( $col ) {
			case 'mpvr_email':
				$e = get_post_meta( $post_id, '_mpvr_email', true );
				echo '<a href="' . esc_url( 'mailto:' . $e ) . '">' . esc_html( $e ) . '</a>';
				break;
			case 'mpvr_length':
				echo esc_html( self::format_length( (int) get_post_meta( $post_id, '_mpvr_seconds', true ) ) );
				break;
			case 'mpvr_written':
				echo '' !== trim( (string) get_post_meta( $post_id, '_mpvr_text', true ) ) ? esc_html__( '✔ Yes', 'milepost-reviews' ) : esc_html__( 'No', 'milepost-reviews' );
				break;
			case 'mpvr_storage':
				echo 'drive' === get_post_meta( $post_id, '_mpvr_storage', true ) ? esc_html__( 'Google Drive', 'milepost-reviews' ) : esc_html__( 'Your host', 'milepost-reviews' );
				break;
		}
	}

	/**
	 * Replace row actions with useful ones.
	 *
	 * @param array   $actions Actions.
	 * @param WP_Post $post    Post.
	 * @return array
	 */
	public static function row_actions( $actions, $post ) {
		if ( self::POST_TYPE !== $post->post_type ) {
			return $actions;
		}
		unset( $actions['inline hide-if-no-js'] );
		if ( isset( $actions['edit'] ) ) {
			$actions['edit'] = '<a href="' . esc_url( get_edit_post_link( $post->ID ) ) . '">' . esc_html__( 'View', 'milepost-reviews' ) . '</a>';
		}
		if ( MPVR_Storage::video_path( get_post_meta( $post->ID, '_mpvr_local_path', true ) ) ) {
			$url                = add_query_arg( 'download', '1', wp_nonce_url( admin_url( 'admin-post.php?action=mpvr_stream&id=' . $post->ID ), 'mpvr_stream_' . $post->ID ) );
			$actions['mpvr_dl'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Download video', 'milepost-reviews' ) . '</a>';
		}
		$drive = get_post_meta( $post->ID, '_mpvr_drive_url', true );
		if ( $drive ) {
			$actions['mpvr_drive'] = '<a href="' . esc_url( $drive ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open in Google Drive', 'milepost-reviews' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Detail screen boxes.
	 */
	public static function meta_boxes() {
		add_meta_box( 'mpvr_video', __( 'Video', 'milepost-reviews' ), array( __CLASS__, 'box_video' ), self::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'mpvr_text', __( 'Written Review', 'milepost-reviews' ), array( __CLASS__, 'box_text' ), self::POST_TYPE, 'normal', 'default' );
		add_meta_box( 'mpvr_details', __( 'Details', 'milepost-reviews' ), array( __CLASS__, 'box_details' ), self::POST_TYPE, 'side', 'default' );
		remove_meta_box( 'slugdiv', self::POST_TYPE, 'normal' );
	}

	/**
	 * Video box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function box_video( $post ) {
		$storage = get_post_meta( $post->ID, '_mpvr_storage', true );
		if ( 'drive' === $storage ) {
			$url = get_post_meta( $post->ID, '_mpvr_drive_url', true );
			echo '<p>' . esc_html__( 'This video is saved in your Google Drive folder.', 'milepost-reviews' ) . '</p>';
			if ( $url ) {
				echo '<p><a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url( $url ) . '">' . esc_html__( 'Watch in Google Drive', 'milepost-reviews' ) . '</a></p>';
			}
		}
		$path = get_post_meta( $post->ID, '_mpvr_local_path', true );
		if ( $path && MPVR_Storage::video_path( $path ) ) {
			$src = wp_nonce_url( admin_url( 'admin-post.php?action=mpvr_stream&id=' . $post->ID ), 'mpvr_stream_' . $post->ID );
			echo '<video controls preload="metadata" style="width:100%;max-width:860px;background:#000;border-radius:8px" src="' . esc_url( $src ) . '"></video>';
			echo '<p><a class="button" href="' . esc_url( add_query_arg( 'download', '1', $src ) ) . '">' . esc_html__( 'Download video', 'milepost-reviews' ) . '</a></p>';
		} elseif ( 'drive' !== $storage ) {
			echo '<p>' . esc_html__( 'The video file could not be found.', 'milepost-reviews' ) . '</p>';
		}
	}

	/**
	 * Written review box (editable, for fixing typos before you use it).
	 *
	 * @param WP_Post $post Post.
	 */
	public static function box_text( $post ) {
		wp_nonce_field( 'mpvr_save_text', 'mpvr_text_nonce' );
		$text = (string) get_post_meta( $post->ID, '_mpvr_text', true );
		echo '<textarea name="mpvr_text" rows="10" style="width:100%;font-size:15px;line-height:1.6">' . esc_textarea( $text ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'The written review the person submitted with their video. You can fix typos here and click Update.', 'milepost-reviews' ) . '</p>';
		$turl = get_post_meta( $post->ID, '_mpvr_drive_text_url', true );
		if ( $turl ) {
			echo '<p><a target="_blank" rel="noopener" href="' . esc_url( $turl ) . '">' . esc_html__( 'Open the text file in Google Drive', 'milepost-reviews' ) . '</a></p>';
		}
	}

	/**
	 * Details box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function box_details( $post ) {
		$rows = array(
			__( 'Email', 'milepost-reviews' )            => get_post_meta( $post->ID, '_mpvr_email', true ),
			__( 'Length', 'milepost-reviews' )           => self::format_length( (int) get_post_meta( $post->ID, '_mpvr_seconds', true ) ),
			__( 'File size', 'milepost-reviews' )        => size_format( (int) get_post_meta( $post->ID, '_mpvr_size', true ), 1 ),
			__( 'Format', 'milepost-reviews' )           => get_post_meta( $post->ID, '_mpvr_mime', true ),
			__( 'Browser', 'milepost-reviews' )          => get_post_meta( $post->ID, '_mpvr_device', true ),
			__( 'Share permission', 'milepost-reviews' ) => get_post_meta( $post->ID, '_mpvr_consent', true ) ? __( 'Yes', 'milepost-reviews' ) : __( 'No', 'milepost-reviews' ),
		);
		echo '<table class="widefat striped" style="border:0">';
		foreach ( $rows as $label => $value ) {
			echo '<tr><th style="width:40%">' . esc_html( $label ) . '</th><td>' . esc_html( (string) $value ) . '</td></tr>';
		}
		echo '</table>';
	}

	/**
	 * Save edits to the written review.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function save_text( $post_id ) {
		if ( ! isset( $_POST['mpvr_text_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mpvr_text_nonce'] ) ), 'mpvr_save_text' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( isset( $_POST['mpvr_text'] ) ) {
			update_post_meta( $post_id, '_mpvr_text', sanitize_textarea_field( wp_unslash( $_POST['mpvr_text'] ) ) );
		}
	}

	/**
	 * Explain that trashed videos still use hosting space until the Trash is emptied.
	 */
	public static function trash_notice() {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-' . self::POST_TYPE !== $screen->id ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reading list filters to decide whether to show a message.
		$in_trash = isset( $_GET['post_status'] ) && 'trash' === sanitize_key( wp_unslash( $_GET['post_status'] ) );
		$trashed  = ! empty( $_GET['trashed'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! $in_trash && ! $trashed ) {
			return;
		}
		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'Videos in the Trash still use space on your host.', 'milepost-reviews' ) . '</strong> ';
		echo esc_html__( 'To delete the video files from your server, open the Trash and click Empty Trash or Delete Permanently. WordPress also empties the Trash automatically after 30 days. Until then, you can restore a review and its video.', 'milepost-reviews' );
		echo '</p></div>';
	}

	/**
	 * Delete the local video file when a review is permanently deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function delete_files( $post_id ) {
		if ( self::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		$path = MPVR_Storage::video_path( get_post_meta( $post_id, '_mpvr_local_path', true ) );
		if ( $path ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Stream a locally stored video to a logged-in administrator.
	 */
	public static function stream() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'mpvr_stream_' . $id );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to view this video.', 'milepost-reviews' ), 403 );
		}
		$path = MPVR_Storage::video_path( get_post_meta( $id, '_mpvr_local_path', true ) );
		if ( ! $path ) {
			wp_die( esc_html__( 'Video not found.', 'milepost-reviews' ), 404 );
		}
		$mime = (string) get_post_meta( $id, '_mpvr_mime', true );
		if ( ! in_array( $mime, array( 'video/mp4', 'video/webm', 'video/quicktime' ), true ) ) {
			$mime = 'application/octet-stream';
		}
		if ( ! empty( $_GET['download'] ) ) {
			$name = sanitize_file_name( get_the_title( $id ) . '-video-review.' . pathinfo( preg_replace( '/\.enc$/', '', $path ), PATHINFO_EXTENSION ) );
			header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		}
		MPVR_Storage::stream( $path, $mime );
	}

	/**
	 * Seconds to m:ss.
	 *
	 * @param int $s Seconds.
	 * @return string
	 */
	public static function format_length( $s ) {
		return $s > 0 ? floor( $s / 60 ) . ':' . str_pad( (string) ( $s % 60 ), 2, '0', STR_PAD_LEFT ) : '–';
	}
}
