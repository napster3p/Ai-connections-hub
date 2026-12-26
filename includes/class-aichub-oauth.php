<?php
/**
 * One-click connect: OAuth 2.1 sign-in for MCP clients such as Claude and ChatGPT.
 *
 * The app sends the site owner to a screen in wp-admin. An administrator signs in, chooses
 * the access there and approves. The app then gets its own short-lived tokens for the MCP
 * endpoint only, so nobody has to copy a token.
 *
 * @package AI_Connections_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Authorization server and token storage.
 */
class AICHUB_OAuth {

	const ACCESS_PREFIX  = 'aicho_';
	const REFRESH_PREFIX = 'aichr_';
	const CLIENT_PREFIX  = 'dcr.';
	const SCOPE          = 'site_access';

	const CODE_LIFETIME    = 300;
	const ACCESS_LIFETIME  = 3600;
	const REFRESH_LIFETIME = 5184000; // 60 days, restarted each time the app refreshes.

	// A refresh token works once. Apps sometimes send the same one twice at the same moment, so
	// a repeat within this many seconds is not treated as theft.
	const REFRESH_LEEWAY = 30;

	const PARAMS = array( 'response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource' );

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'parse_request', array( __CLASS__, 'well_known' ), 0 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'challenge' ), 10, 3 );
		add_action( 'aichub_daily_cleanup', array( __CLASS__, 'cleanup' ) );
	}

	/* ------------------------------------------------------------ Storage */

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'aichub_oauth_tokens';
	}

	/**
	 * Create or update the table. Codes and tokens are stored only as hashes.
	 */
	public static function create_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table   = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			type varchar(10) NOT NULL DEFAULT '',
			token_hash char(64) NOT NULL DEFAULT '',
			family char(32) NOT NULL DEFAULT '',
			connection_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			client_hash char(64) NOT NULL DEFAULT '',
			resource varchar(500) NOT NULL DEFAULT '',
			redirect_uri varchar(500) NOT NULL DEFAULT '',
			code_challenge varchar(64) NOT NULL DEFAULT '',
			used_at datetime NULL DEFAULT NULL,
			expires_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY family (family),
			KEY connection_id (connection_id),
			KEY expires_at (expires_at)
			) {$charset};"
		);
	}

	/**
	 * Save a new code or token and return its plain value.
	 *
	 * @param string $type   code|access|refresh.
	 * @param int    $life   Lifetime in seconds.
	 * @param array  $grant  family, connection_id, user_id, client_hash, resource and, for codes, redirect_uri and code_challenge.
	 * @return string Plain value, or '' when it could not be saved.
	 */
	private static function store( $type, $life, $grant ) {
		global $wpdb;
		$prefix = array(
			'code'    => '',
			'access'  => self::ACCESS_PREFIX,
			'refresh' => self::REFRESH_PREFIX,
		);
		$plain  = $prefix[ $type ] . wp_generate_password( 48, false, false );
		$row    = array(
			'type'          => $type,
			'token_hash'    => hash( 'sha256', $plain ),
			'family'        => $grant['family'],
			'connection_id' => (int) $grant['connection_id'],
			'user_id'       => (int) $grant['user_id'],
			'client_hash'   => $grant['client_hash'],
			'resource'      => $grant['resource'],
			'expires_at'    => gmdate( 'Y-m-d H:i:s', time() + $life ),
		);
		if ( 'code' === $type ) {
			$row['redirect_uri']   = $grant['redirect_uri'];
			$row['code_challenge'] = $grant['code_challenge'];
		}
		$ok = $wpdb->insert( self::table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return $ok ? $plain : '';
	}

	/**
	 * Find an unexpired code or token.
	 *
	 * @param string $type  code|access|refresh.
	 * @param string $plain Plain value.
	 * @return array|null
	 */
	private static function find( $type, $plain ) {
		global $wpdb;
		if ( ! is_string( $plain ) || '' === $plain || strlen( $plain ) > 100 ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token_hash = %s AND type = %s AND expires_at > %s', self::table(), hash( 'sha256', $plain ), $type, gmdate( 'Y-m-d H:i:s' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $row ? $row : null;
	}

	/**
	 * Mark a code or refresh token as used. Only one request can ever succeed.
	 *
	 * @param int $id Row id.
	 * @return bool
	 */
	private static function consume( $id ) {
		global $wpdb;
		return 1 === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET used_at = %s WHERE id = %d AND used_at IS NULL', self::table(), gmdate( 'Y-m-d H:i:s' ), (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * End one sign-in: delete its code and every token made from it.
	 *
	 * @param string $family Sign-in id.
	 */
	private static function revoke_family( $family ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'family' => $family ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * End every sign-in of a connection.
	 *
	 * @param int $connection_id Connection.
	 */
	public static function revoke_connection( $connection_id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'connection_id' => (int) $connection_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * How many apps are signed in to a connection.
	 *
	 * @param int $connection_id Connection.
	 * @return int
	 */
	public static function count_sign_ins( $connection_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT family) FROM %i WHERE connection_id = %d AND type = 'refresh' AND used_at IS NULL AND expires_at > %s", self::table(), (int) $connection_id, gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Daily: delete expired codes and tokens.
	 */
	public static function cleanup() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires_at < %s', self::table(), gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/* ------------------------------------------------------------ Addresses and discovery */

	/**
	 * Address of the MCP endpoint, which is also the resource every token is issued for.
	 *
	 * @return string
	 */
	public static function mcp_url() {
		return rest_url( AICHUB_REST::NS . '/mcp' );
	}

	/**
	 * This authorization server's identifier. It is specific to this plugin, so it does not
	 * clash with another plugin that offers its own sign-in on the same site.
	 *
	 * @return string
	 */
	public static function issuer() {
		return untrailingslashit( rest_url( AICHUB_REST::NS ) );
	}

	/**
	 * Why one-click connect cannot be used on this site, or '' when it can.
	 *
	 * @return string off|permalinks|https or ''.
	 */
	public static function unavailable_reason() {
		if ( ! aichub_setting( 'mcp_enabled', 1 ) || ! aichub_setting( 'oauth_enabled', 1 ) ) {
			return 'off';
		}
		if ( ! get_option( 'permalink_structure' ) ) {
			return 'permalinks';
		}
		$url = wp_parse_url( self::mcp_url() );
		if ( 'https' !== $url['scheme'] && ! self::is_loopback( $url['host'] ) ) {
			return 'https';
		}
		return '';
	}

	/**
	 * Whether a host is the user's own computer.
	 *
	 * @param string $host Host.
	 * @return bool
	 */
	private static function is_loopback( $host ) {
		return in_array( strtolower( $host ), array( 'localhost', '127.0.0.1', '[::1]' ), true );
	}

	/**
	 * RFC 9728 metadata of the MCP endpoint.
	 *
	 * @return array
	 */
	private static function resource_metadata() {
		return array(
			'resource'                 => self::mcp_url(),
			'authorization_servers'    => array( self::issuer() ),
			'scopes_supported'         => array( self::SCOPE ),
			'bearer_methods_supported' => array( 'header' ),
			'resource_name'            => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
	}

	/**
	 * RFC 8414 metadata of this authorization server.
	 *
	 * @return array
	 */
	private static function server_metadata() {
		$issuer = self::issuer();
		return array(
			'issuer'                                     => $issuer,
			'authorization_endpoint'                     => $issuer . '/oauth/authorize',
			'token_endpoint'                             => $issuer . '/oauth/token',
			'registration_endpoint'                      => $issuer . '/oauth/register',
			'revocation_endpoint'                        => $issuer . '/oauth/revoke',
			'scopes_supported'                           => array( self::SCOPE ),
			'response_types_supported'                   => array( 'code' ),
			'response_modes_supported'                   => array( 'query' ),
			'grant_types_supported'                      => array( 'authorization_code', 'refresh_token' ),
			'code_challenge_methods_supported'           => array( 'S256' ),
			'token_endpoint_auth_methods_supported'      => array( 'none' ),
			'revocation_endpoint_auth_methods_supported' => array( 'none' ),
			'client_id_metadata_document_supported'      => true,
			'authorization_response_iss_parameter_supported' => true,
		);
	}

	/**
	 * The same metadata in OpenID Connect discovery form. MCP clients look here when a server
	 * does not pass /.well-known/ addresses on to WordPress. The last three fields are required
	 * by that format; this server never issues ID tokens, so its key set is empty.
	 *
	 * @return array
	 */
	private static function openid_metadata() {
		return array_merge(
			self::server_metadata(),
			array(
				'jwks_uri'                              => self::issuer() . '/oauth/jwks',
				'subject_types_supported'               => array( 'public' ),
				'id_token_signing_alg_values_supported' => array( 'RS256' ),
			)
		);
	}

	/**
	 * Answer the /.well-known/ addresses that belong to this plugin's endpoint, and no others.
	 */
	public static function well_known() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		if ( 0 !== strpos( $path, '/.well-known/' ) || '' !== self::unavailable_reason() ) {
			return;
		}
		$issuer = (string) wp_parse_url( self::issuer(), PHP_URL_PATH );
		$mcp    = (string) wp_parse_url( self::mcp_url(), PHP_URL_PATH );
		if ( '/.well-known/oauth-protected-resource' . $mcp === $path ) {
			$data = self::resource_metadata();
		} elseif ( '/.well-known/oauth-authorization-server' . $issuer === $path ) {
			$data = self::server_metadata();
		} elseif ( '/.well-known/openid-configuration' . $issuer === $path ) {
			$data = self::openid_metadata();
		} else {
			return;
		}
		header( 'Access-Control-Allow-Origin: *' );
		wp_send_json( $data, 200, JSON_UNESCAPED_SLASHES );
	}

	/**
	 * Tell MCP clients that get a 401 where to sign in.
	 *
	 * @param WP_REST_Response $response Response.
	 * @param WP_REST_Server   $server   Server.
	 * @param WP_REST_Request  $request  Request.
	 * @return WP_REST_Response
	 */
	public static function challenge( $response, $server, $request ) {
		if ( '/' . AICHUB_REST::NS . '/mcp' !== $request->get_route() || 401 !== $response->get_status() || '' !== self::unavailable_reason() ) {
			return $response;
		}
		$header = 'Bearer resource_metadata="' . self::issuer() . '/oauth/resource", scope="' . self::SCOPE . '"';
		if ( '' !== AICHUB_REST::token_from( $request ) ) {
			$header .= ', error="invalid_token"';
		}
		$response->header( 'WWW-Authenticate', $header );
		return $response;
	}

	/* ------------------------------------------------------------ Routes */

	/**
	 * Register routes. They are public because apps call them before they have access. None of
	 * them returns site content, and access is only ever granted on the wp-admin screen.
	 */
	public static function routes() {
		$routes = array(
			'/oauth/resource'                          => array( 'GET', 'route_resource' ),
			'/\.well-known/oauth-authorization-server' => array( 'GET', 'route_server' ),
			'/\.well-known/openid-configuration'       => array( 'GET', 'route_openid' ),
			'/oauth/jwks'                              => array( 'GET', 'route_jwks' ),
			'/oauth/authorize'                         => array( 'GET', 'route_authorize' ),
			'/oauth/register'                          => array( 'POST', 'route_register' ),
			'/oauth/token'                             => array( 'POST', 'route_token' ),
			'/oauth/revoke'                            => array( 'POST', 'route_revoke' ),
		);
		foreach ( $routes as $path => $route ) {
			register_rest_route(
				AICHUB_REST::NS,
				$path,
				array(
					'methods'             => $route[0],
					'callback'            => array( __CLASS__, $route[1] ),
					'permission_callback' => array( __CLASS__, 'available' ),
				)
			);
		}
	}

	/**
	 * Permission callback for the public sign-in routes: they exist only while one-click connect is on.
	 *
	 * @return true|WP_Error
	 */
	public static function available() {
		if ( '' === self::unavailable_reason() ) {
			return true;
		}
		return new WP_Error( 'aichub_oauth_off', __( 'One-click connect is not available on this site.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 404 ) );
	}

	/**
	 * GET /oauth/resource.
	 *
	 * @return WP_REST_Response
	 */
	public static function route_resource() {
		return new WP_REST_Response( self::resource_metadata(), 200 );
	}

	/**
	 * GET /.well-known/oauth-authorization-server.
	 *
	 * @return WP_REST_Response
	 */
	public static function route_server() {
		return new WP_REST_Response( self::server_metadata(), 200 );
	}

	/**
	 * GET /.well-known/openid-configuration.
	 *
	 * @return WP_REST_Response
	 */
	public static function route_openid() {
		return new WP_REST_Response( self::openid_metadata(), 200 );
	}

	/**
	 * GET /oauth/jwks.
	 *
	 * @return WP_REST_Response
	 */
	public static function route_jwks() {
		return new WP_REST_Response( array( 'keys' => array() ), 200 );
	}

	/**
	 * GET /oauth/authorize: send the browser to the approval screen in wp-admin, by way of the
	 * login page when needed. Nothing is approved or fetched here.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function route_authorize( $request ) {
		$query = $request->get_query_params();
		$args  = array( 'page' => 'aichub-authorize' );
		foreach ( self::PARAMS as $name ) {
			if ( isset( $query[ $name ] ) && is_string( $query[ $name ] ) ) {
				$args[ $name ] = rawurlencode( $query[ $name ] );
			}
		}
		$target   = add_query_arg( $args, admin_url( 'admin.php' ) );
		$response = new WP_REST_Response( null, 302 );
		$response->header( 'Location', wp_validate_auth_cookie( '', 'logged_in' ) ? $target : wp_login_url( $target ) );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * POST /oauth/register (RFC 7591), for apps that do not publish a metadata document.
	 * Nothing is stored: the client id itself holds the app's name and return addresses,
	 * signed by this site.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function route_register( $request ) {
		$body = json_decode( $request->get_body(), true );
		$uris = is_array( $body ) && isset( $body['redirect_uris'] ) && is_array( $body['redirect_uris'] ) ? array_values( $body['redirect_uris'] ) : array();
		if ( ! $uris || count( $uris ) > 10 ) {
			return self::oauth_error( 'invalid_redirect_uri', 'Send between 1 and 10 redirect_uris.' );
		}
		foreach ( $uris as $uri ) {
			if ( ! self::is_allowed_redirect( $uri ) ) {
				return self::oauth_error( 'invalid_redirect_uri', 'Redirect URIs must use https, or http on localhost.' );
			}
		}
		$name   = self::clean_name( isset( $body['client_name'] ) ? $body['client_name'] : '' );
		$data   = wp_json_encode(
			array(
				'n' => $name,
				'r' => $uris,
			),
			JSON_UNESCAPED_SLASHES
		);
		$client = self::CLIENT_PREFIX . self::base64url( $data ) . '.' . self::sign( $data );
		if ( strlen( $client ) > 2048 ) {
			return self::oauth_error( 'invalid_client_metadata', 'The redirect_uris are too long.' );
		}
		return self::no_store(
			new WP_REST_Response(
				array(
					'client_id'                  => $client,
					'client_id_issued_at'        => time(),
					'client_name'                => $name,
					'redirect_uris'              => $uris,
					'grant_types'                => array( 'authorization_code', 'refresh_token' ),
					'response_types'             => array( 'code' ),
					'token_endpoint_auth_method' => 'none',
					'scope'                      => self::SCOPE,
				),
				201
			)
		);
	}

	/**
	 * POST /oauth/token.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function route_token( $request ) {
		// Only the request body counts: secrets must never travel in the address.
		$body   = $request->get_body_params();
		$params = array();
		foreach ( array( 'grant_type', 'client_id', 'code', 'code_verifier', 'redirect_uri', 'refresh_token', 'resource' ) as $name ) {
			$params[ $name ] = isset( $body[ $name ] ) && is_string( $body[ $name ] ) ? $body[ $name ] : '';
		}
		if ( '' === $params['client_id'] ) {
			return self::oauth_error( 'invalid_request', 'client_id is missing.' );
		}
		if ( '' !== $params['resource'] && ! self::is_our_resource( $params['resource'] ) ) {
			return self::oauth_error( 'invalid_target', 'Tokens are only issued for ' . self::mcp_url() );
		}
		if ( 'authorization_code' === $params['grant_type'] ) {
			return self::exchange_code( $params );
		}
		if ( 'refresh_token' === $params['grant_type'] ) {
			return self::exchange_refresh( $params );
		}
		return self::oauth_error( 'unsupported_grant_type', 'Use authorization_code or refresh_token.' );
	}

	/**
	 * Swap an authorization code for tokens.
	 *
	 * @param array $params Body parameters.
	 * @return WP_REST_Response
	 */
	private static function exchange_code( $params ) {
		$invalid = self::oauth_error( 'invalid_grant', 'The code is not valid. Start the connection again.' );
		$row     = self::find( 'code', $params['code'] );
		if ( ! $row || ! hash_equals( $row['client_hash'], hash( 'sha256', $params['client_id'] ) ) ) {
			return $invalid;
		}
		if ( '' !== $params['redirect_uri'] && $params['redirect_uri'] !== $row['redirect_uri'] ) {
			return $invalid;
		}
		if ( ! preg_match( '/^[A-Za-z0-9\-._~]{43,128}$/', $params['code_verifier'] )
			|| ! hash_equals( $row['code_challenge'], self::base64url( hash( 'sha256', $params['code_verifier'], true ) ) ) ) {
			return $invalid;
		}
		if ( ! self::consume( $row['id'] ) ) {
			// The same code twice means it may have leaked: end the sign-in it started.
			self::revoke_family( $row['family'] );
			AICHUB_Log::add( $row['connection_id'], 'oauth', 'refused', '', 0, 400, 'code used twice' );
			return $invalid;
		}
		$conn = AICHUB_Connections::get( $row['connection_id'] );
		if ( ! $conn || '' !== AICHUB_Connections::inactive_reason( $conn ) || ! self::approver_is_admin( $row ) ) {
			return $invalid;
		}
		AICHUB_Log::add( $conn['id'], 'oauth', 'connected', '', 0, 200, '' );
		return self::issue_tokens( $row );
	}

	/**
	 * Swap a refresh token for new tokens. Every refresh token works once.
	 *
	 * @param array $params Body parameters.
	 * @return WP_REST_Response
	 */
	private static function exchange_refresh( $params ) {
		$invalid = self::oauth_error( 'invalid_grant', 'The sign-in has ended. Connect again.' );
		$row     = self::find( 'refresh', $params['refresh_token'] );
		if ( ! $row || ! hash_equals( $row['client_hash'], hash( 'sha256', $params['client_id'] ) ) || ! self::is_our_resource( $row['resource'] ) ) {
			return $invalid;
		}
		if ( null !== $row['used_at'] && strtotime( $row['used_at'] . ' UTC' ) < time() - self::REFRESH_LEEWAY ) {
			self::revoke_family( $row['family'] );
			AICHUB_Log::add( $row['connection_id'], 'oauth', 'refused', '', 0, 400, 'refresh token used twice' );
			return $invalid;
		}
		// A paused connection keeps its sign-in, so it works again after Resume. Its tokens are
		// refused for as long as it is paused.
		$conn   = AICHUB_Connections::get( $row['connection_id'] );
		$reason = $conn ? AICHUB_Connections::inactive_reason( $conn ) : 'deleted';
		if ( ! in_array( $reason, array( '', 'paused' ), true ) || ! self::approver_is_admin( $row ) ) {
			return $invalid;
		}
		self::consume( $row['id'] );
		return self::issue_tokens( $row );
	}

	/**
	 * Issue an access token and a refresh token.
	 *
	 * @param array $grant Row the tokens come from.
	 * @return WP_REST_Response
	 */
	private static function issue_tokens( $grant ) {
		$access  = self::store( 'access', self::ACCESS_LIFETIME, $grant );
		$refresh = self::store( 'refresh', self::REFRESH_LIFETIME, $grant );
		if ( '' === $access || '' === $refresh ) {
			return self::oauth_error( 'server_error', 'The tokens could not be saved.', 500 );
		}
		return self::no_store(
			new WP_REST_Response(
				array(
					'access_token'  => $access,
					'token_type'    => 'Bearer',
					'expires_in'    => self::ACCESS_LIFETIME,
					'refresh_token' => $refresh,
					'scope'         => self::SCOPE,
				),
				200
			)
		);
	}

	/**
	 * POST /oauth/revoke (RFC 7009): an app signs itself out. The answer is the same whether
	 * or not the token existed.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function route_revoke( $request ) {
		$body   = $request->get_body_params();
		$token  = isset( $body['token'] ) && is_string( $body['token'] ) ? $body['token'] : '';
		$client = isset( $body['client_id'] ) && is_string( $body['client_id'] ) ? $body['client_id'] : '';
		$row    = self::find( 0 === strpos( $token, self::REFRESH_PREFIX ) ? 'refresh' : 'access', $token );
		if ( $row && hash_equals( $row['client_hash'], hash( 'sha256', $client ) ) ) {
			self::revoke_family( $row['family'] );
			AICHUB_Log::add( $row['connection_id'], 'oauth', 'signed_out', '', 0, 200, '' );
		}
		return self::no_store( new WP_REST_Response( new stdClass(), 200 ) );
	}

	/**
	 * OAuth error response.
	 *
	 * @param string $code        Error code.
	 * @param string $description Description for developers.
	 * @param int    $status      HTTP status.
	 * @return WP_REST_Response
	 */
	private static function oauth_error( $code, $description, $status = 400 ) {
		return self::no_store(
			new WP_REST_Response(
				array(
					'error'             => $code,
					'error_description' => $description,
				),
				$status
			)
		);
	}

	/**
	 * Responses with tokens must never be cached.
	 *
	 * @param WP_REST_Response $response Response.
	 * @return WP_REST_Response
	 */
	private static function no_store( $response ) {
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}

	/* ------------------------------------------------------------ Using a token */

	/**
	 * Whether a token looks like one of ours.
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	public static function is_access_token( $token ) {
		return 0 === strpos( $token, self::ACCESS_PREFIX );
	}

	/**
	 * The connection an access token belongs to, whatever the connection's own state.
	 * Null when the token is unknown, expired, issued for another address, or was approved by
	 * someone who is no longer an administrator.
	 *
	 * @param string $token Plain token.
	 * @return array|null
	 */
	public static function find_connection( $token ) {
		if ( '' !== self::unavailable_reason() ) {
			return null;
		}
		$row = self::find( 'access', $token );
		if ( ! $row || ! self::is_our_resource( $row['resource'] ) ) {
			return null;
		}
		if ( ! self::approver_is_admin( $row ) ) {
			AICHUB_Log::add( $row['connection_id'], 'oauth', 'refused', '', 0, 401, 'approver_not_admin' );
			return null;
		}
		return AICHUB_Connections::get( $row['connection_id'] );
	}

	/**
	 * Whether the administrator who approved a sign-in is still an administrator.
	 *
	 * @param array $row Token row.
	 * @return bool
	 */
	private static function approver_is_admin( $row ) {
		return AICHUB_Connections::creator_is_admin( array( 'owner_id' => $row['user_id'] ) );
	}

	/**
	 * Whether an address is this site's MCP endpoint.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	private static function is_our_resource( $url ) {
		$ours = untrailingslashit( self::mcp_url() );
		$url  = untrailingslashit( $url );
		// Scheme and host are case-insensitive, the path is not.
		$path = (string) wp_parse_url( $ours, PHP_URL_PATH );
		$base = substr( $ours, 0, strlen( $ours ) - strlen( $path ) );
		return strtolower( substr( $url, 0, strlen( $base ) ) ) === strtolower( $base ) && substr( $url, strlen( $base ) ) === $path;
	}

	/* ------------------------------------------------------------ The approval request */

	/**
	 * Check an authorization request. Called on the approval screen only, for a signed-in
	 * administrator. Problems are shown there and never sent on to the app's address, so a bad
	 * link cannot be used to bounce an administrator to another site.
	 *
	 * @param array $input Unslashed request input.
	 * @return array|WP_Error The parameters, plus 'client'.
	 */
	public static function check_request( $input ) {
		$reason = self::available();
		if ( is_wp_error( $reason ) ) {
			return $reason;
		}
		$params = array();
		foreach ( self::PARAMS as $name ) {
			$value = isset( $input[ $name ] ) ? $input[ $name ] : '';
			// Values go back to the app exactly as they came, so odd characters are refused, not altered.
			if ( ! is_string( $value ) || strlen( $value ) > 2048 || preg_match( '/[^\x20-\x7E]/', $value ) ) {
				return new WP_Error( 'aichub_oauth_request', __( 'The app sent a request this site cannot read. Start the connection again from the app.', 'buildbysuyog-ai-connections-hub' ) );
			}
			$params[ $name ] = $value;
		}
		$client = self::client( $params['client_id'] );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		if ( ! self::is_allowed_redirect( $params['redirect_uri'] ) || ! self::redirect_matches( $params['redirect_uri'], $client['redirect_uris'] ) ) {
			return new WP_Error( 'aichub_oauth_redirect', __( 'The app asked to send the access to an address it has not registered, so the request was stopped.', 'buildbysuyog-ai-connections-hub' ) );
		}
		if ( 'code' !== $params['response_type'] || 'S256' !== $params['code_challenge_method'] || ! preg_match( '/^[A-Za-z0-9\-_]{43}$/', $params['code_challenge'] ) ) {
			return new WP_Error( 'aichub_oauth_pkce', __( 'The app does not support the secure sign-in this site needs (OAuth 2.1 with PKCE).', 'buildbysuyog-ai-connections-hub' ) );
		}
		if ( '' !== $params['resource'] && ! self::is_our_resource( $params['resource'] ) ) {
			return new WP_Error( 'aichub_oauth_resource', __( 'The app asked for access to a different address. Check that you gave it the address shown under Agent access.', 'buildbysuyog-ai-connections-hub' ) );
		}
		$params['client'] = $client;
		return $params;
	}

	/**
	 * Make the one-time code after an administrator approved, and return where to send the browser.
	 *
	 * @param array $request       Result of check_request().
	 * @param int   $connection_id Connection.
	 * @param int   $user_id       Administrator who approved.
	 * @return string Address, or '' on failure.
	 */
	public static function approve( $request, $connection_id, $user_id ) {
		$code = self::store(
			'code',
			self::CODE_LIFETIME,
			array(
				'family'         => wp_generate_password( 32, false, false ),
				'connection_id'  => $connection_id,
				'user_id'        => $user_id,
				'client_hash'    => self::client_hash( $request ),
				'resource'       => self::mcp_url(),
				'redirect_uri'   => $request['redirect_uri'],
				'code_challenge' => $request['code_challenge'],
			)
		);
		return '' === $code ? '' : self::return_url( $request, array( 'code' => $code ) );
	}

	/**
	 * Where to send the browser after an administrator declined.
	 *
	 * @param array $request Result of check_request().
	 * @return string
	 */
	public static function deny( $request ) {
		return self::return_url( $request, array( 'error' => 'access_denied' ) );
	}

	/**
	 * The app's return address with the answer added.
	 *
	 * @param array $request Result of check_request().
	 * @param array $answer  Answer parameters.
	 * @return string
	 */
	private static function return_url( $request, $answer ) {
		if ( '' !== $request['state'] ) {
			$answer['state'] = $request['state'];
		}
		$answer['iss'] = self::issuer();
		$uri           = $request['redirect_uri'];
		return $uri . ( false === strpos( $uri, '?' ) ? '?' : '&' ) . http_build_query( $answer, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Hash that identifies an app.
	 *
	 * @param array $request Result of check_request().
	 * @return string
	 */
	public static function client_hash( $request ) {
		return hash( 'sha256', $request['client_id'] );
	}

	/* ------------------------------------------------------------ Apps */

	/**
	 * Who an app says it is.
	 *
	 * @param string $client_id Client id: the https address of its metadata document, or one made by route_register().
	 * @return array|WP_Error name, redirect_uris, host ('' when the identity is not confirmed by a website).
	 */
	private static function client( $client_id ) {
		if ( 0 === strpos( $client_id, 'https://' ) ) {
			return self::client_from_document( $client_id );
		}
		$unknown = new WP_Error( 'aichub_oauth_client', __( 'This site does not know the app. Remove the connection in the app and add it again.', 'buildbysuyog-ai-connections-hub' ) );
		$parts   = explode( '.', $client_id );
		if ( 3 !== count( $parts ) || self::CLIENT_PREFIX !== $parts[0] . '.' ) {
			return $unknown;
		}
		$data = base64_decode( strtr( $parts[1], '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Client ids made by route_register(), checked against their signature below.
		if ( false === $data || ! hash_equals( self::sign( $data ), $parts[2] ) ) {
			return $unknown;
		}
		$data = json_decode( $data, true );
		return array(
			'name'          => $data['n'],
			'redirect_uris' => $data['r'],
			'host'          => '',
		);
	}

	/**
	 * Read an app's metadata document (OAuth Client ID Metadata Document) from its website.
	 *
	 * @param string $url Address, which is also the client id.
	 * @return array|WP_Error
	 */
	private static function client_from_document( $url ) {
		$failed = new WP_Error( 'aichub_oauth_document', __( 'This site could not confirm who the app is, because the app\'s own description could not be read. Try again in a minute.', 'buildbysuyog-ai-connections-hub' ) );
		$parts  = wp_parse_url( $url );
		if ( ! $parts || empty( $parts['host'] ) || empty( $parts['path'] ) || '/' === $parts['path'] || isset( $parts['fragment'] ) || isset( $parts['user'] ) || isset( $parts['port'] ) || preg_match( '#/\.\.?(/|$)#', $parts['path'] ) ) {
			return $failed;
		}
		$cache  = 'aichub_client_' . md5( $url );
		$client = get_transient( $cache );
		if ( is_array( $client ) ) {
			return $client;
		}
		// wp_safe_remote_get() refuses addresses inside the server's own network.
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 8,
				'redirection'         => 0,
				'limit_response_size' => 20480,
				'user-agent'          => 'BuildbySuyog-AI-Connections-Hub/' . AICHUB_VERSION,
				'headers'             => array( 'Accept' => 'application/json' ),
			)
		);
		if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return $failed;
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || ! isset( $data['client_id'], $data['client_name'], $data['redirect_uris'] ) || $data['client_id'] !== $url || ! is_array( $data['redirect_uris'] ) ) {
			return $failed;
		}
		$client = array(
			'name'          => self::clean_name( $data['client_name'] ),
			'redirect_uris' => array_values( array_filter( $data['redirect_uris'], array( __CLASS__, 'is_allowed_redirect' ) ) ),
			'host'          => strtolower( $parts['host'] ),
		);
		set_transient( $cache, $client, 10 * MINUTE_IN_SECONDS );
		return $client;
	}

	/**
	 * A short, plain app name.
	 *
	 * @param mixed $name Name the app gave.
	 * @return string
	 */
	private static function clean_name( $name ) {
		$name = is_string( $name ) ? trim( mb_substr( sanitize_text_field( $name ), 0, 80 ) ) : '';
		return '' === $name ? 'MCP app' : $name;
	}

	/**
	 * Whether access may be sent to an address: https, this computer, or a known desktop app.
	 *
	 * @param mixed $uri Address.
	 * @return bool
	 */
	public static function is_allowed_redirect( $uri ) {
		if ( ! is_string( $uri ) || '' === $uri || strlen( $uri ) > 500 || false !== strpos( $uri, '#' ) || wp_sanitize_redirect( $uri ) !== $uri ) {
			return false;
		}
		/**
		 * Return addresses of desktop apps that use their own address type. Matched exactly.
		 *
		 * @param string[] $uris Addresses.
		 */
		$apps = (array) apply_filters( 'aichub_oauth_app_redirects', array( 'cursor://anysphere.cursor-mcp/oauth/callback' ) );
		if ( in_array( $uri, $apps, true ) ) {
			return true;
		}
		$parts = wp_parse_url( $uri );
		if ( ! $parts || empty( $parts['scheme'] ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}
		return 'https' === $parts['scheme'] || ( 'http' === $parts['scheme'] && self::is_loopback( $parts['host'] ) );
	}

	/**
	 * Whether an address is one the app registered. Exact, except that the port may differ for
	 * apps on this computer (RFC 8252), which pick a free port each time.
	 *
	 * @param string   $uri        Address.
	 * @param string[] $registered Registered addresses.
	 * @return bool
	 */
	private static function redirect_matches( $uri, $registered ) {
		if ( in_array( $uri, $registered, true ) ) {
			return true;
		}
		$ours = wp_parse_url( $uri );
		if ( 'http' !== $ours['scheme'] || ! self::is_loopback( $ours['host'] ) ) {
			return false;
		}
		unset( $ours['port'] );
		foreach ( $registered as $candidate ) {
			$parts = wp_parse_url( $candidate );
			unset( $parts['port'] );
			if ( $parts === $ours ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Where the access will be sent, for people to read: a website, or '' for this computer.
	 *
	 * @param string $uri Return address.
	 * @return string
	 */
	public static function redirect_host( $uri ) {
		$parts = wp_parse_url( $uri );
		if ( 'https' === $parts['scheme'] ) {
			return $parts['host'];
		}
		return 'http' === $parts['scheme'] ? '' : $parts['scheme'] . '://' . $parts['host'];
	}

	/**
	 * Sign a client id.
	 *
	 * @param string $data Data.
	 * @return string
	 */
	private static function sign( $data ) {
		return hash_hmac( 'sha256', 'aichub-oauth-client|' . $data, wp_salt( 'auth' ) );
	}

	/**
	 * Base64 for addresses, as OAuth defines it.
	 *
	 * @param string $data Data.
	 * @return string
	 */
	private static function base64url( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required by OAuth (RFC 7636).
	}
}
