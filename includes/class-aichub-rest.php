<?php
/**
 * REST API that AI connections use, plus the shared gate both REST and MCP go through.
 *
 * @package AI_Connections_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST routes under /wp-json/buildbysuyog-ai-connections-hub/v1/.
 */
class AICHUB_REST {

	const NS = 'buildbysuyog-ai-connections-hub/v1';

	/**
	 * What draft-only mode means, for the agent.
	 */
	const DRAFT_ONLY_HELP = 'Draft-only mode is on: you can create drafts and edit items that are draft or pending. You cannot publish, schedule, or change anything that is already live. Comments you add wait for approval. To suggest a change to a live item, create a new draft and tell the site owner.';

	/**
	 * Authenticated connections, keyed by the request object they belong to. Kept here,
	 * never in request parameters, so a caller can never supply or change them.
	 *
	 * @var array
	 */
	private static $authenticated = array();

	/**
	 * Results of authenticate(). WordPress runs permission callbacks again to build the
	 * Allow header, which must not count as more requests. Each entry holds its request
	 * object, so that the object's id cannot be given to another request.
	 *
	 * @var array
	 */
	private static $checked = array();

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Read the token from the request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	public static function token_from( $request ) {
		$header = (string) $request->get_header( 'authorization' );
		if ( '' === $header && isset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
			$header = sanitize_text_field( wp_unslash( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) );
		}
		if ( preg_match( '/^Bearer\s+(\S+)$/i', trim( $header ), $m ) ) {
			return $m[1];
		}
		return trim( (string) $request->get_header( 'x_aichub_token' ) );
	}

	/**
	 * Authenticate a request, once. Returns the connection or a WP_Error.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $channel rest|mcp.
	 * @return array|WP_Error
	 */
	public static function authenticate( $request, $channel = 'rest' ) {
		$key = spl_object_id( $request ) . '|' . $channel . '|' . self::token_from( $request );
		if ( ! isset( self::$checked[ $key ] ) ) {
			self::$checked[ $key ] = array( $request, self::check_token( $request, $channel ) );
		}
		return self::$checked[ $key ][1];
	}

