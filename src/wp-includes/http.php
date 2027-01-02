<?php
/**
 * Core HTTP Request API
 *
 * Standardizes the HTTP requests for WordPress. Handles cookies, gzip encoding and decoding, chunk
 * decoding, if HTTP 1.1 and various other difficult HTTP protocol implementations.
 *
 * @package WordPress
 * @subpackage HTTP
 */

/**
 * Returns the initialized WP_Http Object
 *
 * @since 2.7.0
 * @access private
 *
 * @return WP_Http HTTP Transport object.
 */
function _wp_http_get_object() {
	static $http = null;

	if ( is_null( $http ) ) {
		$http = new WP_Http();
	}
	return $http;
}

/**
 * Retrieves the raw response from a safe HTTP request.
 *
 * This function is ideal when the HTTP request is being made to an arbitrary
 * URL. The URL, and every URL it redirects to, are validated with wp_http_validate_url()
 * to avoid Server Side Request Forgery attacks (SSRF).
 *
 * The only supported protocols are `http` and `https`.
 *
 * @since 3.6.0
 *
 * @see wp_remote_request() For more information on the response array format.
 * @see WP_Http::request() For default arguments information.
 * @see wp_http_validate_url() For more information about how the URL is validated.
 *
 * @link https://owasp.org/www-community/attacks/Server_Side_Request_Forgery
 *
 * @param string $url  URL to retrieve.
 * @param array  $args Optional. Request arguments. Default empty array.
 *                     See WP_Http::request() for information on accepted arguments.
 * @return array|WP_Error The response or WP_Error on failure.
 *                        See WP_Http::request() for information on return value.
 *
 * @phpstan-return array{
 *     headers: \WpOrg\Requests\Utility\CaseInsensitiveDictionary|array<string, string>,
 *     body: string,
 *     response: array{code: int|false, message: string|false},
 *     cookies: WP_Http_Cookie[],
 *     filename?: string|null,
 *     http_response?: WP_HTTP_Requests_Response|null,
 * }|WP_Error
 */
function wp_safe_remote_request( $url, $args = array() ) {
	$args['reject_unsafe_urls'] = true;
	$http                       = _wp_http_get_object();
	return $http->request( $url, $args );
}

/**
 * Retrieves the raw response from a safe HTTP request using the GET method.
 *
 * This function is ideal when the HTTP request is being made to an arbitrary
 * URL. The URL, and every URL it redirects to, are validated with wp_http_validate_url()
 * to avoid Server Side Request Forgery attacks (SSRF).
 *
 * The only supported protocols are `http` and `https`.
 *
 * @since 3.6.0
 *
 * @see wp_remote_request() For more information on the response array format.
 * @see WP_Http::request() For default arguments information.
 * @see wp_http_validate_url() For more information about how the URL is validated.
 *
 * @link https://owasp.org/www-community/attacks/Server_Side_Request_Forgery
 *
 * @param string $url  URL to retrieve.
 * @param array  $args Optional. Request arguments. Default empty array.
 *                     See WP_Http::request() for information on accepted arguments.
 * @return array|WP_Error The response or WP_Error on failure.
 *                        See WP_Http::request() for information on return value.
 *
 * @phpstan-return array{
 *     headers: \WpOrg\Requests\Utility\CaseInsensitiveDictionary|array<string, string>,
 *     body: string,
 *     response: array{code: int|false, message: string|false},
 *     cookies: WP_Http_Cookie[],
 *     filename?: string|null,
 *     http_response?: WP_HTTP_Requests_Response|null,
 * }|WP_Error
 */
function wp_safe_remote_get( $url, $args = array() ) {
	$args['reject_unsafe_urls'] = true;
	$http                       = _wp_http_get_object();
	return $http->get( $url, $args );
}

/**
 * Retrieves the raw response from a safe HTTP request using the POST method.
 *
 * This function is ideal when the HTTP request is being made to an arbitrary
 * URL. The URL, and every URL it redirects to, are validated with wp_http_validate_url()
 * to avoid Server Side Request Forgery attacks (SSRF).
 *
 * The only supported protocols are `http` and `https`.
 *
 * @since 3.6.0
 *
 * @see wp_remote_request() For more information on the response array format.
 * @see WP_Http::request() For default arguments information.
 * @see wp_http_validate_url() For more information about how the URL is validated.
 *
 * @link https://owasp.org/www-community/attacks/Server_Side_Request_Forgery
 *
 * @param string $url  URL to retrieve.
 * @param array  $args Optional. Request arguments. Default empty array.
 *                     See WP_Http::request() for information on accepted arguments.
 * @return array|WP_Error The response or WP_Error on failure.
 *                        See WP_Http::request() for information on return value.
 *
 * @phpstan-return array{
 *     headers: \WpOrg\Requests\Utility\CaseInsensitiveDictionary|array<string, string>,
 *     body: string,
 *     response: array{code: int|false, message: string|false},
 *     cookies: WP_Http_Cookie[],
 *     filename?: string|null,
 *     http_response?: WP_HTTP_Requests_Response|null,
 * }|WP_Error
 */
function wp_safe_remote_post( $url, $args = array() ) {
	$args['reject_unsafe_urls'] = true;
	$http                       = _wp_http_get_object();
	return $http->post( $url, $args );
}

/**
 * Retrieves the raw response from a safe HTTP request using the HEAD method.
 *
 * This function is ideal when the HTTP request is being made to an arbitrary
 * URL. The URL, and every URL it redirects to, are validated with wp_http_validate_url()
 * to avoid Server Side Request Forgery attacks (SSRF).
 *
 * The only supported protocols are `http` and `https`.
 *
 * @since 3.6.0
 *
 * @see wp_remote_request() For more information on the response array format.
 * @see WP_Http::request() For default arguments information.
 * @see wp_http_validate_url() For more information about how the URL is validated.
 *
 * @link https://owasp.org/www-community/attacks/Server_Side_Request_Forgery
 *
 * @param string $url  URL to retrieve.
 * @param array  $args Optional. Request arguments. Default empty array.
 *                     See WP_Http::request() for information on accepted arguments.
 * @return array|WP_Error The response or WP_Error on failure.
 *                        See WP_Http::request() for information on return value.
 *
 * @phpstan-return array{
 *     headers: \WpOrg\Requests\Utility\CaseInsensitiveDictionary|array<string, string>,
 *     body: string,
 *     response: array{code: int|false, message: string|false},
 *     cookies: WP_Http_Cookie[],
 *     filename?: string|null,
 *     http_response?: WP_HTTP_Requests_Response|null,
 * }|WP_Error
 */
