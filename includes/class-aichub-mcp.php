<?php
/**
 * Model Context Protocol (MCP) endpoint, so agents such as Claude and Cursor can connect directly.
 *
 * @package AI_Connections_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stateless MCP server over Streamable HTTP (JSON responses).
 * Endpoint: POST /wp-json/buildbysuyog-ai-connections-hub/v1/mcp with "Authorization: Bearer <token>".
 */
class AICHUB_MCP {

	const VERSIONS = array( '2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05' );

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Register the route.
	 */
	public static function routes() {
		register_rest_route(
			AICHUB_REST::NS,
			'/mcp',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'handle' ),
					'permission_callback' => array( __CLASS__, 'permission' ),
				),
				array(
					'methods'             => 'GET, DELETE',
					'callback'            => array( __CLASS__, 'not_allowed' ),
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	/**
	 * Authenticate.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function permission( $request ) {
		$conn = AICHUB_REST::authenticate( $request, 'mcp' );
		if ( is_wp_error( $conn ) ) {
			return $conn;
		}
		AICHUB_REST::remember( $request, $conn );
		return true;
	}

	/**
	 * This server does not stream; GET and DELETE are not used.
	 *
	 * @return WP_REST_Response
	 */
	public static function not_allowed() {
		$response = new WP_REST_Response( null, 405 );
		$response->header( 'Allow', 'POST' );
		return $response;
	}

	/**
	 * Handle one JSON-RPC message.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle( $request ) {
		$conn = AICHUB_REST::authenticated( $request );
		if ( ! is_array( $conn ) ) {
			return new WP_REST_Response( self::error( null, -32001, 'Unauthorized' ), 401 );
		}
		$message = json_decode( $request->get_body(), true );

		if ( ! is_array( $message ) || ! isset( $message['jsonrpc'], $message['method'] ) ) {
			return new WP_REST_Response( self::error( null, -32600, 'Invalid request' ), 400 );
		}
		if ( ! array_key_exists( 'id', $message ) ) {
			return new WP_REST_Response( null, 202 ); // A notification: nothing to answer.
		}

		$id     = $message['id'];
		$params = isset( $message['params'] ) && is_array( $message['params'] ) ? $message['params'] : array();

		switch ( $message['method'] ) {
			case 'initialize':
				$asked   = isset( $params['protocolVersion'] ) ? (string) $params['protocolVersion'] : '';
				$version = in_array( $asked, self::VERSIONS, true ) ? $asked : self::VERSIONS[1];
				$result  = array(
					'protocolVersion' => $version,
					'capabilities'    => array( 'tools' => array( 'listChanged' => false ) ),
					'serverInfo'      => array(
						'name'    => 'buildbysuyog-ai-connections-hub',
						'title'   => get_bloginfo( 'name' ),
						'version' => AICHUB_VERSION,
					),
					'instructions'    => 'This is the WordPress site "' . get_bloginfo( 'name' ) . '". Call get_access first to see which resources you may use and at what level (view, read or write). Nothing can be deleted. ' . ( $conn['draft_only'] ? AICHUB_REST::DRAFT_ONLY_HELP : 'New posts are saved as drafts unless you set a status.' ),
				);
				break;
			case 'ping':
				$result = new stdClass();
				break;
			case 'tools/list':
				$result = array( 'tools' => self::tools( $conn ) );
				break;
			case 'tools/call':
				$result = self::call( $conn, $params );
				break;
			default:
				return new WP_REST_Response( self::error( $id, -32601, 'Method not found' ), 200 );
		}

		return new WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => $result,
			),
			200
		);
	}

	/**
	 * JSON-RPC error.
	 *
	 * @param mixed  $id      Request id.
	 * @param int    $code    Code.
	 * @param string $message Message.
	 * @return array
	 */
	private static function error( $id, $code, $message ) {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => array(
				'code'    => $code,
				'message' => $message,
			),
		);
	}