	/**
	 * Check the token, the state of its connection and the rate limit.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $channel rest|mcp.
	 * @return array|WP_Error
	 */
	private static function check_token( $request, $channel ) {
		$setting = 'mcp' === $channel ? 'mcp_enabled' : 'api_enabled';
		if ( ! aichub_setting( $setting, 1 ) ) {
			return new WP_Error( 'aichub_disabled', __( 'This endpoint is turned off in AI Connections Hub settings.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 503 ) );
		}
		$token = self::token_from( $request );
		// Tokens from one-click connect are issued for the MCP endpoint only.
		$is_oauth = 'mcp' === $channel && AICHUB_OAuth::is_access_token( $token );
		$conn     = $is_oauth ? AICHUB_OAuth::find_connection( $token ) : AICHUB_Connections::find_by_token( $token );
		if ( ! $conn ) {
			return new WP_Error( 'aichub_unauthorized', __( 'Missing or unknown connection token.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 401 ) );
		}
		// Paused, expired, made by someone who is no longer an administrator, or no valid user to act as.
		$reason = AICHUB_Connections::inactive_reason( $conn );
		if ( '' !== $reason ) {
			// Signing in again would not help here, and a 401 tells an app to do that, so one-click apps get a 403.
			$status = $is_oauth ? 403 : 401;
			AICHUB_Log::add( $conn['id'], $channel, 'refused', '', 0, $status, $reason );
			return new WP_Error( 'aichub_unauthorized', __( 'This connection is not active. The site owner can check it under AI Connections › Agent access.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => $status ) );
		}
		$limit = (int) aichub_setting( 'rate_limit', 120 );
		if ( $limit > 0 ) {
			$bucket = 'aichub_rl_' . $conn['id'] . '_' . gmdate( 'YmdHi' );
			$count  = (int) get_transient( $bucket );
			if ( $count >= $limit ) {
				AICHUB_Log::add( $conn['id'], $channel, 'limited', '', 0, 429, '' );
				return new WP_Error( 'aichub_rate_limited', __( 'Too many requests. Try again in a minute.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 429 ) );
			}
			set_transient( $bucket, $count + 1, 2 * MINUTE_IN_SECONDS );
		}
		AICHUB_Connections::touch( $conn );
		return $conn;
	}

	/**
	 * The single gate: checks the level, runs the handler, logs the result.
	 *
	 * @param array  $conn     Connection.
	 * @param string $channel  rest|mcp.
	 * @param string $action   list|get|create|update.
	 * @param string $resource_key Resource key.
	 * @param int    $id       Item id.
	 * @param array  $params   Query params or body fields.
	 * @return array|WP_Error
	 */
	public static function run( $conn, $channel, $action, $resource_key, $id, $params ) {
		$resource  = $resource_key;
		$resource  = sanitize_key( $resource );
		$resources = AICHUB_Resources::all();
		if ( ! isset( $resources[ $resource ] ) ) {
			AICHUB_Log::add( $conn['id'], $channel, $action, $resource, $id, 404, 'unknown resource' );
			return new WP_Error( 'aichub_bad_resource', __( 'Unknown resource. Call the resources list to see what this connection can use.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 404 ) );
		}
		$need  = in_array( $action, array( 'create', 'update' ), true ) ? AICHUB_Resources::WRITE : AICHUB_Resources::VIEW;
		$level = AICHUB_Connections::level( $conn, $resource );
		if ( $level < $need ) {
			AICHUB_Log::add( $conn['id'], $channel, 'denied', $resource, $id, 403, $action );
			return new WP_Error(
				'aichub_forbidden',
				sprintf(
					/* translators: 1: action, 2: resource key, 3: granted access level. */
					__( 'This connection cannot %1$s %2$s. Its access is: %3$s.', 'buildbysuyog-ai-connections-hub' ),
					$action,
					$resource,
					AICHUB_Resources::level_name( $level )
				),
				array( 'status' => 403 )
			);
		}

		// Taxonomies this connection may add new terms to while writing posts.
		AICHUB_Resources::$term_create_taxonomies = array();
		foreach ( $resources as $key => $res ) {
			if ( 'term' === $res['handler'] && AICHUB_Connections::level( $conn, $key ) >= AICHUB_Resources::WRITE ) {
				AICHUB_Resources::$term_create_taxonomies[] = $res['taxonomy'];
			}
		}

		// In draft-only mode every write below refuses to publish or to touch live content.
		AICHUB_Resources::$draft_only = ! empty( $conn['draft_only'] );

		// Act as the connection's own non-administrator user (an Editor, Author or
		// Contributor the site owner chose). Never as an administrator: the
		// connection does not authenticate if that user has any administrative
		// capability. As a second safeguard, administrative and delete
		// capabilities are also removed for the length of the request.
		$agent_user = (int) $conn['agent_user_id'];
		if ( ! AICHUB_Connections::is_eligible_agent_user( $agent_user ) ) {
			AICHUB_Resources::$term_create_taxonomies = array();
			AICHUB_Resources::$draft_only             = false;
			return new WP_Error( 'aichub_unauthorized', __( 'This connection has no valid non-administrator user to act as.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 401 ) );
		}
		$previous_user = get_current_user_id();
		$keep_history  = AICHUB_Resources::WRITE === $need && AICHUB_History::days() > 0;
		$before        = $keep_history && 'update' === $action ? AICHUB_History::snapshot( $resource, $id ) : null;
		wp_set_current_user( $agent_user );
		add_filter( 'user_has_cap', array( __CLASS__, 'strip_admin_caps' ), PHP_INT_MAX, 4 );
		switch ( $action ) {
			case 'list':
				$result = AICHUB_Resources::list_items( $resource, $level, $params );
				break;
			case 'get':
				$result = AICHUB_Resources::get_item( $resource, $level, $id );
				break;
			case 'create':
				$result = AICHUB_Resources::create_item( $resource, $params, $agent_user );
				break;
			case 'update':
				$result = AICHUB_Resources::update_item( $resource, $id, $params, $agent_user );
				break;
			default:
				$result = new WP_Error( 'aichub_bad_action', __( 'Unknown action.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 400 ) );
		}
		remove_filter( 'user_has_cap', array( __CLASS__, 'strip_admin_caps' ), PHP_INT_MAX );
		wp_set_current_user( $previous_user );
		AICHUB_Resources::$term_create_taxonomies = array();
		AICHUB_Resources::$draft_only             = false;

		// Compare with what is stored now, also after an error, in case part of it was saved.
		if ( $keep_history ) {
			$changed_id = 'create' === $action ? ( is_array( $result ) && isset( $result['id'] ) ? (int) $result['id'] : 0 ) : $id;
			if ( $changed_id && ( 'create' === $action || null !== $before ) ) {
				AICHUB_History::record( $conn, $action, $resource, $changed_id, $before );
			}
		}

		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			AICHUB_Log::add( $conn['id'], $channel, $action, $resource, $id, isset( $data['status'] ) ? $data['status'] : 400, $result->get_error_message() );
			return $result;
		}
		$object_id = $id ? $id : ( isset( $result['id'] ) ? (int) $result['id'] : 0 );
		AICHUB_Log::add( $conn['id'], $channel, $action, $resource, $object_id, 'create' === $action ? 201 : 200, '' );

		/**
		 * Fires after an AI connection read or changed something.
		 *
		 * @param array  $conn     Connection.
		 * @param string $action   list|get|create|update.
		 * @param string $resource Resource key.
		 * @param array  $result   Result.
		 */
		do_action( 'aichub_after_request', $conn, $action, $resource, $result );
		return $result;
	}

	/**
	 * Administrative capabilities. A user who has any of them can never be the user an
	 * agent acts as, and they are also removed while an agent request runs.
	 *
	 * @return array
	 */
	public static function admin_caps() {
		$caps = array(
			'manage_options',
			'activate_plugins',
			'install_plugins',
			'update_plugins',
			'delete_plugins',
			'edit_plugins',
			'upload_plugins',
			'resume_plugins',
			'install_themes',
			'switch_themes',
			'edit_themes',
			'update_themes',
			'delete_themes',
			'upload_themes',
			'resume_themes',
			'edit_theme_options',
			'customize',
			'update_core',
			'edit_files',
			'unfiltered_upload',
			'create_users',
			'add_users',
			'edit_users',
			'delete_users',
			'remove_users',
			'promote_users',
			'list_users',
			'import',
			'export',
			'manage_privacy_options',
			'export_others_personal_data',
			'erase_others_personal_data',
			'manage_network',
			'manage_network_options',
			'manage_network_plugins',
			'manage_network_themes',
			'manage_network_users',
			'manage_sites',
			'create_sites',
			'delete_sites',
			'delete_site',
			'setup_network',
			'upgrade_network',
			'manage_woocommerce',
		);

		$caps[] = 'edit_shop_orders';
		$caps[] = 'list_users';

		/**
		 * Add more capabilities that agents must never have. Items can be added, not removed.
		 *
		 * @param array $caps Capability names.
		 */
		$extra = (array) apply_filters( 'aichub_admin_caps', array() );
		return array_values( array_unique( array_merge( $caps, array_map( 'strval', $extra ) ) ) );
	}

	/**
	 * While an agent request runs, remove administrative capabilities and all delete capabilities.
	 *
	 * @param array $allcaps All capabilities of the user.
	 * @return array
	 */
	public static function strip_admin_caps( $allcaps ) {
		foreach ( self::admin_caps() as $cap ) {
			$allcaps[ $cap ] = false;
		}
		// Editors have this on single sites; agent content is always filtered for unsafe HTML.
		$allcaps['unfiltered_html'] = false;
		foreach ( array_keys( $allcaps ) as $cap ) {
			if ( 0 === strpos( (string) $cap, 'delete_' ) ) {
				$allcaps[ $cap ] = false;
			}
		}
		return $allcaps;
	}

	/**
	 * Register routes.
	 */
	public static function routes() {
		$auth = array( __CLASS__, 'permission' );

		register_rest_route(
			self::NS,
			'/me',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'me' ),
				'permission_callback' => $auth,
			)
		);
		register_rest_route(
			self::NS,
			'/resources',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'me' ),
				'permission_callback' => $auth,
			)
		);
		register_rest_route(
			self::NS,
			'/resources/(?P<resource>[a-z0-9_\-]+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'list_items' ),
					'permission_callback' => array( __CLASS__, 'permission_read' ),
					'args'                => array(
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 20,
						),
						'search'   => array( 'type' => 'string' ),
						'status'   => array( 'type' => 'string' ),
						'post_id'  => array( 'type' => 'integer' ),
					),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'create_item' ),
					'permission_callback' => array( __CLASS__, 'permission_write' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/resources/(?P<resource>[a-z0-9_\-]+)/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'get_item' ),
					'permission_callback' => array( __CLASS__, 'permission_read' ),
				),
				array(
					'methods'             => 'POST, PUT, PATCH',
					'callback'            => array( __CLASS__, 'update_item' ),
					'permission_callback' => array( __CLASS__, 'permission_write' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/openapi',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'openapi' ),
				'permission_callback' => array( __CLASS__, 'openapi_permission' ),
			)
		);
	}

	/**
	 * Permission callback: authenticate and keep the connection on the request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function permission( $request ) {
		$conn = self::authenticate( $request, 'rest' );
		if ( is_wp_error( $conn ) ) {
			return $conn;
		}
		self::remember( $request, $conn );
		return true;
	}

	/**
	 * Keep the authenticated connection for this request, server-side only.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param array           $conn    Connection that authenticated it.
	 */
	public static function remember( $request, $conn ) {
		self::$authenticated[ spl_object_id( $request ) ] = $conn;
	}

	/**
	 * The connection that authenticated this request, or null. Never read from request input.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|null
	 */
	public static function authenticated( $request ) {
		$key = spl_object_id( $request );
		return isset( self::$authenticated[ $key ] ) ? self::$authenticated[ $key ] : null;
	}

	/**
	 * Permission callback for reading a resource: a valid token whose connection has at
	 * least View access to the resource in the URL.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function permission_read( $request ) {
		return self::permission_level( $request, AICHUB_Resources::VIEW );
	}

	/**
	 * Permission callback for creating or updating: a valid token whose connection has
	 * Write access to the resource in the URL. The capabilities of the WordPress user the
	 * connection acts as are checked again for the item itself.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function permission_write( $request ) {
		return self::permission_level( $request, AICHUB_Resources::WRITE );
	}

	/**
	 * Authenticate and require an access level for the resource in the URL.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param int             $need    Level needed.
	 * @return true|WP_Error
	 */
	private static function permission_level( $request, $need ) {
		$ok = self::permission( $request );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$conn     = self::conn( $request );
		$resource = sanitize_key( (string) $request['resource'] );
		if ( AICHUB_Connections::level( $conn, $resource ) < $need ) {
			// Log real attempts only, not WordPress checking which other methods are allowed.
			$reading = in_array( $request->get_method(), array( 'GET', 'HEAD' ), true );
			if ( ( AICHUB_Resources::WRITE !== $need ) === $reading ) {
				AICHUB_Log::add( $conn['id'], 'rest', 'denied', $resource, (int) $request['id'], 403, $reading ? 'read' : 'write' );
			}
			return new WP_Error( 'aichub_forbidden', __( 'This connection does not have that access to this resource.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * OpenAPI schema can be public (it lists no site data) or need a token.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function openapi_permission( $request ) {
		if ( '' !== self::token_from( $request ) ) {
			return self::permission( $request );
		}
		if ( aichub_setting( 'openapi_public', 1 ) && aichub_setting( 'api_enabled', 1 ) ) {
			return true;
		}
		return self::permission( $request );
	}

	/**
	 * Connection from request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	private static function conn( $request ) {
		return self::authenticated( $request );
	}

	/**
	 * Wrap a result.
	 *
	 * @param array|WP_Error $result Result.
	 * @param int            $status Status on success.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function respond( $result, $status = 200 ) {
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, $status );
	}

	/**
	 * GET /me and /resources.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function me( $request ) {
		$conn = self::conn( $request );
		AICHUB_Log::add( $conn['id'], 'rest', 'discover', '', 0, 200, '' );
		return new WP_REST_Response( self::describe( $conn ), 200 );
	}

	/**
	 * What a connection is and can do. Shared with MCP.
	 *
	 * @param array $conn Connection.
	 * @return array
	 */
	public static function describe( $conn ) {
		return array(
			'connection' => $conn['name'],
			'site'       => get_bloginfo( 'name' ),
			'site_url'   => home_url( '/' ),
			'levels'     => array(
				'view'  => 'List items with title, status, dates and link.',
				'read'  => 'View, plus the full content of each item.',
				'write' => 'Read, plus create and update. Nothing can be deleted.',
			),
			'draft_only' => $conn['draft_only'],
			'publishing' => $conn['draft_only'] ? self::DRAFT_ONLY_HELP : 'Allowed where the access level is write and the user this connection acts as may publish.',
			'resources'  => AICHUB_Connections::granted( $conn ),
		);
	}

	/**
	 * GET /resources/{resource}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function list_items( $request ) {
		$params = array(
			'page'     => $request['page'],
			'per_page' => $request['per_page'],
			'search'   => $request['search'],
			'status'   => $request['status'],
			'post_id'  => $request['post_id'],
		);
		$result = self::run( self::conn( $request ), 'rest', 'list', $request['resource'], 0, $params );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = new WP_REST_Response( $result['items'], 200 );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( $result['total'] / max( 1, (int) $request['per_page'] ) ) ) );
		return $response;
	}

	/**
	 * GET /resources/{resource}/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_item( $request ) {
		return self::respond( self::run( self::conn( $request ), 'rest', 'get', $request['resource'], (int) $request['id'], array() ) );
	}

	/**
	 * POST /resources/{resource}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_item( $request ) {
		$body = $request->get_json_params();
		$body = is_array( $body ) ? $body : $request->get_body_params();
		return self::respond( self::run( self::conn( $request ), 'rest', 'create', $request['resource'], 0, (array) $body ), 201 );
	}

	/**
	 * POST|PUT|PATCH /resources/{resource}/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_item( $request ) {
		$body = $request->get_json_params();
		$body = is_array( $body ) ? $body : $request->get_body_params();
		return self::respond( self::run( self::conn( $request ), 'rest', 'update', $request['resource'], (int) $request['id'], (array) $body ) );
	}

	/**
	 * GET /openapi: an OpenAPI 3.1 description, for ChatGPT GPT Actions and similar tools.
	 *
	 * @param WP_REST_Request|null $request Request.
	 * @return WP_REST_Response
	 */
	public static function openapi( $request = null ) {
		// Without a token the schema stays generic, so it does not reveal which plugins are installed.
		$conn   = $request ? self::authenticated( $request ) : null;
		$schema = array( 'type' => 'string' );
		if ( is_array( $conn ) ) {
			$schema['enum'] = array_keys( AICHUB_Connections::granted( $conn ) );
		}
		$res_arg = array(
			'name'        => 'resource',
			'in'          => 'path',
			'required'    => true,
			'description' => 'Resource key. Call getAccess to see which ones this connection can use.',
			'schema'      => $schema,
		);
		$id_arg  = array(
			'name'     => 'id',
			'in'       => 'path',
			'required' => true,
			'schema'   => array( 'type' => 'integer' ),
		);
		$obj     = array(
			'type'                 => 'object',
			'additionalProperties' => true,
		);
		$ok      = array(
			'description' => 'OK',
			'content'     => array( 'application/json' => array( 'schema' => $obj ) ),
		);
		$body    = array(
			'required' => true,
			'content'  => array(
				'application/json' => array(
					'schema' => array(
						'type'                 => 'object',
						'description'          => 'Fields to set. Posts: title, content, excerpt, status, slug, date, parent, featured_media, terms {taxonomy: [names]}. Terms: name, slug, description, parent. Comments: content, status, post_id, parent. SEO: seo_title, seo_description, focus_keyword. ACF: fields {name: value}.',
						'additionalProperties' => true,
					),
				),
			),
		);

		$spec = array(
			'openapi'    => '3.1.0',
			'info'       => array(
				'title'       => get_bloginfo( 'name' ) . ' (AI Connections Hub)',
				'version'     => AICHUB_VERSION,
				'description' => 'Access to this WordPress site, limited to what the site owner granted this connection.' . ( is_array( $conn ) && $conn['draft_only'] ? ' ' . self::DRAFT_ONLY_HELP : '' ),
			),
			'servers'    => array( array( 'url' => rest_url( self::NS ) ) ),
			'components' => array(
				'securitySchemes' => array(
					'bearer' => array(
						'type'   => 'http',
						'scheme' => 'bearer',
					),
				),
			),
			'security'   => array( array( 'bearer' => array() ) ),
			'paths'      => array(
				'/resources'                 => array(
					'get' => array(
						'operationId' => 'getAccess',
						'summary'     => 'What this connection can access, with view/read/write level per resource',
						'responses'   => array( '200' => $ok ),
					),
				),
				'/resources/{resource}'      => array(
					'get'  => array(
						'operationId' => 'listItems',
						'summary'     => 'List items in a resource',
						'parameters'  => array(
							$res_arg,
							array(
								'name'   => 'search',
								'in'     => 'query',
								'schema' => array( 'type' => 'string' ),
							),
							array(
								'name'   => 'page',
								'in'     => 'query',
								'schema' => array( 'type' => 'integer' ),
							),
							array(
								'name'   => 'per_page',
								'in'     => 'query',
								'schema' => array( 'type' => 'integer' ),
							),
							array(
								'name'   => 'status',
								'in'     => 'query',
								'schema' => array( 'type' => 'string' ),
							),
						),
						'responses'   => array(
							'200' => array(
								'description' => 'OK',
								'content'     => array(
									'application/json' => array(
										'schema' => array(
											'type'  => 'array',
											'items' => $obj,
										),
									),
								),
							),
						),
					),
					'post' => array(
						'operationId' => 'createItem',
						'summary'     => 'Create an item (needs write access). Posts are created as drafts unless status is given.',
						'parameters'  => array( $res_arg ),
						'requestBody' => $body,
						'responses'   => array( '201' => $ok ),
					),
				),
				'/resources/{resource}/{id}' => array(
					'get'   => array(
						'operationId' => 'getItem',
						'summary'     => 'Get one item',
						'parameters'  => array( $res_arg, $id_arg ),
						'responses'   => array( '200' => $ok ),
					),
					'patch' => array(
						'operationId' => 'updateItem',
						'summary'     => 'Update an item (needs write access)',
						'parameters'  => array( $res_arg, $id_arg ),
						'requestBody' => $body,
						'responses'   => array( '200' => $ok ),
					),
				),
			),
		);
		return new WP_REST_Response( $spec, 200 );
	}
}