function wp_safe_remote_head( $url, $args = array() ) {
	$args['reject_unsafe_urls'] = true;
	$http                       = _wp_http_get_object();
	return $http->head( $url, $args );
}

/**
 * Performs multiple HTTP requests concurrently using the safe variant of the HTTP API.
 *
 * Like wp_remote_request_multiple(), but every URL is validated to avoid redirection
 * and request forgery attacks. See wp_safe_remote_request().
 *
 * @since 7.3.0
 *
 * @see wp_remote_request_multiple() For information on the request and response format.
 *
 * @param array $requests Requests to send. See {@see wp_remote_request_multiple()}.
 * @param array $options  {
 *     Optional. Options that apply to the batch of requests. See {@see WP_Http::request_multiple()}.
 *     Default empty array.
 *
 *     @type int $concurrency Maximum number of requests to send at once. Default 6.
 * }
 * @return array Responses keyed like $requests. Each is a response array, or a WP_Error on failure.
 *               A value returned by the {@see 'pre_http_request'} filter to short-circuit
 *               a request is passed through unchanged.
 * @phpstan-param array<string|array{ url?: string, args?: string|mixed[] }> $requests
 * @phpstan-return array<array{
 *     headers: \WpOrg\Requests\Utility\CaseInsensitiveDictionary|array<string, string>,
 *     body: string,
 *     response: array{code: int|false, message: string|false},
 *     cookies: WP_Http_Cookie[],
 *     filename?: string|null,
 *     http_response?: WP_HTTP_Requests_Response|null,
 * }|WP_Error>
 */
function wp_safe_remote_request_multiple( array $requests, array $options = array() ): array {
	foreach ( $requests as $id => $request ) {
		if ( ! is_array( $request ) ) {
			$request = array( 'url' => $request );
		}

		$args = $request['args'] ?? array();

		if ( ! is_array( $args ) ) {
			$args = wp_parse_args( $args );
		}

		$args['reject_unsafe_urls'] = true;
		$request['args']            = $args;

		$requests[ $id ] = $request;
	}

	$http = _wp_http_get_object();
	return $http->request_multiple( $requests, $options );
}

/**
 * Performs an HTTP request and returns its response.
 *
 * There are other API functions available which abstract away the HTTP method:
 *
 *  - Default 'GET'  for wp_remote_get()
 *  - Default 'POST' for wp_remote_post()
 *  - Default 'HEAD' for wp_remote_head()
 *
 * Important: If the URL is user-controlled, use `wp_safe_remote_request()` instead.
 *
 * @since 2.7.0
 *
 * @see WP_Http::request() For information on default arguments.
 *
 * @param string $url  URL to retrieve.
 * @param array  $args Optional. Request arguments. Default empty array.
 *                     See WP_Http::request() for information on accepted arguments.
 * @return array|WP_Error The response array or a WP_Error on failure.
 *                        See WP_Http::request() for information on return value.
 *
 * @phpstan-return array{
 *     headers: \WpOrg\Requests\Utility\CaseInsensitiveDictionary|array<string, string>,
 *     body: string,
 *     response: array{code: int|false, message: string|false},
 *     cookies: WP_Http_Cookie[],
 *     filename?: string|null,
 *     http_response?: WP_HTTP_Requests_Response|null,
 * }|WP_Error
 */
function wp_remote_request( $url, $args = array() ) {
	$http = _wp_http_get_object();
	return $http->request( $url, $args );
}

/**
 * Performs an HTTP request using the GET method and returns its response.
 *
 * Important: If the URL is user-controlled, use `wp_safe_remote_get()` instead.
 *
 * @since 2.7.0
 *
 * @see wp_remote_request() For more information on the response array format.
 * @see WP_Http::request() For default arguments information.
 *
 * @param string $url  URL to retrieve.
 * @param array  $args Optional. Request arguments. Default empty array.
 *                     See WP_Http::request() for information on accepted arguments.
 * @return array|WP_Error The response or WP_Error on failure.
 *                        See WP_Http::request() for information on return value.
 *
 * @phpstan-return array{
 *     headers: \WpOrg\Requests\Utility\CaseInsensitiveDictionary|array<string, string>,
 *     body: string,
 *     response: array{code: int|false, message: string|false},
 *     cookies: WP_Http_Cookie[],
 *     filename?: string|null,
 *     http_response?: WP_HTTP_Requests_Response|null,
 * }|WP_Error
 */
function wp_remote_get( $url, $args = array() ) {
	$http = _wp_http_get_object();
	return $http->get( $url, $args );
}

/**
 * Performs an HTTP request using the POST method and returns its response.
 *
 * Important: If the URL is user-controlled, use `wp_safe_remote_post()` instead.
 *
 * @since 2.7.0
 *
 * @see wp_remote_request() For more information on the response array format.
 * @see WP_Http::request() For default arguments information.
 *
 * @param string $url  URL to retrieve.
 * @param array  $args Optional. Request arguments. Default empty array.
 *                     See WP_Http::request() for information on accepted arguments.
 * @return array|WP_Error The response or WP_Error on failure.
 *                        See WP_Http::request() for information on return value.
 *
 * @phpstan-return array{
 *     headers: \WpOrg\Requests\Utility\CaseInsensitiveDictionary|array<string, string>,
 *     body: string,
 *     response: array{code: int|false, message: string|false},
 *     cookies: WP_Http_Cookie[],
 *     filename?: string|null,
 *     http_response?: WP_HTTP_Requests_Response|null,
 * }|WP_Error
 */
function wp_remote_post( $url, $args = array() ) {
	$http = _wp_http_get_object();
	return $http->post( $url, $args );
}

/**
 * Performs an HTTP request using the HEAD method and returns its response.
 *
 * Important: If the URL is user-controlled, use `wp_safe_remote_head()` instead.
 *
 * @since 2.7.0
 *
 * @see wp_remote_request() For more information on the response array format.
 * @see WP_Http::request() For default arguments information.
 *
 * @param string $url  URL to retrieve.
 * @param array  $args Optional. Request arguments. Default empty array.
 *                     See WP_Http::request() for information on accepted arguments.
 * @return array|WP_Error The response or WP_Error on failure.
 *                        See WP_Http::request() for information on return value.
 *
 * @phpstan-return array{
 *     headers: \WpOrg\Requests\Utility\CaseInsensitiveDictionary|array<string, string>,
 *     body: string,
 *     response: array{code: int|false, message: string|false},
 *     cookies: WP_Http_Cookie[],
 *     filename?: string|null,
 *     http_response?: WP_HTTP_Requests_Response|null,
 * }|WP_Error
 */
