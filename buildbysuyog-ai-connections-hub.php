<?php
/**
 * Plugin Name:       BuildbySuyog AI Connections Hub – Connect Claude & AI Agents with MCP
 * Description:       Connect AI services and AI agents to your website in one place. Detects the plugins on your site, shows what each AI connection can work with, and lets you give every connection view, read or write access per content type.
 * Version:           1.1.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            BuildbySuyog.com
 * Author URI:        https://buildbysuyog.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       buildbysuyog-ai-connections-hub
 *
 * @package AI_Connections_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AICHUB_VERSION', '1.1.1' );
define( 'AICHUB_DB_VERSION', '5' );
define( 'AICHUB_FILE', __FILE__ );
define( 'AICHUB_DIR', plugin_dir_path( __FILE__ ) );
define( 'AICHUB_URL', plugin_dir_url( __FILE__ ) );

require_once AICHUB_DIR . 'includes/class-aichub-crypto.php';
require_once AICHUB_DIR . 'includes/class-aichub-providers.php';
require_once AICHUB_DIR . 'includes/class-aichub-detector.php';
require_once AICHUB_DIR . 'includes/class-aichub-resources.php';
require_once AICHUB_DIR . 'includes/class-aichub-connections.php';
require_once AICHUB_DIR . 'includes/class-aichub-log.php';
require_once AICHUB_DIR . 'includes/class-aichub-history.php';
require_once AICHUB_DIR . 'includes/class-aichub-rest.php';
require_once AICHUB_DIR . 'includes/class-aichub-mcp.php';
require_once AICHUB_DIR . 'includes/class-aichub-oauth.php';
require_once AICHUB_DIR . 'includes/class-aichub-admin.php';

/**
 * Create tables and default settings.
 */
function aichub_activate() {
	AICHUB_Connections::create_table();
	AICHUB_Log::create_table();
	AICHUB_History::create_table();
	AICHUB_OAuth::create_table();
	add_option( 'aichub_db_version', AICHUB_DB_VERSION );
	add_option(
		'aichub_settings',
		array(
			'api_enabled'       => 1,
			'mcp_enabled'       => 1,
			'oauth_enabled'     => 1,
			'rate_limit'        => 120,
			'log_retention'     => 30,
			'history_retention' => 90,
			'openapi_public'    => 1,
		)
	);
	if ( ! wp_next_scheduled( 'aichub_daily_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'aichub_daily_cleanup' );
	}
}
register_activation_hook( __FILE__, 'aichub_activate' );

/**
 * Stop scheduled work. Data stays until the plugin is deleted.
 */
function aichub_deactivate() {
	wp_clear_scheduled_hook( 'aichub_daily_cleanup' );
}
register_deactivation_hook( __FILE__, 'aichub_deactivate' );

/**
 * Read one setting.
 *
 * @param string $key     Setting name.
 * @param mixed  $fallback Fallback.
 * @return mixed
 */
function aichub_setting( $key, $fallback = null ) {
	$settings = get_option( 'aichub_settings', array() );
	return isset( $settings[ $key ] ) ? $settings[ $key ] : $fallback;
}

/**
 * Boot the plugin.
 */
function aichub_init() {
	if ( get_option( 'aichub_db_version' ) !== AICHUB_DB_VERSION ) {
		AICHUB_Connections::create_table();
		AICHUB_Log::create_table();
		AICHUB_History::create_table();
		AICHUB_OAuth::create_table();
		update_option( 'aichub_db_version', AICHUB_DB_VERSION );
	}

	AICHUB_REST::init();
	AICHUB_MCP::init();
	AICHUB_OAuth::init();
	add_action( 'aichub_daily_cleanup', array( 'AICHUB_Log', 'cleanup' ) );
	add_action( 'aichub_daily_cleanup', array( 'AICHUB_History', 'cleanup' ) );

	if ( is_admin() ) {
		new AICHUB_Admin();
	}
}
add_action( 'plugins_loaded', 'aichub_init' );

/**
 * Settings link on the Plugins screen.
 *
 * @param array $links Existing links.
 * @return array
 */
function aichub_action_links( $links ) {
	$url = admin_url( 'admin.php?page=aichub' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Open hub', 'buildbysuyog-ai-connections-hub' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'aichub_action_links' );

/**
 * Developer helper: get a connected AI service, with its decrypted API key.
 * For server-side use only. Never print the key.
 *
 * @param string $slug Provider slug, for example "openai".
 * @return array|null
 */
function aichub_get_service( $slug ) {
	return AICHUB_Providers::get_connected( $slug );
}

/**
 * Developer helper: send a chat request through a connected AI service.
 *
 * @param string $slug     Provider slug.
 * @param array  $messages List of array( 'role' => 'user'|'assistant'|'system', 'content' => string ).
 * @param array  $args     Optional: model, max_tokens, temperature, timeout.
 * @return string|WP_Error The reply text.
 */
function aichub_chat( $slug, $messages, $args = array() ) {
	return AICHUB_Providers::chat( $slug, $messages, $args );
}
