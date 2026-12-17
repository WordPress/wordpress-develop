const test = require( 'node:test' );
const assert = require( 'node:assert' );
const { judge, isBadScript, adminRedirectOf, connectArgs, escapeAnnotation, isIgnored, urlPathOf, frameOf, frameUrlOf, verdictOf, annotationsOf, isConnectionError, UNLOAD_POLICY_ERROR, NOT_FOUND_ERROR } = require( './browser-smoke' );

const cleanRun = () => ( {
	login: { logged_in: true },
	logout: { confirmed: true },
	flows: [
		{ slug: '01-home', verdict: 'OK', console_errors: 0, ignored_console_errors: 0 },
		{ slug: '05-dashboard', verdict: 'OK', console_errors: 0, ignored_console_errors: 0 },
	],
} );

const problemsOf = ( result ) => judge( result ).problems.join( '\n' );

test( 'judge passes a clean run', () => {
	assert.deepStrictEqual( judge( cleanRun() ), { ok: true, problems: [] } );
} );

test( 'judge fails a failed login', () => {
	const result = cleanRun();
	result.login.logged_in = false;
	assert.strictEqual( judge( result ).ok, false );
	assert.match( problemsOf( result ), /admin login failed/ );
} );

test( 'judge fails an unconfirmed logout', () => {
	const result = cleanRun();
	result.logout.confirmed = 'no-link';
	assert.strictEqual( judge( result ).ok, false );
	assert.match( problemsOf( result ), /logout was not confirmed/ );
} );

test( 'judge fails with no flows', () => {
	const result = cleanRun();
	result.flows = [];
	assert.strictEqual( judge( result ).ok, false );
	assert.match( problemsOf( result ), /no page flows were recorded/ );
} );

test( 'judge fails an unchecked page', () => {
	const result = cleanRun();
	result.flows[ 1 ].verdict = 'UNCHECKED';
	assert.strictEqual( judge( result ).ok, false );
	assert.match( problemsOf( result ), /05-dashboard returned UNCHECKED/ );
} );

test( 'judge fails console errors', () => {
	const result = cleanRun();
	Object.assign( result.flows[ 0 ], {
		console_errors: 1,
		console_error_messages: [ 'boom' ],
		script_failures: [ { url: 'http://localhost/wp-includes/js/missing.js', status: 404, content_type: 'text/html' } ],
	} );
	assert.strictEqual( judge( result ).ok, false );
	assert.match( problemsOf( result ), /01-home logged console errors: boom/ );
	assert.match( problemsOf( result ), /01-home script response: http:\/\/localhost\/wp-includes\/js\/missing\.js \(404 text\/html\)/ );
} );

test( 'judge fails a bad script response without console errors', () => {
	const result = cleanRun();
	result.flows[ 1 ].script_failures = [ { url: 'http://localhost/wp-admin/load-scripts.php', status: 200, content_type: 'text/html' } ];
	assert.deepStrictEqual( judge( result ), {
		ok: false,
		problems: [ '05-dashboard script response: http://localhost/wp-admin/load-scripts.php (200 text/html)' ],
	} );
} );

test( 'judge fails new fatals', () => {
	const result = cleanRun();
	result.new_fatals = [ 'PHP Fatal error: x' ];
	assert.strictEqual( judge( result ).ok, false );
	assert.match( problemsOf( result ), /debug\.log recorded a new PHP fatal/ );
} );

test( 'isBadScript', () => {
	const script = 'http://localhost/wp-admin/load-scripts.php?c=1';
	assert.strictEqual( isBadScript( script, 200, 'application/javascript; charset=UTF-8', 'localhost' ), false );
	assert.strictEqual( isBadScript( script, 200, 'text/javascript', 'localhost' ), false );
	assert.strictEqual( isBadScript( script, 304, '', 'localhost' ), false );
	assert.strictEqual( isBadScript( script, 200, 'text/html', 'localhost' ), true );
	assert.strictEqual( isBadScript( script, 200, '', 'localhost' ), true );
	assert.strictEqual( isBadScript( script, 404, 'application/javascript', 'localhost' ), true );
	assert.strictEqual( isBadScript( 'https://example.org/a.js', 204, '', 'localhost' ), false );
	assert.strictEqual( isBadScript( 'blob:http://localhost/x', 200, '', 'localhost' ), false );
} );