function wp_remote_head( $url, $args = array() ) {
	$http = _wp_http_get_object();
	return $http->head( $url, $args );
}

/**
 * Performs multiple HTTP requests concurrently and returns their responses.
 *
 * With the cURL transport, the requests are sent side by side rather than one after the
 * other, so a group of requests takes about as long as its slowest request instead of the
 * sum of all of them. See WP_Http::request_multiple() for how the requests are grouped.
 *
 * Each request is filtered, and its response processed, individually as if it had been
 * sent with wp_remote_request().
 *
 * @since 7.3.0
 *
 * @see WP_Http::request_multiple() For information on the request format and the batch options.
 * @see WP_Http::request() For information on accepted request arguments and the response format.
 *
 * @param array $requests Requests to send, keyed by an identifier of the caller's choosing.
 *                        Each request is either a URL string, for a GET request with the
 *                        default arguments, or an array with a 'url' key and an optional
 *                        'args' key holding the request arguments.
 * @param array $options  {
 *     Optional. Options that apply to the batch of requests. See {@see WP_Http::request_multiple()}.
 *     Default empty array.
 *
 *     @type int $concurrency Maximum number of requests to send at once. Default 6.
 * }
 * @return array Responses keyed like $requests. Each is a response array, or a WP_Error on failure.
 *               A value returned by the {@see 'pre_http_request'} filter to short-circuit
 *               a request is passed through unchanged.
 * @phpstan-param array<string|array{ url?: string, args?: string|mixed[] }> $requests
 * @phpstan-return array<array{
 *     headers: \WpOrg\Requests\Utility\CaseInsensitiveDictionary|array<string, string>,
 *     body: string,
 *     response: array{code: int|false, message: string|false},
 *     cookies: WP_Http_Cookie[],
 *     filename?: string|null,
 *     http_response?: WP_HTTP_Requests_Response|null,
 * }|WP_Error>
 */
function wp_remote_request_multiple( array $requests, array $options = array() ): array {
	$http = _wp_http_get_object();
	return $http->request_multiple( $requests, $options );
}

/**
 * Retrieves only the headers from the raw response.
 *
 * @since 2.7.0
 * @since 4.6.0 Return value changed from an array to an WpOrg\Requests\Utility\CaseInsensitiveDictionary instance.
 *
 * @see \WpOrg\Requests\Utility\CaseInsensitiveDictionary
 *
 * @param array|WP_Error $response HTTP response.
 * @return \WpOrg\Requests\Utility\CaseInsensitiveDictionary|array The headers of the response, or empty array
 *                                                                 if incorrect parameter given.
 */
function wp_remote_retrieve_headers( $response ) {
	if ( is_wp_error( $response ) || ! isset( $response['headers'] ) ) {
		return array();
	}

	return $response['headers'];
}

/**
 * Retrieves a single header by name from the raw response.
 *
 * @since 2.7.0
 *
 * @param array|WP_Error $response HTTP response.
 * @param string         $header   Header name to retrieve value from.
 * @return array|string The header(s) value(s). Array if multiple headers with the same name are retrieved.
 *                      Empty string if incorrect parameter given, or if the header doesn't exist.
 */
function wp_remote_retrieve_header( $response, $header ) {
	if ( is_wp_error( $response ) || ! isset( $response['headers'] ) ) {
		return '';
	}

	return $response['headers'][ $header ] ?? '';
}

/**
 * Retrieves only the response code from the raw response.
 *
 * Will return an empty string if incorrect parameter value is given.
 *
 * @since 2.7.0
 *
 * @param array|WP_Error $response HTTP response.
 * @return int|string The response code as an integer. Empty string if incorrect parameter given.
 */
function wp_remote_retrieve_response_code( $response ) {
	if ( is_wp_error( $response ) || ! isset( $response['response'] ) || ! is_array( $response['response'] ) ) {
		return '';
	}

	return $response['response']['code'];
}

/**
 * Retrieves only the response message from the raw response.
 *
 * Will return an empty string if incorrect parameter value is given.
 *
 * @since 2.7.0
 *
 * @param array|WP_Error $response HTTP response.
 * @return string The response message. Empty string if incorrect parameter given.
 */
function wp_remote_retrieve_response_message( $response ) {
	if ( is_wp_error( $response ) || ! isset( $response['response'] ) || ! is_array( $response['response'] ) ) {
		return '';
	}

	return $response['response']['message'];
}

/**
 * Retrieves only the body from the raw response.
 *
 * @since 2.7.0
 *
 * @param array|WP_Error $response HTTP response.
 * @return string The body of the response. Empty string if no body or incorrect parameter given.
 */
function wp_remote_retrieve_body( $response ) {
	if ( is_wp_error( $response ) || ! isset( $response['body'] ) ) {
		return '';
	}

	return $response['body'];
}

/**
 * Retrieves only the cookies from the raw response.
 *
 * @since 4.4.0
 *
 * @param array|WP_Error $response HTTP response.
 * @return WP_Http_Cookie[] An array of `WP_Http_Cookie` objects from the response.
 *                          Empty array if there are none, or the response is a WP_Error.
 */
function wp_remote_retrieve_cookies( $response ) {
	if ( is_wp_error( $response ) || empty( $response['cookies'] ) ) {
		return array();
	}

	return $response['cookies'];
}

/**
 * Retrieves a single cookie by name from the raw response.
 *
 * @since 4.4.0
 *
 * @param array|WP_Error $response HTTP response.
 * @param string         $name     The name of the cookie to retrieve.
 * @return WP_Http_Cookie|string The `WP_Http_Cookie` object, or empty string
 *                               if the cookie is not present in the response.
 */
function wp_remote_retrieve_cookie( $response, $name ) {
	$cookies = wp_remote_retrieve_cookies( $response );

	if ( empty( $cookies ) ) {
		return '';
	}

	foreach ( $cookies as $cookie ) {
		if ( $cookie->name === $name ) {
			return $cookie;
		}
	}

	return '';
}

/**
 * Retrieves a single cookie's value by name from the raw response.
 *
 * @since 4.4.0
 *
 * @param array|WP_Error $response HTTP response.
 * @param string         $name     The name of the cookie to retrieve.
 * @return string The value of the cookie, or empty string
 *                if the cookie is not present in the response.
 */
function wp_remote_retrieve_cookie_value( $response, $name ) {
	$cookie = wp_remote_retrieve_cookie( $response, $name );

	if ( ! ( $cookie instanceof WP_Http_Cookie ) ) {
		return '';
	}

	return $cookie->value ?? '';
}

