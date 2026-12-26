<?php
/**
 * Detects installed plugins and rates how AI connections can work with each.
 *
 * @package AI_Connections_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin detection and the compatibility list.
 */
class AICHUB_Detector {

	/**
	 * Plugins the hub knows. Keyed by plugin folder name.
	 * "resources" lists the resource keys (see AICHUB_Resources) the plugin adds.
	 *
	 * @return array
	 */
	public static function known() {
		$known = array(
			'woocommerce'                          => array(
				'category'  => 'commerce',
				'resources' => array( 'wc_products', 'wc_product_categories' ),
			),
			'easy-digital-downloads'               => array(
				'category'  => 'commerce',
				'resources' => array( 'edd_downloads' ),
			),
			'wordpress-seo'                        => array(
				'category'  => 'seo',
				'resources' => array( 'yoast_seo' ),
			),
			'wordpress-seo-premium'                => array(
				'category'  => 'seo',
				'resources' => array( 'yoast_seo' ),
			),
			'seo-by-rank-math'                     => array(
				'category'  => 'seo',
				'resources' => array( 'rank_math_seo' ),
			),
			'advanced-custom-fields'               => array(
				'category'  => 'fields',
				'resources' => array( 'acf_fields' ),
			),
			'advanced-custom-fields-pro'           => array(
				'category'  => 'fields',
				'resources' => array( 'acf_fields' ),
			),
			'secure-custom-fields'                 => array(
				'category'  => 'fields',
				'resources' => array( 'acf_fields' ),
			),
			'contact-form-7'                       => array(
				'category'  => 'forms',
				'resources' => array( 'cf7_forms' ),
			),
			'wpforms-lite'                         => array(
				'category'  => 'forms',
				'resources' => array( 'wpforms_forms' ),
			),
			'wpforms'                              => array(
				'category'  => 'forms',
				'resources' => array( 'wpforms_forms' ),
			),
			'elementor'                            => array(
				'category'  => 'builder',
				'resources' => array( 'elementor_templates' ),
			),
			'the-events-calendar'                  => array(
				'category'  => 'events',
				'resources' => array( 'tec_events', 'tec_venues' ),
			),
			'sfwd-lms'                             => array(
				'category'  => 'lms',
				'resources' => array( 'ld_courses', 'ld_lessons' ),
			),
			'tutor'                                => array(
				'category'  => 'lms',
				'resources' => array( 'tutor_courses' ),
			),
			'lifterlms'                            => array(
				'category'  => 'lms',
				'resources' => array( 'llms_courses', 'llms_lessons' ),
			),
			'bbpress'                              => array(
				'category'  => 'community',
				'resources' => array( 'bbp_forums', 'bbp_topics', 'bbp_replies' ),
			),
			'memberpress'                          => array(
				'category'  => 'membership',
				'resources' => array( 'mepr_memberships' ),
			),
			'give'                                 => array(
				'category'  => 'commerce',
				'resources' => array( 'give_forms' ),
			),

			// AI plugins: shown so overlap is visible. They keep their own settings.
			'ai-engine'                            => array( 'category' => 'ai' ),
			'ai-services'                          => array( 'category' => 'ai' ),
			'ai'                                   => array( 'category' => 'ai' ),
			'wordpress-mcp'                        => array( 'category' => 'ai' ),
			'mcp-adapter'                          => array( 'category' => 'ai' ),
			'abilities-api'                        => array( 'category' => 'ai' ),
			'gpt3-ai-content-generator'            => array( 'category' => 'ai' ),
			'aiomatic-automatic-ai-content-writer' => array( 'category' => 'ai' ),
			'bertha-ai-free'                       => array( 'category' => 'ai' ),
			'jetpack'                              => array( 'category' => 'ai' ),
			'royal-mcp'                            => array( 'category' => 'ai' ),
			'easy-mcp-ai'                          => array( 'category' => 'ai' ),
			'buildbysuyog-ai-connections-hub'      => array( 'category' => 'self' ),
		);

		/**
		 * Filter the plugins the hub recognises.
		 *
		 * @param array $known Keyed by plugin folder name.
		 */
		return apply_filters( 'aichub_known_plugins', $known );
	}