test( 'connectArgs maps localhost', () => {
	assert.deepStrictEqual( connectArgs( 'localhost:80:127.0.0.1:8889' ), [ '--host-resolver-rules=MAP localhost:80 127.0.0.1:8889' ] );
} );

test( 'connectArgs is empty without a value', () => {
	assert.deepStrictEqual( connectArgs( '' ), [] );
} );

test( 'escapeAnnotation', () => {
	assert.strictEqual( escapeAnnotation( '50%\nx\r' ), '50%25%0Ax%0D' );
} );

const NOT_FOUND = 'Failed to load resource: the server responded with a status of 404 (Not Found)';

test( 'isIgnored needs text and URL', () => {
	const env = { SMOKE_IGNORE_UNLOAD_POLICY: '1' };
	assert.strictEqual( isIgnored( UNLOAD_POLICY_ERROR, '/wp-admin/load-scripts.php', env ), true );
	assert.strictEqual( isIgnored( UNLOAD_POLICY_ERROR, '/wp-admin/js/post.js', env ), false );
	assert.strictEqual( isIgnored( UNLOAD_POLICY_ERROR, '/wp-admin/load-scripts.php', {} ), false );
} );

test( 'isIgnored ignores only the favicon 404 from php -S', () => {
	assert.strictEqual( isIgnored( NOT_FOUND, '/favicon.ico', {} ), true );
	assert.strictEqual( isIgnored( NOT_FOUND, '/wp-admin/js/common.min.js', {} ), false );
} );

test( 'urlPathOf drops the host and the query', () => {
	assert.strictEqual( urlPathOf( 'http://localhost/wp-admin/load-scripts.php?c=1&load%5Bchunk_0%5D=jquery-core&ver=6.3' ), '/wp-admin/load-scripts.php' );
	assert.strictEqual( urlPathOf( '' ), '' );
} );

test( 'frameUrlOf finds the first frame URL', () => {
	const stack = 'TypeError: x is not a function\n    at foo (http://localhost/wp-admin/js/common.min.js?ver=7.1.5:2:345)\n    at http://localhost/wp-includes/js/jquery/jquery.min.js:2:1';
	assert.strictEqual( frameUrlOf( stack ), 'http://localhost/wp-admin/js/common.min.js?ver=7.1.5' );
	assert.strictEqual( frameUrlOf( 'Error: x\n    at http://localhost/wp-admin/load-scripts.php?c=1:2:10' ), 'http://localhost/wp-admin/load-scripts.php?c=1' );
	assert.strictEqual( frameUrlOf( 'Error: no frames' ), '' );
	assert.strictEqual( frameUrlOf( undefined ), '' );
} );

test( 'verdictOf', () => {
	const clean = { fatal: false, needsBuild: false };
	assert.strictEqual( verdictOf( 200, clean ), 'OK' );
	assert.strictEqual( verdictOf( 200, null ), 'UNCHECKED' );
	assert.strictEqual( verdictOf( 200, { fatal: true, needsBuild: false } ), 'FATAL' );
	assert.strictEqual( verdictOf( 200, { fatal: false, needsBuild: true } ), 'NEEDS-BUILD' );
	assert.strictEqual( verdictOf( 200, { fatal: false, needsBuild: false, empty: true } ), 'EMPTY' );
	assert.strictEqual( verdictOf( 500, clean ), 'HTTP 500' );
	assert.strictEqual( verdictOf( 500, { fatal: false, needsBuild: false, empty: true } ), 'HTTP 500' );
	assert.strictEqual( verdictOf( 'ERR', clean ), 'HTTP ERR' );
	assert.strictEqual( verdictOf( 200, clean, '/wp-login.php' ), 'REDIRECT to /wp-login.php' );
} );

test( 'adminRedirectOf finds only redirects of admin pages', () => {
	const editor = 'http://localhost/wp-admin/post-new.php';
	assert.strictEqual( adminRedirectOf( editor, editor ), '' );
	assert.strictEqual( adminRedirectOf( editor, 'http://localhost/wp-admin/' ), '/wp-admin/' );
	assert.strictEqual( adminRedirectOf( editor, 'http://localhost/wp-login.php?reauth=1' ), '/wp-login.php' );
	assert.strictEqual( adminRedirectOf( 'http://localhost/wp-admin/edit.php?post_type=page', 'http://localhost/wp-admin/edit.php' ), '' );
	assert.strictEqual( adminRedirectOf( 'http://localhost/?p=1', 'http://localhost/hello-world/' ), '' );
} );

