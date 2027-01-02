<?php
/**
 * WP AI Client: WP_AI_Client_Network_Exception class
 *
 * @package WordPress
 * @subpackage AI
 * @since 7.3.0
 */

use WordPress\AiClientDependencies\Psr\Http\Client\NetworkExceptionInterface;
use WordPress\AiClientDependencies\Psr\Http\Message\RequestInterface;

/**
 * PSR-18 exception for a request that the WordPress HTTP API failed to complete.
 *
 * The AI Client SDK converts it to its own NetworkException, which includes the request.
 *
 * @since 7.3.0
 * @internal Intended only to be thrown by WP_AI_Client_HTTP_Client.
 * @access private
 */
class WP_AI_Client_Network_Exception extends RuntimeException implements NetworkExceptionInterface {

	/**
	 * The request that failed.
	 *
	 * @since 7.3.0
	 */
	private RequestInterface $request;

	/**
	 * Constructor.
	 *
	 * @since 7.3.0
	 *
	 * @param string           $message The error message.
	 * @param RequestInterface $request The request that failed.
	 */
	public function __construct( string $message, RequestInterface $request ) {
		parent::__construct( $message );
		$this->request = $request;
	}

	/**
	 * Returns the request that failed.
	 *
	 * @since 7.3.0
	 *
	 * @return RequestInterface The PSR-7 request.
	 */
	public function getRequest(): RequestInterface {
		return $this->request;
	}
}
