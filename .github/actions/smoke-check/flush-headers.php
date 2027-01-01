<?php
/**
 * Keeps php -S from crashing on PHP 7.1. serve.sh loads it before every script there.
 *
 * PHP sends the headers of a response with no body, such as a redirect, after the date extension cleans up.
 * In PHP 7.1, the Date header then fills the extension's timezone cache again. PHP frees that memory, and the
 * next static file reads it. PHP 7.0 sends no Date header, and PHP 7.2 needs no timezone for it.
 *
 * Sending the headers in the last shutdown function comes before the cleanup. The nested call puts it last.
 */
register_shutdown_function(
	function () {
		register_shutdown_function( 'flush' );
	}
);
