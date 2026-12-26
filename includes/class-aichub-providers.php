<?php
/**
 * AI services the site can connect to (outbound).
 *
 * @package AI_Connections_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registry of AI providers, stored connections and request helpers.
 */
class AICHUB_Providers {

	const OPTION = 'aichub_services';

	/**
	 * Known providers. "style" decides how requests are made.
	 *
	 * @return array
	 */
	public static function registry() {
		$providers = array();
		if ( function_exists( 'wp_ai_client_prompt' ) ) {
			// WordPress 7.0+: the site's own AI Client, set up under Settings > Connectors.
			$providers['wordpress'] = array(
				'name'     => __( 'WordPress AI (Settings › Connectors)', 'buildbysuyog-ai-connections-hub' ),
				'style'    => 'wp_ai',
				'base_url' => '',
				'key_url'  => admin_url( 'options-connectors.php' ),
				'model'    => '',
				'no_key'   => true,
			);
		}
		$providers += array(
			'openai'      => array(
				'name'     => 'OpenAI',
				'style'    => 'openai',
				'base_url' => 'https://api.openai.com/v1',
				'key_url'  => 'https://platform.openai.com/api-keys',
				'model'    => '',
			),
			'anthropic'   => array(
				'name'     => 'Anthropic (Claude)',
				'style'    => 'anthropic',
				'base_url' => 'https://api.anthropic.com/v1',
				'key_url'  => 'https://console.anthropic.com/settings/keys',
				'model'    => '',
			),
			'gemini'      => array(
				'name'     => 'Google Gemini',
				'style'    => 'gemini',
				'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
				'key_url'  => 'https://aistudio.google.com/app/apikey',
				'model'    => '',
			),
			'mistral'     => array(
				'name'     => 'Mistral AI',
				'style'    => 'openai',
				'base_url' => 'https://api.mistral.ai/v1',
				'key_url'  => 'https://console.mistral.ai/api-keys',
				'model'    => '',
			),
			'groq'        => array(
				'name'     => 'Groq',
				'style'    => 'openai',
				'base_url' => 'https://api.groq.com/openai/v1',
				'key_url'  => 'https://console.groq.com/keys',
				'model'    => '',
			),
			'xai'         => array(
				'name'     => 'xAI (Grok)',
				'style'    => 'openai',
				'base_url' => 'https://api.x.ai/v1',
				'key_url'  => 'https://console.x.ai/',
				'model'    => '',
			),
			'deepseek'    => array(
				'name'     => 'DeepSeek',
				'style'    => 'openai',
				'base_url' => 'https://api.deepseek.com',
				'key_url'  => 'https://platform.deepseek.com/api_keys',
				'model'    => '',
			),
			'cohere'      => array(
				'name'     => 'Cohere',
				'style'    => 'openai',
				'base_url' => 'https://api.cohere.ai/compatibility/v1',
				'key_url'  => 'https://dashboard.cohere.com/api-keys',
				'model'    => '',
			),
			'openrouter'  => array(
				'name'     => 'OpenRouter',
				'style'    => 'openai',
				'base_url' => 'https://openrouter.ai/api/v1',
				'key_url'  => 'https://openrouter.ai/keys',
				'model'    => '',
			),
			'together'    => array(
				'name'     => 'Together AI',
				'style'    => 'openai',
				'base_url' => 'https://api.together.xyz/v1',
				'key_url'  => 'https://api.together.ai/settings/api-keys',
				'model'    => '',
			),
			'huggingface' => array(
				'name'     => 'Hugging Face',
				'style'    => 'openai',
				'base_url' => 'https://router.huggingface.co/v1',
				'key_url'  => 'https://huggingface.co/settings/tokens',
				'model'    => '',
			),
			'ollama'      => array(
				'name'       => 'Ollama (self-hosted)',
				'style'      => 'openai',
				'base_url'   => 'http://localhost:11434/v1',
				'key_url'    => 'https://ollama.com/',
				'model'      => '',
				'custom_url' => true,
				'no_key'     => true,
			),
			'custom'      => array(
				'name'       => 'Other OpenAI-compatible API',
				'style'      => 'openai',
				'base_url'   => '',
				'key_url'    => '',
				'model'      => '',
				'custom_url' => true,
			),
		);

		/**
		 * Filter the AI providers the hub offers.
		 *
		 * @param array $providers Provider definitions keyed by slug.
		 */
		return apply_filters( 'aichub_providers', $providers );
	}

