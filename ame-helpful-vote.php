<?php
/**
 * Plugin Name: DigitalCore 役立ちYES/NO投票
 * Description: 記事や固定ページに「役に立ちましたか？」の「はい／いいえ」ボタンを表示し、回答をページごとに集計します。
 * Version: 0.3.2
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain: digitalcore-yesno
 */

defined( 'ABSPATH' ) || exit;

const AME_HV_SHORTCODE = 'ame_helpful_vote';
const AME_HV_VERSION = '0.3.2';

function ame_hv_table() {
	global $wpdb;
	return $wpdb->prefix . 'ame_helpful_vote';
}

function ame_hv_activate( $network_wide ) {
	if ( $network_wide ) {
		wp_die( esc_html( 'Ame Helpful Vote must be activated individually on each site.' ) );
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = ame_hv_table();
	$collate = $wpdb->get_charset_collate();
	dbDelta( "CREATE TABLE {$table} (
		post_id bigint(20) unsigned NOT NULL,
		yes_count bigint(20) unsigned NOT NULL DEFAULT 0,
		no_count bigint(20) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY  (post_id)
	) {$collate};" );
}
register_activation_hook( __FILE__, 'ame_hv_activate' );

function ame_hv_has_marker( array $blocks ) {
	foreach ( $blocks as $block ) {
		// Require a native Shortcode block with the exact opt-in marker.
		// Escaped/example shortcodes and references to synced blocks do not count.
		if ( ame_hv_is_marker_block( $block ) ) {
			return true;
		}
		if ( ! empty( $block['innerBlocks'] ) && ame_hv_has_marker( $block['innerBlocks'] ) ) {
			return true;
		}
	}
	return false;
}

function ame_hv_is_marker_block( array $block ) {
	return 'core/shortcode' === ( $block['blockName'] ?? null )
		&& '[' . AME_HV_SHORTCODE . ']' === trim( $block['innerHTML'] ?? '' );
}

function ame_hv_has_manual_vote( $post ) {
	return $post instanceof WP_Post
		&& in_array( $post->post_type, array( 'post', 'page' ), true )
		&& 'publish' === $post->post_status
		&& '' === $post->post_password
		&& false !== strpos( $post->post_content, '[' . AME_HV_SHORTCODE . ']' )
		&& ame_hv_has_marker( parse_blocks( $post->post_content ) );
}


// No default metadata is created. An administrator must opt in each card page.
function ame_hv_auto_page_allowed( $post ) {
	if ( ! $post instanceof WP_Post || 'page' !== $post->post_type || '' !== $post->post_password ) {
		return false;
	}
	$excluded = array_map( 'intval', array( get_option( 'page_on_front' ), get_option( 'page_for_posts' ), get_option( 'wp_page_for_privacy_policy' ) ) );
	/**
	 * Filters additional fixed pages excluded from automatic placement only.
	 * Manual vote blocks are unaffected.
	 *
	 * @param int[] $additional_ids Additional page IDs.
	 */
	$additional = apply_filters( 'ame_hv_auto_excluded_page_ids', array() );
	if ( is_array( $additional ) ) {
		foreach ( $additional as $id ) {
			if ( is_int( $id ) && $id > 0 ) {
				$excluded[] = $id;
			}
		}
	}
	if ( in_array( (int) $post->ID, $excluded, true ) ) {
		return false;
	}
	// Contact and listing blocks cannot become automatic vote targets.
	return ! preg_match( '/\[(?:contact-form-7|wpforms|gravityform)\b|<!--\s+wp:(?:query|latest-posts)\b/i', $post->post_content );
}

function ame_hv_post_allowed( $post ) {
	return $post instanceof WP_Post && in_array( $post->post_type, array( 'post', 'page' ), true )
		&& 'publish' === $post->post_status && '' === $post->post_password;
}

function ame_hv_display_policy( $mode, $type, $override, $legacy ) {
	if ( 'exclude' === $override ) {
		return false;
	}
	if ( 'include' === $override || $legacy ) {
		return true;
	}
	return 'all' === $mode || ( 'posts' === $mode && 'post' === $type )
		|| ( 'pages' === $mode && 'page' === $type );
}

function ame_hv_auto_enabled( $post ) {
	if ( ! ame_hv_post_allowed( $post ) ) {
		return false;
	}
	if ( 'page' === $post->post_type && ! ame_hv_auto_page_allowed( $post ) ) {
		return false;
	}
	return ame_hv_display_policy(
		get_option( 'ame_hv_display_mode', 'manual' ),
		$post->post_type,
		get_post_meta( $post->ID, '_ame_hv_display_override', true ),
		'page' === $post->post_type && '1' === get_post_meta( $post->ID, '_ame_hv_auto_card', true )
	);
}

function ame_hv_is_eligible( $post ) {
	return ame_hv_post_allowed( $post )
		&& 'exclude' !== get_post_meta( $post->ID, '_ame_hv_display_override', true )
		&& ( ame_hv_has_manual_vote( $post ) || ame_hv_auto_enabled( $post ) );
}

function ame_hv_clean_display_mode( $mode ) {
	return in_array( $mode, array( 'manual', 'all', 'posts', 'pages' ), true ) ? $mode : 'manual';
}

function ame_hv_register_settings() {
	register_setting( 'ame_hv_display', 'ame_hv_display_mode', array(
		'type' => 'string',
		'default' => 'manual',
		'sanitize_callback' => 'ame_hv_clean_display_mode',
	) );
}
add_action( 'admin_init', 'ame_hv_register_settings' );

function ame_hv_settings_menu() {
	add_options_page( '役立ちYES/NO投票', '役立ちYES/NO投票', 'manage_options', 'ame-hv-display', 'ame_hv_settings_screen' );
}
add_action( 'admin_menu', 'ame_hv_settings_menu' );

function ame_hv_settings_screen() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="wrap"><h1>役立ちYES/NO投票</h1><form action="options.php" method="post">';
	settings_fields( 'ame_hv_display' );
	echo '<p><label for="ame-hv-mode">自動表示の範囲</label> <select id="ame-hv-mode" name="ame_hv_display_mode">';
	$options = array( 'manual' => '手動・個別指定のみ', 'all' => 'すべての公開投稿と固定ページ', 'posts' => '公開投稿のみ', 'pages' => '公開固定ページのみ' );
	foreach ( $options as $value => $label ) {
		echo '<option value="' . esc_attr( $value ) . '"' . selected( get_option( 'ame_hv_display_mode', 'manual' ), $value, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></p><p>各編集画面で個別指定や除外ができます。トップ・プライバシーポリシーなどは自動表示の対象外です。</p>';
	submit_button();
	echo '</form></div>';
}

function ame_hv_add_meta_box( $post ) {
	if ( current_user_can( 'manage_options' ) && current_user_can( 'edit_post', $post->ID ) ) {
		add_meta_box( 'ame-hv-auto', '役立ちYES/NO投票', 'ame_hv_meta_box', $post->post_type, 'side' );
	}
}
add_action( 'add_meta_boxes_page', 'ame_hv_add_meta_box' );
add_action( 'add_meta_boxes_post', 'ame_hv_add_meta_box' );

function ame_hv_meta_box( $post ) {
	wp_nonce_field( 'ame_hv_auto_' . $post->ID, 'ame_hv_auto_nonce' );
	echo '<label for="ame-hv-override">この教材の表示</label><br><select id="ame-hv-override" name="ame_hv_display_override">';
	$mode = get_post_meta( $post->ID, '_ame_hv_display_override', true );
	$options = array( '' => 'サイト設定に従う', 'include' => 'このページで自動表示', 'exclude' => 'このページに表示しない' );
	foreach ( $options as $value => $label ) {
		echo '<option value="' . esc_attr( $value ) . '"' . selected( $mode, $value, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select><p>除外は手動欄にも適用します。票は削除されません。</p>';
	if ( '1' === get_post_meta( $post->ID, '_ame_hv_auto_card', true ) ) {
		echo '<p>旧版の個別表示が有効です。「表示しない」で除外できます。</p>';
	}
}

function ame_hv_save_auto( $post_id, $post ) {
	if ( ! in_array( $post->post_type, array( 'post', 'page' ), true )
		|| wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id )
		|| ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $post_id )
		|| ! isset( $_POST['ame_hv_auto_nonce'], $_POST['ame_hv_display_override'] )
		|| ! is_string( $_POST['ame_hv_auto_nonce'] ) || ! is_string( $_POST['ame_hv_display_override'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ame_hv_auto_nonce'] ) ), 'ame_hv_auto_' . $post_id ) ) {
		return;
	}
	$mode = sanitize_key( wp_unslash( $_POST['ame_hv_display_override'] ) );
	if ( in_array( $mode, array( 'include', 'exclude' ), true ) ) {
		update_post_meta( $post_id, '_ame_hv_display_override', $mode );
	} elseif ( '' === $mode ) {
		delete_post_meta( $post_id, '_ame_hv_display_override' );
	}
}
add_action( 'save_post_page', 'ame_hv_save_auto', 10, 2 );
add_action( 'save_post_post', 'ame_hv_save_auto', 10, 2 );

function ame_hv_enqueue_style() {
	if ( is_singular( array( 'post', 'page' ) ) && ame_hv_is_eligible( get_queried_object() ) ) {
		wp_enqueue_style( 'ame-helpful-vote', plugins_url( 'vote.css', __FILE__ ), array(), AME_HV_VERSION );
	}
}
add_action( 'wp_enqueue_scripts', 'ame_hv_enqueue_style' );

function ame_hv_append_auto( $content ) {
	$post = get_queried_object();
	if ( is_admin() || is_feed() || is_preview() || is_front_page() || is_home() || is_search()
		|| ( defined( 'REST_REQUEST' ) && REST_REQUEST )
		|| ! is_singular( array( 'post', 'page' ) ) || ! in_the_loop() || ! is_main_query()
		|| ! ame_hv_auto_enabled( $post ) || get_the_ID() !== $post->ID
		|| ame_hv_has_manual_vote( $post ) || 1 === preg_match( '/<div class="ame-helpful-vote" role="group" aria-labelledby="ame-hv-question-[0-9]+" data-post-id="' . (int) $post->ID . '" data-endpoint="/', $content ) ) {
		return $content;
	}
	return $content . ame_hv_render_vote( $post );
}
add_filter( 'the_content', 'ame_hv_append_auto', 99 );

function ame_hv_render_marker_block( $block_content, $block ) {
	if ( ! ame_hv_is_marker_block( $block ) ) {
		return $block_content;
	}
	if ( ! empty( $block['ame_hv_in_synced_pattern'] ) ) {
		return '';
	}
	$post = get_queried_object();
	if ( ! is_singular( array( 'post', 'page' ) ) || ! ame_hv_is_eligible( $post ) || get_the_ID() !== $post->ID ) {
		return '';
	}

	return ame_hv_render_vote( $post );
}

function ame_hv_render_vote( $post ) {
	static $rendered = array();
	if ( isset( $rendered[ $post->ID ] ) ) {
		return '';
	}
	$rendered[ $post->ID ] = true;
	wp_enqueue_script( 'ame-helpful-vote', plugins_url( 'vote.js', __FILE__ ), array(), AME_HV_VERSION, true );

	$label_id = wp_unique_id( 'ame-hv-question-' );
	return '<div class="ame-helpful-vote" role="group" aria-labelledby="' . esc_attr( $label_id ) . '"'
		. ' data-post-id="' . esc_attr( (string) $post->ID ) . '"'
		. ' data-endpoint="' . esc_url( rest_url( 'ame-helpful-vote/v1/vote' ) ) . '"'
		. ' data-site="' . esc_attr( wp_parse_url( home_url(), PHP_URL_PATH ) ?: '/' ) . '">'
		. '<p id="' . esc_attr( $label_id ) . '">この情報は役に立ちましたか？</p>'
		. '<button type="button" data-choice="yes">はい</button> '
		. '<button type="button" data-choice="no">いいえ</button>'
		. '<p role="status" aria-live="polite"></p>'
		. '<noscript>投票するにはJavaScriptを有効にしてください。</noscript>'
		. '</div>';
}
// Do not globally register a shortcode: text examples on selected pages must
// stay literal even when the same page contains a genuine opt-in block.
add_filter( 'render_block_core/shortcode', 'ame_hv_render_marker_block', 10, 2 );

/**
 * Mark children reached through a synced pattern, not direct article content.
 */
function ame_hv_skip_synced_pattern_children( $block, $source, $parent ) {
	if ( $parent instanceof WP_Block && (
		'core/block' === $parent->name || ! empty( $parent->parsed_block['ame_hv_in_synced_pattern'] )
	) ) {
		$block['ame_hv_in_synced_pattern'] = true;
	}
	return $block;
}
add_filter( 'render_block_data', 'ame_hv_skip_synced_pattern_children', 10, 3 );

function ame_hv_origin( $url ) {
	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! isset( $parts['scheme'] ) ) {
		return '';
	}
	$scheme = strtolower( $parts['scheme'] );
	if ( ! in_array( $scheme, array( 'https', 'http' ), true ) ) {
		return '';
	}
	$port = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );
	return $scheme . '://' . strtolower( $parts['host'] ) . ':' . $port;
}

function ame_hv_same_origin( WP_REST_Request $request ) {
	$origin = $request->get_header( 'origin' );
	$parsed = $origin ? wp_parse_url( $origin ) : null;
	if ( ! is_array( $parsed ) || array_intersect( array( 'path', 'query', 'fragment', 'user', 'pass' ), array_keys( $parsed ) ) ) {
		return new WP_Error( 'ame_hv_origin', 'Same-origin requests only.', array( 'status' => 403 ) );
	}
	$site = ame_hv_origin( home_url() );
	if ( '' === $site || $site !== ame_hv_origin( $origin ) ) {
		return new WP_Error( 'ame_hv_origin', 'Same-origin requests only.', array( 'status' => 403 ) );
	}

	// A normal cross-site HTML form cannot set this header or send JSON.
	// Deliberately no cached wp_rest nonce and no reliance on visitor cookies.
	if ( '1' !== $request->get_header( 'x-ame-helpful-vote' ) || ! $request->is_json_content_type() ) {
		return new WP_Error( 'ame_hv_media', 'Expected a same-origin JSON vote.', array( 'status' => 415 ) );
	}
	return true;
}

function ame_hv_vote( WP_REST_Request $request ) {
	$payload = $request->get_json_params();
	if ( ! is_array( $payload ) || 2 !== count( $payload )
		|| ! isset( $payload['post_id'], $payload['choice'] )
		|| ! is_int( $payload['post_id'] ) || $payload['post_id'] < 1
		|| ! in_array( $payload['choice'], array( 'yes', 'no' ), true ) ) {
		return new WP_Error( 'ame_hv_bad_vote', 'Invalid vote.', array( 'status' => 400 ) );
	}

	$post_id = $payload['post_id'];
	if ( ! ame_hv_is_eligible( get_post( $post_id ) ) ) {
		return new WP_Error( 'ame_hv_not_found', 'Article unavailable.', array( 'status' => 404 ) );
	}

	global $wpdb;
	$table = ame_hv_table();
	$yes   = 'yes' === $payload['choice'] ? 1 : 0;
	$no    = 1 - $yes;

	// A single atomic DB statement avoids lost increments from concurrent votes.
	$result = $wpdb->query(
		$wpdb->prepare(
			"INSERT INTO %i (post_id, yes_count, no_count) VALUES (%d, %d, %d)
			ON DUPLICATE KEY UPDATE yes_count = yes_count + %d, no_count = no_count + %d",
			$table,
			$post_id,
			$yes,
			$no,
			$yes,
			$no
		)
	);
	if ( false === $result ) {
		return new WP_Error( 'ame_hv_unavailable', 'Feedback temporarily unavailable.', array( 'status' => 503 ) );
	}

	$response = new WP_REST_Response( null, 204 );
	$response->header( 'Cache-Control', 'no-store' );
	return $response;
}

function ame_hv_register_vote_route() {
	register_rest_route(
		'ame-helpful-vote/v1',
		'/vote',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'ame_hv_vote',
			'permission_callback' => 'ame_hv_same_origin',
			'allow_batch'         => false,
		)
	);
}
add_action( 'rest_api_init', 'ame_hv_register_vote_route' );

function ame_hv_admin_column( $columns ) {
	if ( current_user_can( 'manage_options' ) ) {
		$columns['ame_helpful_vote'] = '役立ち度（投票数）';
	}
	return $columns;
}
add_filter( 'manage_post_posts_columns', 'ame_hv_admin_column' );
add_filter( 'manage_page_posts_columns', 'ame_hv_admin_column' );

function ame_hv_admin_column_value( $column, $post_id ) {
	if ( 'ame_helpful_vote' !== $column || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! ame_hv_is_eligible( get_post( $post_id ) ) ) {
		echo '—';
		return;
	}
	global $wpdb;
	$table = ame_hv_table();
	$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT yes_count, no_count FROM %i WHERE post_id = %d', $table, $post_id ) );
	echo esc_html( 'はい：' . ( $row ? $row->yes_count : '0' ) . ' ／ いいえ：' . ( $row ? $row->no_count : '0' ) );
}
add_action( 'manage_post_posts_custom_column', 'ame_hv_admin_column_value', 10, 2 );
add_action( 'manage_page_posts_custom_column', 'ame_hv_admin_column_value', 10, 2 );

function ame_hv_delete_post_counts( $post_id ) {
	global $wpdb;
	$wpdb->delete( ame_hv_table(), array( 'post_id' => $post_id ), array( '%d' ) );
}
add_action( 'deleted_post', 'ame_hv_delete_post_counts' );
