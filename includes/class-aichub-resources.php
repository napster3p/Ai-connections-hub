<?php
/**
 * The things an AI connection can be given access to, and how each is read and written.
 *
 * @package AI_Connections_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resource registry and handlers.
 *
 * Access levels:
 * - View  (1): see that items exist: list them with title, status, dates, link.
 * - Read  (2): View, plus the full content of each item.
 * - Write (3): Read, plus create and update. Nothing is ever deleted through the hub.
 */
class AICHUB_Resources {

	const NONE  = 0;
	const VIEW  = 1;
	const READ  = 2;
	const WRITE = 3;

	/**
	 * The only post statuses an agent may write to, or set, in draft-only mode.
	 */
	const DRAFT_STATUSES = array( 'draft', 'pending' );

	/**
	 * Post type => plugin folder, recorded as post types are registered.
	 *
	 * @var array
	 */
	private static $post_type_owner = array();

	/**
	 * Cache of all().
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Taxonomies in which the current agent request may create new terms
	 * (those its connection has Write access to as a term resource).
	 *
	 * @var array
	 */
	public static $term_create_taxonomies = array();

	/**
	 * Whether the current agent request may only work on drafts (its connection's draft-only mode).
	 *
	 * @var bool
	 */
	public static $draft_only = false;

	/**
	 * Start recording which plugin registers which post type.
	 */
	public static function watch_registrations() {
		add_action( 'registered_post_type', array( __CLASS__, 'record_owner' ), 10, 1 );
	}