/**
 * Determines if there is an HTTP Transport that can process this request.
 *
 * @since 3.2.0
 *
 * @param array  $capabilities Array of capabilities to test or a wp_remote_request() $args array.
 * @param string $url          Optional. If given, will check if the URL requires SSL and adds
 *                             that requirement to the capabilities array.
 *
 * @return bool
 */
function wp_http_supports( $capabilities = array(), $url = null ) {
	$capabilities = wp_parse_args( $capabilities );

	$count = count( $capabilities );

	// If we have a numeric $capabilities array, spoof a wp_remote_request() associative $args array.
	if ( $count && count( array_filter( array_keys( $capabilities ), 'is_numeric' ) ) === $count ) {
		$capabilities = array_combine( array_values( $capabilities ), array_fill( 0, $count, true ) );
	}

	if ( $url && ! isset( $capabilities['ssl'] ) ) {
		$scheme = parse_url( $url, PHP_URL_SCHEME );
		if ( 'https' === $scheme || 'ssl' === $scheme ) {
			$capabilities['ssl'] = true;
		}
	}

	return WpOrg\Requests\Requests::has_capabilities( $capabilities );
}

/**
 * Gets the HTTP Origin of the current request.
 *
 * @since 3.4.0
 *
 * @return string URL of the origin. Empty string if no origin.
 */
function get_http_origin() {
	$origin = '';
	if ( ! empty( $_SERVER['HTTP_ORIGIN'] ) ) {
		$origin = $_SERVER['HTTP_ORIGIN'];
	}

	/**
	 * Changes the origin of an HTTP request.
	 *
	 * @since 3.4.0
	 *
	 * @param string $origin The HTTP origin for the request.
	 */
	return apply_filters( 'http_origin', $origin );
}

/**
 * Retrieves list of allowed HTTP origins.
 *
 * @since 3.4.0
 * @since 7.3.0 The insecure origin for the admin or home URL is only allowed when that URL does not use HTTPS.
 *
 * @return string[] Array of origin URLs.
 *
 * @phpstan-return array<non-falsy-string>
 */
function get_allowed_http_origins() {
	/*
	 * Use the configured schemes, because the scheme that admin_url() and home_url()
	 * return by default can depend on whether the current request uses HTTPS.
	 */
	$admin_scheme = force_ssl_admin() ? 'https' : parse_url( get_option( 'siteurl' ), PHP_URL_SCHEME );
	$home_scheme  = parse_url( get_option( 'home' ), PHP_URL_SCHEME );

	$parsed_urls = array(
		parse_url( admin_url( '', $admin_scheme ) ),
		parse_url( home_url( '', $home_scheme ) ),
	);

	// @todo Preserve port?
	$allowed_origins = array();

	foreach ( $parsed_urls as $parsed_url ) {
		if ( ! is_array( $parsed_url ) || ! isset( $parsed_url['host'] ) ) {
			continue;
		}
		$allowed_origins[] = 'https://' . $parsed_url['host'];

		// An insecure origin is only allowed when the URL is not served over HTTPS.
		if ( isset( $parsed_url['scheme'] ) && 'https' !== $parsed_url['scheme'] ) {
			$allowed_origins[] = 'http://' . $parsed_url['host'];
		}
	}

	$allowed_origins = array_values( array_unique( $allowed_origins ) );

	/**
	 * Changes the origin types allowed for HTTP requests.
	 *
	 * @since 3.4.0
	 * @since 7.3.0 The insecure origin for the admin or home URL is only included when that URL does not use HTTPS.
	 *
	 * @param string[] $allowed_origins Array of allowed HTTP origins.
	 *
	 * @phpstan-param array<non-falsy-string> $allowed_origins
	 */
	return apply_filters( 'allowed_http_origins', $allowed_origins );
}

/**
 * Determines if the HTTP origin is an authorized one.
 *
 * @since 3.4.0
 *
 * @param string|null $origin Origin URL. If not provided, the value of get_http_origin() is used.
 * @return string Origin URL if allowed, empty string if not.
 */
function is_allowed_http_origin( $origin = null ) {
	$origin_arg = $origin;

	if ( null === $origin ) {
		$origin = get_http_origin();
	}

	if ( $origin && ! in_array( $origin, get_allowed_http_origins(), true ) ) {
		$origin = '';
	}

	/**
	 * Changes the allowed HTTP origin result.
	 *
	 * @since 3.4.0
	 *
	 * @param string $origin     Origin URL if allowed, empty string if not.
	 * @param string $origin_arg Original origin string passed into is_allowed_http_origin function.
	 */
	return apply_filters( 'allowed_http_origin', $origin, $origin_arg );
}

/**
 * Sends Access-Control-Allow-Origin and related headers if the current request
 * is from an allowed origin.
 *
 * If the request is an OPTIONS request, the script exits with either access
 * control headers sent, or a 403 response if the origin is not allowed. For
 * other request methods, you will receive a return value.
 *
 * @since 3.4.0
 *
 * @return string|false Returns the origin URL if headers are sent. Returns false
 *                      if headers are not sent.
 */
function send_origin_headers() {
	$origin = get_http_origin();

	if ( is_allowed_http_origin( $origin ) ) {
		header( 'Access-Control-Allow-Origin: ' . $origin );
		header( 'Access-Control-Allow-Credentials: true' );
		if ( 'OPTIONS' === $_SERVER['REQUEST_METHOD'] ) {
			exit;
		}
		return $origin;
	}

	if ( 'OPTIONS' === $_SERVER['REQUEST_METHOD'] ) {
		status_header( 403 );
		exit;
	}

	return false;
}

/**
 * Validates a URL as safe for use in the HTTP API.
 *
 * The only supported protocols are `http` and `https`.
 *
 * Examples of URLs that are considered unsafe:
 *
 * - `ftp://example.com/caniload.php` - Invalid protocol - only http and https are allowed.
 * - `http:///example.com/caniload.php` - Malformed URL.
 * - `http://user:pass@example.com/caniload.php` - Login information.
 * - `http://example.invalid/caniload.php` - Invalid hostname, as the IP cannot be looked up in DNS.
 *
 * Examples of URLs that are considered unsafe by default but can be allowed with filters:
 *
 * - `http://192.168.0.1/caniload.php` - IP address from LAN network.
 *   This can be changed with the {@see 'http_request_host_is_external'} filter.
 * - `http://198.143.164.252:81/caniload.php` - By default, only ports 80, 443, and 8080 are allowed.
 *   This can be changed with the {@see 'http_allowed_safe_ports'} filter.
 *
 * @since 3.5.2
 *
 * @param string $url Request URL.
 * @return string|false Returns false if the URL is not safe, or the original URL if it is safe.
 *
 * @phpstan-return ( $url is numeric|'' ? false : string|false )
 */