	/**
	 * Tools offered to this connection.
	 *
	 * @param array $conn Connection.
	 * @return array
	 */
	private static function tools( $conn ) {
		$granted  = AICHUB_Connections::granted( $conn );
		$all_keys = array_keys( $granted );
		$write_ok = array();
		foreach ( $granted as $key => $g ) {
			if ( 'write' === $g['access'] ) {
				$write_ok[] = $key;
			}
		}
		$resource = function ( $keys ) {
			return array(
				'type'        => 'string',
				'description' => 'Resource key',
				'enum'        => $keys ? $keys : array( 'none' ),
			);
		};

		$tools = array(
			array(
				'name'        => 'get_access',
				'title'       => 'What can I access?',
				'description' => 'Lists the resources on this site this connection can use, with the access level for each (view, read or write).',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => new stdClass(),
				),
				'annotations' => array( 'readOnlyHint' => true ),
			),
			array(
				'name'        => 'list_items',
				'title'       => 'List items',
				'description' => 'Lists items in a resource, newest changes first. With view access you get titles, status, dates and links; with read access you also get full content.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'resource' => $resource( $all_keys ),
						'search'   => array( 'type' => 'string' ),
						'status'   => array(
							'type'        => 'string',
							'description' => 'Optional status filter, for example publish or draft.',
						),
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
						),
					),
					'required'   => array( 'resource' ),
				),
				'annotations' => array( 'readOnlyHint' => true ),
			),
			array(
				'name'        => 'get_item',
				'title'       => 'Get one item',
				'description' => 'Gets one item by id.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'resource' => $resource( $all_keys ),
						'id'       => array( 'type' => 'integer' ),
					),
					'required'   => array( 'resource', 'id' ),
				),
				'annotations' => array( 'readOnlyHint' => true ),
			),
		);

		if ( $write_ok ) {
			$draft   = $conn['draft_only'];
			$fields  = array(
				'type'                 => 'object',
				'description'          => 'Fields to set. Posts and pages: title, content, excerpt, status (' . ( $draft ? 'draft or pending' : 'draft, pending, publish, private, future' ) . '), slug, date, parent, featured_media, terms {taxonomy: [names]}. Terms: name, slug, description, parent. Comments: content, status (' . ( $draft ? 'hold' : 'approved or hold' ) . '), post_id, parent. SEO resources: seo_title, seo_description, focus_keyword. ACF: fields {field_name: value}.',
				'additionalProperties' => true,
			);
			$tools[] = array(
				'name'        => 'create_item',
				'title'       => 'Create an item',
				'description' => 'Creates an item in a resource you have write access to. ' . ( $draft ? AICHUB_REST::DRAFT_ONLY_HELP : 'Posts are drafts unless you set status.' ),
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'resource' => $resource( $write_ok ),
						'fields'   => $fields,
					),
					'required'   => array( 'resource', 'fields' ),
				),
				'annotations' => array(
					'readOnlyHint'    => false,
					'destructiveHint' => false,
				),
			);
			$tools[] = array(
				'name'        => 'update_item',
				'title'       => 'Update an item',
				'description' => 'Updates an item in a resource you have write access to. Only the fields you send change.' . ( $draft ? ' ' . AICHUB_REST::DRAFT_ONLY_HELP : '' ),
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'resource' => $resource( $write_ok ),
						'id'       => array( 'type' => 'integer' ),
						'fields'   => $fields,
					),
					'required'   => array( 'resource', 'id', 'fields' ),
				),
				'annotations' => array(
					'readOnlyHint'    => false,
					'destructiveHint' => false,
					'idempotentHint'  => true,
				),
			);
		}
		return $tools;
	}

	/**
	 * Run a tool.
	 *
	 * @param array $conn   Connection.
	 * @param array $params Params with name and arguments.
	 * @return array
	 */
	private static function call( $conn, $params ) {
		$name = isset( $params['name'] ) ? (string) $params['name'] : '';
		$args = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();
		$res  = isset( $args['resource'] ) ? (string) $args['resource'] : '';
		$id   = isset( $args['id'] ) ? (int) $args['id'] : 0;

		switch ( $name ) {
			case 'get_access':
				AICHUB_Log::add( $conn['id'], 'mcp', 'discover', '', 0, 200, '' );
				$result = AICHUB_REST::describe( $conn );
				break;
			case 'list_items':
				$result = AICHUB_REST::run( $conn, 'mcp', 'list', $res, 0, $args );
				break;
			case 'get_item':
				$result = AICHUB_REST::run( $conn, 'mcp', 'get', $res, $id, array() );
				break;
			case 'create_item':
				$result = AICHUB_REST::run( $conn, 'mcp', 'create', $res, 0, isset( $args['fields'] ) && is_array( $args['fields'] ) ? $args['fields'] : array() );
				break;
			case 'update_item':
				$result = AICHUB_REST::run( $conn, 'mcp', 'update', $res, $id, isset( $args['fields'] ) && is_array( $args['fields'] ) ? $args['fields'] : array() );
				break;
			default:
				$result = new WP_Error( 'aichub_unknown_tool', 'Unknown tool: ' . $name );
		}

		if ( is_wp_error( $result ) ) {
			return array(
				'content' => array(
					array(
						'type' => 'text',
						'text' => $result->get_error_message(),
					),
				),
				'isError' => true,
			);
		}
		return array(
			'content'           => array(
				array(
					'type' => 'text',
					'text' => wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
				),
			),
			'structuredContent' => self::as_object( $result ),
			'isError'           => false,
		);
	}

	/**
	 * Make structuredContent an object, as MCP requires.
	 *
	 * @param array $result Result.
	 * @return array
	 */
	private static function as_object( $result ) {
		if ( empty( $result ) ) {
			return new stdClass();
		}
		if ( is_array( $result ) && array_keys( $result ) === range( 0, count( $result ) - 1 ) ) {
			return array( 'items' => $result );
		}
		return $result;
	}
}
