<?php
/**
 * Admin screens.
 *
 * @package AI_Connections_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI: Overview, AI services, Agent access, Compatibility, Activity, Settings.
 */
class AICHUB_Admin {

	const SLUG = 'aichub';

	/**
	 * Hook in.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_aichub_save_service', array( $this, 'save_service' ) );
		add_action( 'admin_post_aichub_disconnect_service', array( $this, 'disconnect_service' ) );
		add_action( 'admin_post_aichub_save_connection', array( $this, 'save_connection' ) );
		add_action( 'admin_post_aichub_connection_action', array( $this, 'connection_action' ) );
		add_action( 'admin_post_aichub_authorize', array( $this, 'authorize_app' ) );
		add_action( 'admin_page_access_denied', array( $this, 'authorize_denied' ) );
		add_action( 'admin_post_aichub_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_aichub_clear_log', array( $this, 'clear_log' ) );
		add_action( 'admin_post_aichub_undo_change', array( $this, 'undo_change' ) );
		add_action( 'admin_post_aichub_clear_history', array( $this, 'clear_history' ) );
		add_action( 'wp_ajax_aichub_test_service', array( $this, 'ajax_test_service' ) );
	}

	/**
	 * Tabs.
	 *
	 * @return array
	 */
	private function tabs() {
		return array(
			'overview'      => __( 'Overview', 'buildbysuyog-ai-connections-hub' ),
			'services'      => __( 'AI services', 'buildbysuyog-ai-connections-hub' ),
			'connections'   => __( 'Agent access', 'buildbysuyog-ai-connections-hub' ),
			'compatibility' => __( 'Compatibility', 'buildbysuyog-ai-connections-hub' ),
			'changes'       => __( 'Changes', 'buildbysuyog-ai-connections-hub' ),
			'activity'      => __( 'Activity', 'buildbysuyog-ai-connections-hub' ),
			'settings'      => __( 'Settings', 'buildbysuyog-ai-connections-hub' ),
		);
	}

	/**
	 * Menu.
	 */
	public function menu() {
		add_menu_page(
			__( 'BuildbySuyog AI Connections Hub', 'buildbysuyog-ai-connections-hub' ),
			__( 'AI Connections', 'buildbysuyog-ai-connections-hub' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' ),
			'dashicons-networking',
			81
		);
		foreach ( $this->tabs() as $tab => $label ) {
			add_submenu_page(
				self::SLUG,
				$label,
				$label,
				'manage_options',
				'overview' === $tab ? self::SLUG : self::SLUG . '-' . $tab,
				array( $this, 'render' )
			);
		}
		// The approval screen for one-click connect. Apps open it, so it has no menu item.
		add_submenu_page(
			'options.php',
			__( 'Connect an app', 'buildbysuyog-ai-connections-hub' ),
			'',
			'manage_options',
			self::SLUG . '-authorize',
			array( $this, 'render_authorize' )
		);
	}

	/**
	 * Current tab from the page slug.
	 *
	 * @return string
	 */
	private function current_tab() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::SLUG; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab  = self::SLUG === $page ? 'overview' : substr( $page, strlen( self::SLUG ) + 1 );
		return isset( $this->tabs()[ $tab ] ) ? $tab : 'overview';
	}

	/**
	 * URL of a tab.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function url( $tab, $args = array() ) {
		$page = 'overview' === $tab ? self::SLUG : self::SLUG . '-' . $tab;
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Styles and scripts on our screens only.
	 *
	 * @param string $hook Screen hook.
	 */
	public function assets( $hook ) {
		if ( false === strpos( $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'aichub-admin', AICHUB_URL . 'assets/css/admin.css', array( 'revisions' ), AICHUB_VERSION );
		wp_enqueue_script( 'aichub-admin', AICHUB_URL . 'assets/js/admin.js', array(), AICHUB_VERSION, true );
		wp_localize_script(
			'aichub-admin',
			'aichubAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'aichub_test_service' ),
				'i18n'    => array(
					'testing' => __( 'Testing…', 'buildbysuyog-ai-connections-hub' ),
					'copied'  => __( 'Copied', 'buildbysuyog-ai-connections-hub' ),
					'confirm' => __( 'Are you sure? This cannot be undone.', 'buildbysuyog-ai-connections-hub' ),
					'failed'  => __( 'The test could not run.', 'buildbysuyog-ai-connections-hub' ),
				),
			)
		);
	}