function wp_http_validate_url( $url ) {
	return _wp_http_validate_url( $url );
}

/**
 * Validates a URL for safe use in the HTTP API and optionally returns its resolved IP addresses.
 *
 * @internal
 *
 * @since 7.3.0
 * @access private
 *
 * @see wp_http_validate_url()
 *
 * @param string        $url          Request URL.
 * @param string[]|null $resolved_ips Optional. Populated by reference with validated IP addresses
 *                                    resolved for the URL host. Empty array when validation fails
 *                                    or when DNS resolution is skipped for a same-host URL.
 * @param-out string[]  $resolved_ips
 * @return string|false Returns false if the URL is not safe, or the original URL if it is safe.
 *
 * @phpstan-return ( $url is numeric|'' ? false : string|false )
 */
function _wp_http_validate_url( $url, &$resolved_ips = null ) {
	$resolved_ips = array();

	if ( ! is_string( $url ) || '' === $url || is_numeric( $url ) ) {
		return false;
	}

	$original_url = $url;
	$url          = wp_kses_bad_protocol( $url, array( 'http', 'https' ) );
	if ( ! $url || strtolower( $url ) !== strtolower( $original_url ) ) {
		return false;
	}

	$parsed_url = parse_url( $url );
	if ( ! $parsed_url || empty( $parsed_url['host'] ) ) {
		return false;
	}

	if ( isset( $parsed_url['user'] ) || isset( $parsed_url['pass'] ) ) {
		return false;
	}

	if ( false !== strpbrk( $parsed_url['host'], ':#?[]' ) ) {
		return false;
	}

	$parsed_home = parse_url( get_option( 'home' ) );
	$same_host   = isset( $parsed_home['host'] ) && strtolower( $parsed_home['host'] ) === strtolower( $parsed_url['host'] );
	$host        = trim( $parsed_url['host'], '.' );

	if ( '' === $host ) {
		return false;
	}

	$candidate_ips = array();

	if ( ! $same_host ) {
		$candidate_ips = _wp_http_resolve_host_ips( $host );
		if ( ! _wp_http_validate_resolved_ips( $candidate_ips, $host, $url ) ) {
			return false;
		}
	}

	if ( empty( $parsed_url['port'] ) ) {
		$resolved_ips = $candidate_ips;
		return $url;
	}

	$port = $parsed_url['port'];

	/**
	 * Controls the list of ports considered safe in HTTP API.
	 *
	 * Allows to change and allow external requests for the HTTP request.
	 *
	 * @since 5.9.0
	 *
	 * @param int[]  $allowed_ports Array of integers for valid ports. Default allowed ports
	 *                              are 80, 443, and 8080.
	 * @param string $host          Host name of the requested URL.
	 * @param string $url           Requested URL.
	 */
	$allowed_ports = apply_filters( 'http_allowed_safe_ports', array( 80, 443, 8080 ), $host, $url );
	if ( is_array( $allowed_ports ) && in_array( $port, $allowed_ports, true ) ) {
		$resolved_ips = $candidate_ips;
		return $url;
	}

	if ( $parsed_home && $same_host && isset( $parsed_home['port'] ) && $parsed_home['port'] === $port ) {
		$resolved_ips = $candidate_ips;
		return $url;
	}

	return false;
}

/**
 * Resolves all IPv4 (A) and IPv6 (AAAA) records for a hostname or canonical IPv4 literal.
 *
 * Uses `dns_get_record()` for A and AAAA lookups separately so that an IPv6 lookup
 * failure on IPv4-only environments does not discard valid IPv4 results, and falls
 * back to `gethostbynamel()` when `dns_get_record()` is unavailable, returns false,
 * or yields no DNS A records (for example, hosts defined only in `/etc/hosts`).
 *
 * @internal
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $host Hostname or canonical dotted-quad IPv4 literal.
 * @return string[] Unique resolved IPv4 and IPv6 address strings, or empty array on failure.
 */
function _wp_http_resolve_host_ips( string $host ): array {
	$host = trim( $host, '.' );
	if ( '' === $host ) {
		return array();
	}

	if ( preg_match( '#^(([1-9]?\d|1\d\d|25[0-5]|2[0-4]\d)\.){3}([1-9]?\d|1\d\d|25[0-5]|2[0-4]\d)$#', $host ) ) {
		return array( $host );
	}

	/*
	 * Reject non-canonical numeric, octal, or hexadecimal IPv4 notations (such as
	 * 0177.0.0.1, 0x7f000001, 2130706433, or 127.1) that HTTP clients parse directly
	 * as IPv4 addresses without consulting DNS or CURLOPT_RESOLVE.
	 */
	if ( preg_match( '/^(?:0x[0-9a-f]+|\d+)(?:\.(?:0x[0-9a-f]+|\d+)){0,3}$/i', $host ) ) {
		return array();
	}

	$ipv4 = array();
	$ipv6 = array();

	if ( function_exists( 'dns_get_record' ) && defined( 'DNS_A' ) ) {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- DNS lookups may emit warnings on failure.
		$a_records = @dns_get_record( $host, DNS_A );
		if ( is_array( $a_records ) ) {
			foreach ( $a_records as $record ) {
				if ( ! empty( $record['ip'] ) && is_string( $record['ip'] ) ) {
					$ipv4[] = $record['ip'];
				}
			}
		}
	}

	if ( empty( $ipv4 ) && function_exists( 'gethostbynamel' ) ) {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Host lookups may emit warnings on failure.
		$fallback_ips = @gethostbynamel( $host );
		if ( is_array( $fallback_ips ) ) {
			foreach ( $fallback_ips as $ip ) {
				if ( '' !== $ip ) {
					$ipv4[] = $ip;
				}
			}
		}
	}

	if ( function_exists( 'dns_get_record' ) && defined( 'DNS_AAAA' ) ) {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- IPv6 DNS lookups may fail or emit warnings on IPv4-only systems.
		$aaaa_records = @dns_get_record( $host, DNS_AAAA );
		if ( is_array( $aaaa_records ) ) {
			foreach ( $aaaa_records as $record ) {
				if ( ! empty( $record['ipv6'] ) && is_string( $record['ipv6'] ) ) {
					$ipv6[] = $record['ipv6'];
				}
			}
		}
	}

	return array_values( array_unique( array_merge( $ipv4, $ipv6 ) ) );
}

