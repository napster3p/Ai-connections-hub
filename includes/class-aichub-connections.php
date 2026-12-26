<?php
/**
 * AI agents and tools that connect to the site (inbound), each with its own token and access.
 *
 * @package AI_Connections_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Connection storage, tokens and permission checks.
 */
class AICHUB_Connections {

	const TOKEN_PREFIX = 'aich_';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'aichub_connections';
	}

	/**
	 * Create or update the table.
	 */
	public static function create_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table   = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(191) NOT NULL DEFAULT '',
			tool varchar(50) NOT NULL DEFAULT 'custom',
			token_hash char(64) NOT NULL DEFAULT '',
			token_hint varchar(12) NOT NULL DEFAULT '',
			permissions longtext NULL,
			draft_only tinyint(1) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
			agent_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			auth varchar(10) NOT NULL DEFAULT 'token',
			client_hash char(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			last_used_at datetime NULL DEFAULT NULL,
			expires_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash)
			) {$charset};"
		);
	}

	/**
	 * AI tools people connect, for labels and setup help.
	 *
	 * @return array
	 */
	public static function tools() {
		return array(
			'claude'  => array(
				'name' => 'Claude',
				'how'  => 'mcp',
			),
			'chatgpt' => array(
				'name' => 'ChatGPT',
				'how'  => 'openapi',
			),
			'gemini'  => array(
				'name' => 'Gemini',
				'how'  => 'rest',
			),
			'copilot' => array(
				'name' => 'Microsoft Copilot',
				'how'  => 'openapi',
			),
			'cursor'  => array(
				'name' => 'Cursor / VS Code',
				'how'  => 'mcp',
			),
			'n8n'     => array(
				'name' => 'n8n',
				'how'  => 'rest',
			),
			'zapier'  => array(
				'name' => 'Zapier',
				'how'  => 'rest',
			),
			'make'    => array(
				'name' => 'Make',
				'how'  => 'rest',
			),
			'custom'  => array(
				'name' => __( 'Other / custom agent', 'buildbysuyog-ai-connections-hub' ),
				'how'  => 'rest',
			),
		);
	}

	/**
	 * Hash a token for storage and lookup.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	public static function hash( $token ) {
		return hash( 'sha256', $token );
	}

	/**
	 * Create a connection. Returns the plain token, shown once.
	 *
	 * @param string $name        Name.
	 * @param string $tool        Tool slug.
	 * @param array  $permissions Resource key => level.
	 * @param int    $owner       Administrator who made the connection. The token only works while this user is an administrator.
	 * @param int    $agent_user  Non-administrator user the agent acts as.
	 * @param string $expires     Y-m-d or ''.
	 * @param string $client_hash For one-click connect: hash that identifies the app. Such a connection has no usable token of its own.
	 * @param bool   $draft_only  Whether the agent may only work on drafts and never change what is live.
	 * @return array array( 'id' => int, 'token' => string ) or empty on failure.
	 */
	public static function create( $name, $tool, $permissions, $owner, $agent_user, $expires = '', $client_hash = '', $draft_only = true ) {
		if ( ! self::is_eligible_agent_user( $agent_user ) ) {
			return array();
		}
		global $wpdb;
		$token = self::TOKEN_PREFIX . wp_generate_password( 40, false, false );
		$ok    = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			self::table(),
			array(
				'name'          => $name,
				'tool'          => $tool,
				'token_hash'    => self::hash( $token ),
				'token_hint'    => substr( $token, -4 ),
				'permissions'   => wp_json_encode( self::clean_permissions( $permissions ) ),
				'draft_only'    => $draft_only ? 1 : 0,
				'status'        => 'active',
				'owner_id'      => (int) $owner,
				'agent_user_id' => (int) $agent_user,
				'auth'          => $client_hash ? 'oauth' : 'token',
				'client_hash'   => $client_hash,
				'created_at'    => current_time( 'mysql', true ),
				'expires_at'    => $expires ? gmdate( 'Y-m-d 23:59:59', strtotime( $expires ) ) : null,
			)
		);
		if ( ! $ok ) {
			return array();
		}
		return array(
			'id'    => (int) $wpdb->insert_id,
			'token' => $token,
		);
	}

	/**
	 * Update name, tool, permissions, draft-only mode, status, expiry.
	 *
	 * @param int   $id   Connection id.
	 * @param array $data Fields.
	 */
	public static function update( $id, $data ) {
		global $wpdb;
		$row = array();
		if ( isset( $data['name'] ) ) {
			$row['name'] = $data['name'];
		}
		if ( isset( $data['tool'] ) ) {
			$row['tool'] = $data['tool'];
		}
		if ( isset( $data['permissions'] ) ) {
			$row['permissions'] = wp_json_encode( self::clean_permissions( $data['permissions'] ) );
		}
		if ( isset( $data['draft_only'] ) ) {
			$row['draft_only'] = $data['draft_only'] ? 1 : 0;
		}
		if ( isset( $data['owner_id'] ) && user_can( (int) $data['owner_id'], 'manage_options' ) ) {
			$row['owner_id'] = (int) $data['owner_id'];
		}
		if ( isset( $data['agent_user_id'] ) && self::is_eligible_agent_user( $data['agent_user_id'] ) ) {
			$row['agent_user_id'] = (int) $data['agent_user_id'];
		}
		if ( isset( $data['status'] ) ) {
			$row['status'] = 'paused' === $data['status'] ? 'paused' : 'active';
		}
		if ( array_key_exists( 'expires', $data ) ) {
			$row['expires_at'] = $data['expires'] ? gmdate( 'Y-m-d 23:59:59', strtotime( $data['expires'] ) ) : null;
		}
		if ( $row ) {
			$wpdb->update( self::table(), $row, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			wp_cache_delete( 'conn_' . (int) $id, 'aichub' );
		}
	}

	/**
	 * Replace the token. Returns the new plain token.
	 *
	 * @param int $id Connection id.
	 * @return string
	 */
	public static function regenerate( $id ) {
		global $wpdb;
		$token = self::TOKEN_PREFIX . wp_generate_password( 40, false, false );
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			self::table(),
			array(
				'token_hash' => self::hash( $token ),
				'token_hint' => substr( $token, -4 ),
			),
			array( 'id' => (int) $id )
		);
		return $token;
	}

	/**
	 * Delete a connection.
	 *
	 * @param int $id Connection id.
	 */
	public static function delete( $id ) {
		global $wpdb;
		AICHUB_OAuth::revoke_connection( $id );
		$wpdb->delete( self::table(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * All connections.
	 *
	 * @return array
	 */
	public static function all() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC', self::table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return array_map( array( __CLASS__, 'hydrate' ), (array) $rows );
	}

	/**
	 * One connection.
	 *
	 * @param int $id Id.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * The newest one-click connection an app already has.
	 *
	 * @param string $client_hash Hash that identifies the app.
	 * @return array|null
	 */
	public static function find_by_client( $client_hash ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE auth = 'oauth' AND client_hash = %s ORDER BY id DESC LIMIT 1", self::table(), $client_hash ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * The connection a token belongs to, whatever its state. Null when the token is unknown.
	 *
	 * @param string $token Plain token.
	 * @return array|null
	 */
	public static function find_by_token( $token ) {
		global $wpdb;
		if ( ! is_string( $token ) || 0 !== strpos( $token, self::TOKEN_PREFIX ) || strlen( $token ) > 100 ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE token_hash = %s AND auth = 'token'", self::table(), self::hash( $token ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * Why a connection cannot be used right now, or '' when it can.
	 *
	 * @param array $conn Connection.
	 * @return string paused|expired|creator_not_admin|no_agent_user or ''.
	 */
	public static function inactive_reason( $conn ) {
		if ( 'active' !== $conn['status'] ) {
			return 'paused';
		}
		if ( ! empty( $conn['expires_at'] ) && strtotime( $conn['expires_at'] . ' UTC' ) < time() ) {
			return 'expired';
		}
		if ( ! self::creator_is_admin( $conn ) ) {
			return 'creator_not_admin';
		}
		if ( ! self::is_eligible_agent_user( (int) $conn['agent_user_id'] ) ) {
			return 'no_agent_user';
		}
		return '';
	}

	/**
	 * Whether the administrator who made (or last took over) a connection still exists
	 * and still has administrator rights on this site. When not, the token stops working
	 * until another administrator takes the connection over in wp-admin.
	 *
	 * @param array $conn Connection.
	 * @return bool
	 */
	public static function creator_is_admin( $conn ) {
		$owner = empty( $conn['owner_id'] ) ? false : get_userdata( (int) $conn['owner_id'] );
		return $owner && $owner->exists() && user_can( $owner, 'manage_options' );
	}

	/**
	 * Find a usable connection for a token. Null when the token is unknown, paused or
	 * expired, its creator is no longer an administrator, or it has no valid user to act as.
	 *
	 * @param string $token Plain token.
	 * @return array|null
	 */
	public static function authenticate( $token ) {
		$conn = self::find_by_token( $token );
		return ( $conn && '' === self::inactive_reason( $conn ) ) ? $conn : null;
	}

	/**
	 * Note that a connection was used (at most once a minute).
	 *
	 * @param array $conn Connection.
	 */
	public static function touch( $conn ) {
		global $wpdb;
		if ( ! empty( $conn['last_used_at'] ) && strtotime( $conn['last_used_at'] . ' UTC' ) > time() - MINUTE_IN_SECONDS ) {
			return;
		}
		$wpdb->update( self::table(), array( 'last_used_at' => current_time( 'mysql', true ) ), array( 'id' => (int) $conn['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Decode permissions.
	 *
	 * @param array $row DB row.
	 * @return array
	 */
	private static function hydrate( $row ) {
		$perms                = json_decode( (string) $row['permissions'], true );
		$row['permissions']   = is_array( $perms ) ? $perms : array();
		$row['id']            = (int) $row['id'];
		$row['owner_id']      = (int) $row['owner_id'];
		$row['agent_user_id'] = isset( $row['agent_user_id'] ) ? (int) $row['agent_user_id'] : 0;
		$row['draft_only']    = ! empty( $row['draft_only'] );
		return $row;
	}

	/**
	 * Whether a user may be the WordPress user an agent acts as.
	 *
	 * Agents never act as an administrator. The user must exist, must not be a
	 * super admin, and must hold none of the administrative capabilities in
	 * AICHUB_REST::admin_caps() (so Administrators, and roles such as Shop
	 * Manager that can manage users or settings, are refused). Editors, Authors
	 * and Contributors qualify.
	 *
	 * @param int|WP_User $user User or id.
	 * @return bool
	 */
	public static function is_eligible_agent_user( $user ) {
		$user = $user instanceof WP_User ? $user : get_userdata( (int) $user );
		if ( ! $user || ! $user->exists() || is_super_admin( $user->ID ) ) {
			return false;
		}
		foreach ( AICHUB_REST::admin_caps() as $cap ) {
			if ( user_can( $user, $cap ) ) {
				return false;
			}
		}
		return user_can( $user, 'edit_posts' );
	}

	/**
	 * Users an agent may act as.
	 *
	 * @return WP_User[]
	 */
	public static function eligible_agent_users() {
		$users = get_users(
			array(
				'role__in' => array( 'editor', 'author', 'contributor' ),
				'orderby'  => 'display_name',
				'number'   => 200,
			)
		);
		/**
		 * Filter the users offered as the user an agent acts as. Ineligible users are removed anyway.
		 *
		 * @param WP_User[] $users Users.
		 */
		$users = (array) apply_filters( 'aichub_agent_user_candidates', $users );
		return array_values( array_filter( $users, array( __CLASS__, 'is_eligible_agent_user' ) ) );
	}

	/**
	 * Make a new Editor user for a connection to act as. Called from the admin screen only.
	 *
	 * @param string $name Connection name, used for the display name.
	 * @param string $role editor|author.
	 * @return int|WP_Error User id.
	 */
	public static function create_agent_user( $name, $role = 'editor' ) {
		if ( ! current_user_can( 'create_users' ) ) {
			return new WP_Error( 'aichub_cannot_create_user', __( 'You are not allowed to create users.', 'buildbysuyog-ai-connections-hub' ) );
		}
		$role  = in_array( $role, array( 'editor', 'author' ), true ) ? $role : 'editor';
		$base  = 'ai-agent-' . sanitize_title( $name );
		$base  = substr( $base, 0, 50 );
		$login = $base;
		$n     = 2;
		while ( username_exists( $login ) ) {
			$login = $base . '-' . $n;
			++$n;
		}
		return wp_insert_user(
			array(
				'user_login'   => $login,
				'user_pass'    => wp_generate_password( 32, true, true ),
				/* translators: %s: connection name. */
				'display_name' => sprintf( __( '%s (AI agent)', 'buildbysuyog-ai-connections-hub' ), $name ),
				'role'         => $role,
			)
		);
	}

	/**
	 * Keep only known resources and levels within each resource's maximum.
	 *
	 * @param array $permissions Resource key => level (int or name).
	 * @return array
	 */
	public static function clean_permissions( $permissions ) {
		$out       = array();
		$resources = AICHUB_Resources::all();
		foreach ( (array) $permissions as $key => $level ) {
			$key   = sanitize_key( $key );
			$level = is_numeric( $level ) ? (int) $level : AICHUB_Resources::level_from_name( (string) $level );
			if ( $level <= 0 ) {
				continue;
			}
			// Keep levels for resources that are missing right now (plugin off) so they come back.
			$max         = isset( $resources[ $key ] ) ? $resources[ $key ]['max'] : AICHUB_Resources::WRITE;
			$out[ $key ] = min( $level, $max, AICHUB_Resources::WRITE );
		}
		return $out;
	}

	/**
	 * Level a connection has for a resource on this site right now. In draft-only mode
	 * categories and tags are at most Read: they have no drafts, so any change is live.
	 *
	 * @param array  $conn Connection.
	 * @param string $key  Resource key.
	 * @return int
	 */
	public static function level( $conn, $key ) {
		$resources = AICHUB_Resources::all();
		if ( ! isset( $resources[ $key ], $conn['permissions'][ $key ] ) ) {
			return AICHUB_Resources::NONE;
		}
		$max = (int) $resources[ $key ]['max'];
		if ( ! empty( $conn['draft_only'] ) && 'term' === $resources[ $key ]['handler'] ) {
			$max = min( $max, AICHUB_Resources::READ );
		}
		return min( (int) $conn['permissions'][ $key ], $max );
	}

	/**
	 * Resources this connection can use, with its level for each.
	 *
	 * @param array $conn Connection.
	 * @return array
	 */
	public static function granted( $conn ) {
		$out = array();
		foreach ( AICHUB_Resources::all() as $key => $res ) {
			$level = self::level( $conn, $key );
			if ( $level > 0 ) {
				$out[ $key ] = array(
					'label'  => $res['label'],
					'group'  => $res['group'],
					'access' => AICHUB_Resources::level_name( $level ),
				);
			}
		}
		return $out;
	}
}
