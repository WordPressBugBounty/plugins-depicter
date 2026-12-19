<?php
namespace Depicter\Services;

use Averta\WordPress\Utility\JSON;
use Depicter\GuzzleHttp\Exception\GuzzleException;

class ClientService
{
	/**
	 * ClientService constructor.
	 */
	public function __construct(){
		if ( empty( \Depicter::options()->get( 'version_initial' ) ) ) {
			\Depicter::options()->set( 'version_initial', DEPICTER_VERSION );
		}
	}

	/**
	 * Stable site home URL for API User-Agent identity.
	 *
	 * Uses the raw WordPress `home` option (not language-filtered get_home_url())
	 * so admin and cron always send the same string. Applies set_url_scheme() the
	 * same way get_home_url() does, so http/https does not flip vs older plugin versions.
	 *
	 * @return string
	 */
	public function getStableHomeUrl() {
		$home = get_option( 'home' );
		if ( empty( $home ) ) {
			$home = get_option( 'siteurl' );
		}
		if ( empty( $home ) ) {
			return untrailingslashit( get_home_url() );
		}

		return untrailingslashit( set_url_scheme( $home ) );
	}

	/**
	 * Register client info
	 *
	 * @return void
	 */
	public function authorize() {

		if (
			\Depicter::cache('base')->get( 'is_client_registered' ) &&
			\Depicter::auth()->getClientKey()
		) {
			return;
		}

		$params = [
			'form_params' => [
				'version'           => DEPICTER_VERSION,
				'version_initial'   => \Depicter::options()->get('version_initial'),
				'info'              => \Depicter::options()->get('info')
			]
		];

		try{
			$response = \Depicter::remote()->post( 'v2/client/register', $params );

			$payload = JSON::decode( $response->getBody(), true );

			if ( ! empty( $payload['client_key'] ) ) {
				\Depicter::options()->set( 'client_key', $payload['client_key'] );
			} elseif ( ! empty( $payload['errors'] ) ) {
				\Depicter::options()->set('register_error_message', $payload['errors'] );
			}

			\Depicter::cache('base')->set( 'is_client_registered', true, DAY_IN_SECONDS );

		} catch ( GuzzleException|\Exception $e ) {
			\Depicter::options()->set('register_error_message', $e->getMessage() );
		}
	}

	/**
	 * Get refresh token
	 *
	 * @param bool $force_check
	 * @return string|bool
	 */
	public function getRefreshToken( $force_check = false ) {

		$refreshToken =  \Depicter::cache('base')->get( 'refresh_token', '' );
		if ( !empty( $refreshToken ) && ! $force_check ) {
			return $refreshToken;
		}

		try{

			$params = [
				'timeout'     => 10,
				'form_params' => [
					'version'           => DEPICTER_VERSION,
					'version_initial'   => \Depicter::options()->get('version_initial'),
				]
			];

			$response = \Depicter::remote()->post( 'v2/token/refresh', $params );

			$payload = JSON::decode( $response->getBody(), true );

			if ( ! isset( $payload['errors'] ) && !empty( $payload['refreshToken'] ) ) {
				if ( ! empty( $payload['clientKey'] ) ) {
					\Depicter::options()->set( 'client_key', $payload['clientKey'] );
					\Depicter::cache('base')->set( 'is_client_registered', true, DAY_IN_SECONDS );
				}
				\Depicter::cache('base')->set( 'refresh_token',  $payload['refreshToken'], DAY_IN_SECONDS );
				return $payload['refreshToken'];
			}
		} catch ( GuzzleException|\Exception $e ) {
			\Depicter::options()->set('refresh_token_error_message', $e->getMessage() );
		}

		return false;
	}

	/**
	 * Get access token
	 *
	 * @param bool $force_check
	 * @return string|bool
	 */
	public function getAccessToken( $force_check = false ) {

		$accessToken =  \Depicter::cache('base')->get( 'access_token', '' );
		if ( !empty( $accessToken ) && ! $force_check ) {
			return $accessToken;
		}

		try{

			$response = \Depicter::remote()->post( 'v2/token/access', [
				'timeout'     => 10,
				'form_params' => [
					'refresh_token' => $this->getRefreshToken( $force_check )
				]
			] );

			$payload = JSON::decode( $response->getBody(), true );

			if ( ! isset( $payload['errors'] ) && !empty( $payload['accessToken'] ) ) {
				\Depicter::cache('base')->set( 'access_token',  $payload['accessToken'], DAY_IN_SECONDS );
				return $payload['accessToken'];
			}
		} catch ( GuzzleException|\Exception $e ) {
			\Depicter::options()->set('access_token_error_message', $e->getMessage() );
		}

		return false;
	}

	/**
	 * Get id token
	 *
	 * @return string|bool
	 */
	public function getIdToken() {

		$idToken =  \Depicter::cache('base')->get( 'id_token', '' );
		if ( !empty( $idToken ) ) {
			return $idToken;
		}

		try{

			$response = \Depicter::remote()->post( 'v2/token/id' );

			$payload = JSON::decode( $response->getBody(), true );

			if ( ! isset( $payload['errors'] ) && !empty( $payload['idToken'] ) ) {
				\Depicter::cache('base')->set( 'id_token',  $payload['idToken'], MONTH_IN_SECONDS );
				return $payload['idToken'];
			}
		} catch ( GuzzleException|\Exception $e ) {
			\Depicter::options()->set('id_token_error_message', $e->getMessage() );
		}

		return false;
	}

