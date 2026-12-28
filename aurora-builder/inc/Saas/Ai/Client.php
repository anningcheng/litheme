<?php
namespace Litheme\Saas\Ai;

use Litheme\Saas\Config;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/** OpenAI 兼容 JSON 接口的 HTTP 调用器。 */
final class Client {
	public static function call_llm_json( string $system, string $user ): array|WP_Error {
		$base_setting  = trim( (string) \Litheme\Core\Settings::get( 'saas_ai_base_url', '' ) );
		$model_setting = trim( (string) \Litheme\Core\Settings::get( 'saas_ai_model', '' ) );
		$base  = rtrim( (string) ( $base_setting ?: getenv( 'LITHEME_AI_BASE_URL' ) ?: get_option( 'lt_saas_ai_base_url', 'https://api.openai.com/v1' ) ), '/' );
		$model = (string) ( $model_setting ?: getenv( 'LITHEME_AI_MODEL' ) ?: get_option( 'lt_saas_ai_model', 'gpt-4o-mini' ) );
		$resp  = wp_remote_post(
			$base . '/chat/completions',
			array(
				'timeout' => 35,
				'headers' => array(
					'Authorization' => 'Bearer ' . Credits::api_key(),
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'           => $model,
						'temperature'     => 0.7,
						'response_format' => array( 'type' => 'json_object' ),
						'messages'        => array(
							array( 'role' => 'system', 'content' => $system ),
							array( 'role' => 'user', 'content' => $user ),
						),
					)
				),
			)
		);
		if ( is_wp_error( $resp ) || 200 !== wp_remote_retrieve_response_code( $resp ) ) {
			return new WP_Error( 'lt_ai_upstream_error', 'AI 模型服务暂时不可用。' );
		}
		$body    = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		$content = (string) ( $body['choices'][0]['message']['content'] ?? '' );
		$data    = json_decode( $content, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'lt_ai_parse_error', 'AI 返回结构无法解析。' );
		}
		return array(
			'model' => $model,
			'data'  => $data,
			'usage' => array(
				'prompt'     => (int) ( $body['usage']['prompt_tokens'] ?? 0 ),
				'completion' => (int) ( $body['usage']['completion_tokens'] ?? 0 ),
			),
		);
	}
}