	/**
	 * Stored settings for all services (keys stay encrypted).
	 *
	 * @return array
	 */
	public static function stored() {
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Save one service.
	 *
	 * @param string $slug Provider slug.
	 * @param array  $data Fields: api_key (plain, '' keeps the old one), base_url, model, enabled.
	 * @return bool False when nothing was saved, for example a key without encryption.
	 */
	public static function save( $slug, $data ) {
		$registry = self::registry();
		if ( ! isset( $registry[ $slug ] ) ) {
			return false;
		}
		// Keys are never stored unencrypted.
		if ( isset( $data['api_key'] ) && '' !== $data['api_key'] && ! AICHUB_Crypto::available() ) {
			return false;
		}
		$def    = $registry[ $slug ];
		$stored = self::stored();
		$row    = isset( $stored[ $slug ] ) ? $stored[ $slug ] : array();

		if ( isset( $data['api_key'] ) && '' !== $data['api_key'] ) {
			$row['api_key'] = AICHUB_Crypto::encrypt( $data['api_key'] );
		}
		if ( ! empty( $def['custom_url'] ) && isset( $data['base_url'] ) ) {
			$row['base_url'] = untrailingslashit( esc_url_raw( $data['base_url'] ) );
		}
		if ( isset( $data['model'] ) ) {
			$row['model'] = sanitize_text_field( $data['model'] );
		}
		$row['enabled']    = empty( $data['enabled'] ) ? 0 : 1;
		$row['updated_at'] = time();
		$stored[ $slug ]   = $row;
		update_option( self::OPTION, $stored, false );
		return true;
	}

	/**
	 * Forget a service and its key.
	 *
	 * @param string $slug Provider slug.
	 */
	public static function disconnect( $slug ) {
		$stored = self::stored();
		unset( $stored[ $slug ] );
		update_option( self::OPTION, $stored, false );
		delete_transient( 'aichub_models_' . $slug );
	}

	/**
	 * Record the result of a connection test.
	 *
	 * @param string $slug   Provider slug.
	 * @param bool   $ok     Passed.
	 * @param string $detail Message.
	 */
	public static function set_status( $slug, $ok, $detail ) {
		$stored = self::stored();
		if ( ! isset( $stored[ $slug ] ) ) {
			$stored[ $slug ] = array( 'enabled' => 0 );
		}
		$stored[ $slug ]['status']        = $ok ? 'ok' : 'error';
		$stored[ $slug ]['status_detail'] = sanitize_text_field( $detail );
		$stored[ $slug ]['tested_at']     = time();
		update_option( self::OPTION, $stored, false );
	}

	/**
	 * Merged definition + settings, key decrypted. Null when not set up.
	 *
	 * @param string $slug          Provider slug.
	 * @param bool   $require_enabled Only return when enabled.
	 * @return array|null
	 */
	public static function get_connected( $slug, $require_enabled = true ) {
		$registry = self::registry();
		$stored   = self::stored();
		if ( ! isset( $registry[ $slug ], $stored[ $slug ] ) ) {
			return null;
		}
		$row = $stored[ $slug ];
		if ( $require_enabled && empty( $row['enabled'] ) ) {
			return null;
		}
		$def = $registry[ $slug ];
		if ( 'wp_ai' === $def['style'] ) {
			return array(
				'slug'     => $slug,
				'name'     => $def['name'],
				'style'    => 'wp_ai',
				'base_url' => '',
				'model'    => ! empty( $row['model'] ) ? $row['model'] : '',
				'api_key'  => '',
			);
		}
		$key = isset( $row['api_key'] ) ? AICHUB_Crypto::decrypt( $row['api_key'] ) : '';
		if ( '' === $key && empty( $def['no_key'] ) ) {
			return null;
		}
		return array(
			'slug'     => $slug,
			'name'     => $def['name'],
			'style'    => $def['style'],
			'base_url' => ! empty( $row['base_url'] ) ? $row['base_url'] : $def['base_url'],
			'model'    => ! empty( $row['model'] ) ? $row['model'] : $def['model'],
			'api_key'  => $key,
		);
	}

	/**
	 * Auth headers for a service.
	 *
	 * @param array $svc Connected service.
	 * @return array
	 */
	private static function headers( $svc ) {
		$headers = array( 'Content-Type' => 'application/json' );
		if ( 'anthropic' === $svc['style'] ) {
			$headers['x-api-key']         = $svc['api_key'];
			$headers['anthropic-version'] = '2023-06-01';
		} elseif ( 'gemini' === $svc['style'] ) {
			$headers['x-goog-api-key'] = $svc['api_key'];
		} elseif ( '' !== $svc['api_key'] ) {
			$headers['Authorization'] = 'Bearer ' . $svc['api_key'];
		}
		return $headers;
	}

	/**
	 * Check the key by listing models. Saves the model list for the admin form.
	 *
	 * @param string $slug Provider slug.
	 * @return array|WP_Error List of model ids.
	 */
	public static function test( $slug ) {
		$svc = self::get_connected( $slug, false );
		if ( ! $svc ) {
			return new WP_Error( 'aichub_not_set', __( 'Add an API key first.', 'buildbysuyog-ai-connections-hub' ) );
		}
		if ( 'wp_ai' === $svc['style'] ) {
			$ok = wp_ai_client_prompt( 'Hello' )->is_supported_for_text_generation();
			if ( true !== $ok ) {
				$message = __( 'No AI provider is set up for text yet. Add one under Settings › Connectors.', 'buildbysuyog-ai-connections-hub' );
				self::set_status( $slug, false, $message );
				return new WP_Error( 'aichub_wp_ai_unavailable', $message );
			}
			self::set_status( $slug, true, __( 'Connected. Uses the provider set up under Settings › Connectors.', 'buildbysuyog-ai-connections-hub' ) );
			return array();
		}
		if ( '' === $svc['base_url'] ) {
			return new WP_Error( 'aichub_no_url', __( 'Add the API base URL first.', 'buildbysuyog-ai-connections-hub' ) );
		}
		$response = wp_remote_get(
			$svc['base_url'] . '/models',
			array(
				'headers' => self::headers( $svc ),
				'timeout' => 20,
			)
		);
		$result   = self::parse( $response );
		if ( is_wp_error( $result ) ) {
			self::set_status( $slug, false, $result->get_error_message() );
			return $result;
		}

		$models = array();
		$list   = isset( $result['data'] ) ? $result['data'] : ( isset( $result['models'] ) ? $result['models'] : array() );
		foreach ( (array) $list as $model ) {
			if ( isset( $model['id'] ) ) {
				$models[] = (string) $model['id'];
			} elseif ( isset( $model['name'] ) ) {
				$models[] = preg_replace( '#^models/#', '', (string) $model['name'] );
			}
		}
		sort( $models );
		set_transient( 'aichub_models_' . $slug, array_slice( $models, 0, 300 ), DAY_IN_SECONDS );
		/* translators: %d: number of models. */
		self::set_status( $slug, true, sprintf( _n( 'Connected. %d model available.', 'Connected. %d models available.', count( $models ), 'buildbysuyog-ai-connections-hub' ), count( $models ) ) );
		return $models;
	}

	/**
	 * Decode a JSON response or return an error.
	 *
	 * @param array|WP_Error $response HTTP response.
	 * @return array|WP_Error
	 */
	private static function parse( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 ) {
			$message = '';
			if ( is_array( $body ) ) {
				if ( isset( $body['error']['message'] ) ) {
					$message = $body['error']['message'];
				} elseif ( isset( $body['error'] ) && is_string( $body['error'] ) ) {
					$message = $body['error'];
				} elseif ( isset( $body['message'] ) ) {
					$message = $body['message'];
				}
			}
			/* translators: 1: HTTP status code, 2: error message from the service. */
			return new WP_Error( 'aichub_http', sprintf( __( 'The service answered %1$d. %2$s', 'buildbysuyog-ai-connections-hub' ), $code, $message ) );
		}
		return is_array( $body ) ? $body : array();
	}