/**
 * Validates that a list of resolved IP addresses is non-empty and allowed for external HTTP requests.
 *
 * Rejects the host if any resolved address falls within a disallowed IPv4 or IPv6 range
 * unless explicitly permitted by the {@see 'http_request_host_is_external'} filter.
 *
 * @internal
 *
 * @since 7.3.0
 * @access private
 *
 * @param string[] $ips  Resolved IPv4 and/or IPv6 addresses for the host.
 * @param string   $host Host name of the requested URL.
 * @param string   $url  Requested URL.
 * @return bool True if all resolved addresses are allowed, false otherwise.
 */
function _wp_http_validate_resolved_ips( array $ips, $host, $url ) {
	if ( empty( $ips ) ) {
		return false;
	}

	$has_disallowed_ip = false;
	foreach ( $ips as $ip ) {
		if ( _wp_http_is_disallowed_ip( $ip ) ) {
			$has_disallowed_ip = true;
			break;
		}
	}

	if ( $has_disallowed_ip ) {
		// If host appears local, reject unless specifically allowed.
		/**
		 * Checks if HTTP request is external or not.
		 *
		 * Allows to change and allow external requests for the HTTP request.
		 *
		 * @since 3.6.0
		 *
		 * @param bool   $external Whether HTTP request is external or not.
		 * @param string $host     Host name of the requested URL.
		 * @param string $url      Requested URL.
		 */
		if ( ! apply_filters( 'http_request_host_is_external', false, $host, $url ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Determines whether an IPv4 or IPv6 address literal is disallowed for external HTTP requests.
 *
 * Malformed or non-canonical address strings fail closed and return true.
 *
 * References:
 *
 * - IPv4 Special-Purpose Address Space: https://www.iana.org/assignments/iana-ipv4-special-registry/iana-ipv4-special-registry.xhtml
 * - IPv4 Multicast Address Assignments: https://www.rfc-editor.org/rfc/rfc5771.html
 * - IPv6 Special-Purpose Address Space: https://www.iana.org/assignments/iana-ipv6-special-registry/iana-ipv6-special-registry.xhtml
 *
 * @internal
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed $ip IPv4 or IPv6 address string.
 * @return bool True if the IP address is disallowed or invalid, false if it is a valid external address.
 */
function _wp_http_is_disallowed_ip( $ip ) {
	if ( ! is_string( $ip ) || '' === $ip ) {
		return true;
	}

	if ( preg_match( '#^(([1-9]?\d|1\d\d|25[0-5]|2[0-4]\d)\.){3}([1-9]?\d|1\d\d|25[0-5]|2[0-4]\d)$#', $ip ) ) {
		$parts = array_map( 'intval', explode( '.', $ip ) );
		return _wp_http_is_disallowed_ipv4_parts( $parts );
	}

	if ( ! str_contains( $ip, ':' ) || ! function_exists( 'inet_pton' ) ) {
		return true;
	}

	// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- PHP < 8.0 emits a warning for unrecognized IP addresses.
	$packed = @inet_pton( $ip );
	if ( false === $packed ) {
		return true;
	}

	$hextets = unpack( 'n8', $packed );
	if ( ! is_array( $hextets ) || 8 !== count( $hextets ) ) {
		return true;
	}

	// ::ffff:0:0/96 (IPv4-mapped IPv6) - unwrap and check embedded IPv4 address.
	if ( 0 === $hextets[1] && 0 === $hextets[2] && 0 === $hextets[3] && 0 === $hextets[4] && 0 === $hextets[5] && 0xffff === $hextets[6] ) {
		return _wp_http_is_disallowed_ipv4_parts(
			array(
				( $hextets[7] >> 8 ) & 0xff,
				$hextets[7] & 0xff,
				( $hextets[8] >> 8 ) & 0xff,
				$hextets[8] & 0xff,
			)
		);
	}

	// ::/128 (unspecified), ::1/128 (loopback), and ::/96 (deprecated IPv4-compatible).
	if ( 0 === $hextets[1] && 0 === $hextets[2] && 0 === $hextets[3] && 0 === $hextets[4] && 0 === $hextets[5] && 0 === $hextets[6] ) {
		return true;
	}

	// 64:ff9b::/96 (NAT64 Well-Known Prefix, RFC 6052) - check embedded IPv4 address.
	if ( 0x0064 === $hextets[1] && 0xff9b === $hextets[2] && 0 === $hextets[3] && 0 === $hextets[4] && 0 === $hextets[5] && 0 === $hextets[6] ) {
		return _wp_http_is_disallowed_ipv4_parts(
			array(
				( $hextets[7] >> 8 ) & 0xff,
				$hextets[7] & 0xff,
				( $hextets[8] >> 8 ) & 0xff,
				$hextets[8] & 0xff,
			)
		);
	}

	// 64:ff9b:1::/48 (Local-Use IPv4/IPv6 Translation, RFC 8215).
	if ( 0x0064 === $hextets[1] && 0xff9b === $hextets[2] && 0x0001 === $hextets[3] ) {
		return true;
	}

	// 100::/64 (Discard-Only Address Block, RFC 6666).
	if ( 0x0100 === $hextets[1] && 0 === $hextets[2] && 0 === $hextets[3] && 0 === $hextets[4] ) {
		return true;
	}

	// 2001:db8::/32 (Documentation, RFC 3849).
	if ( 0x2001 === $hextets[1] && 0x0db8 === $hextets[2] ) {
		return true;
	}

	// 2002::/16 (6to4, RFC 3056) - check embedded IPv4 address in bits 16-47.
	if ( 0x2002 === $hextets[1] ) {
		return _wp_http_is_disallowed_ipv4_parts(
			array(
				( $hextets[2] >> 8 ) & 0xff,
				$hextets[2] & 0xff,
				( $hextets[3] >> 8 ) & 0xff,
				$hextets[3] & 0xff,
			)
		);
	}

	// fc00::/7 (Unique-Local, RFC 4193).
	if ( 0xfc00 === ( $hextets[1] & 0xfe00 ) ) {
		return true;
	}

	// fe80::/10 (Link-Local Unicast, RFC 4291) and fec0::/10 (Deprecated Site-Local, RFC 3879).
	if ( 0xfe80 === ( $hextets[1] & 0xffc0 ) || 0xfec0 === ( $hextets[1] & 0xffc0 ) ) {
		return true;
	}

	// ff00::/8 (Multicast, RFC 4291).
	if ( 0xff00 === ( $hextets[1] & 0xff00 ) ) {
		return true;
	}

	return false;
}

/**
 * Checks whether four IPv4 octets fall within a special-purpose or non-external range.
 *
 * @internal
 *
 * @since 7.3.0
 * @access private
 *
 * @param int[] $parts Four IPv4 octets (0-255).
 * @return bool True if the IPv4 address is disallowed, false otherwise.
 */
function _wp_http_is_disallowed_ipv4_parts( array $parts ) {
	return (
		127 === $parts[0] || 10 === $parts[0] || 0 === $parts[0]          // 127.0.0.0/8 (loopback), 10.0.0.0/8 (private), 0.0.0.0/8 (this network).
		|| ( 172 === $parts[0] && 16 <= $parts[1] && 31 >= $parts[1] )     // 172.16.0.0/12 (private).
		|| ( 192 === $parts[0] && 168 === $parts[1] )                      // 192.168.0.0/16 (private).
		|| ( 192 === $parts[0] && 0 === $parts[1] && 0 === $parts[2] )     // 192.0.0.0/24 (IETF protocol assignments).
		|| ( 192 === $parts[0] && 0 === $parts[1] && 2 === $parts[2] )     // 192.0.2.0/24 (TEST-NET-1).
		|| ( 192 === $parts[0] && 88 === $parts[1] && 99 === $parts[2] )   // 192.88.99.0/24 (6to4 relay anycast).
		|| ( 198 === $parts[0] && 51 === $parts[1] && 100 === $parts[2] )  // 198.51.100.0/24 (TEST-NET-2).
		|| ( 203 === $parts[0] && 0 === $parts[1] && 113 === $parts[2] )   // 203.0.113.0/24 (TEST-NET-3).
		|| ( 169 === $parts[0] && 254 === $parts[1] )                      // 169.254.0.0/16 (link-local and cloud metadata).
		|| ( 100 === $parts[0] && 64 <= $parts[1] && 127 >= $parts[1] )    // 100.64.0.0/10 (CGNAT).
		|| ( 198 === $parts[0] && 18 <= $parts[1] && 19 >= $parts[1] )     // 198.18.0.0/15 (benchmarking).
		|| ( 224 <= $parts[0] && 239 >= $parts[0] )                        // 224.0.0.0/4 (multicast).
		|| 240 <= $parts[0]                                                // 240.0.0.0/4 (reserved, includes 255.255.255.255 broadcast).
	);
}

/**
 * Formats a `CURLOPT_RESOLVE` entry (`host:port:address[,address...]`) for a validated URL and IP list.
 *
 * Skips formatting and returns false when `$ips` is empty, when the URL is not HTTP(S),
 * or when the URL host is already an IPv4 or IPv6 literal. IPv6 addresses are enclosed
 * in square brackets as required by libcurl's `CURLOPT_RESOLVE` syntax.
 *
 * @internal
 *
 * @since 7.3.0
 * @access private
 *
 * @param string    $url      Validated HTTP or HTTPS URL.
 * @param string[]  $ips      Validated IPv4 and/or IPv6 addresses resolved for the host.
 * @param bool|null $multi_ip Optional. Whether to include comma-separated multiple addresses
 *                            (supported by libcurl >= 7.57.0). Default null (auto-detect).
 * @return string|false Formatted `CURLOPT_RESOLVE` entry, or false when pinning does not apply.
 */
function _wp_http_format_curl_resolve_entry( string $url, array $ips, ?bool $multi_ip = null ) {
	if ( empty( $ips ) || '' === $url ) {
		return false;
	}

	$parsed_url = parse_url( $url );
	if ( ! is_array( $parsed_url ) || empty( $parsed_url['host'] ) || empty( $parsed_url['scheme'] ) ) {
		return false;
	}

	$scheme = strtolower( $parsed_url['scheme'] );
	if ( 'http' !== $scheme && 'https' !== $scheme ) {
		return false;
	}

	$raw_host         = $parsed_url['host'];
	$unbracketed_host = trim( $raw_host, '[]' );

	if ( false !== WP_Http::is_ip_address( $raw_host ) || false !== WP_Http::is_ip_address( $unbracketed_host ) ) {
		return false;
	}

	if ( function_exists( 'inet_pton' ) ) {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- PHP < 8.0 emits a warning for unrecognized IP addresses.
		if ( false !== @inet_pton( $unbracketed_host ) ) {
			return false;
		}
	}

	/*
	 * Preserve any trailing dot on the hostname because libcurl keys its DNS cache
	 * using the exact trailing-dot form present in CURLOPT_URL.
	 */
	$resolve_host = strtolower( $raw_host );
	if ( '' === trim( $resolve_host, '.' ) || false !== strpbrk( $resolve_host, ":,[] \t\r\n\0" ) ) {
		return false;
	}

	if ( ! empty( $parsed_url['port'] ) ) {
		$port = (int) $parsed_url['port'];
	} else {
		$port = ( 'https' === $scheme ) ? 443 : 80;
	}

	if ( $port < 1 || $port > 65535 ) {
		return false;
	}

	$formatted_ips = array();
	foreach ( $ips as $ip ) {
		if ( ! is_string( $ip ) || '' === $ip ) {
			continue;
		}

		if ( preg_match( '#^(([1-9]?\d|1\d\d|25[0-5]|2[0-4]\d)\.){3}([1-9]?\d|1\d\d|25[0-5]|2[0-4]\d)$#', $ip ) ) {
			$formatted_ips[] = $ip;
			continue;
		}

		$clean_ipv6 = trim( $ip, '[]' );
		if ( str_contains( $clean_ipv6, ':' ) && function_exists( 'inet_pton' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- PHP < 8.0 emits a warning for unrecognized IP addresses.
			if ( false !== @inet_pton( $clean_ipv6 ) ) {
				$formatted_ips[] = '[' . $clean_ipv6 . ']';
			}
		}
	}

	$formatted_ips = array_values( array_unique( $formatted_ips ) );
	if ( empty( $formatted_ips ) ) {
		return false;
	}

	if ( null === $multi_ip ) {
		$multi_ip = true;
		if ( function_exists( 'curl_version' ) ) {
			$curl_info = curl_version();
			// Comma-separated addresses in CURLOPT_RESOLVE require libcurl >= 7.57.0 (0x073900).
			if ( isset( $curl_info['version_number'] ) && (int) $curl_info['version_number'] < 0x073900 ) {
				$multi_ip = false;
			}
		}
	}

	if ( ! $multi_ip ) {
		$formatted_ips = array_slice( $formatted_ips, 0, 1 );
	}

	return sprintf( '%s:%d:%s', $resolve_host, $port, implode( ',', $formatted_ips ) );
}

/**
 * Marks allowed redirect hosts safe for HTTP requests as well.
 *
 * Attached to the {@see 'http_request_host_is_external'} filter.
 *
 * @since 3.6.0
 *
 * @param bool   $is_external
 * @param string $host
 * @return bool
 */
function allowed_http_request_hosts( $is_external, $host ) {
	if ( ! $is_external && wp_validate_redirect( 'http://' . $host ) ) {
		$is_external = true;
	}
	return $is_external;
}

/**
 * Adds any domain in a multisite installation for safe HTTP requests to the
 * allowed list.
 *
 * Attached to the {@see 'http_request_host_is_external'} filter.
 *
 * @since 3.6.0
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @param bool   $is_external
 * @param string $host
 * @return bool
 */
function ms_allowed_http_request_hosts( $is_external, $host ) {
	global $wpdb;
	static $queried = array();
	if ( $is_external ) {
		return $is_external;
	}
	if ( get_network()->domain === $host ) {
		return true;
	}
	if ( isset( $queried[ $host ] ) ) {
		return $queried[ $host ];
	}
	$queried[ $host ] = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT domain FROM $wpdb->blogs WHERE domain = %s LIMIT 1", $host ) );
	return $queried[ $host ];
}

/**
 * A wrapper for PHP's parse_url() function that handles consistency in the return values
 * across PHP versions.
 *
 * Across various PHP versions, schemeless URLs containing a ":" in the query
 * are being handled inconsistently. This function works around those differences.
 *
 * @since 4.4.0
 * @since 4.7.0 The `$component` parameter was added for parity with PHP's `parse_url()`.
 *
 * @link https://www.php.net/manual/en/function.parse-url.php
 *
 * @param string $url       The URL to parse.
 * @param int    $component The specific component to retrieve. Use one of the PHP
 *                          predefined constants to specify which one.
 *                          Defaults to -1 (= return all parts as an array).
 * @return mixed False on parse failure; Array of URL components on success;
 *               When a specific component has been requested: null if the component
 *               doesn't exist in the given URL; a string or - in the case of
 *               PHP_URL_PORT - integer when it does. See parse_url()'s return values.
 *
 * @phpstan-param -1|PHP_URL_SCHEME|PHP_URL_HOST|PHP_URL_PORT|PHP_URL_USER|PHP_URL_PASS|PHP_URL_PATH|PHP_URL_QUERY|PHP_URL_FRAGMENT $component
 * @phpstan-return (
 *     $component is -1
 *         ? false|array{
 *               scheme?: string,
 *               host?: string,
 *               port?: int<0, 65535>,
 *               user?: string,
 *               pass?: string,
 *               path?: string,
 *               query?: string,
 *               fragment?: string,
 *           }
 *         : (
 *             $component is PHP_URL_PORT
 *                 ? int<0, 65535>|false|null
 *                 : string|false|null
 *         )
 * )
 */
function wp_parse_url( $url, $component = -1 ) {
	$to_unset = array();
	$url      = (string) $url;

	if ( str_starts_with( $url, '//' ) ) {
		$to_unset[] = 'scheme';
		$url        = 'placeholder:' . $url;
	} elseif ( str_starts_with( $url, '/' ) ) {
		$to_unset[] = 'scheme';
		$to_unset[] = 'host';
		$url        = 'placeholder://placeholder' . $url;
	}

	$parts = parse_url( $url );

	if ( false === $parts ) {
		// Parsing failure.
		return $parts;
	}

	// Remove the placeholder values.
	foreach ( $to_unset as $key ) {
		unset( $parts[ $key ] );
	}

	return _get_component_from_parsed_url_array( $parts, $component );
}

/**
 * Retrieves a specific component from a parsed URL array.
 *
 * @internal
 *
 * @since 4.7.0
 * @access private
 *
 * @link https://www.php.net/manual/en/function.parse-url.php
 *
 * @param array|false $url_parts The parsed URL. Can be false if the URL failed to parse.
 * @param int         $component The specific component to retrieve. Use one of the PHP
 *                               predefined constants to specify which one.
 *                               Defaults to -1 (= return all parts as an array).
 * @return mixed False on parse failure; Array of URL components on success;
 *               When a specific component has been requested: null if the component
 *               doesn't exist in the given URL; a string or - in the case of
 *               PHP_URL_PORT - integer when it does. See parse_url()'s return values.
 *
 * @phpstan-pure
 * @phpstan-param false|array{
 *     scheme?: string,
 *     host?: string,
 *     port?: int<0, 65535>,
 *     user?: string,
 *     pass?: string,
 *     path?: string,
 *     query?: string,
 *     fragment?: string,
 * } $url_parts
 * @phpstan-param int<-1, 7> $component
 * @phpstan-return (
 *     $component is -1
 *         ? false|array{
 *               scheme?: string,
 *               host?: string,
 *               port?: int<0, 65535>,
 *               user?: string,
 *               pass?: string,
 *               path?: string,
 *               query?: string,
 *               fragment?: string,
 *           }
 *         : (
 *             $component is 2
 *                 ? int<0, 65535>|null
 *                 : string|null
 *         )
 * )
 */
function _get_component_from_parsed_url_array( $url_parts, $component = -1 ) {
	if ( -1 === $component ) {
		return $url_parts;
	}

	$key = _wp_translate_php_url_constant_to_key( $component );
	if ( false !== $key && is_array( $url_parts ) && isset( $url_parts[ $key ] ) ) {
		return $url_parts[ $key ];
	} else {
		return null;
	}
}

/**
 * Translates a PHP_URL_* constant to the named array keys PHP uses.
 *
 * @internal
 *
 * @since 4.7.0
 * @access private
 *
 * @link https://www.php.net/manual/en/url.constants.php
 *
 * @param int $constant PHP_URL_* constant.
 * @return string|false The named key or false.
 *
 * @phpstan-pure
 * @phpstan-param int<-1, 7> $constant
 * @phpstan-return 'scheme'|'host'|'port'|'user'|'pass'|'path'|'query'|'fragment'|false
 */
function _wp_translate_php_url_constant_to_key( $constant ) {
	$translation = array(
		PHP_URL_SCHEME   => 'scheme',
		PHP_URL_HOST     => 'host',
		PHP_URL_PORT     => 'port',
		PHP_URL_USER     => 'user',
		PHP_URL_PASS     => 'pass',
		PHP_URL_PATH     => 'path',
		PHP_URL_QUERY    => 'query',
		PHP_URL_FRAGMENT => 'fragment',
	);

	return $translation[ $constant ] ?? false;
}