test( 'frameOf returns the first frame line with a URL', () => {
	assert.strictEqual( frameOf( 'Error: x\n    at eval (eval at f)\n    at f (http://localhost/a.js:1:2)' ), '    at f (http://localhost/a.js:1:2)' );
	assert.strictEqual( frameOf( 'Error: no frames' ), '' );
} );

test( 'annotationsOf keeps room under the 10 annotations per step', () => {
	const problems = Array.from( { length: 9 }, ( _, i ) => `p${ i }%` );
	assert.deepStrictEqual( annotationsOf( problems ), [
		...problems.slice( 0, 7 ).map( ( p ) => `::error::${ p.replace( '%', '%25' ) }` ),
		'::error::2 more problems, see result.json',
	] );
	assert.deepStrictEqual( annotationsOf( [ 'one' ] ), [ '::error::one' ] );
} );

test( 'isIgnored ignores the classic editor unload error before 6.4', () => {
	const path = '/wp-includes/js/tinymce/wp-tinymce.php';
	assert.strictEqual( isIgnored( UNLOAD_POLICY_ERROR, path, { SMOKE_IGNORE_UNLOAD_POLICY: '1' } ), true );
	assert.strictEqual( isIgnored( UNLOAD_POLICY_ERROR, path, {} ), false );
} );

test( 'isIgnored ignores the block editor request on close only with its flag', () => {
	const path = '/wp-includes/js/dist/editor.min.js';
	const env = { SMOKE_IGNORE_SYNC_XHR: '1' };
	const message = ( url ) => `Failed to execute 'send' on 'XMLHttpRequest': Failed to load '${ url }': Synchronous XHR in page dismissal. See https://www.chromestatus.com/feature/4664843055398912 for more details.`;
	assert.strictEqual( isIgnored( message( 'http://localhost/wp-admin/admin-ajax.php' ), path, env ), true );
	assert.strictEqual( isIgnored( message( 'http://localhost:8889/wp-admin/admin-ajax.php' ), path, env ), true );
	assert.strictEqual( isIgnored( message( 'http://localhost/wp-admin/admin-ajax.php' ), path, {} ), false );
	assert.strictEqual( isIgnored( message( 'http://localhost/wp-admin/admin-ajax.php' ), '/wp-admin/js/post.js', env ), false );
	assert.strictEqual( isIgnored( message( 'http://localhost:8889/wp-json/wp/v2/posts' ), path, env ), false );
} );

test( 'isIgnored ignores a 404 at the site root only with its flag', () => {
	assert.strictEqual( isIgnored( NOT_FOUND_ERROR, urlPathOf( 'http://localhost/?p=5&_wp-find-template=true' ), { SMOKE_IGNORE_FIND_TEMPLATE: '1' } ), true );
	assert.strictEqual( isIgnored( NOT_FOUND_ERROR, '/', {} ), false );
	assert.strictEqual( isIgnored( NOT_FOUND_ERROR, '/wp-admin/js/common.min.js', { SMOKE_IGNORE_FIND_TEMPLATE: '1' } ), false );
} );

test( 'isConnectionError matches only a dropped connection', () => {
	assert.strictEqual( isConnectionError( new Error( 'page.goto: net::ERR_CONNECTION_RESET at http://localhost/wp-login.php' ) ), true );
	assert.strictEqual( isConnectionError( new Error( 'page.goto: net::ERR_EMPTY_RESPONSE at http://localhost/' ) ), true );
	assert.strictEqual( isConnectionError( new Error( 'page.goto: net::ERR_CONNECTION_REFUSED at http://localhost/' ) ), true );
	assert.strictEqual( isConnectionError( new Error( 'page.goto: Timeout 25000ms exceeded.' ) ), false );
	assert.strictEqual( isConnectionError( new Error( 'page.goto: net::ERR_ABORTED at http://localhost/' ) ), false );
} );