	/**
	 * Stop unless the user is an admin. Each handler then checks its nonce.
	 */
	private function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'buildbysuyog-ai-connections-hub' ), 403 );
		}
	}

	/**
	 * Redirect back with a notice.
	 *
	 * @param string $tab    Tab.
	 * @param string $notice Notice code.
	 * @param array  $args   Extra args.
	 */
	private function back( $tab, $notice, $args = array() ) {
		wp_safe_redirect( self::url( $tab, array_merge( array( 'aichub_notice' => $notice ), $args ) ) );
		exit;
	}

	/* ------------------------------------------------------------ Actions */

	/**
	 * Save an AI service.
	 */
	public function save_service() {
		$this->guard();
		check_admin_referer( 'aichub_save_service' );
		$slug  = isset( $_POST['service'] ) ? sanitize_key( wp_unslash( $_POST['service'] ) ) : '';
		$saved = AICHUB_Providers::save(
			$slug,
			array(
				// API keys are opaque strings: trim only, never alter their characters.
				'api_key'  => isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : '',
				'base_url' => isset( $_POST['base_url'] ) ? esc_url_raw( wp_unslash( $_POST['base_url'] ) ) : '',
				'model'    => isset( $_POST['model'] ) ? sanitize_text_field( wp_unslash( $_POST['model'] ) ) : '',
				'enabled'  => ! empty( $_POST['enabled'] ),
			)
		);
		$this->back( 'services', $saved ? 'service_saved' : 'service_no_crypto', array( 'open' => $slug ) );
	}

	/**
	 * Remove an AI service.
	 */
	public function disconnect_service() {
		$this->guard();
		check_admin_referer( 'aichub_disconnect_service' );
		$slug = isset( $_POST['service'] ) ? sanitize_key( wp_unslash( $_POST['service'] ) ) : '';
		AICHUB_Providers::disconnect( $slug );
		$this->back( 'services', 'service_removed' );
	}

	/**
	 * AJAX: test an AI service.
	 */
	public function ajax_test_service() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'buildbysuyog-ai-connections-hub' ) ), 403 );
		}
		check_ajax_referer( 'aichub_test_service', 'nonce' );
		$slug   = isset( $_POST['service'] ) ? sanitize_key( wp_unslash( $_POST['service'] ) ) : '';
		$result = AICHUB_Providers::test( $slug );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		$stored = AICHUB_Providers::stored();
		wp_send_json_success(
			array(
				'message' => isset( $stored[ $slug ]['status_detail'] ) ? $stored[ $slug ]['status_detail'] : '',
				'models'  => array_slice( $result, 0, 300 ),
			)
		);
	}

	/**
	 * Create or update an agent connection.
	 */
	public function save_connection() {
		$this->guard();
		check_admin_referer( 'aichub_save_connection' );
		$id   = isset( $_POST['connection_id'] ) ? absint( $_POST['connection_id'] ) : 0;
		$tool = isset( $_POST['tool'] ) ? sanitize_key( wp_unslash( $_POST['tool'] ) ) : 'custom';
		if ( ! isset( AICHUB_Connections::tools()[ $tool ] ) ) {
			$tool = 'custom';
		}
		$form = $this->read_access_form( AICHUB_Connections::tools()[ $tool ]['name'] );
		if ( isset( $form['error'] ) ) {
			$this->back( 'connections', $form['error'], array( 'edit' => $id ? $id : 'new' ) );
		}
		$name       = $form['name'];
		$perms      = $form['permissions'];
		$expires    = $form['expires'];
		$agent_user = $form['agent_user_id'];

		if ( $id ) {
			$existing = AICHUB_Connections::get( $id );
			if ( $existing ) {
				$perms = self::keep_missing_levels( $perms, $existing );
			}
			// An administrator who saves a connection whose creator is no longer an
			// administrator takes it over, which switches its token back on.
			$fields = array(
				'name'          => $name,
				'tool'          => $tool,
				'permissions'   => $perms,
				'draft_only'    => $form['draft_only'],
				'expires'       => $expires,
				'agent_user_id' => $agent_user,
			);
			if ( $existing && ! AICHUB_Connections::creator_is_admin( $existing ) ) {
				$fields['owner_id'] = get_current_user_id();
			}
			AICHUB_Connections::update( $id, $fields );
			$this->back( 'connections', 'connection_saved', array( 'edit' => $id ) );
		}

		if ( ! $agent_user ) {
			$this->back( 'connections', 'agent_user_invalid', array( 'edit' => 'new' ) );
		}
		$created = AICHUB_Connections::create( $name, $tool, $perms, get_current_user_id(), $agent_user, $expires, '', $form['draft_only'] );
		if ( ! $created ) {
			$this->back( 'connections', 'connection_failed' );
		}
		self::keep_new_token( $created['id'], $created['token'] );
		$this->back(
			'connections',
			'connection_created',
			array(
				'edit'   => $created['id'],
				'reveal' => wp_create_nonce( 'aichub_reveal_token_' . $created['id'] ),
			)
		);
	}

	/**
	 * Read the fields shared by the connection form and the approval screen: name, expiry,
	 * access levels and the user the agent acts as (made now when a new one was asked for).
	 * Only call after checking the user and the form's nonce.
	 *
	 * @param string $default_name Name to use when it was left empty.
	 * @return array name, expires, permissions, draft_only and agent_user_id (0 when none was chosen), or 'error' with a notice code.
	 */
	private function read_access_form( $default_name ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Both callers check their nonce first.
		$name    = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$name    = '' === $name ? $default_name : $name;
		$expires = isset( $_POST['expires'] ) ? sanitize_text_field( wp_unslash( $_POST['expires'] ) ) : '';
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $expires ) ) {
			$expires = '';
		}
		$perms = array();
		if ( isset( $_POST['perm'] ) && is_array( $_POST['perm'] ) ) {
			foreach ( wp_unslash( $_POST['perm'] ) as $key => $level ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by clean_permissions().
				$perms[ sanitize_key( $key ) ] = absint( $level );
			}
		}

		// The non-administrator WordPress user the agent acts as: an existing one, or a new one made now.
		$choice     = isset( $_POST['agent_user'] ) ? sanitize_key( wp_unslash( $_POST['agent_user'] ) ) : '';
		$agent_user = absint( $choice );
		$draft_only = ! empty( $_POST['draft_only'] );
		// phpcs:enable
		if ( 'new_editor' === $choice || 'new_author' === $choice ) {
			$made = AICHUB_Connections::create_agent_user( $name, 'new_author' === $choice ? 'author' : 'editor' );
			if ( is_wp_error( $made ) ) {
				return array( 'error' => 'agent_user_failed' );
			}
			$agent_user = (int) $made;
		}
		if ( $agent_user && ! AICHUB_Connections::is_eligible_agent_user( $agent_user ) ) {
			return array( 'error' => 'agent_user_invalid' );
		}
		return array(
			'name'          => $name,
			'expires'       => $expires,
			'permissions'   => $perms,
			'draft_only'    => $draft_only,
			'agent_user_id' => $agent_user,
		);
	}

	/**
	 * Keep levels for resources that are not on this site right now (their plugin is off).
	 *
	 * @param array $perms    New levels.
	 * @param array $existing Connection being changed.
	 * @return array
	 */
	private static function keep_missing_levels( $perms, $existing ) {
		return $perms + array_diff_key( $existing['permissions'], AICHUB_Resources::all() );
	}

	/**
	 * Access a new connection starts with, before the administrator changes it.
	 *
	 * @return array
	 */
	private static function default_permissions() {
		return array(
			'site'  => AICHUB_Resources::READ,
			'posts' => AICHUB_Resources::READ,
			'pages' => AICHUB_Resources::READ,
		);
	}

	/**
	 * Approve or decline an app on the one-click connect screen.
	 */
	public function authorize_app() {
		$this->guard();
		check_admin_referer( 'aichub_authorize' );
		$request = AICHUB_OAuth::check_request( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- check_request() validates every value it uses and refuses bad ones.
		if ( is_wp_error( $request ) ) {
			wp_die( esc_html( $request->get_error_message() ), '', array( 'response' => 400 ) );
		}
		if ( ! isset( $_POST['decision'] ) || 'approve' !== $_POST['decision'] ) {
			$this->leave( AICHUB_OAuth::deny( $request ) );
		}

		$again = array();
		foreach ( AICHUB_OAuth::PARAMS as $param ) {
			$again[ $param ] = rawurlencode( $request[ $param ] );
		}
		$form = $this->read_access_form( $request['client']['name'] );
		if ( ! isset( $form['error'] ) && ! $form['agent_user_id'] ) {
			$form['error'] = 'agent_user_invalid';
		}
		if ( isset( $form['error'] ) ) {
			$this->back( 'authorize', $form['error'], $again );
		}

		// The same app signing in again keeps its connection, with the access chosen just now.
		$id       = isset( $_POST['connection_id'] ) ? absint( $_POST['connection_id'] ) : 0;
		$existing = $id ? AICHUB_Connections::get( $id ) : null;
		if ( $existing && 'oauth' === $existing['auth'] && AICHUB_OAuth::client_hash( $request ) === $existing['client_hash'] ) {
			$form['permissions'] = self::keep_missing_levels( $form['permissions'], $existing );
			$form['status']      = 'active';
			if ( ! AICHUB_Connections::creator_is_admin( $existing ) ) {
				$form['owner_id'] = get_current_user_id();
			}
			AICHUB_Connections::update( $id, $form );
		} else {
			$created = AICHUB_Connections::create( $form['name'], self::guess_tool( $request['client'] ), $form['permissions'], get_current_user_id(), $form['agent_user_id'], $form['expires'], AICHUB_OAuth::client_hash( $request ), $form['draft_only'] );
			$id      = $created ? $created['id'] : 0;
		}
		$url = $id ? AICHUB_OAuth::approve( $request, $id, get_current_user_id() ) : '';
		if ( '' === $url ) {
			$this->back( 'authorize', 'connection_failed', $again );
		}
		$this->leave( $url );
	}

	/**
	 * Send the browser back to the app that asked to connect.
	 *
	 * @param string $url Address made by AICHUB_OAuth from the app's registered return address.
	 */
	private function leave( $url ) {
		nocache_headers();
		wp_redirect( $url, 302, 'AI Connections Hub' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- OAuth has to return to the app. The address was checked against the ones the app registered, and only an administrator's click gets here.
		exit;
	}

	/**
	 * Which AI tool an app is, for its label.
	 *
	 * @param array $client App.
	 * @return string Tool slug.
	 */
	private static function guess_tool( $client ) {
		$about = strtolower( $client['host'] . ' ' . $client['name'] );
		$signs = array(
			'claude'             => 'claude',
			'chatgpt'            => 'chatgpt',
			'openai'             => 'chatgpt',
			'cursor'             => 'cursor',
			'visual studio code' => 'cursor',
			'vscode'             => 'cursor',
			'copilot'            => 'copilot',
			'gemini'             => 'gemini',
			'n8n'                => 'n8n',
			'zapier'             => 'zapier',
		);
		foreach ( $signs as $sign => $tool ) {
			if ( false !== strpos( $about, $sign ) ) {
				return $tool;
			}
		}
		return 'custom';
	}

	/**
	 * Keep a new token, encrypted, for at most 10 minutes so it can be shown once.
	 *
	 * @param int    $id    Connection id.
	 * @param string $token Plain token.
	 */
	private static function keep_new_token( $id, $token ) {
		set_transient(
			'aichub_new_token_' . get_current_user_id(),
			array(
				'id'    => (int) $id,
				'token' => AICHUB_Crypto::encrypt( $token ),
			),
			10 * MINUTE_IN_SECONDS
		);
	}

	/**
	 * Pause, resume, new token, delete.
	 */
	public function connection_action() {
		$this->guard();
		check_admin_referer( 'aichub_connection_action' );
		$id = isset( $_POST['connection_id'] ) ? absint( $_POST['connection_id'] ) : 0;
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( ! $id || ! AICHUB_Connections::get( $id ) ) {
			$this->back( 'connections', 'connection_missing' );
		}
		switch ( $do ) {
			case 'pause':
			case 'resume':
				AICHUB_Connections::update( $id, array( 'status' => 'pause' === $do ? 'paused' : 'active' ) );
				$this->back( 'connections', 'connection_' . $do . 'd' );
				break;
			case 'signout':
				AICHUB_OAuth::revoke_connection( $id );
				$this->back( 'connections', 'connection_signed_out', array( 'edit' => $id ) );
				break;
			case 'regenerate':
				if ( 'oauth' === AICHUB_Connections::get( $id )['auth'] ) {
					$this->back( 'connections', '', array( 'edit' => $id ) );
				}
				$token = AICHUB_Connections::regenerate( $id );
				self::keep_new_token( $id, $token );
				$this->back(
					'connections',
					'token_regenerated',
					array(
						'edit'   => $id,
						'reveal' => wp_create_nonce( 'aichub_reveal_token_' . $id ),
					)
				);
				break;
			case 'delete':
				AICHUB_Connections::delete( $id );
				$this->back( 'connections', 'connection_deleted' );
				break;
		}
		$this->back( 'connections', '' );
	}

	/**
	 * Save settings.
	 */
	public function save_settings() {
		$this->guard();
		check_admin_referer( 'aichub_save_settings' );
		update_option(
			'aichub_settings',
			array(
				'api_enabled'       => empty( $_POST['api_enabled'] ) ? 0 : 1,
				'mcp_enabled'       => empty( $_POST['mcp_enabled'] ) ? 0 : 1,
				'oauth_enabled'     => empty( $_POST['oauth_enabled'] ) ? 0 : 1,
				'openapi_public'    => empty( $_POST['openapi_public'] ) ? 0 : 1,
				'rate_limit'        => isset( $_POST['rate_limit'] ) ? min( 10000, absint( $_POST['rate_limit'] ) ) : 120,
				'log_retention'     => isset( $_POST['log_retention'] ) ? min( 365, max( 1, absint( $_POST['log_retention'] ) ) ) : 30,
				'history_retention' => isset( $_POST['history_retention'] ) ? min( 365, absint( $_POST['history_retention'] ) ) : 90,
			)
		);
		$this->back( 'settings', 'settings_saved' );
	}

	/**
	 * Clear the log.
	 */
	public function clear_log() {
		$this->guard();
		check_admin_referer( 'aichub_clear_log' );
		AICHUB_Log::clear();
		$this->back( 'activity', 'log_cleared' );
	}

	/**
	 * Undo one change an agent made.
	 */
	public function undo_change() {
		$this->guard();
		$id = isset( $_POST['change_id'] ) ? absint( $_POST['change_id'] ) : 0;
		check_admin_referer( 'aichub_undo_change_' . $id );
		$change = AICHUB_History::get( $id );
		if ( ! $change ) {
			$this->back( 'changes', 'change_missing' );
		}
		$result = AICHUB_History::undo( $change );
		$this->back( 'changes', is_wp_error( $result ) ? 'undo_failed' : 'change_undone', array( 'change' => $id ) );
	}

	/**
	 * Delete the change history.
	 */
	public function clear_history() {
		$this->guard();
		check_admin_referer( 'aichub_clear_history' );
		AICHUB_History::clear();
		$this->back( 'changes', 'history_cleared' );
	}

	/* ------------------------------------------------------------ Rendering */

	/**
	 * Page wrapper.
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab = $this->current_tab();
		echo '<div class="wrap aichub">';
		echo '<h1 class="aichub-title"><span class="dashicons dashicons-networking" aria-hidden="true"></span> ' . esc_html__( 'BuildbySuyog AI Connections Hub', 'buildbysuyog-ai-connections-hub' ) . '</h1>';
		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'AI Connections Hub sections', 'buildbysuyog-ai-connections-hub' ) . '">';
		foreach ( $this->tabs() as $key => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( self::url( $key ) ),
				$key === $tab ? ' nav-tab-active' : '',
				$key === $tab ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';
		$this->notice();
		call_user_func( array( $this, 'tab_' . $tab ) );
		echo '</div>';
	}

	/**
	 * Notice after an action.
	 */
	private function notice() {
		$code     = isset( $_GET['aichub_notice'] ) ? sanitize_key( wp_unslash( $_GET['aichub_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$messages = array(
			'service_saved'         => array( 'success', __( 'AI service saved. Use Test connection to check the key.', 'buildbysuyog-ai-connections-hub' ) ),
			'service_no_crypto'     => array( 'error', __( 'The key was not saved: keys are only stored encrypted, and the OpenSSL PHP extension is missing on this server.', 'buildbysuyog-ai-connections-hub' ) ),
			'service_removed'       => array( 'success', __( 'AI service disconnected and its key deleted.', 'buildbysuyog-ai-connections-hub' ) ),
			'connection_created'    => array( 'success', __( 'Connection created. Copy the token now: it will not be shown again.', 'buildbysuyog-ai-connections-hub' ) ),
			'connection_saved'      => array( 'success', __( 'Access saved.', 'buildbysuyog-ai-connections-hub' ) ),
			'connection_failed'     => array( 'error', __( 'The connection could not be created.', 'buildbysuyog-ai-connections-hub' ) ),
			'agent_user_invalid'    => array( 'error', __( 'Choose an Editor, Author or Contributor for the agent to act as. Administrators cannot be chosen.', 'buildbysuyog-ai-connections-hub' ) ),
			'agent_user_failed'     => array( 'error', __( 'The user for this connection could not be created.', 'buildbysuyog-ai-connections-hub' ) ),
			'connection_missing'    => array( 'error', __( 'That connection no longer exists.', 'buildbysuyog-ai-connections-hub' ) ),
			'connection_paused'     => array( 'success', __( 'Connection paused. It has no access until you resume it.', 'buildbysuyog-ai-connections-hub' ) ),
			'connection_resumed'    => array( 'success', __( 'Connection resumed.', 'buildbysuyog-ai-connections-hub' ) ),
			'connection_signed_out' => array( 'success', __( 'Signed out. The app has to ask for your approval again.', 'buildbysuyog-ai-connections-hub' ) ),
			'connection_deleted'    => array( 'success', __( 'Connection deleted. It no longer has access.', 'buildbysuyog-ai-connections-hub' ) ),
			'token_regenerated'     => array( 'success', __( 'New token made. The old one no longer works. Copy the new one now.', 'buildbysuyog-ai-connections-hub' ) ),
			'settings_saved'        => array( 'success', __( 'Settings saved.', 'buildbysuyog-ai-connections-hub' ) ),
			'history_cleared'       => array( 'success', __( 'Change history deleted. Your content was not changed.', 'buildbysuyog-ai-connections-hub' ) ),
			'change_missing'        => array( 'error', __( 'That change is no longer in the history.', 'buildbysuyog-ai-connections-hub' ) ),
			'change_undone'         => array( 'success', __( 'Change undone. The earlier version is back.', 'buildbysuyog-ai-connections-hub' ) ),
			'undo_failed'           => array( 'error', __( 'Nothing was undone. The reason is shown below.', 'buildbysuyog-ai-connections-hub' ) ),
			'log_cleared'           => array( 'success', __( 'Activity log cleared.', 'buildbysuyog-ai-connections-hub' ) ),
		);
		if ( isset( $messages[ $code ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $code ][0] ), esc_html( $messages[ $code ][1] ) );
		}
	}

	/**
	 * Small helper for a badge.
	 *
	 * @param string $text  Text.
	 * @param string $modifier Modifier.
	 * @return string
	 */
	private function badge( $text, $modifier ) {
		return '<span class="aichub-badge aichub-badge--' . esc_attr( $modifier ) . '">' . esc_html( $text ) . '</span>';
	}

	/**
	 * Overview tab.
	 */
	private function tab_overview() {
		$services = 0;
		foreach ( AICHUB_Providers::stored() as $row ) {
			if ( ! empty( $row['enabled'] ) ) {
				++$services;
			}
		}
		$connections = AICHUB_Connections::all();
		$active      = count(
			array_filter(
				$connections,
				function ( $c ) {
					return '' === AICHUB_Connections::inactive_reason( $c );
				}
			)
		);
		$plugins     = AICHUB_Detector::scan();
		$supported   = count(
			array_filter(
				$plugins,
				function ( $p ) {
					return in_array( $p['status'], array( 'supported', 'generic' ), true );
				}
			)
		);
		$ai_plugins  = count(
			array_filter(
				$plugins,
				function ( $p ) {
					return 'ai' === $p['status'];
				}
			)
		);
		$cards       = array(
			array( $services, __( 'AI services connected', 'buildbysuyog-ai-connections-hub' ), 'services', __( 'Connect OpenAI, Claude, Gemini and more', 'buildbysuyog-ai-connections-hub' ) ),
			array( $active, __( 'AI agents with access', 'buildbysuyog-ai-connections-hub' ), 'connections', __( 'Give an agent its own access', 'buildbysuyog-ai-connections-hub' ) ),
			array( $supported, __( 'Plugins AI can work with', 'buildbysuyog-ai-connections-hub' ), 'compatibility', __( 'See the compatibility list', 'buildbysuyog-ai-connections-hub' ) ),
			array( AICHUB_Log::count_last_day(), __( 'Agent requests, last 24 hours', 'buildbysuyog-ai-connections-hub' ), 'activity', __( 'See the activity log', 'buildbysuyog-ai-connections-hub' ) ),
		);
		echo '<div class="aichub-cards">';
		foreach ( $cards as $card ) {
			printf(
				'<a class="aichub-card" href="%1$s"><span class="aichub-card__num">%2$s</span><span class="aichub-card__label">%3$s</span><span class="aichub-card__link">%4$s →</span></a>',
				esc_url( self::url( $card[2] ) ),
				esc_html( number_format_i18n( $card[0] ) ),
				esc_html( $card[1] ),
				esc_html( $card[3] )
			);
		}
		echo '</div>';

		echo '<div class="aichub-panel"><h2>' . esc_html__( 'How it works', 'buildbysuyog-ai-connections-hub' ) . '</h2><ol class="aichub-steps">';
		echo '<li><strong>' . esc_html__( 'AI services', 'buildbysuyog-ai-connections-hub' ) . '</strong> — ' . esc_html__( 'store API keys for the AI services your site uses, encrypted, in one place. Other plugins and your own code can use them through aichub_chat().', 'buildbysuyog-ai-connections-hub' ) . '</li>';
		echo '<li><strong>' . esc_html__( 'Agent access', 'buildbysuyog-ai-connections-hub' ) . '</strong> — ' . esc_html__( 'let an AI agent (Claude, ChatGPT, Cursor, n8n…) work on your site. Each one gets its own sign-in and its own View, Read or Write access for each kind of content.', 'buildbysuyog-ai-connections-hub' ) . '</li>';
		echo '<li><strong>' . esc_html__( 'Compatibility', 'buildbysuyog-ai-connections-hub' ) . '</strong> — ' . esc_html__( 'the hub detects the plugins on your site and shows which of them AI agents can work with, and how far.', 'buildbysuyog-ai-connections-hub' ) . '</li>';
		echo '</ol></div>';

		if ( $ai_plugins ) {
			echo '<div class="notice notice-info inline"><p>';
			/* translators: %d: number of other AI plugins. */
			echo esc_html( sprintf( _n( '%d other AI plugin is active on this site. It keeps its own keys and settings; see Compatibility.', '%d other AI plugins are active on this site. They keep their own keys and settings; see Compatibility.', $ai_plugins, 'buildbysuyog-ai-connections-hub' ), $ai_plugins ) );
			echo '</p></div>';
		}
	}

	/**
	 * AI services tab.
	 */
	private function tab_services() {
		$stored = AICHUB_Providers::stored();
		$open   = isset( $_GET['open'] ) ? sanitize_key( wp_unslash( $_GET['open'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		echo '<p class="aichub-intro">' . esc_html__( 'Connect the AI services your website uses. Keys are encrypted before they are saved and are only sent to the service they belong to.', 'buildbysuyog-ai-connections-hub' ) . '</p>';
		if ( function_exists( 'wp_ai_client_prompt' ) ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Your WordPress has a built-in AI Client. Turn on "WordPress AI (Settings › Connectors)" below to use the provider you set up there, without storing a separate key in this plugin.', 'buildbysuyog-ai-connections-hub' ) . '</p></div>';
		}
		if ( ! AICHUB_Crypto::available() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The OpenSSL PHP extension is missing, so keys cannot be encrypted on this server and will not be saved. Ask your host to turn it on.', 'buildbysuyog-ai-connections-hub' ) . '</p></div>';
		}

		echo '<div class="aichub-services">';
		foreach ( AICHUB_Providers::registry() as $slug => $def ) {
			$row     = isset( $stored[ $slug ] ) ? $stored[ $slug ] : array();
			$key     = isset( $row['api_key'] ) ? AICHUB_Crypto::decrypt( $row['api_key'] ) : '';
			$has_key = '' !== $key || ( ! empty( $def['no_key'] ) && ! empty( $row ) );
			$enabled = ! empty( $row['enabled'] );
			$status  = isset( $row['status'] ) ? $row['status'] : '';
			$models  = get_transient( 'aichub_models_' . $slug );

			if ( ! $has_key ) {
				$badge = $this->badge( __( 'Not connected', 'buildbysuyog-ai-connections-hub' ), 'muted' );
			} elseif ( ! $enabled ) {
				$badge = $this->badge( __( 'Off', 'buildbysuyog-ai-connections-hub' ), 'muted' );
			} elseif ( 'error' === $status ) {
				$badge = $this->badge( __( 'Error', 'buildbysuyog-ai-connections-hub' ), 'error' );
			} elseif ( 'ok' === $status ) {
				$badge = $this->badge( __( 'Connected', 'buildbysuyog-ai-connections-hub' ), 'ok' );
			} else {
				$badge = $this->badge( __( 'Not tested', 'buildbysuyog-ai-connections-hub' ), 'warn' );
			}

			printf( '<details class="aichub-service" id="aichub-service-%1$s"%2$s>', esc_attr( $slug ), ( $open === $slug ) ? ' open' : '' );
			printf( '<summary><span class="aichub-service__name">%1$s</span> %2$s</summary>', esc_html( $def['name'] ), wp_kses_post( $badge ) );
			echo '<div class="aichub-service__body">';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'aichub_save_service' );
			echo '<input type="hidden" name="action" value="aichub_save_service">';
			echo '<input type="hidden" name="service" value="' . esc_attr( $slug ) . '">';
			echo '<table class="form-table" role="presentation">';

			if ( 'wp_ai' === $def['style'] ) {
				echo '<tr><th scope="row">' . esc_html__( 'Provider', 'buildbysuyog-ai-connections-hub' ) . '</th><td>';
				echo esc_html__( 'Uses the AI provider and keys you set up in WordPress itself, so no key is stored here. This is the recommended option on WordPress 7.0 and newer.', 'buildbysuyog-ai-connections-hub' );
				echo ' <a href="' . esc_url( $def['key_url'] ) . '">' . esc_html__( 'Open Settings › Connectors', 'buildbysuyog-ai-connections-hub' ) . '</a></td></tr>';
			} else {
				$key_label = empty( $def['no_key'] ) ? __( 'API key', 'buildbysuyog-ai-connections-hub' ) : __( 'API key (optional)', 'buildbysuyog-ai-connections-hub' );
				echo '<tr><th scope="row"><label for="aichub-key-' . esc_attr( $slug ) . '">' . esc_html( $key_label ) . '</label></th><td>';
				printf(
					'<input type="password" class="regular-text" id="aichub-key-%1$s" name="api_key" autocomplete="off" placeholder="%2$s">',
					esc_attr( $slug ),
					esc_attr( $key ? AICHUB_Crypto::mask( $key ) . ' — ' . __( 'leave empty to keep', 'buildbysuyog-ai-connections-hub' ) : '' )
				);
				if ( ! empty( $def['key_url'] ) ) {
					printf( ' <a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s<span class="screen-reader-text"> %3$s</span></a>', esc_url( $def['key_url'] ), esc_html__( 'Get a key', 'buildbysuyog-ai-connections-hub' ), esc_html__( '(opens in a new tab)', 'buildbysuyog-ai-connections-hub' ) );
				}
				echo '</td></tr>';
				if ( ! empty( $def['custom_url'] ) ) {
					$url = ! empty( $row['base_url'] ) ? $row['base_url'] : $def['base_url'];
					echo '<tr><th scope="row"><label for="aichub-url-' . esc_attr( $slug ) . '">' . esc_html__( 'API base URL', 'buildbysuyog-ai-connections-hub' ) . '</label></th><td>';
					printf( '<input type="url" class="regular-text" id="aichub-url-%1$s" name="base_url" value="%2$s" placeholder="https://example.com/v1">', esc_attr( $slug ), esc_attr( $url ) );
					echo '<p class="description">' . esc_html__( 'The address that ends before /chat/completions, usually ending in /v1.', 'buildbysuyog-ai-connections-hub' ) . '</p></td></tr>';
				}
			}
			echo '<tr><th scope="row"><label for="aichub-model-' . esc_attr( $slug ) . '">' . esc_html__( 'Default model', 'buildbysuyog-ai-connections-hub' ) . '</label></th><td>';
			printf(
				'<input type="text" class="regular-text" id="aichub-model-%1$s" name="model" list="aichub-models-%1$s" value="%2$s" autocomplete="off">',
				esc_attr( $slug ),
				esc_attr( isset( $row['model'] ) ? $row['model'] : '' )
			);
			echo '<datalist id="aichub-models-' . esc_attr( $slug ) . '">';
			foreach ( is_array( $models ) ? $models : array() as $model ) {
				echo '<option value="' . esc_attr( $model ) . '"></option>';
			}
			echo '</datalist>';
			echo '<p class="description">' . esc_html( 'wp_ai' === $def['style'] ? __( 'Optional. Leave empty to let WordPress choose.', 'buildbysuyog-ai-connections-hub' ) : __( 'Test the connection to load the models your key can use.', 'buildbysuyog-ai-connections-hub' ) ) . '</p></td></tr>';
			echo '<tr><th scope="row">' . esc_html__( 'Status', 'buildbysuyog-ai-connections-hub' ) . '</th><td>';
			printf( '<label><input type="checkbox" name="enabled" value="1"%1$s> %2$s</label>', checked( $enabled || ! $row, true, false ), esc_html__( 'On: let this site use this service', 'buildbysuyog-ai-connections-hub' ) );
			echo '</td></tr></table>';

			echo '<p class="aichub-actions">';
			submit_button( __( 'Save', 'buildbysuyog-ai-connections-hub' ), 'primary', 'submit', false );
			if ( $row ) {
				printf( ' <button type="button" class="button aichub-test" data-service="%1$s">%2$s</button>', esc_attr( $slug ), esc_html__( 'Test connection', 'buildbysuyog-ai-connections-hub' ) );
			}
			echo '</p>';
			echo '<p class="aichub-test-result" role="status" aria-live="polite">' . ( ! empty( $row['status_detail'] ) ? esc_html( $row['status_detail'] ) : '' ) . '</p>';
			echo '</form>';

			if ( $row ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aichub-inline-form aichub-confirm">';
				wp_nonce_field( 'aichub_disconnect_service' );
				echo '<input type="hidden" name="action" value="aichub_disconnect_service"><input type="hidden" name="service" value="' . esc_attr( $slug ) . '">';
				echo '<button type="submit" class="button-link button-link-delete">' . esc_html( empty( $def['no_key'] ) ? __( 'Disconnect and delete key', 'buildbysuyog-ai-connections-hub' ) : __( 'Disconnect', 'buildbysuyog-ai-connections-hub' ) ) . '</button></form>';
			}
			echo '</div></details>';
		}
		echo '</div>';

		echo '<div class="aichub-panel"><h2>' . esc_html__( 'For developers', 'buildbysuyog-ai-connections-hub' ) . '</h2>';
		echo '<p>' . esc_html__( 'Use a connected service from your theme or plugin without handling keys:', 'buildbysuyog-ai-connections-hub' ) . '</p>';
		echo '<pre class="aichub-code"><code>' . esc_html( "\$reply = aichub_chat( 'openai', array(\n\tarray( 'role' => 'user', 'content' => 'Write a tagline for a bakery.' ),\n) );\nif ( ! is_wp_error( \$reply ) ) {\n\techo esc_html( \$reply );\n}" ) . '</code></pre></div>';
	}

	/**
	 * Agent access tab: list or edit.
	 */
	private function tab_connections() {
		// Read-only navigation: "edit" only chooses which connection's form to display. Nothing is
		// changed or used up here; showing a new token needs its own nonce (see connection_form()).
		$edit = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $edit ) {
			$this->connection_form( 'new' === $edit ? 0 : absint( $edit ) );
			return;
		}

		$tools       = AICHUB_Connections::tools();
		$connections = AICHUB_Connections::all();
		$labels      = AICHUB_Resources::level_labels();

		echo '<p class="aichub-intro">' . esc_html__( 'Give an AI agent or automation tool its own access to this site. Each connection signs in on its own and has its own View, Read or Write access for each kind of content. Agents can never delete anything.', 'buildbysuyog-ai-connections-hub' ) . '</p>';
		echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Agents work with content only. Each connection acts as its own Editor, Author or Contributor user, never as an administrator, so an agent can never manage plugins, themes, users or site settings, change code, or delete anything. Only connect services you trust: an agent with Write access can create and edit content on your site.', 'buildbysuyog-ai-connections-hub' ) . '</p></div>';
		$this->connect_box();
		echo '<p><a class="button" href="' . esc_url( self::url( 'connections', array( 'edit' => 'new' ) ) ) . '">' . esc_html__( 'Add a connection with a token', 'buildbysuyog-ai-connections-hub' ) . '</a></p>';

		if ( ! $connections ) {
			echo '<div class="aichub-empty">' . esc_html__( 'No agents are connected yet.', 'buildbysuyog-ai-connections-hub' ) . '</div>';
			return;
		}

		echo '<table class="widefat striped aichub-table"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Connection', 'buildbysuyog-ai-connections-hub' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Access', 'buildbysuyog-ai-connections-hub' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Status', 'buildbysuyog-ai-connections-hub' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Last used', 'buildbysuyog-ai-connections-hub' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Actions', 'buildbysuyog-ai-connections-hub' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $connections as $conn ) {
			$counts = array(
				3 => 0,
				2 => 0,
				1 => 0,
			);
			foreach ( AICHUB_Resources::all() as $key => $res ) {
				$level = AICHUB_Connections::level( $conn, $key );
				if ( $level ) {
					++$counts[ $level ];
				}
			}
			$summary = array();
			foreach ( $counts as $level => $n ) {
				if ( $n ) {
					$summary[] = $this->badge( $labels[ $level ] . ' × ' . $n, AICHUB_Resources::level_name( $level ) );
				}
			}
			if ( $conn['draft_only'] && $counts[ AICHUB_Resources::WRITE ] ) {
				$summary[] = $this->badge( __( 'Drafts only', 'buildbysuyog-ai-connections-hub' ), 'muted' );
			}
			$expired = ! empty( $conn['expires_at'] ) && strtotime( $conn['expires_at'] . ' UTC' ) < time();
			if ( 'paused' === $conn['status'] ) {
				$status = $this->badge( __( 'Paused', 'buildbysuyog-ai-connections-hub' ), 'muted' );
			} elseif ( $expired ) {
				$status = $this->badge( __( 'Expired', 'buildbysuyog-ai-connections-hub' ), 'error' );
			} else {
				$status = $this->badge( __( 'Active', 'buildbysuyog-ai-connections-hub' ), 'ok' );
			}
			if ( ! AICHUB_Connections::creator_is_admin( $conn ) ) {
				$status = $this->badge( __( 'Off: creator is not an admin', 'buildbysuyog-ai-connections-hub' ), 'error' );
			} elseif ( ! AICHUB_Connections::is_eligible_agent_user( $conn['agent_user_id'] ) ) {
				$status = $this->badge( __( 'Choose a user', 'buildbysuyog-ai-connections-hub' ), 'error' );
			} elseif ( 'oauth' === $conn['auth'] && ! AICHUB_OAuth::count_sign_ins( $conn['id'] ) ) {
				$status = $this->badge( __( 'Signed out', 'buildbysuyog-ai-connections-hub' ), 'muted' );
			}
			$tool = isset( $tools[ $conn['tool'] ] ) ? $tools[ $conn['tool'] ]['name'] : $conn['tool'];

			echo '<tr><td><strong><a href="' . esc_url( self::url( 'connections', array( 'edit' => $conn['id'] ) ) ) . '">' . esc_html( $conn['name'] ) . '</a></strong><br><span class="description">' . esc_html( $tool ) . ' · ' . esc_html( 'oauth' === $conn['auth'] ? __( 'one-click connect', 'buildbysuyog-ai-connections-hub' ) : 'aich_…' . $conn['token_hint'] ) . '</span></td>';
			echo '<td>' . ( $summary ? wp_kses_post( implode( ' ', $summary ) ) : esc_html__( 'Nothing yet', 'buildbysuyog-ai-connections-hub' ) ) . '</td>';
			echo '<td>' . wp_kses_post( $status ) . '</td>';
			echo '<td>' . esc_html( $conn['last_used_at'] ? sprintf( /* translators: %s: time span. */ __( '%s ago', 'buildbysuyog-ai-connections-hub' ), human_time_diff( strtotime( $conn['last_used_at'] . ' UTC' ) ) ) : __( 'Never', 'buildbysuyog-ai-connections-hub' ) ) . '</td>';
			echo '<td class="aichub-row-actions"><a class="button button-small" href="' . esc_url( self::url( 'connections', array( 'edit' => $conn['id'] ) ) ) . '">' . esc_html__( 'Edit access', 'buildbysuyog-ai-connections-hub' ) . '</a> ';
			$this->action_button( $conn['id'], 'paused' === $conn['status'] ? 'resume' : 'pause', 'paused' === $conn['status'] ? __( 'Resume', 'buildbysuyog-ai-connections-hub' ) : __( 'Pause', 'buildbysuyog-ai-connections-hub' ) );
			$this->action_button( $conn['id'], 'delete', __( 'Delete', 'buildbysuyog-ai-connections-hub' ), true );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * A small POST button for a connection action.
	 *
	 * @param int    $id      Connection.
	 * @param string $what    Action.
	 * @param string $label   Label.
	 * @param bool   $confirm Ask first.
	 */
	private function action_button( $id, $what, $label, $confirm = false ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aichub-inline-form' . ( $confirm ? ' aichub-confirm' : '' ) . '">';
		wp_nonce_field( 'aichub_connection_action' );
		echo '<input type="hidden" name="action" value="aichub_connection_action"><input type="hidden" name="connection_id" value="' . esc_attr( $id ) . '"><input type="hidden" name="do" value="' . esc_attr( $what ) . '">';
		echo '<button type="submit" class="button button-small' . ( 'delete' === $what ? ' aichub-danger' : '' ) . '">' . esc_html( $label ) . '</button></form> ';
	}

	/**
	 * Create/edit form with the access matrix.
	 *
	 * @param int $id Connection id or 0.
	 */
	private function connection_form( $id ) {
		$conn = $id ? AICHUB_Connections::get( $id ) : null;
		if ( $id && ! $conn ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'That connection no longer exists.', 'buildbysuyog-ai-connections-hub' ) . '</p></div>';
			return;
		}
		$tools = AICHUB_Connections::tools();
		$perms = $conn ? $conn['permissions'] : self::default_permissions();

		echo '<p><a href="' . esc_url( self::url( 'connections' ) ) . '">← ' . esc_html__( 'All connections', 'buildbysuyog-ai-connections-hub' ) . '</a></p>';

		if ( $conn && 'oauth' === $conn['auth'] ) {
			$this->sign_in_box( $conn );
		}

		// The token is shown once, right after it is made, and only on the page the plugin
		// redirected to: that URL carries a nonce, so a cross-site request cannot show or use it up.
		$reveal = isset( $_GET['reveal'] ) ? sanitize_key( wp_unslash( $_GET['reveal'] ) ) : '';
		$new    = ( $conn && '' !== $reveal && wp_verify_nonce( $reveal, 'aichub_reveal_token_' . $conn['id'] ) ) ? get_transient( 'aichub_new_token_' . get_current_user_id() ) : false;
		if ( $conn && is_array( $new ) && isset( $new['id'], $new['token'] ) && (int) $new['id'] === $conn['id'] ) {
			delete_transient( 'aichub_new_token_' . get_current_user_id() );
			$this->setup_box( $conn, AICHUB_Crypto::decrypt( $new['token'] ) );
		} elseif ( $conn && 'token' === $conn['auth'] ) {
			$this->setup_box( $conn, '' );
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aichub-panel">';
		wp_nonce_field( 'aichub_save_connection' );
		echo '<input type="hidden" name="action" value="aichub_save_connection"><input type="hidden" name="connection_id" value="' . esc_attr( $conn ? $conn['id'] : 0 ) . '">';
		echo '<h2>' . esc_html( $conn ? __( 'Edit access', 'buildbysuyog-ai-connections-hub' ) : __( 'Add connection', 'buildbysuyog-ai-connections-hub' ) ) . '</h2>';
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="aichub-tool">' . esc_html__( 'AI tool', 'buildbysuyog-ai-connections-hub' ) . '</label></th><td><select id="aichub-tool" name="tool">';
		foreach ( $tools as $slug => $tool ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $slug ), selected( $conn ? $conn['tool'] : 'claude', $slug, false ), esc_html( $tool['name'] ) );
		}
		echo '</select></td></tr>';
		echo '<tr><th scope="row"><label for="aichub-name">' . esc_html__( 'Name', 'buildbysuyog-ai-connections-hub' ) . '</label></th><td><input type="text" class="regular-text" id="aichub-name" name="name" value="' . esc_attr( $conn ? $conn['name'] : '' ) . '" placeholder="' . esc_attr__( 'For example: Claude – content team', 'buildbysuyog-ai-connections-hub' ) . '"></td></tr>';
		if ( $conn && ! AICHUB_Connections::creator_is_admin( $conn ) ) {
			echo '<tr><th scope="row">' . esc_html__( 'Status', 'buildbysuyog-ai-connections-hub' ) . '</th><td><p class="aichub-warning"><strong>' . esc_html__( 'This connection is switched off: the administrator who made it was deleted or is no longer an administrator. Check its access below, then save to take it over. It works again once you save.', 'buildbysuyog-ai-connections-hub' ) . '</strong></p></td></tr>';
		}
		$this->agent_user_field( $conn );
		$this->expires_field( $conn );
		echo '</table>';

		$this->access_matrix( $perms );
		$this->draft_only_field( $conn );
		submit_button( $conn ? __( 'Save access', 'buildbysuyog-ai-connections-hub' ) : __( 'Create connection and token', 'buildbysuyog-ai-connections-hub' ) );
		echo '</form>';

		if ( $conn && 'token' === $conn['auth'] ) {
			echo '<div class="aichub-panel"><h2>' . esc_html__( 'Token', 'buildbysuyog-ai-connections-hub' ) . '</h2><p>' . esc_html__( 'Lost the token, or think it leaked? Make a new one. The old one stops working at once.', 'buildbysuyog-ai-connections-hub' ) . '</p>';
			$this->action_button( $conn['id'], 'regenerate', __( 'Make a new token', 'buildbysuyog-ai-connections-hub' ), true );
			echo '</div>';
		}

		if ( $conn ) {
			$log = AICHUB_Log::recent( 20, $conn['id'] );
			if ( $log ) {
				echo '<div class="aichub-panel"><h2>' . esc_html__( 'Recent activity', 'buildbysuyog-ai-connections-hub' ) . '</h2>';
				$this->log_table( $log, false );
				echo '</div>';
			}
		}
	}

	/**
	 * The one-click connect screen: who is asking, what they get, approve or cancel.
	 */
	public function render_authorize() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap aichub">';
		echo '<h1 class="aichub-title"><span class="dashicons dashicons-networking" aria-hidden="true"></span> ' . esc_html__( 'Connect an app to this site', 'buildbysuyog-ai-connections-hub' ) . '</h1>';
		$this->notice();
		// Only shows the request. Approving it is a separate POST with its own nonce.
		$request = AICHUB_OAuth::check_request( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- check_request() validates every value it uses and refuses bad ones.
		if ( is_wp_error( $request ) ) {
			echo '<div class="notice notice-error inline"><p><strong>' . esc_html__( 'Nothing was connected.', 'buildbysuyog-ai-connections-hub' ) . '</strong> ' . esc_html( $request->get_error_message() ) . '</p></div></div>';
			return;
		}
		$client = $request['client'];
		$host   = AICHUB_OAuth::redirect_host( $request['redirect_uri'] );
		$conn   = AICHUB_Connections::find_by_client( AICHUB_OAuth::client_hash( $request ) );

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aichub-panel">';
		wp_nonce_field( 'aichub_authorize' );
		echo '<input type="hidden" name="action" value="aichub_authorize"><input type="hidden" name="connection_id" value="' . esc_attr( $conn ? $conn['id'] : 0 ) . '">';
		foreach ( AICHUB_OAuth::PARAMS as $param ) {
			echo '<input type="hidden" name="' . esc_attr( $param ) . '" value="' . esc_attr( $request[ $param ] ) . '">';
		}
		/* translators: 1: app name, 2: site name. */
		echo '<h2>' . esc_html( sprintf( __( '%1$s wants to work with %2$s', 'buildbysuyog-ai-connections-hub' ), $client['name'], get_bloginfo( 'name' ) ) ) . '</h2>';
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row">' . esc_html__( 'Who is asking', 'buildbysuyog-ai-connections-hub' ) . '</th><td>';
		if ( '' !== $client['host'] ) {
			/* translators: 1: app name, 2: website host. */
			echo wp_kses_post( $this->badge( $client['host'], 'ok' ) ) . ' ' . esc_html( sprintf( __( 'The name "%1$s" was given by the website %2$s.', 'buildbysuyog-ai-connections-hub' ), $client['name'], $client['host'] ) );
		} else {
			/* translators: %s: app name. */
			echo wp_kses_post( $this->badge( __( 'Not confirmed', 'buildbysuyog-ai-connections-hub' ), 'warn' ) ) . ' ' . esc_html( sprintf( __( 'The app calls itself "%s". This site cannot confirm that.', 'buildbysuyog-ai-connections-hub' ), $client['name'] ) );
		}
		echo '</td></tr><tr><th scope="row">' . esc_html__( 'Access is sent to', 'buildbysuyog-ai-connections-hub' ) . '</th><td><strong>' . esc_html( '' !== $host ? $host : __( 'An app on this computer', 'buildbysuyog-ai-connections-hub' ) ) . '</strong> <code>' . esc_html( $request['redirect_uri'] ) . '</code>';
		if ( '' === $host ) {
			echo '<p class="description">' . esc_html__( 'Any program on this computer could be asking. Continue only if you started this from an app you trust.', 'buildbysuyog-ai-connections-hub' ) . '</p>';
		}
		echo '</td></tr></table>';
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Approve only if you started this yourself just now. If a link or a message brought you here, choose Cancel.', 'buildbysuyog-ai-connections-hub' ) . '</p></div>';
		if ( $conn ) {
			/* translators: %s: connection name. */
			echo '<p>' . esc_html( sprintf( __( 'This app already has the connection "%s". Approving signs it in again with the access below.', 'buildbysuyog-ai-connections-hub' ), $conn['name'] ) ) . '</p>';
		}

		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="aichub-name">' . esc_html__( 'Name', 'buildbysuyog-ai-connections-hub' ) . '</label></th><td><input type="text" class="regular-text" id="aichub-name" name="name" value="' . esc_attr( $conn ? $conn['name'] : $client['name'] ) . '"></td></tr>';
		$this->agent_user_field( $conn );
		$this->expires_field( $conn );
		echo '</table>';
		$this->access_matrix( $conn ? $conn['permissions'] : self::default_permissions() );
		$this->draft_only_field( $conn );
		echo '<p class="aichub-actions"><button type="submit" class="button button-primary button-hero" name="decision" value="approve">' . esc_html__( 'Approve and connect', 'buildbysuyog-ai-connections-hub' ) . '</button> ';
		echo '<button type="submit" class="button button-hero" name="decision" value="deny">' . esc_html__( 'Cancel', 'buildbysuyog-ai-connections-hub' ) . '</button></p>';
		echo '</form></div>';
	}

	/**
	 * Clear message for someone who is signed in but may not approve apps.
	 */
	public function authorize_denied() {
		global $plugin_page;
		if ( self::SLUG . '-authorize' === $plugin_page ) {
			wp_die( esc_html__( 'Only an administrator of this site can connect an app. Sign in to WordPress as an administrator, then start again from the app.', 'buildbysuyog-ai-connections-hub' ), 403 );
		}
	}

	/**
	 * How to connect without a token: the address and a button or steps for each app.
	 */
	private function connect_box() {
		$reason = AICHUB_OAuth::unavailable_reason();
		echo '<div class="aichub-panel aichub-setup"><h2>' . esc_html__( 'One-click connect', 'buildbysuyog-ai-connections-hub' ) . '</h2>';
		if ( '' !== $reason ) {
			$why = array(
				'off'        => __( 'One-click connect is turned off under Settings. You can still add a connection with a token below.', 'buildbysuyog-ai-connections-hub' ),
				'permalinks' => __( 'One-click connect needs pretty permalinks. Go to Settings › Permalinks and choose any structure except Plain. You can still add a connection with a token below.', 'buildbysuyog-ai-connections-hub' ),
				'https'      => __( 'One-click connect needs a secure site address (https). Once your site uses https, set it under Settings › General. You can still add a connection with a token below.', 'buildbysuyog-ai-connections-hub' ),
			);
			echo '<p>' . esc_html( $why[ $reason ] ) . '</p></div>';
			return;
		}
		$mcp  = AICHUB_OAuth::mcp_url();
		$name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$slug = sanitize_title( $name );
		$slug = $slug ? $slug : 'my-site';
		$new  = '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'buildbysuyog-ai-connections-hub' ) . '</span>';

		echo '<p>' . esc_html__( 'Add this address in your AI app. It opens this site, where you choose what the app may do and approve it. There is no token to copy.', 'buildbysuyog-ai-connections-hub' ) . '</p>';
		echo '<p class="aichub-copyrow"><input type="text" readonly class="large-text code" id="aichub-mcp-url" aria-label="' . esc_attr__( 'Address for AI apps', 'buildbysuyog-ai-connections-hub' ) . '" value="' . esc_attr( $mcp ) . '"> <button type="button" class="button aichub-copy" data-target="aichub-mcp-url">' . esc_html__( 'Copy', 'buildbysuyog-ai-connections-hub' ) . '</button></p>';

		$claude = add_query_arg(
			array(
				'modal'         => 'add-custom-connector',
				'connectorName' => rawurlencode( $name ),
				'connectorUrl'  => rawurlencode( $mcp ),
			),
			'https://claude.ai/customize/connectors'
		);
		echo '<p class="aichub-actions"><a class="button button-primary" href="' . esc_url( $claude ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Add to Claude', 'buildbysuyog-ai-connections-hub' ) . wp_kses_post( $new ) . '</a> ';
		// ChatGPT has no link that fills in the address, so this copies it first.
		echo '<a class="button aichub-copy-open" data-target="aichub-mcp-url" href="https://chatgpt.com/plugins" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Copy address and open ChatGPT', 'buildbysuyog-ai-connections-hub' ) . wp_kses_post( $new ) . '</a></p>';
		echo '<ul class="ul-disc">';
		echo '<li>' . wp_kses_post( __( '<strong>Claude</strong> (web, desktop and phone): use the button, or go to Customize › Connectors › Add custom connector and paste the address. Then choose Connect.', 'buildbysuyog-ai-connections-hub' ) ) . '</li>';
		echo '<li>' . wp_kses_post( __( '<strong>ChatGPT</strong>: use the button. In ChatGPT, choose the plus button and Add custom MCP server, paste the address and choose OAuth. This depends on your ChatGPT plan and workspace.', 'buildbysuyog-ai-connections-hub' ) ) . '</li>';
		echo '<li>' . wp_kses_post( __( '<strong>Claude Code</strong>: run this command, then type /mcp to sign in:', 'buildbysuyog-ai-connections-hub' ) ) . ' <code>' . esc_html( 'claude mcp add --transport http ' . $slug . ' ' . $mcp ) . '</code></li>';
		echo '<li>' . wp_kses_post( __( '<strong>Cursor, VS Code</strong> and other MCP apps: add a remote (HTTP) MCP server with this address.', 'buildbysuyog-ai-connections-hub' ) ) . '</li>';
		echo '</ul><p class="description">' . esc_html__( 'Claude and ChatGPT connect from the internet, so they cannot reach a site that only runs on your own computer.', 'buildbysuyog-ai-connections-hub' ) . '</p></div>';
	}

	/**
	 * Sign-in state of a one-click connection.
	 *
	 * @param array $conn Connection.
	 */
	private function sign_in_box( $conn ) {
		$count = AICHUB_OAuth::count_sign_ins( $conn['id'] );
		echo '<div class="aichub-panel aichub-setup"><h2>' . esc_html__( 'One-click connect', 'buildbysuyog-ai-connections-hub' ) . '</h2><p>';
		if ( $count ) {
			/* translators: %s: number of sign-ins. */
			echo esc_html( sprintf( _n( 'The app is signed in (%s sign-in).', 'The app is signed in (%s sign-ins).', $count, 'buildbysuyog-ai-connections-hub' ), number_format_i18n( $count ) ) );
			echo ' ' . esc_html__( 'Changes to the access below apply at once. Sign out to make the app ask for your approval again.', 'buildbysuyog-ai-connections-hub' ) . '</p>';
			$this->action_button( $conn['id'], 'signout', __( 'Sign out', 'buildbysuyog-ai-connections-hub' ), true );
		} else {
			echo esc_html__( 'The app is signed out. Choose Connect in the app to sign in again.', 'buildbysuyog-ai-connections-hub' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * The "Expires" row.
	 *
	 * @param array|null $conn Connection or null when new.
	 */
	private function expires_field( $conn ) {
		$expires = $conn && $conn['expires_at'] ? substr( $conn['expires_at'], 0, 10 ) : '';
		echo '<tr><th scope="row"><label for="aichub-expires">' . esc_html__( 'Expires', 'buildbysuyog-ai-connections-hub' ) . '</label></th><td><input type="date" id="aichub-expires" name="expires" value="' . esc_attr( $expires ) . '"><p class="description">' . esc_html__( 'Optional. The connection stops working after this day.', 'buildbysuyog-ai-connections-hub' ) . '</p></td></tr>';
	}

	/**
	 * The access matrix: None, View, Read or Write for each kind of content.
	 *
	 * @param array $perms Resource key => level.
	 */
	private function access_matrix( $perms ) {
		$labels = AICHUB_Resources::level_labels();
		echo '<h3>' . esc_html__( 'Access', 'buildbysuyog-ai-connections-hub' ) . '</h3>';
		echo '<p class="description">' . wp_kses_post( __( '<strong>View</strong>: see that items exist (titles, status, dates, links). <strong>Read</strong>: View plus the full content. <strong>Write</strong>: Read plus create and update. Nothing can be deleted. Everything the agent does is also limited by the WordPress role of the user it acts as. New tags or categories can only be created when this connection has Write access to them.', 'buildbysuyog-ai-connections-hub' ) ) . '</p>';

		$groups = array();
		foreach ( AICHUB_Resources::all() as $key => $res ) {
			$groups[ $res['group'] ][ $key ] = $res;
		}
		echo '<div class="aichub-quickset" role="group" aria-label="' . esc_attr__( 'Set every row', 'buildbysuyog-ai-connections-hub' ) . '">' . esc_html__( 'Set every row to:', 'buildbysuyog-ai-connections-hub' ) . ' ';
		foreach ( $labels as $level => $label ) {
			printf( '<button type="button" class="button button-small" data-aichub-setall="%1$d">%2$s</button> ', (int) $level, esc_html( $label ) );
		}
		echo '</div>';

		foreach ( $groups as $group => $resources ) {
			echo '<table class="widefat aichub-matrix"><caption>' . esc_html( $group ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Content', 'buildbysuyog-ai-connections-hub' ) . '</th>';
			foreach ( $labels as $label ) {
				echo '<th scope="col" class="aichub-matrix__level">' . esc_html( $label ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $resources as $key => $res ) {
				$current = isset( $perms[ $key ] ) ? min( (int) $perms[ $key ], $res['max'] ) : 0;
				echo '<tr><th scope="row">' . esc_html( $res['label'] ) . ' <code>' . esc_html( $key ) . '</code></th>';
				foreach ( $labels as $level => $label ) {
					$disabled = $level > $res['max'];
					printf(
						'<td class="aichub-matrix__level"><input type="radio" name="perm[%1$s]" value="%2$d" aria-label="%3$s"%4$s%5$s></td>',
						esc_attr( $key ),
						(int) $level,
						esc_attr( $res['label'] . ': ' . $label . ( $disabled ? ' (' . __( 'not available', 'buildbysuyog-ai-connections-hub' ) . ')' : '' ) ),
						checked( $current, $level, false ),
						disabled( $disabled, true, false )
					);
				}
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
	}

	/**
	 * The draft-only switch. On for new connections.
	 *
	 * @param array|null $conn Connection or null when new.
	 */
	private function draft_only_field( $conn ) {
		echo '<h3>' . esc_html__( 'Publishing', 'buildbysuyog-ai-connections-hub' ) . '</h3>';
		echo '<p><label><input type="checkbox" name="draft_only" value="1"' . checked( $conn ? $conn['draft_only'] : true, true, false ) . '> <strong>' . esc_html__( 'Drafts only: a person publishes', 'buildbysuyog-ai-connections-hub' ) . '</strong></label></p>';
		echo '<p class="description">' . esc_html__( 'With Write access, the agent can create drafts and edit drafts and pending items. It cannot publish, schedule, or change anything that is already live. Comments it adds wait for approval, and categories and tags stay read-only.', 'buildbysuyog-ai-connections-hub' ) . '</p>';
	}

	/**
	 * The "Acts as" row: which non-administrator user the agent works as.
	 *
	 * @param array|null $conn Connection or null when new.
	 */
	private function agent_user_field( $conn ) {
		$users   = AICHUB_Connections::eligible_agent_users();
		$current = $conn ? (int) $conn['agent_user_id'] : 0;
		$valid   = $current && AICHUB_Connections::is_eligible_agent_user( $current );
		echo '<tr><th scope="row"><label for="aichub-agent-user">' . esc_html__( 'Acts as', 'buildbysuyog-ai-connections-hub' ) . '</label></th><td><select id="aichub-agent-user" name="agent_user">';
		if ( $conn && ! $valid ) {
			echo '<option value="">' . esc_html__( '— Choose a user —', 'buildbysuyog-ai-connections-hub' ) . '</option>';
		}
		foreach ( $users as $user ) {
			$roles = array_map( 'translate_user_role', array_map( 'ucfirst', $user->roles ) );
			printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $user->ID, selected( $current, $user->ID, false ), esc_html( $user->display_name . ' (' . implode( ', ', $roles ) . ')' ) );
		}
		if ( current_user_can( 'create_users' ) ) {
			echo '<option value="new_editor">' . esc_html__( 'New user for this connection (Editor role)', 'buildbysuyog-ai-connections-hub' ) . '</option>';
			echo '<option value="new_author">' . esc_html__( 'New user for this connection (Author role)', 'buildbysuyog-ai-connections-hub' ) . '</option>';
		}
		echo '</select>';
		if ( $conn && ! $valid ) {
			echo '<p class="description aichub-warning"><strong>' . esc_html__( 'This connection is switched off until you choose a user. Agents never act as an administrator.', 'buildbysuyog-ai-connections-hub' ) . '</strong></p>';
		}
		echo '<p class="description">' . esc_html__( 'The WordPress user the agent works as. Only Editors, Authors and Contributors can be chosen, never an administrator, so the agent can never do more than that user could in wp-admin. The access below limits it further. Content the agent creates is credited to this user.', 'buildbysuyog-ai-connections-hub' ) . '</p></td></tr>';
	}

	/**
	 * How to connect the agent, with the token when it was just made.
	 *
	 * @param array  $conn  Connection.
	 * @param string $token Plain token or ''.
	 */
	private function setup_box( $conn, $token ) {
		$shown   = '' !== $token ? $token : 'PASTE_YOUR_TOKEN_HERE';
		$mcp     = rest_url( AICHUB_REST::NS . '/mcp' );
		$rest    = rest_url( AICHUB_REST::NS . '/resources' );
		$openapi = rest_url( AICHUB_REST::NS . '/openapi' );
		$slug    = sanitize_title( get_bloginfo( 'name' ) );
		$slug    = $slug ? $slug : 'my-site';

		echo '<div class="aichub-panel aichub-setup">';
		if ( '' !== $token ) {
			echo '<h2>' . esc_html__( 'Your token', 'buildbysuyog-ai-connections-hub' ) . '</h2>';
			echo '<p><strong>' . esc_html__( 'Copy it now. For your safety it is not stored and will not be shown again.', 'buildbysuyog-ai-connections-hub' ) . '</strong></p>';
			echo '<p class="aichub-copyrow"><input type="text" readonly class="large-text code aichub-token" id="aichub-token" value="' . esc_attr( $token ) . '"> <button type="button" class="button aichub-copy" data-target="aichub-token">' . esc_html__( 'Copy', 'buildbysuyog-ai-connections-hub' ) . '</button></p>';
		}
		echo '<h2>' . esc_html__( 'Connect your AI tool', 'buildbysuyog-ai-connections-hub' ) . '</h2>';

		$blocks = array(
			array(
				__( 'Claude Desktop (claude_desktop_config.json)', 'buildbysuyog-ai-connections-hub' ),
				wp_json_encode(
					array(
						'mcpServers' => array(
							$slug => array(
								'command' => 'npx',
								'args'    => array( 'mcp-remote', $mcp, '--header', 'Authorization: Bearer ' . $shown ),
							),
						),
					),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
				),
				__( 'Paste this into Settings › Developer › Edit Config in Claude Desktop, then restart Claude Desktop. It needs Node.js installed on your computer. If you already have other servers, add only the inner block to your existing "mcpServers".', 'buildbysuyog-ai-connections-hub' ),
			),
			array(
				__( 'Claude Code', 'buildbysuyog-ai-connections-hub' ),
				'claude mcp add --transport http ' . $slug . ' ' . $mcp . ' --header "Authorization: Bearer ' . $shown . '"',
			),
			array(
				__( 'Cursor and other clients that support remote MCP servers (url + headers)', 'buildbysuyog-ai-connections-hub' ),
				wp_json_encode(
					array(
						'mcpServers' => array(
							$slug => array(
								'url'     => $mcp,
								'headers' => array( 'Authorization' => 'Bearer ' . $shown ),
							),
						),
					),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
				),
			),
			array(
				__( 'ChatGPT custom GPT (Actions) and other OpenAPI tools', 'buildbysuyog-ai-connections-hub' ),
				sprintf(
					/* translators: %s: URL of the OpenAPI schema. */
					__( "Import schema from URL: %s\nAuthentication: API key, type Bearer, then paste the token.", 'buildbysuyog-ai-connections-hub' ),
					$openapi
				),
			),
			array(
				__( 'REST (n8n, Zapier, Make, scripts)', 'buildbysuyog-ai-connections-hub' ),
				'curl -H "Authorization: Bearer ' . $shown . '" ' . $rest,
			),
		);
		if ( '' === $token ) {
			echo '<p class="description">' . esc_html(
				sprintf(
					/* translators: %s: last four characters of the token. */
					__( 'Replace PASTE_YOUR_TOKEN_HERE with this connection\'s token (it ends in %s). Lost it? Make a new token below.', 'buildbysuyog-ai-connections-hub' ),
					$conn['token_hint']
				)
			) . '</p>';
		}
		foreach ( $blocks as $i => $block ) {
			$id = 'aichub-snippet-' . $i;
			echo '<h3>' . esc_html( $block[0] ) . '</h3>';
			if ( ! empty( $block[2] ) ) {
				echo '<p class="description">' . esc_html( $block[2] ) . '</p>';
			}
			echo '<div class="aichub-copyrow"><pre class="aichub-code" id="' . esc_attr( $id ) . '"><code>' . esc_html( $block[1] ) . '</code></pre><button type="button" class="button aichub-copy" data-target="' . esc_attr( $id ) . '">' . esc_html__( 'Copy', 'buildbysuyog-ai-connections-hub' ) . '</button></div>';
		}
		echo '<p class="description">' . esc_html__( 'If your server removes the Authorization header, send the token in an X-AICHUB-Token header instead.', 'buildbysuyog-ai-connections-hub' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Compatibility tab.
	 */
	private function tab_compatibility() {
		$rows      = AICHUB_Detector::scan();
		$resources = AICHUB_Resources::all();
		$labels    = AICHUB_Detector::status_labels();
		$cats      = AICHUB_Detector::categories();
		$levels    = AICHUB_Resources::level_labels();
		$conns     = AICHUB_Connections::all();

		$status_class = array(
			'supported' => 'ok',
			'generic'   => 'ok',
			'ai'        => 'info',
			'none'      => 'muted',
			'self'      => 'muted',
			'inactive'  => 'muted',
		);

		echo '<p class="aichub-intro">' . esc_html__( 'Every plugin installed on this site, and what AI agents can do with it. "Up to" is the most access a connection can be given; you choose the actual access for each connection under Agent access.', 'buildbysuyog-ai-connections-hub' ) . '</p>';

		echo '<h2>' . esc_html__( 'WordPress core', 'buildbysuyog-ai-connections-hub' ) . '</h2>';
		echo '<ul class="aichub-chips">';
		foreach ( $resources as $key => $res ) {
			if ( 'core' === $res['source'] ) {
				echo '<li>' . esc_html( $res['label'] ) . ' ' . wp_kses_post( $this->badge( sprintf( /* translators: %s: access level. */ __( 'up to %s', 'buildbysuyog-ai-connections-hub' ), $levels[ $res['max'] ] ), AICHUB_Resources::level_name( $res['max'] ) ) ) . '</li>';
			}
		}
		echo '</ul>';

		echo '<h2>' . esc_html__( 'Plugins', 'buildbysuyog-ai-connections-hub' ) . '</h2>';
		echo '<table class="widefat striped aichub-table"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Plugin', 'buildbysuyog-ai-connections-hub' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Type', 'buildbysuyog-ai-connections-hub' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Compatibility', 'buildbysuyog-ai-connections-hub' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'What AI agents can use', 'buildbysuyog-ai-connections-hub' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Connections with access', 'buildbysuyog-ai-connections-hub' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td><strong>' . esc_html( $row['name'] ) . '</strong><br><span class="description">' . esc_html( $row['version'] ) . ( $row['active'] ? '' : ' · ' . esc_html__( 'inactive', 'buildbysuyog-ai-connections-hub' ) ) . '</span></td>';
			echo '<td>' . esc_html( isset( $cats[ $row['category'] ] ) ? $cats[ $row['category'] ] : $cats['other'] ) . '</td>';
			echo '<td>' . wp_kses_post( $this->badge( $labels[ $row['status'] ], $status_class[ $row['status'] ] ) ) . '</td><td>';
			if ( $row['resources'] && $row['active'] ) {
				echo '<ul class="aichub-reslist">';
				foreach ( $row['resources'] as $key ) {
					$res = $resources[ $key ];
					echo '<li>' . esc_html( $res['label'] ) . ' ' . wp_kses_post( $this->badge( sprintf( /* translators: %s: access level. */ __( 'up to %s', 'buildbysuyog-ai-connections-hub' ), $levels[ $res['max'] ] ), AICHUB_Resources::level_name( $res['max'] ) ) ) . '</li>';
				}
				echo '</ul>';
			} elseif ( 'ai' === $row['status'] ) {
				echo esc_html__( 'Another AI plugin. It keeps its own keys and settings; you can connect the same services here too.', 'buildbysuyog-ai-connections-hub' );
			} elseif ( 'inactive' === $row['status'] && $row['resources'] ) {
				echo esc_html__( 'Supported once the plugin is active.', 'buildbysuyog-ai-connections-hub' );
			} elseif ( 'inactive' === $row['status'] && isset( AICHUB_Detector::known()[ $row['folder'] ] ) && 'ai' !== AICHUB_Detector::known()[ $row['folder'] ]['category'] ) {
				echo esc_html__( 'Supported once the plugin is active.', 'buildbysuyog-ai-connections-hub' );
			} else {
				echo '<span class="description">' . esc_html__( 'No content for AI agents.', 'buildbysuyog-ai-connections-hub' ) . '</span>';
			}
			echo '</td><td>';
			$with = array();
			foreach ( $conns as $conn ) {
				$best = 0;
				foreach ( $row['resources'] as $key ) {
					$best = max( $best, AICHUB_Connections::level( $conn, $key ) );
				}
				if ( $best ) {
					$with[] = esc_html( $conn['name'] ) . ' ' . $this->badge( $levels[ $best ], AICHUB_Resources::level_name( $best ) );
				}
			}
			echo $with ? wp_kses_post( implode( '<br>', $with ) ) : '<span class="description">—</span>';
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Plugins not listed by name are still covered when they store content as their own post types: those show as "Supported (auto-detected)".', 'buildbysuyog-ai-connections-hub' ) . '</p>';
	}

	/**
	 * Activity tab.
	 */
	private function tab_activity() {
		$log = AICHUB_Log::recent( 200 );
		echo '<p class="aichub-intro">' . esc_html__( 'Everything AI agents asked this site for, newest first, including requests that were refused.', 'buildbysuyog-ai-connections-hub' ) . '</p>';
		if ( ! $log ) {
			echo '<div class="aichub-empty">' . esc_html__( 'No activity yet.', 'buildbysuyog-ai-connections-hub' ) . '</div>';
			return;
		}
		$this->log_table( $log, true );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aichub-confirm aichub-spaced">';
		wp_nonce_field( 'aichub_clear_log' );
		echo '<input type="hidden" name="action" value="aichub_clear_log"><button type="submit" class="button">' . esc_html__( 'Clear log', 'buildbysuyog-ai-connections-hub' ) . '</button></form>';
	}

	/**
	 * Changes tab: the list, or one change.
	 */
	private function tab_changes() {
		// Read-only navigation. Undoing a change is a separate POST with its own nonce.
		$id   = isset( $_GET['change'] ) ? absint( $_GET['change'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $id ) {
			$this->change_details( $id );
			return;
		}
		$total = AICHUB_History::count();
		$rows  = AICHUB_History::recent( $page );
		echo '<p class="aichub-intro">' . esc_html__( 'What AI agents created and changed, newest first. Open a change to see the text before and after, and to undo it.', 'buildbysuyog-ai-connections-hub' ) . '</p>';
		if ( ! AICHUB_History::days() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Change history is turned off under Settings, so new changes are not saved here.', 'buildbysuyog-ai-connections-hub' ) . '</p></div>';
		}
		if ( ! $rows ) {
			echo '<div class="aichub-empty">' . esc_html__( 'No changes yet.', 'buildbysuyog-ai-connections-hub' ) . '</div>';
			return;
		}
		echo '<table class="widefat striped aichub-table"><thead><tr>';
		foreach ( array( __( 'When', 'buildbysuyog-ai-connections-hub' ), __( 'Connection', 'buildbysuyog-ai-connections-hub' ), __( 'Item', 'buildbysuyog-ai-connections-hub' ), __( 'What changed', 'buildbysuyog-ai-connections-hub' ), __( 'Actions', 'buildbysuyog-ai-connections-hub' ) ) as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$url = self::url( 'changes', array( 'change' => (int) $row['id'] ) );
			echo '<tr><td>' . esc_html( $this->when( $row['created_at'] ) ) . '</td>';
			echo '<td>' . esc_html( $row['connection_name'] ) . '</td>';
			echo '<td><strong><a href="' . esc_url( $url ) . '">' . esc_html( $this->change_title( $row ) ) . '</a></strong><br><span class="description">' . esc_html( $this->resource_label( $row['resource'] ) ) . '</span></td><td>';
			if ( 'create' === $row['action'] ) {
				echo wp_kses_post( $this->badge( __( 'New item', 'buildbysuyog-ai-connections-hub' ), 'info' ) );
			} else {
				echo esc_html( implode( ', ', array_map( array( $this, 'field_label' ), explode( ',', $row['fields'] ) ) ) );
			}
			echo $row['undone_at'] ? ' ' . wp_kses_post( $this->badge( __( 'Undone', 'buildbysuyog-ai-connections-hub' ), 'muted' ) ) : '';
			echo '</td><td><a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html__( 'View change', 'buildbysuyog-ai-connections-hub' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
		$links = paginate_links(
			array(
				'base'    => add_query_arg( 'paged', '%#%', self::url( 'changes' ) ),
				'format'  => '',
				'current' => $page,
				'total'   => (int) ceil( $total / 50 ),
			)
		);
		if ( $links ) {
			echo '<p>' . wp_kses_post( $links ) . '</p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aichub-confirm aichub-spaced">';
		wp_nonce_field( 'aichub_clear_history' );
		echo '<input type="hidden" name="action" value="aichub_clear_history"><button type="submit" class="button">' . esc_html__( 'Delete change history', 'buildbysuyog-ai-connections-hub' ) . '</button></form>';
	}

	/**
	 * One change: before and after for each field, and the Undo button.
	 *
	 * @param int $id Change id.
	 */
	private function change_details( $id ) {
		echo '<p><a href="' . esc_url( self::url( 'changes' ) ) . '">← ' . esc_html__( 'All changes', 'buildbysuyog-ai-connections-hub' ) . '</a></p>';
		$change = AICHUB_History::get( $id );
		if ( ! $change ) {
			echo '<div class="aichub-empty">' . esc_html__( 'That change is no longer in the history.', 'buildbysuyog-ai-connections-hub' ) . '</div>';
			return;
		}
		$is_new = 'create' === $change['action'];
		echo '<div class="aichub-panel"><h2>' . esc_html( $this->change_title( $change ) ) . '</h2><p>';
		$about = $is_new
			/* translators: 1: connection name, 2: kind of content, 3: date and time. */
			? __( 'Created by %1$s in %2$s on %3$s.', 'buildbysuyog-ai-connections-hub' )
			/* translators: 1: connection name, 2: kind of content, 3: date and time. */
			: __( 'Changed by %1$s in %2$s on %3$s.', 'buildbysuyog-ai-connections-hub' );
		echo esc_html( sprintf( $about, $change['connection_name'], $this->resource_label( $change['resource'] ), $this->when( $change['created_at'] ) ) ) . '</p>';
		$this->undo_box( $change );
		echo '</div>';

		foreach ( $change['after'] as $field => $value ) {
			$after  = AICHUB_History::text( $change, $field, $value );
			$before = $is_new ? '' : AICHUB_History::text( $change, $field, isset( $change['before'][ $field ] ) ? $change['before'][ $field ] : null );
			echo '<div class="aichub-panel aichub-change"><h3>' . esc_html( $this->field_label( $field ) ) . '</h3>';
			if ( $is_new ) {
				echo '<pre class="aichub-code">' . esc_html( $after ) . '</pre>';
			} else {
				$diff = wp_text_diff(
					$before,
					$after,
					array(
						'title_left'  => __( 'Before', 'buildbysuyog-ai-connections-hub' ),
						'title_right' => __( 'After', 'buildbysuyog-ai-connections-hub' ),
					)
				);
				echo $diff ? wp_kses_post( $diff ) : '<p>' . esc_html__( 'Only spaces or line breaks changed.', 'buildbysuyog-ai-connections-hub' ) . '</p>';
			}
			echo '</div>';
		}
	}

	/**
	 * The Undo button, or why there is none.
	 *
	 * @param array $change Change with contents.
	 */
	private function undo_box( $change ) {
		$blocked = AICHUB_History::undo_blocked( $change );
		$reasons = array(
			'created' => __( 'This is a new item. If you do not want it, move it to the trash in WordPress.', 'buildbysuyog-ai-connections-hub' ),
			'undone'  => __( 'This change was undone.', 'buildbysuyog-ai-connections-hub' ),
			'missing' => __( 'This change cannot be undone: the item was deleted, is in the trash, or its plugin is switched off.', 'buildbysuyog-ai-connections-hub' ),
			'changed' => __( 'This change cannot be undone: the same fields were edited again later. Undo the newer change first, or edit the item yourself.', 'buildbysuyog-ai-connections-hub' ),
		);
		$post_id = AICHUB_History::is_post( $change ) ? (int) $change['object_id'] : 0;
		$edit    = $post_id ? get_edit_post_link( $post_id ) : '';
		if ( '' !== $blocked ) {
			echo '<p><strong>' . esc_html( $reasons[ $blocked ] ) . '</strong></p>';
		}
		echo '<div class="aichub-actions">';
		if ( '' === $blocked ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'aichub_undo_change_' . (int) $change['id'] );
			echo '<input type="hidden" name="action" value="aichub_undo_change"><input type="hidden" name="change_id" value="' . esc_attr( $change['id'] ) . '"><button type="submit" class="button button-primary">' . esc_html__( 'Undo this change', 'buildbysuyog-ai-connections-hub' ) . '</button></form>';
		}
		if ( $edit ) {
			echo '<a class="button" href="' . esc_url( $edit ) . '">' . esc_html__( 'Open the item', 'buildbysuyog-ai-connections-hub' ) . '</a>';
		}
		echo '</div>';
	}

	/**
	 * Local date and time of a stored UTC time.
	 *
	 * @param string $utc MySQL time.
	 * @return string
	 */
	private function when( $utc ) {
		return get_date_from_gmt( $utc, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
	}

	/**
	 * Title of a changed item.
	 *
	 * @param array $row Change.
	 * @return string
	 */
	private function change_title( $row ) {
		return '' !== $row['title'] ? $row['title'] : '#' . (int) $row['object_id'];
	}

	/**
	 * Label of a resource.
	 *
	 * @param string $key Resource key.
	 * @return string
	 */
	private function resource_label( $key ) {
		$res = AICHUB_Resources::get_resource( $key );
		return isset( $res['label'] ) ? $res['label'] : $key;
	}

	/**
	 * Label of a changed field.
	 *
	 * @param string $field Field.
	 * @return string
	 */
	private function field_label( $field ) {
		if ( 0 === strpos( $field, 'terms:' ) ) {
			$tax = get_taxonomy( substr( $field, 6 ) );
			return $tax ? $tax->labels->name : substr( $field, 6 );
		}
		$labels = array(
			'title'           => __( 'Title', 'buildbysuyog-ai-connections-hub' ),
			'name'            => __( 'Name', 'buildbysuyog-ai-connections-hub' ),
			'content'         => __( 'Content', 'buildbysuyog-ai-connections-hub' ),
			'excerpt'         => __( 'Excerpt', 'buildbysuyog-ai-connections-hub' ),
			'description'     => __( 'Description', 'buildbysuyog-ai-connections-hub' ),
			'status'          => __( 'Status', 'buildbysuyog-ai-connections-hub' ),
			'slug'            => __( 'Web address (slug)', 'buildbysuyog-ai-connections-hub' ),
			'date'            => __( 'Date', 'buildbysuyog-ai-connections-hub' ),
			'parent'          => __( 'Parent', 'buildbysuyog-ai-connections-hub' ),
			'featured_media'  => __( 'Featured image', 'buildbysuyog-ai-connections-hub' ),
			'seo_title'       => __( 'SEO title', 'buildbysuyog-ai-connections-hub' ),
			'seo_description' => __( 'SEO description', 'buildbysuyog-ai-connections-hub' ),
			'focus_keyword'   => __( 'Focus keyword', 'buildbysuyog-ai-connections-hub' ),
		);
		return isset( $labels[ $field ] ) ? $labels[ $field ] : $field;
	}

	/**
	 * Log table.
	 *
	 * @param array $log       Rows.
	 * @param bool  $with_conn Show the connection column.
	 */
	private function log_table( $log, $with_conn ) {
		$names = array();
		if ( $with_conn ) {
			foreach ( AICHUB_Connections::all() as $conn ) {
				$names[ $conn['id'] ] = $conn['name'];
			}
		}
		echo '<table class="widefat striped aichub-table"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'When', 'buildbysuyog-ai-connections-hub' ) . '</th>';
		if ( $with_conn ) {
			echo '<th scope="col">' . esc_html__( 'Connection', 'buildbysuyog-ai-connections-hub' ) . '</th>';
		}
		echo '<th scope="col">' . esc_html__( 'Via', 'buildbysuyog-ai-connections-hub' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Action', 'buildbysuyog-ai-connections-hub' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Resource', 'buildbysuyog-ai-connections-hub' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Result', 'buildbysuyog-ai-connections-hub' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $log as $row ) {
			$code = (int) $row['result'];
			echo '<tr><td>' . esc_html( get_date_from_gmt( $row['created_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) . '</td>';
			if ( $with_conn ) {
				echo '<td>' . esc_html( isset( $names[ $row['connection_id'] ] ) ? $names[ $row['connection_id'] ] : __( '(deleted)', 'buildbysuyog-ai-connections-hub' ) ) . '</td>';
			}
			echo '<td>' . esc_html( strtoupper( $row['channel'] ) ) . '</td>';
			echo '<td>' . esc_html( $row['action'] ) . '</td>';
			echo '<td><code>' . esc_html( $row['resource'] ) . '</code>' . ( $row['object_id'] ? ' #' . esc_html( $row['object_id'] ) : '' ) . '</td>';
			echo '<td>' . wp_kses_post( $this->badge( (string) $code, $code < 300 ? 'ok' : ( 403 === $code || 401 === $code ? 'warn' : 'error' ) ) ) . ( $row['message'] ? ' <span class="description">' . esc_html( $row['message'] ) . '</span>' : '' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Settings tab.
	 */
	private function tab_settings() {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aichub-panel">';
		wp_nonce_field( 'aichub_save_settings' );
		echo '<input type="hidden" name="action" value="aichub_save_settings"><table class="form-table" role="presentation">';
		$checks = array(
			'api_enabled'    => __( 'REST API for AI agents', 'buildbysuyog-ai-connections-hub' ),
			'mcp_enabled'    => __( 'MCP endpoint for AI agents', 'buildbysuyog-ai-connections-hub' ),
			'oauth_enabled'  => __( 'One-click connect: let AI apps ask an administrator for access (turning this off also stops the apps connected this way)', 'buildbysuyog-ai-connections-hub' ),
			'openapi_public' => __( 'Let tools read the OpenAPI schema without a token (it lists no site content)', 'buildbysuyog-ai-connections-hub' ),
		);
		foreach ( $checks as $key => $label ) {
			printf( '<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="%2$s" value="1"%3$s> %4$s</label></td></tr>', esc_html( $label ), esc_attr( $key ), checked( (int) aichub_setting( $key, 1 ), 1, false ), esc_html__( 'On', 'buildbysuyog-ai-connections-hub' ) );
		}
		printf( '<tr><th scope="row"><label for="aichub-rate">%1$s</label></th><td><input type="number" min="0" max="10000" id="aichub-rate" name="rate_limit" value="%2$d" class="small-text"> <span class="description">%3$s</span></td></tr>', esc_html__( 'Requests per minute, per connection', 'buildbysuyog-ai-connections-hub' ), (int) aichub_setting( 'rate_limit', 120 ), esc_html__( '0 means no limit.', 'buildbysuyog-ai-connections-hub' ) );
		printf( '<tr><th scope="row"><label for="aichub-retention">%1$s</label></th><td><input type="number" min="1" max="365" id="aichub-retention" name="log_retention" value="%2$d" class="small-text"> %3$s</td></tr>', esc_html__( 'Keep activity for', 'buildbysuyog-ai-connections-hub' ), (int) aichub_setting( 'log_retention', 30 ), esc_html__( 'days', 'buildbysuyog-ai-connections-hub' ) );
		printf( '<tr><th scope="row"><label for="aichub-history">%1$s</label></th><td><input type="number" min="0" max="365" id="aichub-history" name="history_retention" value="%2$d" class="small-text"> %3$s <span class="description">%4$s</span></td></tr>', esc_html__( 'Keep change history for', 'buildbysuyog-ai-connections-hub' ), (int) AICHUB_History::days(), esc_html__( 'days', 'buildbysuyog-ai-connections-hub' ), esc_html__( '0 turns it off.', 'buildbysuyog-ai-connections-hub' ) );
		echo '</table>';
		submit_button();
		echo '</form>';

		echo '<div class="aichub-panel"><h2>' . esc_html__( 'Security', 'buildbysuyog-ai-connections-hub' ) . '</h2><ul class="ul-disc">';
		echo '<li>' . esc_html( AICHUB_Crypto::available() ? __( 'API keys are encrypted with AES-256.', 'buildbysuyog-ai-connections-hub' ) : __( 'API keys cannot be encrypted: the OpenSSL PHP extension is missing.', 'buildbysuyog-ai-connections-hub' ) ) . '</li>';
		echo '<li>' . esc_html( defined( 'AICHUB_ENCRYPTION_KEY' ) ? __( 'Using your own encryption key from wp-config.php.', 'buildbysuyog-ai-connections-hub' ) : __( 'The encryption key comes from your site salts. To use your own, define AICHUB_ENCRYPTION_KEY in wp-config.php before you add keys.', 'buildbysuyog-ai-connections-hub' ) ) . '</li>';
		echo '<li>' . esc_html__( 'Agent tokens are saved only as a hash. A new token you make here is kept for at most 10 minutes (encrypted when OpenSSL is available) so it can be shown to you once. A token stops working when it is paused, expired or deleted, when the administrator who made it is deleted or loses administrator rights, or when the user it acts as is deleted or gains administrative rights.', 'buildbysuyog-ai-connections-hub' ) . '</li>';
		echo '<li>' . esc_html__( 'With one-click connect, only an administrator can approve an app. The app gets a token that works for one hour, for the MCP endpoint only, and renews it by itself. It is signed out after 60 days without use, when you sign it out or delete its connection, or when the administrator who approved it is deleted or loses administrator rights.', 'buildbysuyog-ai-connections-hub' ) . '</li>';
		echo '</ul></div>';
	}
}