	/**
	 * Find the plugin folder that called register_post_type().
	 *
	 * @param string $post_type Post type.
	 */
	public static function record_owner( $post_type ) {
		$plugin_dir = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		$own        = wp_normalize_path( AICHUB_DIR );
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 12 ) as $frame ) {
			if ( empty( $frame['file'] ) ) {
				continue;
			}
			$file = wp_normalize_path( $frame['file'] );
			if ( 0 === strpos( $file, $plugin_dir ) && 0 !== strpos( $file, $own ) ) {
				$rest                                = substr( $file, strlen( $plugin_dir ) );
				$parts                               = explode( '/', $rest );
				self::$post_type_owner[ $post_type ] = count( $parts ) > 1 ? $parts[0] : basename( $rest, '.php' );
				return;
			}
		}
	}

	/**
	 * Level labels.
	 *
	 * @return array
	 */
	public static function level_labels() {
		return array(
			self::NONE  => __( 'No access', 'buildbysuyog-ai-connections-hub' ),
			self::VIEW  => __( 'View', 'buildbysuyog-ai-connections-hub' ),
			self::READ  => __( 'Read', 'buildbysuyog-ai-connections-hub' ),
			self::WRITE => __( 'Write', 'buildbysuyog-ai-connections-hub' ),
		);
	}

	/**
	 * Level from its name.
	 *
	 * @param string $name none|view|read|write.
	 * @return int
	 */
	public static function level_from_name( $name ) {
		$map = array(
			'view'  => self::VIEW,
			'read'  => self::READ,
			'write' => self::WRITE,
		);
		return isset( $map[ $name ] ) ? $map[ $name ] : self::NONE;
	}

	/**
	 * Level name.
	 *
	 * @param int $level Level.
	 * @return string
	 */
	public static function level_name( $level ) {
		$names = array( 'none', 'view', 'read', 'write' );
		return isset( $names[ $level ] ) ? $names[ $level ] : 'none';
	}

	/**
	 * Helper to describe a post-type resource.
	 *
	 * @param string $label     Label.
	 * @param string $group     Group label.
	 * @param string $post_type Post type.
	 * @param int    $max       Highest level allowed.
	 * @param string $source    Plugin folder or "core".
	 * @return array
	 */
	private static function post_type_resource( $label, $group, $post_type, $max, $source ) {
		return array(
			'label'     => $label,
			'group'     => $group,
			'source'    => $source,
			'handler'   => 'post',
			'post_type' => $post_type,
			'max'       => $max,
		);
	}

	/**
	 * Every resource available on this site right now.
	 *
	 * @return array Keyed by resource key.
	 */
	public static function all() {
		if ( null !== self::$cache && did_action( 'init' ) ) {
			return self::$cache;
		}
		$core = __( 'WordPress', 'buildbysuyog-ai-connections-hub' );
		$r    = array();

		$r['site']       = array(
			'label'   => __( 'Site information', 'buildbysuyog-ai-connections-hub' ),
			'group'   => $core,
			'source'  => 'core',
			'handler' => 'site',
			'max'     => self::READ,
		);
		$r['posts']      = self::post_type_resource( __( 'Posts', 'buildbysuyog-ai-connections-hub' ), $core, 'post', self::WRITE, 'core' );
		$r['pages']      = self::post_type_resource( __( 'Pages', 'buildbysuyog-ai-connections-hub' ), $core, 'page', self::WRITE, 'core' );
		$r['media']      = self::post_type_resource( __( 'Media library', 'buildbysuyog-ai-connections-hub' ), $core, 'attachment', self::READ, 'core' );
		$r['categories'] = array(
			'label'    => __( 'Categories', 'buildbysuyog-ai-connections-hub' ),
			'group'    => $core,
			'source'   => 'core',
			'handler'  => 'term',
			'taxonomy' => 'category',
			'max'      => self::WRITE,
		);
		$r['tags']       = array(
			'label'    => __( 'Tags', 'buildbysuyog-ai-connections-hub' ),
			'group'    => $core,
			'source'   => 'core',
			'handler'  => 'term',
			'taxonomy' => 'post_tag',
			'max'      => self::WRITE,
		);
		$r['comments']   = array(
			'label'   => __( 'Comments', 'buildbysuyog-ai-connections-hub' ),
			'group'   => $core,
			'source'  => 'core',
			'handler' => 'comment',
			'max'     => self::WRITE,
		);
		$r['users']      = array(
			'label'   => __( 'Authors (public profile only)', 'buildbysuyog-ai-connections-hub' ),
			'group'   => $core,
			'source'  => 'core',
			'handler' => 'user',
			'max'     => self::READ,
		);

		// Known plugins. Each is added only when the plugin's data is really there.
		$known = array(
			'wc_products'           => array( 'WooCommerce', __( 'Products', 'buildbysuyog-ai-connections-hub' ), 'post', 'product', self::WRITE, 'woocommerce' ),
			'edd_downloads'         => array( 'Easy Digital Downloads', __( 'Downloads', 'buildbysuyog-ai-connections-hub' ), 'post', 'download', self::WRITE, 'easy-digital-downloads' ),
			'cf7_forms'             => array( 'Contact Form 7', __( 'Forms', 'buildbysuyog-ai-connections-hub' ), 'post', 'wpcf7_contact_form', self::READ, 'contact-form-7' ),
			'wpforms_forms'         => array( 'WPForms', __( 'Forms', 'buildbysuyog-ai-connections-hub' ), 'post', 'wpforms', self::VIEW, 'wpforms-lite' ),
			'elementor_templates'   => array( 'Elementor', __( 'Templates', 'buildbysuyog-ai-connections-hub' ), 'post', 'elementor_library', self::VIEW, 'elementor' ),
			'tec_events'            => array( 'The Events Calendar', __( 'Events', 'buildbysuyog-ai-connections-hub' ), 'post', 'tribe_events', self::WRITE, 'the-events-calendar' ),
			'tec_venues'            => array( 'The Events Calendar', __( 'Venues', 'buildbysuyog-ai-connections-hub' ), 'post', 'tribe_venue', self::READ, 'the-events-calendar' ),
			'ld_courses'            => array( 'LearnDash', __( 'Courses', 'buildbysuyog-ai-connections-hub' ), 'post', 'sfwd-courses', self::WRITE, 'sfwd-lms' ),
			'ld_lessons'            => array( 'LearnDash', __( 'Lessons', 'buildbysuyog-ai-connections-hub' ), 'post', 'sfwd-lessons', self::WRITE, 'sfwd-lms' ),
			'tutor_courses'         => array( 'Tutor LMS', __( 'Courses', 'buildbysuyog-ai-connections-hub' ), 'post', 'courses', self::WRITE, 'tutor' ),
			'llms_courses'          => array( 'LifterLMS', __( 'Courses', 'buildbysuyog-ai-connections-hub' ), 'post', 'course', self::WRITE, 'lifterlms' ),
			'llms_lessons'          => array( 'LifterLMS', __( 'Lessons', 'buildbysuyog-ai-connections-hub' ), 'post', 'lesson', self::WRITE, 'lifterlms' ),
			'bbp_forums'            => array( 'bbPress', __( 'Forums', 'buildbysuyog-ai-connections-hub' ), 'post', 'forum', self::READ, 'bbpress' ),
			'bbp_topics'            => array( 'bbPress', __( 'Topics', 'buildbysuyog-ai-connections-hub' ), 'post', 'topic', self::READ, 'bbpress' ),
			'bbp_replies'           => array( 'bbPress', __( 'Replies', 'buildbysuyog-ai-connections-hub' ), 'post', 'reply', self::READ, 'bbpress' ),
			'mepr_memberships'      => array( 'MemberPress', __( 'Memberships', 'buildbysuyog-ai-connections-hub' ), 'post', 'memberpressproduct', self::READ, 'memberpress' ),
			'give_forms'            => array( 'GiveWP', __( 'Donation forms', 'buildbysuyog-ai-connections-hub' ), 'post', 'give_forms', self::READ, 'give' ),
			'wc_product_categories' => array( 'WooCommerce', __( 'Product categories', 'buildbysuyog-ai-connections-hub' ), 'term', 'product_cat', self::WRITE, 'woocommerce' ),
		);
		foreach ( $known as $key => $k ) {
			list( $group, $label, $handler, $object, $max, $source ) = $k;
			if ( 'post' === $handler && post_type_exists( $object ) ) {
				$r[ $key ] = self::post_type_resource( $label, $group, $object, $max, $source );
			} elseif ( 'term' === $handler && taxonomy_exists( $object ) ) {
				$r[ $key ] = array(
					'label'    => $label,
					'group'    => $group,
					'source'   => $source,
					'handler'  => 'term',
					'taxonomy' => $object,
					'max'      => $max,
				);
			}
		}

		if ( defined( 'WPSEO_VERSION' ) ) {
			$r['yoast_seo'] = array(
				'label'   => __( 'SEO title, description and focus keyphrase', 'buildbysuyog-ai-connections-hub' ),
				'group'   => 'Yoast SEO',
				'source'  => 'wordpress-seo',
				'handler' => 'meta',
				'fields'  => array(
					'seo_title'       => '_yoast_wpseo_title',
					'seo_description' => '_yoast_wpseo_metadesc',
					'focus_keyword'   => '_yoast_wpseo_focuskw',
				),
				'max'     => self::WRITE,
			);
		}
		if ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			$r['rank_math_seo'] = array(
				'label'   => __( 'SEO title, description and focus keyword', 'buildbysuyog-ai-connections-hub' ),
				'group'   => 'Rank Math SEO',
				'source'  => 'seo-by-rank-math',
				'handler' => 'meta',
				'fields'  => array(
					'seo_title'       => 'rank_math_title',
					'seo_description' => 'rank_math_description',
					'focus_keyword'   => 'rank_math_focus_keyword',
				),
				'max'     => self::WRITE,
			);
		}
		if ( function_exists( 'get_field_objects' ) && function_exists( 'update_field' ) ) {
			$r['acf_fields'] = array(
				'label'   => __( 'Custom field values', 'buildbysuyog-ai-connections-hub' ),
				'group'   => __( 'Advanced Custom Fields', 'buildbysuyog-ai-connections-hub' ),
				'source'  => 'advanced-custom-fields',
				'handler' => 'acf',
				'max'     => self::WRITE,
			);
		}

		// Any other public content type a plugin or theme added.
		$covered = array();
		foreach ( $r as $res ) {
			if ( isset( $res['post_type'] ) ) {
				$covered[] = $res['post_type'];
			}
		}
		$skip = array( 'post', 'page', 'attachment', 'revision', 'nav_menu_item', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_global_styles', 'wp_font_family', 'wp_font_face' );
		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $pt ) {
			if ( in_array( $pt->name, $skip, true ) || in_array( $pt->name, $covered, true ) ) {
				continue;
			}
			if ( empty( $pt->public ) && empty( $pt->show_in_rest ) ) {
				continue;
			}
			$source    = isset( self::$post_type_owner[ $pt->name ] ) ? self::$post_type_owner[ $pt->name ] : 'theme';
			$key       = 'cpt_' . sanitize_key( $pt->name );
			$r[ $key ] = self::post_type_resource( $pt->labels->name, __( 'Other content types (auto-detected)', 'buildbysuyog-ai-connections-hub' ), $pt->name, self::WRITE, $source );
		}

		/**
		 * Filter the resources AI connections can be given access to.
		 *
		 * @param array $r Resources keyed by key.
		 */
		$r = apply_filters( 'aichub_resources', $r );
		if ( did_action( 'init' ) ) {
			self::$cache = $r;
		}
		return $r;
	}

	/**
	 * Auto-detected resource keys grouped by the plugin that added them.
	 *
	 * @return array Plugin folder => list of keys.
	 */
	public static function generic_by_plugin() {
		$out = array();
		foreach ( self::all() as $key => $res ) {
			if ( 0 === strpos( $key, 'cpt_' ) && 'theme' !== $res['source'] ) {
				$out[ $res['source'] ][] = $key;
			}
		}
		return $out;
	}

	/*
	 * Handlers. Each returns arrays (or WP_Error) for the REST and MCP layers.
	 * They run while the connection's own non-administrator user is the current
	 * user, and every read and write is checked against that user's capabilities,
	 * so an agent can never see or do more than that user could in wp-admin.
	 */

	/**
	 * List items.
	 *
	 * @param string $key    Resource key.
	 * @param int    $level  Granted level.
	 * @param array  $params search, page, per_page, status, post_id.
	 * @return array|WP_Error array( 'items' => [], 'total' => int )
	 */
	public static function list_items( $key, $level, $params ) {
		$res      = self::get_resource( $key );
		$page     = max( 1, isset( $params['page'] ) ? (int) $params['page'] : 1 );
		$per_page = min( 100, max( 1, isset( $params['per_page'] ) ? (int) $params['per_page'] : 20 ) );
		$search   = isset( $params['search'] ) ? sanitize_text_field( $params['search'] ) : '';

		switch ( $res['handler'] ) {
			case 'site':
				return array(
					'items' => array( self::site_shape( $level ) ),
					'total' => 1,
				);

			case 'post':
			case 'meta':
			case 'acf':
				$post_types = 'post' === $res['handler'] ? $res['post_type'] : self::public_post_types();
				if ( 'post' === $res['handler'] && ! self::can_list_post_type( $res['post_type'] ) ) {
					return self::forbidden();
				}
				$status = isset( $params['status'] ) ? sanitize_key( $params['status'] ) : '';
				if ( ! in_array( $status, array( 'publish', 'future', 'draft', 'pending', 'private', 'inherit' ), true ) ) {
					$status = '';
				}
				$query = new WP_Query(
					array(
						'post_type'           => $post_types,
						'post_status'         => $status ? $status : ( 'attachment' === $post_types ? 'inherit' : array( 'publish', 'future', 'draft', 'pending', 'private' ) ),
						's'                   => $search,
						'paged'               => $page,
						'posts_per_page'      => $per_page,
						'orderby'             => 'modified',
						'order'               => 'DESC',
						'ignore_sticky_posts' => true,
						'no_found_rows'       => false,
						'perm'                => 'readable',
					)
					+ ( '' !== $search ? array( 'has_password' => false ) : array() )
					+ self::exclude_args( self::hidden_post_ids( (array) $post_types, false ) )
				);
				$items = array();
				foreach ( $query->posts as $post ) {
					if ( self::can_read_post( $post ) ) {
						$items[] = self::shape( $res, $post, $level );
					}
				}
				return array(
					'items' => $items,
					'total' => (int) $query->found_posts,
				);

			case 'term':
				$args  = array(
					'taxonomy'   => $res['taxonomy'],
					'hide_empty' => false,
					'search'     => $search,
					'number'     => $per_page,
					'offset'     => ( $page - 1 ) * $per_page,
				);
				$terms = get_terms( $args );
				if ( is_wp_error( $terms ) ) {
					return $terms;
				}
				unset( $args['number'], $args['offset'] );
				$items = array();
				foreach ( $terms as $term ) {
					$items[] = self::term_shape( $term, $level );
				}
				return array(
					'items' => $items,
					'total' => (int) wp_count_terms( $args ),
				);

			case 'comment':
				$args = array(
					'search' => $search,
					'number' => $per_page,
					'offset' => ( $page - 1 ) * $per_page,
					'status' => isset( $params['status'] ) ? sanitize_key( $params['status'] ) : 'all',
				);
				// Comments waiting for moderation, spam and trash are only for users who moderate.
				if ( ! current_user_can( 'moderate_comments' ) ) {
					$args['status'] = 'approve';
				} elseif ( 'trash' === $args['status'] ) {
					$args['status'] = 'all';
				}
				if ( ! empty( $params['post_id'] ) ) {
					$args['post_id'] = (int) $params['post_id'];
				}
				// Only ordinary comments, only on posts that exist (any type, including those
				// excluded from search), never on posts this user could not read or on
				// password-protected posts it cannot edit.
				$args['type__in']  = self::comment_types();
				$args['post_type'] = self::comment_post_types();
				$args             += self::exclude_args( self::hidden_post_ids( self::comment_post_types(), true ) );
				$items             = array();
				foreach ( get_comments( $args ) as $comment ) {
					$items[] = self::comment_shape( $comment, $level );
				}
				$args['count'] = true;
				unset( $args['number'], $args['offset'] );
				return array(
					'items' => $items,
					'total' => (int) get_comments( $args ),
				);

			case 'user':
				$query = new WP_User_Query(
					array(
						'search'              => $search ? '*' . $search . '*' : '',
						'search_columns'      => array( 'display_name', 'user_nicename' ),
						'has_published_posts' => true,
						'number'              => $per_page,
						'paged'               => $page,
						'count_total'         => true,
						'fields'              => 'all',
					)
				);
				$items = array();
				foreach ( $query->get_results() as $user ) {
					$items[] = self::user_shape( $user, $level );
				}
				return array(
					'items' => $items,
					'total' => (int) $query->get_total(),
				);

		}
		return new WP_Error( 'aichub_bad_resource', __( 'Unknown resource.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 404 ) );
	}

	/**
	 * Get one item.
	 *
	 * @param string $key   Resource key.
	 * @param int    $level Level.
	 * @param int    $id    Item id.
	 * @return array|WP_Error
	 */
	public static function get_item( $key, $level, $id ) {
		$res       = self::get_resource( $key );
		$not_found = new WP_Error( 'aichub_not_found', __( 'Item not found.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 404 ) );

		switch ( $res['handler'] ) {
			case 'site':
				return self::site_shape( $level );
			case 'post':
			case 'meta':
			case 'acf':
				$post = get_post( $id );
				if ( ! $post || ! self::post_in_resource( $res, $post ) || ! self::can_read_post( $post ) ) {
					return $not_found;
				}
				return self::shape( $res, $post, $level );
			case 'term':
				$term = get_term( $id, $res['taxonomy'] );
				return ( $term && ! is_wp_error( $term ) ) ? self::term_shape( $term, $level ) : $not_found;
			case 'comment':
				$comment = get_comment( $id );
				if ( ! $comment || 'trash' === $comment->comment_approved ) {
					return $not_found;
				}
				if ( '1' !== (string) $comment->comment_approved && ! current_user_can( 'moderate_comments' ) ) {
					return $not_found;
				}
				if ( self::comment_post_hidden( $comment ) ) {
					return $not_found;
				}
				return self::comment_shape( $comment, $level );
			case 'user':
				$user  = get_userdata( $id );
				$found = new WP_User_Query(
					array(
						'include'             => array( (int) $id ),
						'has_published_posts' => true,
						'fields'              => 'ID',
					)
				);
				return ( $user && $found->get_results() ) ? self::user_shape( $user, $level ) : $not_found;
		}
		return $not_found;
	}

	/**
	 * Create an item.
	 *
	 * @param string $key   Resource key.
	 * @param array  $data  Fields.
	 * @param int    $owner User id the connection acts as.
	 * @return array|WP_Error
	 */
	public static function create_item( $key, $data, $owner ) {
		$res = self::get_resource( $key );
		switch ( $res['handler'] ) {
			case 'post':
				$pto = get_post_type_object( $res['post_type'] );
				if ( ! $pto || ! user_can( $owner, $pto->cap->create_posts ) ) {
					return self::forbidden();
				}
				$postarr = self::post_fields( $res, $data, $owner, 0 );
				if ( is_wp_error( $postarr ) ) {
					return $postarr;
				}
				$postarr['post_type']   = $res['post_type'];
				$postarr['post_author'] = $owner;
				if ( empty( $postarr['post_status'] ) ) {
					$postarr['post_status'] = 'draft';
				}
				$id = wp_insert_post( wp_slash( $postarr ), true );
				if ( is_wp_error( $id ) ) {
					return $id;
				}
				self::set_post_terms( $id, $data, $owner );
				return self::shape( $res, get_post( $id ), self::READ );

			case 'term':
				$tax = get_taxonomy( $res['taxonomy'] );
				if ( ! $tax || ! user_can( $owner, $tax->cap->edit_terms ) ) {
					return self::forbidden();
				}
				if ( empty( $data['name'] ) ) {
					return new WP_Error( 'aichub_missing', __( 'A name is required.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 400 ) );
				}
				$result = wp_insert_term(
					sanitize_text_field( $data['name'] ),
					$res['taxonomy'],
					array(
						'slug'        => isset( $data['slug'] ) ? sanitize_title( $data['slug'] ) : '',
						'description' => isset( $data['description'] ) ? wp_kses_post( $data['description'] ) : '',
						'parent'      => isset( $data['parent'] ) ? (int) $data['parent'] : 0,
					)
				);
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				return self::term_shape( get_term( $result['term_id'], $res['taxonomy'] ), self::READ );

			case 'comment':
				if ( ! user_can( $owner, 'moderate_comments' ) ) {
					return self::forbidden();
				}
				$post_id = isset( $data['post_id'] ) ? (int) $data['post_id'] : 0;
				if ( ! $post_id || ! get_post( $post_id ) || empty( $data['content'] ) ) {
					return new WP_Error( 'aichub_missing', __( 'post_id and content are required.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 400 ) );
				}
				if ( ! self::can_read_post( get_post( $post_id ) ) || self::is_locked( $post_id ) ) {
					return self::forbidden();
				}
				if ( ! empty( $data['parent'] ) ) {
					$parent_comment = get_comment( (int) $data['parent'] );
					if ( ! $parent_comment || (int) $parent_comment->comment_post_ID !== $post_id ) {
						return new WP_Error( 'aichub_bad_parent', __( 'parent must be a comment on the same post.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 400 ) );
					}
				}
				$user = get_userdata( $owner );
				$id   = wp_insert_comment(
					wp_slash(
						array(
							'comment_post_ID'      => $post_id,
							'comment_parent'       => isset( $data['parent'] ) ? (int) $data['parent'] : 0,
							'comment_content'      => wp_kses_post( $data['content'] ),
							'user_id'              => $owner,
							'comment_author'       => $user ? $user->display_name : '',
							'comment_author_email' => $user ? $user->user_email : '',
							'comment_approved'     => self::$draft_only ? 0 : 1,
						)
					)
				);
				return $id ? self::comment_shape( get_comment( $id ), self::READ ) : new WP_Error( 'aichub_failed', __( 'The comment could not be saved.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 500 ) );
		}
		return new WP_Error( 'aichub_no_create', __( 'New items cannot be created in this resource. Update an existing item instead.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 405 ) );
	}

	/**
	 * Update an item.
	 *
	 * @param string $key   Resource key.
	 * @param int    $id    Item id.
	 * @param array  $data  Fields.
	 * @param int    $owner User id the connection acts as.
	 * @return array|WP_Error
	 */
	public static function update_item( $key, $id, $data, $owner ) {
		$res       = self::get_resource( $key );
		$not_found = new WP_Error( 'aichub_not_found', __( 'Item not found.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 404 ) );

		switch ( $res['handler'] ) {
			case 'post':
				$post = get_post( $id );
				if ( ! $post || ! self::post_in_resource( $res, $post ) ) {
					return $not_found;
				}
				if ( ! user_can( $owner, 'edit_post', $id ) ) {
					return self::forbidden();
				}
				if ( self::is_live_for_drafts( $post ) ) {
					return self::draft_only_error();
				}
				$postarr = self::post_fields( $res, $data, $owner, $id );
				if ( is_wp_error( $postarr ) ) {
					return $postarr;
				}
				$postarr['ID'] = $id;
				$result        = wp_update_post( wp_slash( $postarr ), true );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				self::set_post_terms( $id, $data, $owner );
				return self::shape( $res, get_post( $id ), self::READ );

			case 'meta':
				$post = get_post( $id );
				if ( ! $post || ! self::post_in_resource( $res, $post ) ) {
					return $not_found;
				}
				if ( ! user_can( $owner, 'edit_post', $id ) ) {
					return self::forbidden();
				}
				if ( self::is_live_for_drafts( $post ) ) {
					return self::draft_only_error();
				}
				foreach ( $res['fields'] as $field => $meta_key ) {
					if ( isset( $data[ $field ] ) ) {
						update_post_meta( $id, $meta_key, sanitize_text_field( wp_unslash( (string) $data[ $field ] ) ) );
					}
				}
				return self::shape( $res, get_post( $id ), self::READ );

			case 'acf':
				$post = get_post( $id );
				if ( ! $post || ! self::post_in_resource( $res, $post ) ) {
					return $not_found;
				}
				if ( ! user_can( $owner, 'edit_post', $id ) ) {
					return self::forbidden();
				}
				if ( self::is_live_for_drafts( $post ) ) {
					return self::draft_only_error();
				}
				if ( self::$draft_only ) {
					// Two-way relationship fields would also write to the related, possibly live, item.
					add_filter( 'acf/settings/enable_bidirection', '__return_false', PHP_INT_MAX );
				}
				$fields  = get_field_objects( $id );
				$updates = isset( $data['fields'] ) && is_array( $data['fields'] ) ? $data['fields'] : array();
				foreach ( $updates as $name => $value ) {
					if ( is_array( $fields ) && isset( $fields[ $name ] ) ) {
						update_field( $fields[ $name ]['key'], self::clean_value( $value ), $id );
					}
				}
				remove_filter( 'acf/settings/enable_bidirection', '__return_false', PHP_INT_MAX );
				return self::shape( $res, get_post( $id ), self::READ );

			case 'term':
				$term = get_term( $id, $res['taxonomy'] );
				$tax  = get_taxonomy( $res['taxonomy'] );
				if ( ! $term || is_wp_error( $term ) ) {
					return $not_found;
				}
				if ( ! $tax || ! user_can( $owner, $tax->cap->edit_terms ) ) {
					return self::forbidden();
				}
				$args = array();
				if ( isset( $data['name'] ) ) {
					$args['name'] = sanitize_text_field( $data['name'] );
				}
				if ( isset( $data['slug'] ) ) {
					$args['slug'] = sanitize_title( $data['slug'] );
				}
				if ( isset( $data['description'] ) ) {
					$args['description'] = wp_kses_post( $data['description'] );
				}
				if ( isset( $data['parent'] ) ) {
					$args['parent'] = (int) $data['parent'];
				}
				$result = wp_update_term( $id, $res['taxonomy'], $args );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				return self::term_shape( get_term( $id, $res['taxonomy'] ), self::READ );

			case 'comment':
				$comment = get_comment( $id );
				if ( ! $comment || 'trash' === $comment->comment_approved || self::comment_post_hidden( $comment ) ) {
					return $not_found;
				}
				if ( ! user_can( $owner, 'edit_comment', $id ) ) {
					return self::forbidden();
				}
				// Editing or hiding an approved comment would change the live page.
				if ( self::$draft_only && '0' !== (string) $comment->comment_approved ) {
					return self::draft_only_error();
				}
				$args = array( 'comment_ID' => $id );
				if ( isset( $data['content'] ) ) {
					$args['comment_content'] = wp_kses_post( $data['content'] );
				}
				if ( isset( $data['status'] ) ) {
					// Moderation only. There is no trash status: agents can never remove a comment.
					$map = array(
						'approved' => 1,
						'approve'  => 1,
						'hold'     => 0,
						'pending'  => 0,
					);
					$st  = sanitize_key( $data['status'] );
					if ( ! isset( $map[ $st ] ) ) {
						return new WP_Error( 'aichub_bad_status', __( 'status must be approved or hold. Comments cannot be trashed, deleted or marked as spam through the hub.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 400 ) );
					}
					if ( ! user_can( $owner, 'moderate_comments' ) ) {
						return self::forbidden();
					}
					if ( self::$draft_only && 1 === $map[ $st ] ) {
						return self::draft_only_error();
					}
					$args['comment_approved'] = $map[ $st ];
				}
				$result = wp_update_comment( wp_slash( $args ), true );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				return self::comment_shape( get_comment( $id ), self::READ );
		}
		return new WP_Error( 'aichub_read_only', __( 'This resource is read-only.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 405 ) );
	}

	/* ---------------------------------------------------------------- Helpers */

	/**
	 * Whether draft-only mode protects this post: it is on, and the post is anything
	 * other than a draft or pending (published, scheduled, private or a custom status).
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	private static function is_live_for_drafts( $post ) {
		return self::$draft_only && ! in_array( $post->post_status, self::DRAFT_STATUSES, true );
	}

	/**
	 * Refusal in draft-only mode, worded so the agent knows what to do instead.
	 *
	 * @return WP_Error
	 */
	private static function draft_only_error() {
		return new WP_Error( 'aichub_draft_only', __( 'This connection is in draft-only mode. It can create and edit drafts and pending items, but it cannot publish, approve, or change anything that is already live. Save a draft and ask the site owner to publish it.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 403 ) );
	}

	/**
	 * Resource definition (assumed to exist; callers check first).
	 *
	 * @param string $key Key.
	 * @return array
	 */
	public static function get_resource( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : array( 'handler' => 'none' );
	}

	/**
	 * Public post types used by meta and ACF resources.
	 *
	 * @return array
	 */
	private static function public_post_types() {
		$types = get_post_types( array( 'public' => true ) );
		unset( $types['attachment'] );
		return array_values( $types );
	}

	/**
	 * Whether a post belongs to a resource.
	 *
	 * @param array   $res  Resource.
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	private static function post_in_resource( $res, $post ) {
		if ( 'trash' === $post->post_status || 'auto-draft' === $post->post_status ) {
			return false;
		}
		if ( 'post' === $res['handler'] ) {
			return $post->post_type === $res['post_type'];
		}
		return in_array( $post->post_type, self::public_post_types(), true );
	}

	/**
	 * Whether the current (agent) user may list items of a post type. Public types can be
	 * listed by anyone; other types need the right to edit them, as in wp-admin.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	private static function can_list_post_type( $post_type ) {
		$pto = get_post_type_object( $post_type );
		if ( ! $pto ) {
			return false;
		}
		if ( 'attachment' === $post_type ) {
			return current_user_can( 'upload_files' );
		}
		return ! empty( $pto->public ) || current_user_can( $pto->cap->edit_posts );
	}

	/**
	 * Whether the current (agent) user may read a post: published posts of public types
	 * by anyone, anything else only when that user could edit it.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	private static function can_read_post( $post ) {
		if ( in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) {
			return false;
		}
		if ( 'attachment' === $post->post_type ) {
			// A file attached to a post is only as visible as that post.
			$parent = $post->post_parent ? get_post( $post->post_parent ) : null;
			if ( $parent && ( ! self::can_read_post( $parent ) || self::is_locked( $parent ) ) ) {
				return false;
			}
			return current_user_can( 'upload_files' ) || current_user_can( 'read_post', $post->ID );
		}
		if ( is_post_publicly_viewable( $post ) ) {
			return true;
		}
		return current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * Whether a post is password protected and the current (agent) user may not edit it.
	 * Such posts behave as they do for a visitor without the password: title, status,
	 * dates and link are shown, but never their content, excerpt, custom fields or comments.
	 *
	 * @param WP_Post|int $post Post or id.
	 * @return bool
	 */
	public static function is_locked( $post ) {
		$post = get_post( $post );
		return $post && '' !== (string) $post->post_password && ! current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * Comment types agents may see: ordinary comments, pings and product reviews. Notes
	 * that plugins store as comments (order notes, logs) are never included.
	 *
	 * @return string[]
	 */
	private static function comment_types() {
		return array( 'comment', 'pingback', 'trackback', 'review' );
	}

	/**
	 * Every registered post type a comment can belong to, including types excluded from search.
	 *
	 * @return string[]
	 */
	private static function comment_post_types() {
		return array_values( array_diff( get_post_types(), array( 'revision' ) ) );
	}

	/**
	 * Whether a comment must stay hidden from the current (agent) user: its post is missing,
	 * unreadable for that user, or password protected and not editable by it, or it is not
	 * an ordinary comment.
	 *
	 * @param WP_Comment $comment Comment.
	 * @return bool
	 */
	private static function comment_post_hidden( $comment ) {
		$type = '' === (string) $comment->comment_type ? 'comment' : (string) $comment->comment_type;
		if ( ! in_array( $type, self::comment_types(), true ) ) {
			return true;
		}
		$post = get_post( (int) $comment->comment_post_ID );
		if ( ! $post || 'revision' === $post->post_type ) {
			return true;
		}
		return ! self::can_read_post( $post ) || self::is_locked( $post );
	}

	/**
	 * Query args that leave out the given post ids.
	 *
	 * @param int[] $ids Ids to leave out.
	 * @return array
	 */
	private static function exclude_args( $ids ) {
		// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Items the agent's user may not read must not show up, nor be counted in totals.
		return $ids ? array( 'post__not_in' => $ids ) : array();
	}

	/**
	 * Ids of posts of the given types that the current (agent) user may not read, so
	 * that they are left out of lists and totals. With $with_locked, password-protected
	 * posts it may not edit are included too. Covers every post status, including
	 * statuses and types excluded from search.
	 *
	 * @param string[] $types       Post types.
	 * @param bool     $with_locked Also include locked password-protected posts.
	 * @return int[]
	 */
	private static function hidden_post_ids( $types, $with_locked ) {
		$content = array_values( array_diff( $types, array( 'attachment', 'revision' ) ) );
		$hidden  = self::unreadable_ids( $content );
		if ( $with_locked ) {
			$hidden = array_merge( $hidden, self::locked_ids( $content ) );
		}
		if ( in_array( 'attachment', $types, true ) ) {
			// Files follow the post they are attached to.
			$all_content = array_values( array_diff( get_post_types(), array( 'attachment', 'revision' ) ) );
			$parents     = array_merge( self::unreadable_ids( $all_content ), self::locked_ids( $all_content ) );
			if ( $parents ) {
				$hidden = array_merge(
					$hidden,
					get_posts(
						array(
							'post_type'       => 'attachment',
							'post_status'     => array_values( get_post_stati() ),
							'post_parent__in' => $parents,
							'fields'          => 'ids',
							'posts_per_page'  => -1,
							'no_found_rows'   => true,
						)
					)
				);
			}
			$hidden = array_merge(
				$hidden,
				get_posts(
					array(
						'post_type'      => 'attachment',
						'post_status'    => array( 'trash', 'auto-draft' ),
						'fields'         => 'ids',
						'posts_per_page' => -1,
						'no_found_rows'  => true,
					)
				)
			);
		}
		return array_values( array_unique( array_map( 'intval', $hidden ) ) );
	}

	/**
	 * Ids of posts of the given (non-attachment) types the current user may not read.
	 *
	 * @param string[] $types Post types.
	 * @return int[]
	 */
	private static function unreadable_ids( $types ) {
		if ( ! $types ) {
			return array();
		}
		$viewable = array_values( array_filter( $types, 'is_post_type_viewable' ) );
		$other    = array_values( array_diff( $types, $viewable ) );
		$stati    = array_values( get_post_stati() );
		$ids      = array();
		// Published items of viewable types are public; anything else is checked one by one.
		if ( $viewable ) {
			$ids = get_posts(
				array(
					'post_type'      => $viewable,
					'post_status'    => array_values( array_diff( $stati, array( 'publish' ) ) ),
					'fields'         => 'ids',
					'posts_per_page' => -1,
					'no_found_rows'  => true,
				)
			);
		}
		if ( $other ) {
			$ids = array_merge(
				$ids,
				get_posts(
					array(
						'post_type'      => $other,
						'post_status'    => $stati,
						'fields'         => 'ids',
						'posts_per_page' => -1,
						'no_found_rows'  => true,
					)
				)
			);
		}
		$out = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post && ! self::can_read_post( $post ) ) {
				$out[] = (int) $id;
			}
		}
		return $out;
	}

	/**
	 * Ids of password-protected posts of the given types the current user may not edit.
	 *
	 * @param string[] $types Post types.
	 * @return int[]
	 */
	private static function locked_ids( $types ) {
		if ( ! $types ) {
			return array();
		}
		$out = array();
		$ids = get_posts(
			array(
				'post_type'      => $types,
				'post_status'    => array_values( get_post_stati() ),
				'has_password'   => true,
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
			)
		);
		foreach ( $ids as $id ) {
			if ( self::is_locked( $id ) ) {
				$out[] = (int) $id;
			}
		}
		return $out;
	}

	/**
	 * Error for a missing WordPress capability.
	 *
	 * @return WP_Error
	 */
	private static function forbidden() {
		return new WP_Error( 'aichub_owner_cannot', __( 'The WordPress user this connection acts as is not allowed to do that.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 403 ) );
	}

	/**
	 * Clean an incoming value of any shape.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function clean_value( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'clean_value' ), $value );
		}
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || null === $value ) {
			return $value;
		}
		return wp_kses_post( (string) $value );
	}

	/**
	 * Map incoming fields to wp_insert_post() fields.
	 *
	 * @param array $res   Resource.
	 * @param array $data  Input.
	 * @param int   $owner Owner user id.
	 * @param int   $id    Post id when updating.
	 * @return array|WP_Error
	 */
	private static function post_fields( $res, $data, $owner, $id ) {
		if ( 'attachment' === $res['post_type'] ) {
			return new WP_Error( 'aichub_read_only', __( 'Media is read-only.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 405 ) );
		}
		$out = array();
		if ( isset( $data['title'] ) ) {
			$out['post_title'] = sanitize_text_field( $data['title'] );
		}
		if ( isset( $data['content'] ) ) {
			// Always filtered, even when the owner may post unfiltered HTML: agent output is untrusted.
			$out['post_content'] = wp_kses_post( (string) $data['content'] );
		}
		if ( isset( $data['excerpt'] ) ) {
			$out['post_excerpt'] = sanitize_textarea_field( $data['excerpt'] );
		}
		if ( isset( $data['slug'] ) ) {
			$out['post_name'] = sanitize_title( $data['slug'] );
		}
		if ( isset( $data['parent'] ) ) {
			$parent = (int) $data['parent'];
			if ( $parent ) {
				$parent_post = get_post( $parent );
				if ( ! $parent_post || $parent_post->post_type !== $res['post_type'] || $parent === (int) $id || ! user_can( $owner, 'edit_post', $parent ) ) {
					return new WP_Error( 'aichub_bad_parent', __( 'parent must be an item of the same type that this connection can edit.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 400 ) );
				}
			}
			$out['post_parent'] = $parent;
		}
		if ( isset( $data['featured_media'] ) ) {
			$media = (int) $data['featured_media'];
			if ( $media ) {
				$media_post = get_post( $media );
				if ( ! $media_post || 'attachment' !== $media_post->post_type || 0 !== strpos( (string) $media_post->post_mime_type, 'image/' ) || ! self::can_read_post( $media_post ) ) {
					return new WP_Error( 'aichub_bad_media', __( 'featured_media must be an image in the media library that this connection can see.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 400 ) );
				}
			}
			$out['_thumbnail_id'] = $media;
		}
		if ( isset( $data['date'] ) ) {
			$time = strtotime( (string) $data['date'] );
			if ( $time ) {
				$out['post_date'] = wp_date( 'Y-m-d H:i:s', $time );
			}
		}
		if ( isset( $data['status'] ) ) {
			$status  = sanitize_key( $data['status'] );
			$allowed = array( 'draft', 'pending', 'publish', 'private', 'future' );
			if ( ! in_array( $status, $allowed, true ) ) {
				return new WP_Error( 'aichub_bad_status', __( 'status must be draft, pending, publish, private or future.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 400 ) );
			}
			if ( self::$draft_only && ! in_array( $status, self::DRAFT_STATUSES, true ) ) {
				return self::draft_only_error();
			}
			$pto = get_post_type_object( $res['post_type'] );
			if ( in_array( $status, array( 'publish', 'private', 'future' ), true ) && ! user_can( $owner, $pto->cap->publish_posts ) ) {
				return self::forbidden();
			}
			$out['post_status'] = $status;
		}
		if ( ! $id && empty( $out['post_title'] ) && empty( $out['post_content'] ) ) {
			return new WP_Error( 'aichub_missing', __( 'A title or content is required.', 'buildbysuyog-ai-connections-hub' ), array( 'status' => 400 ) );
		}
		return $out;
	}

	/**
	 * Set terms from input "terms" => array( taxonomy => array( names ) ).
	 *
	 * @param int   $id    Post id.
	 * @param array $data  Input.
	 * @param int   $owner Owner.
	 */
	private static function set_post_terms( $id, $data, $owner ) {
		if ( empty( $data['terms'] ) || ! is_array( $data['terms'] ) ) {
			return;
		}
		$post_type = get_post_type( $id );
		foreach ( $data['terms'] as $taxonomy => $names ) {
			$taxonomy = sanitize_key( $taxonomy );
			$tax      = get_taxonomy( $taxonomy );
			if ( ! $tax || ! in_array( $post_type, (array) $tax->object_type, true ) || ! user_can( $owner, $tax->cap->assign_terms ) ) {
				continue;
			}
			// Existing terms can be assigned. New terms are only created when the connection
			// also has Write access to that taxonomy's own resource (for example Tags).
			$may_create = in_array( $taxonomy, self::$term_create_taxonomies, true ) && user_can( $owner, $tax->cap->edit_terms );
			$ids        = array();
			foreach ( array_map( 'sanitize_text_field', (array) $names ) as $name ) {
				$term = get_term_by( 'name', $name, $taxonomy );
				if ( ! $term && $may_create ) {
					$new  = wp_insert_term( $name, $taxonomy );
					$term = is_wp_error( $new ) ? null : get_term( $new['term_id'], $taxonomy );
				}
				if ( $term ) {
					$ids[] = (int) $term->term_id;
				}
			}
			wp_set_object_terms( $id, $ids, $taxonomy );
		}
	}

	/**
	 * Shape a post for a resource and level.
	 *
	 * @param array   $res   Resource.
	 * @param WP_Post $post  Post.
	 * @param int     $level Level.
	 * @return array
	 */
	public static function shape( $res, $post, $level ) {
		$out = array(
			'id'       => $post->ID,
			'type'     => $post->post_type,
			'title'    => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
			'status'   => $post->post_status,
			'date'     => self::date( $post->post_date_gmt, $post->post_date ),
			'modified' => self::date( $post->post_modified_gmt, $post->post_modified ),
			'link'     => get_permalink( $post ),
		);
		if ( '' !== (string) $post->post_password ) {
			$out['password_protected'] = true;
		}
		if ( self::is_locked( $post ) ) {
			// Like a visitor without the password: no content, excerpt or field values.
			return $out;
		}

		if ( 'meta' === $res['handler'] ) {
			foreach ( $res['fields'] as $field => $meta_key ) {
				$value         = (string) get_post_meta( $post->ID, $meta_key, true );
				$out[ $field ] = $level >= self::READ ? $value : ( '' !== $value );
			}
			return $out;
		}

		if ( 'acf' === $res['handler'] ) {
			$fields = get_field_objects( $post->ID );
			$fields = is_array( $fields ) ? $fields : array();
			// Field values are editor data, not public: only for users who can edit the post.
			if ( $level >= self::READ && current_user_can( 'edit_post', $post->ID ) ) {
				$values = array();
				foreach ( $fields as $name => $field ) {
					$values[ $name ] = $field['value'];
				}
				$out['fields'] = $values;
			} else {
				$out['field_names'] = array_keys( $fields );
			}
			return $out;
		}

		if ( 'attachment' === $post->post_type ) {
			$out['url']       = wp_get_attachment_url( $post->ID );
			$out['mime_type'] = $post->post_mime_type;
			if ( $level >= self::READ ) {
				$out['alt_text'] = (string) get_post_meta( $post->ID, '_wp_attachment_image_alt', true );
				$out['caption']  = $post->post_excerpt;
			}
			return $out;
		}

		if ( $level >= self::READ ) {
			$out['slug']           = $post->post_name;
			$out['author']         = (int) $post->post_author;
			$out['parent']         = (int) $post->post_parent;
			$out['excerpt']        = $post->post_excerpt;
			$out['content']        = $post->post_content;
			$out['featured_media'] = (int) get_post_thumbnail_id( $post );
			$terms                 = array();
			foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
				$names = wp_get_post_terms( $post->ID, $taxonomy, array( 'fields' => 'names' ) );
				if ( ! is_wp_error( $names ) && $names ) {
					$terms[ $taxonomy ] = $names;
				}
			}
			$out['terms'] = $terms;
			if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
				$product = wc_get_product( $post->ID );
				if ( $product ) {
					$out['product'] = array(
						'sku'           => $product->get_sku(),
						'price'         => $product->get_price(),
						'regular_price' => $product->get_regular_price(),
						'sale_price'    => $product->get_sale_price(),
						'stock_status'  => $product->get_stock_status(),
						'type'          => $product->get_type(),
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Format a date: UTC with "Z" when the GMT value is set, else local time.
	 *
	 * @param string $gmt   GMT MySQL date.
	 * @param string $local Local MySQL date.
	 * @return string|null
	 */
	private static function date( $gmt, $local = '' ) {
		if ( $gmt && '0000-00-00 00:00:00' !== $gmt ) {
			return mysql_to_rfc3339( $gmt ) . 'Z';
		}
		return ( $local && '0000-00-00 00:00:00' !== $local ) ? mysql_to_rfc3339( $local ) : null;
	}

	/**
	 * Shape a term.
	 *
	 * @param WP_Term $term  Term.
	 * @param int     $level Level.
	 * @return array
	 */
	private static function term_shape( $term, $level ) {
		$out = array(
			'id'    => (int) $term->term_id,
			'name'  => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
			'slug'  => $term->slug,
			'count' => (int) $term->count,
		);
		if ( $level >= self::READ ) {
			$out['description'] = $term->description;
			$out['parent']      = (int) $term->parent;
		}
		return $out;
	}

	/**
	 * Shape a comment.
	 *
	 * @param WP_Comment $comment Comment.
	 * @param int        $level   Level.
	 * @return array
	 */
	private static function comment_shape( $comment, $level ) {
		$status = wp_get_comment_status( $comment );
		$out    = array(
			'id'          => (int) $comment->comment_ID,
			'post_id'     => (int) $comment->comment_post_ID,
			'author_name' => $comment->comment_author,
			'date'        => self::date( $comment->comment_date_gmt, $comment->comment_date ),
			'status'      => $status ? $status : 'unknown',
		);
		if ( $level >= self::READ ) {
			$out['parent']  = (int) $comment->comment_parent;
			$out['content'] = $comment->comment_content;
		}
		return $out;
	}

	/**
	 * Shape a user. Never includes email, login or password data.
	 *
	 * @param WP_User $user  User.
	 * @param int     $level Level.
	 * @return array
	 */
	private static function user_shape( $user, $level ) {
		$out = array(
			'id'   => (int) $user->ID,
			'name' => $user->display_name,
		);
		if ( $level >= self::READ ) {
			$out['posts'] = (int) count_user_posts( $user->ID, 'post', true );
			$out['url']   = $user->user_url;
			$out['link']  = get_author_posts_url( $user->ID );
		}
		return $out;
	}

	/**
	 * Shape the site.
	 *
	 * @param int $level Level.
	 * @return array
	 */
	private static function site_shape( $level ) {
		$out = array(
			'id'          => 1,
			'name'        => get_bloginfo( 'name' ),
			'description' => get_bloginfo( 'description' ),
			'url'         => home_url( '/' ),
		);
		if ( $level >= self::READ ) {
			$theme                 = wp_get_theme();
			$out['language']       = get_bloginfo( 'language' );
			$out['timezone']       = wp_timezone_string();
			$out['wordpress']      = get_bloginfo( 'version' );
			$out['theme']          = $theme->get( 'Name' );
			$out['posts_per_page'] = (int) get_option( 'posts_per_page' );
			$out['show_on_front']  = get_option( 'show_on_front' );
			$out['page_on_front']  = (int) get_option( 'page_on_front' );
			$out['page_for_posts'] = (int) get_option( 'page_for_posts' );
		}
		return $out;
	}
}

AICHUB_Resources::watch_registrations();