	/**
	 * Chat through the WordPress AI Client (WordPress 7.0+).
	 *
	 * @param array $messages Messages.
	 * @param array $args     Options.
	 * @return string|WP_Error
	 */
	private static function chat_wp_ai( $messages, $args ) {
		$system = '';
		$lines  = array();
		foreach ( (array) $messages as $message ) {
			$role    = isset( $message['role'] ) ? $message['role'] : 'user';
			$content = isset( $message['content'] ) ? (string) $message['content'] : '';
			if ( 'system' === $role ) {
				$system .= ( '' === $system ? '' : "\n\n" ) . $content;
			} else {
				$lines[] = array( $role, $content );
			}
		}
		// A single turn is sent as is; a conversation is sent as a transcript.
		if ( 1 === count( $lines ) ) {
			$prompt = $lines[0][1];
		} else {
			$prompt = '';
			foreach ( $lines as $line ) {
				$prompt .= ( 'assistant' === $line[0] ? 'Assistant: ' : 'User: ' ) . $line[1] . "\n\n";
			}
			$prompt .= 'Assistant:';
		}
		if ( '' === trim( $prompt ) ) {
			return new WP_Error( 'aichub_empty', __( 'The prompt is empty.', 'buildbysuyog-ai-connections-hub' ) );
		}
		$builder = wp_ai_client_prompt( $prompt )->using_max_tokens( (int) $args['max_tokens'] );
		if ( '' !== $system ) {
			$builder = $builder->using_system_instruction( $system );
		}
		if ( null !== $args['temperature'] ) {
			$builder = $builder->using_temperature( (float) $args['temperature'] );
		}
		if ( ! empty( $args['model'] ) ) {
			$builder = $builder->using_model_preference( (string) $args['model'] );
		}
		$text = $builder->generate_text();
		return is_wp_error( $text ) ? $text : (string) $text;
	}

