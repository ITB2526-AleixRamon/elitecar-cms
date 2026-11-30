<?php
/**
 * Client HTTP mínim per a l'API /api/generate d'Ollama (Tasques 3 i 4).
 *
 * Fa servir wp_remote_post() (l'API HTTP de WordPress) en lloc de cURL directe:
 * respecta el proxy i els certificats configurats a WordPress i retorna errors
 * com a WP_Error, que tractem igual que una resposta no-200.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ECS_Ollama_Client {

	private string $api_url;
	private string $model;
	private int $timeout;
	private float $temperature;

	public function __construct( ?array $settings = null ) {
		$s                 = $settings ?? ECS_Settings::all();
		$this->api_url     = (string) $s['api_url'];
		$this->model       = (string) $s['model'];
		$this->timeout     = (int) $s['timeout'];
		$this->temperature = (float) $s['temperature'];
	}

	/**
	 * Envia un prompt i retorna el text generat.
	 *
	 * Paràmetres clau del cos de la petició:
	 *  - stream=false: volem la resposta sencera en un sol JSON, no a trossos.
	 *  - think=false: els models amb "raonament" (qwen3) no escriuen el bloc <think>.
	 *    Si el model no ho admet, Ollama retorna un error i reintentem sense aquest camp.
	 *  - format: un JSON Schema; Ollama obliga el model a respondre amb aquesta
	 *    forma exacta (p. ex. un enum amb les etiquetes permeses).
	 *  - options.num_predict: límit de tokens de sortida; talla respostes infinites.
	 *
	 * @param array<string,mixed>|null $format JSON Schema o null per a text lliure
	 * @return array{ok:bool,text:string,error:string,ms:int}
	 */
	public function generate( string $prompt, ?array $format = null, int $max_tokens = 120 ): array {
		$body = array(
			'model'   => $this->model,
			'prompt'  => $prompt,
			'stream'  => false,
			'think'   => false,
			'options' => array(
				'temperature' => $this->temperature,
				'num_predict' => $max_tokens,
			),
		);
		if ( null !== $format ) {
			$body['format'] = $format;
		}

		$result = $this->post( $body );

		// Alguns models antics no accepten el camp "think": reintent net, una sola vegada.
		if ( ! $result['ok'] && false !== stripos( $result['error'], 'think' ) ) {
			unset( $body['think'] );
			$result = $this->post( $body );
		}
		return $result;
	}

	/** @param array<string,mixed> $body */
	private function post( array $body ): array {
		$start    = microtime( true );
		$response = wp_remote_post(
			$this->api_url,
			array(
				'timeout' => $this->timeout,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);
		$ms = (int) round( ( microtime( true ) - $start ) * 1000 );

		if ( is_wp_error( $response ) ) {
			// Ollama apagat, DNS incorrecte, timeout...
			return array( 'ok' => false, 'text' => '', 'error' => 'Connexió: ' . $response->get_error_message(), 'ms' => $ms );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code ) {
			$detail = is_array( $data ) && isset( $data['error'] ) ? (string) $data['error'] : 'sense detall';
			return array( 'ok' => false, 'text' => '', 'error' => "HTTP {$code}: {$detail}", 'ms' => $ms );
		}
		if ( ! is_array( $data ) || ! isset( $data['response'] ) || ! is_string( $data['response'] ) ) {
			return array( 'ok' => false, 'text' => '', 'error' => 'Resposta d\'Ollama sense el camp "response"', 'ms' => $ms );
		}

		return array( 'ok' => true, 'text' => $data['response'], 'error' => '', 'ms' => $ms );
	}

	/**
	 * Prova de connexió per al botó del panell: consulta /api/tags (models instal·lats)
	 * al mateix servidor que l'URL configurada i comprova si el model hi és.
	 *
	 * @return array{ok:bool,message:string,models:string[]}
	 */
	public function check(): array {
		$parts = wp_parse_url( $this->api_url );
		if ( ! $parts || empty( $parts['host'] ) ) {
			return array( 'ok' => false, 'message' => 'URL no vàlida', 'models' => array() );
		}
		$base = ( $parts['scheme'] ?? 'http' ) . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );

		$response = wp_remote_get( $base . '/api/tags', array( 'timeout' => 10 ) );
		if ( is_wp_error( $response ) ) {
			return array( 'ok' => false, 'message' => $response->get_error_message(), 'models' => array() );
		}
		$data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$models = array();
		foreach ( (array) ( $data['models'] ?? array() ) as $m ) {
			if ( isset( $m['name'] ) ) {
				$models[] = (string) $m['name'];
			}
		}
		$installed = in_array( $this->model, $models, true ) || in_array( $this->model . ':latest', $models, true );

		return array(
			'ok'      => $installed,
			'message' => $installed ? 'Model disponible' : 'Ollama respon, però el model «' . $this->model . '» no està descarregat',
			'models'  => $models,
		);
	}
}
