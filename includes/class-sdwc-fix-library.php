<?php
/**
 * Fix library: loads entries, matches them to issues, AI fallback.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SDWC_Fix_Library {

	/** @var SDWC_Fix_Library|null */
	private static $instance = null;

	/** @var array */
	private $entries = array();

	/**
	 * Singleton.
	 *
	 * @return SDWC_Fix_Library
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Load entries from data files (filterable).
	 */
	private function __construct() {
		$entries = array();
		foreach ( array( 'fix-library-data-1.php', 'fix-library-data-2.php' ) as $file ) {
			$path = SDWC_PLUGIN_DIR . 'includes/fixes/' . $file;
			if ( file_exists( $path ) ) {
				$data = include $path;
				if ( is_array( $data ) ) {
					$entries = array_merge( $entries, $data );
				}
			}
		}
		/**
		 * Filter the fix library. Developers can add entries.
		 *
		 * @param array $entries Fix entries.
		 */
		$this->entries = apply_filters( 'sdwc_fix_library', $entries );
	}

	/**
	 * All entries.
	 *
	 * @return array
	 */
	public function all() {
		return $this->entries;
	}

	/**
	 * Find an entry by id.
	 *
	 * @param string $id Entry id.
	 * @return array|null
	 */
	public function get( $id ) {
		foreach ( $this->entries as $entry ) {
			if ( isset( $entry['id'] ) && $id === $entry['id'] ) {
				return $entry;
			}
		}
		return null;
	}

	/**
	 * Match an entry against an issue.
	 *
	 * @param array  $issue Issue array.
	 * @param string $callback_key Optional callback key supplied by the scanner.
	 * @return array|null
	 */
	public function match( $issue, $callback_key = '' ) {
		$text = ( isset( $issue['title'] ) ? $issue['title'] : '' ) . "\n" . ( isset( $issue['evidence'] ) ? $issue['evidence'] : '' );
		foreach ( $this->entries as $entry ) {
			if ( empty( $entry['match'] ) || ! is_array( $entry['match'] ) ) {
				continue;
			}
			$match = $entry['match'];
			if ( 'log_regex' === $match['type'] && ! empty( $match['pattern'] ) ) {
				if ( preg_match( '/' . $match['pattern'] . '/i', $text ) ) {
					return $entry;
				}
			}
			if ( 'callback' === $match['type'] && '' !== $callback_key && isset( $match['key'] ) && $callback_key === $match['key'] ) {
				return $entry;
			}
			if ( 'callback' === $match['type'] && isset( $match['key'] ) && isset( $issue['fix_key'] ) && $match['key'] === $issue['fix_key'] ) {
				return $entry;
			}
		}
		return null;
	}

	/**
	 * Attach fix guidance to an issue array (in place, returns enriched issue).
	 *
	 * @param array $issue Issue array.
	 * @return array
	 */
	public function enrich( $issue ) {
		$key   = isset( $issue['fix_key'] ) ? $issue['fix_key'] : '';
		$entry = $this->match( $issue, $key );
		if ( ! $entry ) {
			return $issue;
		}
		$issue['fix_steps']      = isset( $entry['steps'] ) ? $entry['steps'] : array();
		$issue['developer_steps'] = isset( $entry['developer_steps'] ) ? $entry['developer_steps'] : array();
		$issue['admin_path']     = isset( $entry['admin_path'] ) ? $entry['admin_path'] : '';
		$issue['verify']         = isset( $entry['verify'] ) ? $entry['verify'] : '';
		$issue['risk']           = isset( $entry['risk'] ) ? $entry['risk'] : 'low';
		$issue['backup_warning'] = ! empty( $entry['backup_warning'] );
		$issue['explanation']    = isset( $entry['explanation'] ) ? $entry['explanation'] : $issue['description'];
		$issue['causes']         = isset( $entry['causes'] ) ? $entry['causes'] : array();
		if ( ! empty( $entry['docs'] ) ) {
			$issue['docs_links'] = array_merge( (array) $issue['docs_links'], (array) $entry['docs'] );
		}
		if ( empty( $issue['severity'] ) || 'info' === $issue['severity'] ) {
			$issue['severity'] = $entry['severity'];
		}
		return $issue;
	}

	/**
	 * Optional AI suggestion for an issue with no library match.
	 * Only runs when the user enabled it, pasted a key, and consented per-request.
	 * Returns null when disabled; never logs the key; sends sanitized evidence only.
	 *
	 * @param array $issue Issue array.
	 * @return string|null AI text, or null.
	 */
	public function ai_suggest( $issue ) {
		$settings = sdwc_get_settings();
		if ( empty( $settings['ai_enabled'] ) || empty( $settings['ai_api_key'] ) ) {
			return null;
		}
		$key = sdwc_decrypt( $settings['ai_api_key'] );
		if ( '' === $key ) {
			return null;
		}
		$prompt = "WordPress/WooCommerce issue. Title: " . sdwc_mask_secrets( (string) $issue['title'] ) . ". Evidence (sanitized): " . sdwc_mask_secrets( substr( (string) $issue['evidence'], 0, 1000 ) ) . ". Give a short plain-language diagnosis, likely causes, and numbered fix steps. Do not invent file paths.";
		$body   = array(
			'model'    => 'gpt-4o-mini',
			'messages' => array(
				array( 'role' => 'system', 'content' => 'You are a WordPress/WooCommerce support engineer. Be concise and practical.' ),
				array( 'role' => 'user', 'content' => $prompt ),
			),
			'max_tokens' => 600,
		);
		if ( 'claude' === $settings['ai_provider'] ) {
			$response = wp_remote_post(
				'https://api.anthropic.com/v1/messages',
				array(
					'timeout' => 30,
					'headers' => array(
						'x-api-key'         => $key,
						'anthropic-version' => '2023-06-01',
						'Content-Type'      => 'application/json',
					),
					'body'    => wp_json_encode( array(
						'model'      => 'claude-3-haiku-20240307',
						'max_tokens' => 600,
						'messages'   => array( array( 'role' => 'user', 'content' => $prompt ) ),
					) ),
				)
			);
			if ( is_wp_error( $response ) ) {
				return null;
			}
			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			return isset( $data['content'][0]['text'] ) ? (string) $data['content'][0]['text'] : null;
		}
		$response = wp_remote_post(
			'https://api.openai.com/v1/chat/completions',
			array(
				'timeout' => 30,
				'headers' => array(
					'Authorization' => 'Bearer ' . $key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return null;
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		return isset( $data['choices'][0]['message']['content'] ) ? (string) $data['choices'][0]['message']['content'] : null;
	}
}