	/**
	 * Category labels.
	 *
	 * @return array
	 */
	public static function categories() {
		return array(
			'commerce'   => __( 'Store', 'buildbysuyog-ai-connections-hub' ),
			'seo'        => __( 'SEO', 'buildbysuyog-ai-connections-hub' ),
			'fields'     => __( 'Custom fields', 'buildbysuyog-ai-connections-hub' ),
			'forms'      => __( 'Forms', 'buildbysuyog-ai-connections-hub' ),
			'builder'    => __( 'Page builder', 'buildbysuyog-ai-connections-hub' ),
			'events'     => __( 'Events', 'buildbysuyog-ai-connections-hub' ),
			'lms'        => __( 'Courses', 'buildbysuyog-ai-connections-hub' ),
			'community'  => __( 'Community', 'buildbysuyog-ai-connections-hub' ),
			'membership' => __( 'Membership', 'buildbysuyog-ai-connections-hub' ),
			'ai'         => __( 'AI plugin', 'buildbysuyog-ai-connections-hub' ),
			'self'       => __( 'This plugin', 'buildbysuyog-ai-connections-hub' ),
			'other'      => __( 'Other', 'buildbysuyog-ai-connections-hub' ),
		);
	}

	/**
	 * Every installed plugin with its compatibility.
	 *
	 * Status values:
	 * - supported: known, active, its content is available to AI connections.
	 * - generic:   not mapped by name, but it adds content types that are available.
	 * - ai:        another AI plugin (shown for overlap; nothing is shared).
	 * - inactive:  installed but not active.
	 * - none:      active, nothing for AI connections to work with.
	 *
	 * @return array
	 */
	public static function scan() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$known     = self::known();
		$resources = AICHUB_Resources::all();
		$generic   = AICHUB_Resources::generic_by_plugin();
		$rows      = array();

		foreach ( get_plugins() as $file => $data ) {
			$folder = false === strpos( $file, '/' ) ? basename( $file, '.php' ) : dirname( $file );
			$active = is_plugin_active( $file );
			$info   = isset( $known[ $folder ] ) ? $known[ $folder ] : null;
			$keys   = array();
			$status = 'none';

			if ( $info && ! empty( $info['resources'] ) ) {
				foreach ( $info['resources'] as $key ) {
					if ( isset( $resources[ $key ] ) ) {
						$keys[] = $key;
					}
				}
			}
			if ( isset( $generic[ $folder ] ) ) {
				$keys = array_values( array_unique( array_merge( $keys, $generic[ $folder ] ) ) );
			}

			if ( ! $active ) {
				$status = 'inactive';
			} elseif ( $info && 'self' === $info['category'] ) {
				$status = 'self';
			} elseif ( $info && 'ai' === $info['category'] ) {
				$status = 'ai';
			} elseif ( $info && $keys ) {
				$status = 'supported';
			} elseif ( $keys ) {
				$status = 'generic';
			}

			$max = AICHUB_Resources::NONE;
			foreach ( $keys as $key ) {
				$max = max( $max, $resources[ $key ]['max'] );
			}

			$rows[ $file ] = array(
				'file'      => $file,
				'folder'    => $folder,
				'name'      => wp_strip_all_tags( $data['Name'] ),
				'version'   => sanitize_text_field( $data['Version'] ),
				'author'    => wp_strip_all_tags( $data['AuthorName'] ? $data['AuthorName'] : $data['Author'] ),
				'active'    => $active,
				'category'  => $info ? $info['category'] : 'other',
				'status'    => $status,
				'resources' => $keys,
				'max'       => $max,
			);
		}

		uasort(
			$rows,
			function ( $a, $b ) {
				$order = array(
					'supported' => 0,
					'generic'   => 1,
					'ai'        => 2,
					'none'      => 3,
					'self'      => 4,
					'inactive'  => 5,
				);
				$cmp   = $order[ $a['status'] ] - $order[ $b['status'] ];
				return 0 !== $cmp ? $cmp : strcasecmp( $a['name'], $b['name'] );
			}
		);
		return $rows;
	}

	/**
	 * Labels for compatibility status.
	 *
	 * @return array
	 */
	public static function status_labels() {
		return array(
			'supported' => __( 'Supported', 'buildbysuyog-ai-connections-hub' ),
			'generic'   => __( 'Supported (auto-detected)', 'buildbysuyog-ai-connections-hub' ),
			'ai'        => __( 'AI plugin', 'buildbysuyog-ai-connections-hub' ),
			'none'      => __( 'Nothing to share', 'buildbysuyog-ai-connections-hub' ),
			'self'      => __( 'This plugin', 'buildbysuyog-ai-connections-hub' ),
			'inactive'  => __( 'Inactive', 'buildbysuyog-ai-connections-hub' ),
		);
	}
}
