<?php
/**
 * Change history: what an item was before and after an agent changed it, and undo.
 *
 * @package AI_Connections_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * History storage. Only administrators can see it, in wp-admin. It is never sent to agents.
 */
class AICHUB_History {

	/**
	 * A post date that was never set (drafts get their date when they are published).
	 */
	const NO_DATE = '0000-00-00 00:00:00';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'aichub_changes';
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
			connection_id bigint(20) unsigned NOT NULL DEFAULT 0,
			connection_name varchar(191) NOT NULL DEFAULT '',
			action varchar(10) NOT NULL DEFAULT '',
			resource varchar(64) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			title varchar(191) NOT NULL DEFAULT '',
			fields text NULL,
			before_data longtext NULL,
			after_data longtext NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			undone_at datetime NULL DEFAULT NULL,
			undone_by bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY created_at (created_at)
			) {$charset};"
		);
	}

	/**
	 * Days changes are kept. 0 means they are not kept at all.
	 *
	 * @return int
	 */
	public static function days() {
		return max( 0, (int) aichub_setting( 'history_retention', 90 ) );
	}

	/* ------------------------------------------------------------ Recording */

	/**
	 * The stored values of an item that an agent could change, or null when it does not exist.
	 *
	 * @param string $key Resource key.
	 * @param int    $id  Item id.
	 * @return array|null Field => value.
	 */
	public static function snapshot( $key, $id ) {
		$res = AICHUB_Resources::get_resource( $key );
		if ( ! $id ) {
			return null;
		}
		switch ( $res['handler'] ) {
			case 'post':
				$post = get_post( $id );
				if ( ! $post || $post->post_type !== $res['post_type'] ) {
					return null;
				}
				$out = array(
					'title'          => $post->post_title,
					'content'        => $post->post_content,
					'excerpt'        => $post->post_excerpt,
					'status'         => $post->post_status,
					'slug'           => $post->post_name,
					'date'           => self::NO_DATE === $post->post_date_gmt ? '' : $post->post_date,
					'parent'         => (int) $post->post_parent,
					'featured_media' => (int) get_post_meta( $id, '_thumbnail_id', true ),
				);
				foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
					$ids = wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'ids' ) );
					if ( ! is_wp_error( $ids ) ) {
						$ids = array_map( 'intval', $ids );
						sort( $ids );
						$out[ 'terms:' . $taxonomy ] = $ids;
					}
				}
				return $out;

			case 'meta':
				if ( ! get_post( $id ) ) {
					return null;
				}
				$out = array();
				foreach ( $res['fields'] as $field => $meta_key ) {
					$out[ $field ] = metadata_exists( 'post', $id, $meta_key ) ? get_post_meta( $id, $meta_key, true ) : null;
				}
				return $out;

			case 'acf':
				if ( ! get_post( $id ) ) {
					return null;
				}
				$out    = array();
				$fields = get_field_objects( $id, false );
				foreach ( is_array( $fields ) ? $fields : array() as $name => $field ) {
					$out[ $name ] = $field['value'];
				}
				return $out;

			case 'term':
				$term = get_term( $id, $res['taxonomy'] );
				if ( ! $term || is_wp_error( $term ) ) {
					return null;
				}
				return array(
					'name'        => $term->name,
					'slug'        => $term->slug,
					'description' => $term->description,
					'parent'      => (int) $term->parent,
				);

			case 'comment':
				$comment = get_comment( $id );
				if ( ! $comment ) {
					return null;
				}
				return array(
					'content' => $comment->comment_content,
					'status'  => (string) $comment->comment_approved,
				);
		}
		return null;
	}

	/**
	 * Save the fields a request changed. Nothing is saved when nothing changed.
	 *
	 * @param array      $conn   Connection.
	 * @param string     $action create|update.
	 * @param string     $key    Resource key.
	 * @param int        $id     Item id.
	 * @param array|null $before Snapshot from before the request, null for a new item.
	 */
	public static function record( $conn, $action, $key, $id, $before ) {
		global $wpdb;
		$after = self::snapshot( $key, $id );
		if ( null === $after ) {
			return;
		}
		$old = array();
		$new = array();
		foreach ( $after as $field => $value ) {
			$was = null !== $before && array_key_exists( $field, $before ) ? $before[ $field ] : null;
			if ( null === $before ? ! empty( $value ) : ! self::same( $was, $value ) ) {
				$old[ $field ] = $was;
				$new[ $field ] = $value;
			}
		}
		if ( ! $new ) {
			return;
		}
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			self::table(),
			array(
				'connection_id'   => (int) $conn['id'],
				'connection_name' => $conn['name'],
				'action'          => $action,
				'resource'        => substr( $key, 0, 64 ),
				'object_id'       => (int) $id,
				'title'           => self::item_title( $key, $id ),
				'fields'          => implode( ',', array_keys( $new ) ),
				'before_data'     => null === $before ? null : wp_json_encode( $old ),
				'after_data'      => wp_json_encode( $new ),
				'created_at'      => current_time( 'mysql', true ),
			)
		);
		if ( ! $ok ) {
			// The change itself was made, so say in the activity log that its history is missing.
			AICHUB_Log::add( $conn['id'], '', $action, $key, $id, 500, 'change history could not be saved' );
		}
	}

	/**
	 * Whether two stored values are the same.
	 *
	 * @param mixed $a Value.
	 * @param mixed $b Value.
	 * @return bool
	 */
	private static function same( $a, $b ) {
		return wp_json_encode( $a ) === wp_json_encode( $b );
	}

	/**
	 * A short name for an item.
	 *
	 * @param string $key Resource key.
	 * @param int    $id  Item id.
	 * @return string
	 */
	private static function item_title( $key, $id ) {
		$res = AICHUB_Resources::get_resource( $key );
		if ( 'term' === $res['handler'] ) {
			$title = (string) get_term_field( 'name', $id, $res['taxonomy'], 'raw' );
		} elseif ( 'comment' === $res['handler'] ) {
			$comment = get_comment( $id );
			$title   = $comment ? wp_trim_words( wp_strip_all_tags( $comment->comment_content ), 10 ) : '';
		} else {
			$title = (string) get_post_field( 'post_title', $id, 'raw' );
		}
		return mb_substr( wp_strip_all_tags( $title ), 0, 190 );
	}

	/* ------------------------------------------------------------ Reading */

	/**
	 * Newest changes, without their contents.
	 *
	 * @param int $page     Page, from 1.
	 * @param int $per_page Rows.
	 * @return array
	 */
	public static function recent( $page = 1, $per_page = 50 ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, connection_name, action, resource, object_id, title, fields, created_at, undone_at FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', self::table(), $per_page, ( max( 1, $page ) - 1 ) * $per_page ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * How many changes are kept.
	 *
	 * @return int
	 */
	public static function count() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * One change with its contents.
	 *
	 * @param int $id Change id.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( ! $row ) {
			return null;
		}
		foreach ( array( 'before', 'after' ) as $side ) {
			$data         = json_decode( (string) $row[ $side . '_data' ], true );
			$row[ $side ] = is_array( $data ) ? $data : array();
			unset( $row[ $side . '_data' ] );
		}
		return $row;
	}

	/**
	 * A stored value as text for the comparison.
	 *
	 * @param array  $change Change.
	 * @param string $field  Field.
	 * @param mixed  $value  Value.
	 * @return string
	 */
	public static function text( $change, $field, $value ) {
		if ( null === $value || '' === $value || array() === $value ) {
			return '';
		}
		$handler = AICHUB_Resources::get_resource( $change['resource'] )['handler'];
		if ( 0 === strpos( $field, 'terms:' ) ) {
			$names = array();
			foreach ( (array) $value as $term_id ) {
				$term    = get_term( (int) $term_id );
				$names[] = $term && ! is_wp_error( $term ) ? $term->name : '#' . (int) $term_id;
			}
			return implode( "\n", $names );
		}
		if ( 'post' === $handler && in_array( $field, array( 'parent', 'featured_media' ), true ) ) {
			$title = $value ? (string) get_post_field( 'post_title', (int) $value, 'raw' ) : '';
			return $value ? trim( '#' . (int) $value . ' ' . $title ) : '';
		}
		if ( 'comment' === $handler && 'status' === $field ) {
			$labels = array(
				'0' => __( 'waiting for approval', 'buildbysuyog-ai-connections-hub' ),
				'1' => __( 'approved', 'buildbysuyog-ai-connections-hub' ),
			);
			return isset( $labels[ $value ] ) ? $labels[ $value ] : (string) $value;
		}
		return is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * Whether the changed item is a post of any type.
	 *
	 * @param array $change Change.
	 * @return bool
	 */
	public static function is_post( $change ) {
		return in_array( AICHUB_Resources::get_resource( $change['resource'] )['handler'], array( 'post', 'meta', 'acf' ), true );
	}

	/* ------------------------------------------------------------ Undo */

	/**
	 * Why a change cannot be undone right now, or '' when it can.
	 *
	 * @param array $change Change with contents.
	 * @return string created|undone|missing|changed or ''.
	 */
	public static function undo_blocked( $change ) {
		if ( 'update' !== $change['action'] ) {
			return 'created';
		}
		if ( ! empty( $change['undone_at'] ) ) {
			return 'undone';
		}
		$now = self::snapshot( $change['resource'], (int) $change['object_id'] );
		if ( null === $now || ( isset( $now['status'] ) && 'trash' === $now['status'] ) ) {
			return 'missing';
		}
		foreach ( $change['after'] as $field => $value ) {
			// Never overwrite something that was edited after the agent's change.
			if ( ! self::same( array_key_exists( $field, $now ) ? $now[ $field ] : null, $value ) ) {
				return 'changed';
			}
		}
		return '';
	}

	/**
	 * Put back the fields a change touched. Called from the admin screen only, as the
	 * administrator who clicked Undo.
	 *
	 * @param array $change Change with contents.
	 * @return true|WP_Error
	 */
	public static function undo( $change ) {
		global $wpdb;
		$blocked = self::undo_blocked( $change );
		if ( '' !== $blocked ) {
			return new WP_Error( 'aichub_undo_' . $blocked, $blocked );
		}
		$res    = AICHUB_Resources::get_resource( $change['resource'] );
		$id     = (int) $change['object_id'];
		$old    = $change['before'];
		$denied = new WP_Error( 'aichub_undo_denied', 'denied' );
		$result = true;

		switch ( $res['handler'] ) {
			case 'post':
				if ( ! current_user_can( 'edit_post', $id ) ) {
					return $denied;
				}
				$result = self::undo_post( $id, $old );
				break;

			case 'meta':
				if ( ! current_user_can( 'edit_post', $id ) ) {
					return $denied;
				}
				foreach ( $old as $field => $value ) {
					if ( ! isset( $res['fields'][ $field ] ) ) {
						continue;
					}
					if ( null === $value ) {
						delete_post_meta( $id, $res['fields'][ $field ] );
					} else {
						update_post_meta( $id, $res['fields'][ $field ], wp_slash( $value ) );
					}
				}
				break;

			case 'acf':
				if ( ! current_user_can( 'edit_post', $id ) ) {
					return $denied;
				}
				$fields = get_field_objects( $id, false );
				foreach ( $old as $field => $value ) {
					if ( isset( $fields[ $field ] ) ) {
						update_field( $fields[ $field ]['key'], $value, $id );
					}
				}
				break;

			case 'term':
				if ( ! current_user_can( 'edit_term', $id ) ) {
					return $denied;
				}
				$result = wp_update_term( $id, $res['taxonomy'], wp_slash( $old ) );
				break;

			case 'comment':
				if ( ! current_user_can( 'edit_comment', $id ) ) {
					return $denied;
				}
				$args = array( 'comment_ID' => $id );
				if ( isset( $old['content'] ) ) {
					$args['comment_content'] = $old['content'];
				}
				if ( isset( $old['status'] ) ) {
					$args['comment_approved'] = $old['status'];
				}
				$result = wp_update_comment( wp_slash( $args ), true );
				break;
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			self::table(),
			array(
				'undone_at' => current_time( 'mysql', true ),
				'undone_by' => get_current_user_id(),
			),
			array( 'id' => (int) $change['id'] )
		);
		return true;
	}

	/**
	 * Put back fields of a post.
	 *
	 * @param int   $id  Post id.
	 * @param array $old Field => value.
	 * @return true|WP_Error
	 */
	private static function undo_post( $id, $old ) {
		$map     = array(
			'title'   => 'post_title',
			'content' => 'post_content',
			'excerpt' => 'post_excerpt',
			'status'  => 'post_status',
			'slug'    => 'post_name',
			'parent'  => 'post_parent',
		);
		$postarr = array();
		foreach ( $map as $field => $column ) {
			if ( array_key_exists( $field, $old ) ) {
				$postarr[ $column ] = $old[ $field ];
			}
		}
		if ( array_key_exists( 'date', $old ) ) {
			$postarr['edit_date']     = true;
			$postarr['post_date']     = '' === $old['date'] ? current_time( 'mysql' ) : $old['date'];
			$postarr['post_date_gmt'] = '' === $old['date'] ? self::NO_DATE : get_gmt_from_date( $old['date'] );
		}
		if ( $postarr ) {
			$postarr['ID'] = $id;
			$result        = wp_update_post( wp_slash( $postarr ), true );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		if ( array_key_exists( 'featured_media', $old ) ) {
			if ( $old['featured_media'] ) {
				set_post_thumbnail( $id, (int) $old['featured_media'] );
			} else {
				delete_post_thumbnail( $id );
			}
		}
		foreach ( $old as $field => $value ) {
			if ( 0 !== strpos( $field, 'terms:' ) ) {
				continue;
			}
			$taxonomy = substr( $field, 6 );
			$ids      = array();
			foreach ( (array) $value as $term_id ) {
				if ( term_exists( (int) $term_id, $taxonomy ) ) {
					$ids[] = (int) $term_id;
				}
			}
			wp_set_object_terms( $id, $ids, $taxonomy );
		}
		return true;
	}

	/* ------------------------------------------------------------ Cleaning up */

	/**
	 * Delete changes older than the retention setting.
	 */
	public static function cleanup() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at <= %s', self::table(), gmdate( 'Y-m-d H:i:s', time() - self::days() * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Delete everything.
	 */
	public static function clear() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	}
}