	/**
	 * Send user feedback
	 *
	 * @param  array  $bodyParams
	 *
	 * @return bool
	 * @throws GuzzleException
	 */
	public function reportIssue( $bodyParams = [] ) {
		$response = \Depicter::remote()->post( 'v1/report/issue', [
			'form_params' => $bodyParams
		]);
		return $response->getStatusCode() == 200;
	}

	/**
	 * Send user error reports
	 *
	 * @param  array  $bodyParams
	 *
	 * @return bool
	 * @throws GuzzleException
	 */
	public function reportError( $bodyParams = [] ) {
		$response = \Depicter::remote()->post( 'v1/report/error', [
			'form_params' => $bodyParams
		]);
		return $response->getStatusCode() == 200;
	}

	/**
	 * send subscriber
	 * @param  array  $bodyParams
	 *
	 * @return bool
	 * @throws GuzzleException
	 */
	public function subscribe( $bodyParams = [] ) {
		$response = \Depicter::remote()->post( 'v1/subscriber/store', [
			'form_params' => $bodyParams
		]);
		return $response->getStatusCode() == 200;
	}


	/**
	 * How long a paid installation keeps its PRO tier after the license server first reports it
	 * as not active. A single negative answer (a renewal still being processed, a temporary
	 * members area error) must not remove PRO from a customer who has paid.
	 */
	const DOWNGRADE_DELAY = DAY_IN_SECONDS;

	/**
	 * Validate user activation status
	 */
	public function validateActivation() {
		try {
			$response = \Depicter::remote()->post( 'v1/client/validate/activation' );
			$info = JSON::decode( $response->getBody(), true);

			return $this->applyActivationResponse( is_array( $info ) ? $info : [] );

		} catch ( GuzzleException $exception ) {
			\Depicter::options()->set('activation_error_message'  , $exception->getMessage() );
			\Depicter::options()->set('connection_error_message'  , $exception->getMessage() );
		}

		return false;
	}

	/**
	 * Store the result of an activation validation
	 *
	 * @param array $info Response body of the validation endpoint
	 *
	 * @return bool whether the installation is activated
	 */
	public function applyActivationResponse( array $info ) {

		// no usable answer (connection problem on the license server side): keep current state
		if( ! array_key_exists( 'success', $info ) || is_null( $info['success'] ) ){
			\Depicter::options()->set('activation_error_message', '' );

			if( ! empty( $info['log'] ) ) {
				\Depicter::options()->set('activation_log_message', $info['log'] );
			}
			return false;
		}

		if ( ! empty( $info['data'] ) && is_array( $info['data'] ) ) {
			$data     = $info['data'];
			$isActive = ( $data['status'] ?? '' ) === 'active' && ! empty( $data['user_tier'] );

			if ( ! $isActive && $this->shouldDelayDowngrade() ) {
				\Depicter::options()->set( 'activation_log_message', ( $info['log'] ?? '' ) . ' [downgrade delayed]' );
				return true;
			}

			\Depicter::options()->delete( 'activation_negative_since' );
			\Depicter::options()->set('subscription_status', $data['status'] ?? '' );

			if ( !empty( $data['expires_at'] ) ) {
				\Depicter::options()->set('subscription_expires_at', $data['expires_at'] );
			}

			if ( !empty( $data['subscription_id'] ) ) {
				\Depicter::options()->set('subscription_id', $data['subscription_id'] );
			}

			if ( array_key_exists( 'manual_renew', $data ) && ! is_null( $data['manual_renew'] ) ) {
				\Depicter::options()->set('manual_renew', (bool) $data['manual_renew'] );
			}

			if ( empty( \Depicter::options()->get('initial_date', '') ) && !empty( $data['created_at'] ) ) {
				\Depicter::options()->set('initial_date', $data['created_at'] );
			}

			\Depicter::options()->set('user_tier', $data['user_tier'] ?? '' );
			\Depicter::options()->set('activation_error_message', '' );

			if( ! empty( $info['log'] ) ) {
				\Depicter::options()->set('activation_log_message', $info['log'] );
			}

			return $isActive;
		}

		if( ! empty( $info['log'] ) ) {
			\Depicter::options()->set('activation_log_message', $info['log'] );
		}

		return $info['success'] == 1;
	}

	/**
	 * Whether a "not active" answer should be ignored for now because the installation is paid
	 * and the first negative answer is more recent than DOWNGRADE_DELAY.
	 *
	 * @return bool
	 */
	protected function shouldDelayDowngrade() {
		if ( ! \Depicter::auth()->isPaid() ) {
			return false;
		}

		$negativeSince = (int) \Depicter::options()->get( 'activation_negative_since', 0 );
		if ( ! $negativeSince ) {
			\Depicter::options()->set( 'activation_negative_since', time() );
			return true;
		}

		return ( time() - $negativeSince ) < self::DOWNGRADE_DELAY;
	}

	/**
	 * check if user is new or not
	 * @return bool
	 */
	public function isNewClient() {
		$initialDate = \Depicter::options()->get('initial_date', '');
		if( empty( $initialDate ) || ( time() - strtotime( $initialDate ) <= 2 * DAY_IN_SECONDS ) ){
			return empty( \Depicter::documentRepository()->all( [ 'id' ] ) );
		}

		return false;
	}

}