	/**
	 * Send a chat request and return the reply text.
	 *
	 * @param string $slug     Provider slug.
	 * @param array  $messages Messages.
	 * @param array  $args     Options.
	 * @return string|WP_Error
	 */
	public static function chat( $slug, $messages, $args = array() ) {
		$svc = self::get_connected( $slug );
		if ( ! $svc ) {
			return new WP_Error( 'aichub_not_connected', __( 'That AI service is not connected or is turned off.', 'buildbysuyog-ai-connections-hub' ) );
		}
		$args  = wp_parse_args(
			$args,
			array(
				'model'       => $svc['model'],
				'max_tokens'  => 1024,
				'temperature' => null,
				'timeout'     => 60,
			)
		);
		$model = $args['model'];
		if ( 'wp_ai' === $svc['style'] ) {
			return self::chat_wp_ai( $messages, $args );
		}
		if ( '' === $model ) {
			return new WP_Error( 'aichub_no_model', __( 'Choose a default model for this service first.', 'buildbysuyog-ai-connections-hub' ) );
		}

		$system = '';
		$turns  = array();
		foreach ( (array) $messages as $message ) {
			$role    = isset( $message['role'] ) ? $message['role'] : 'user';
			$content = isset( $message['content'] ) ? (string) $message['content'] : '';
			if ( 'system' === $role ) {
				$system .= ( '' === $system ? '' : "\n\n" ) . $content;
				continue;
			}
			$turns[] = array(
				'role'    => 'assistant' === $role ? 'assistant' : 'user',
				'content' => $content,
			);
		}

		if ( 'anthropic' === $svc['style'] ) {
			$url  = $svc['base_url'] . '/messages';
			$body = array(
				'model'      => $model,
				'max_tokens' => (int) $args['max_tokens'],
				'messages'   => $turns,
			);
			if ( '' !== $system ) {
				$body['system'] = $system;
			}
		} elseif ( 'gemini' === $svc['style'] ) {
			$url      = $svc['base_url'] . '/models/' . rawurlencode( $model ) . ':generateContent';
			$contents = array();
			foreach ( $turns as $turn ) {
				$contents[] = array(
					'role'  => 'assistant' === $turn['role'] ? 'model' : 'user',
					'parts' => array( array( 'text' => $turn['content'] ) ),
				);
			}
			$body = array(
				'contents'         => $contents,
				'generationConfig' => array( 'maxOutputTokens' => (int) $args['max_tokens'] ),
			);
			if ( '' !== $system ) {
				$body['systemInstruction'] = array( 'parts' => array( array( 'text' => $system ) ) );
			}
		} else {
			$url = $svc['base_url'] . '/chat/completions';
			if ( '' !== $system ) {
				array_unshift(
					$turns,
					array(
						'role'    => 'system',
						'content' => $system,
					)
				);
			}
			$body = array(
				'model'      => $model,
				'messages'   => $turns,
				'max_tokens' => (int) $args['max_tokens'],
			);
		}
		if ( null !== $args['temperature'] && 'gemini' !== $svc['style'] ) {
			$body['temperature'] = (float) $args['temperature'];
		}

		$result = self::parse(
			wp_remote_post(
				$url,
				array(
					'headers' => self::headers( $svc ),
					'body'    => wp_json_encode( $body ),
					'timeout' => (int) $args['timeout'],
				)
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( 'anthropic' === $svc['style'] ) {
			$text = '';
			foreach ( isset( $result['content'] ) ? (array) $result['content'] : array() as $block ) {
				if ( isset( $block['type'], $block['text'] ) && 'text' === $block['type'] ) {
					$text .= $block['text'];
				}
			}
			return $text;
		}
		if ( 'gemini' === $svc['style'] ) {
			$text = '';
			if ( isset( $result['candidates'][0]['content']['parts'] ) ) {
				foreach ( (array) $result['candidates'][0]['content']['parts'] as $part ) {
					$text .= isset( $part['text'] ) ? $part['text'] : '';
				}
			}
			return $text;
		}
		return isset( $result['choices'][0]['message']['content'] ) ? (string) $result['choices'][0]['message']['content'] : '';
	}
}
