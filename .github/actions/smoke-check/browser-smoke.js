// Walks the key user flows of a running WordPress site in a real browser and records, per page:
// HTTP status, a fatal/critical-error marker, console errors, failed scripts, and a screenshot.
// Writes result.json to the output folder, and exits 1 when the run did not pass.
//
// The smoke-check action runs it. core-release-utils package-smoke will use the same file.
//
// Usage:
//   SMOKE_BASE=http://localhost:8889 node browser-smoke.js <outDir>
// Env:
//   SMOKE_BASE        site URL under test        (default http://localhost:8889)
//   SMOKE_USER        admin login                (default admin)
//   SMOKE_PASS        admin password             (default password)
//   SMOKE_CHANNEL     browser channel, e.g. chrome (default: Playwright's own Chromium)
//   SMOKE_CONNECT_TO  send SMOKE_BASE requests elsewhere, in curl --connect-to form (HOST:PORT:HOST2:PORT2)
//   PW_PATH           path to the playwright-core module (default: normal resolution)
//   DEBUG_LOG         path to the site's debug.log; new PHP fatals in it fail the run
//   SMOKE_NETWORK     1 = the site is a network; also walk the network admin
//   SMOKE_IGNORE_UNLOAD_POLICY  1 = ignore Chrome's unload policy error (WordPress 6.3 and older)
//   SMOKE_IGNORE_SYNC_XHR       1 = ignore the block editor's request when the page closes (WordPress 5.2)
//   SMOKE_IGNORE_FIND_TEMPLATE  1 = ignore the block editor's template lookup 404 (WordPress 6.0)

const fs = require( 'node:fs' );

const UNLOAD_POLICY_ERROR = 'Permissions policy violation: unload is not allowed in this document.';
const NOT_FOUND_ERROR = 'Failed to load resource: the server responded with a status of 404 (Not Found)';
// The URL has the site's host and port, which differ between the smoke-check action and package-smoke.
const SYNC_XHR_ERROR = /^Failed to execute 'send' on 'XMLHttpRequest': Failed to load 'https?:\/\/[^/']+\/wp-admin\/admin-ajax\.php': Synchronous XHR in page dismissal\. See https:\/\/www\.chromestatus\.com\/feature\/4664843055398912 for more details\.$/;

// Each entry matches the text (exact, or a pattern) and the URL path, because Chrome's "Failed to load resource" text
// has no URL, and a text-only match would hide every missing file. The query is not compared:
// load-scripts.php lists a different set of scripts on each page. An entry without a flag always applies.
const IGNORED_CONSOLE_ERRORS = [
	// php -S answers a missing file with an extension itself, so WordPress never serves its favicon.
	{ text: NOT_FOUND_ERROR, urlPath: '/favicon.ico' },
	{ text: UNLOAD_POLICY_ERROR, urlPath: '/wp-admin/load-scripts.php', flag: 'SMOKE_IGNORE_UNLOAD_POLICY' },
	// TinyMCE, which the post editor loads.
	{ text: UNLOAD_POLICY_ERROR, urlPath: '/wp-includes/js/tinymce/wp-tinymce.php', flag: 'SMOKE_IGNORE_UNLOAD_POLICY' },
	// The editor releases the post lock with a synchronous request when the page closes, which Chrome blocks.
	{ text: SYNC_XHR_ERROR, urlPath: '/wp-includes/js/dist/editor.min.js', flag: 'SMOKE_IGNORE_SYNC_XHR' },
	// The editor asks for /?p=<id>&_wp-find-template=true, which returns 404.
	{ text: NOT_FOUND_ERROR, urlPath: '/', flag: 'SMOKE_IGNORE_FIND_TEMPLATE' },
];

const urlPathOf = ( url ) => {
	try {
		return new URL( url ).pathname;
	} catch {
		return '';
	}
};

const isIgnored = ( text, urlPath, env ) =>
	IGNORED_CONSOLE_ERRORS.some( ( entry ) => ( ! entry.flag || env[ entry.flag ] === '1' ) && ( entry.text instanceof RegExp ? entry.text.test( text ) : entry.text === text ) && entry.urlPath === urlPath );

const connectArgs = ( connectTo ) => {
	if ( ! connectTo ) {
		return [];
	}
	const match = /^([^:]+:\d+):([^:]+:\d+)$/.exec( connectTo );
	if ( ! match ) {
		throw new Error( `SMOKE_CONNECT_TO must look like HOST:PORT:HOST2:PORT2, not ${ connectTo }` );
	}
	return [ `--host-resolver-rules=MAP ${ match[ 1 ] } ${ match[ 2 ] }` ];
};

const frameOf = ( stack ) => ( stack || '' ).split( '\n' ).find( ( l ) => /^\s*at\s.*(?:https?|file):\/\//.test( l ) ) || '';

const frameUrlOf = ( stack ) => ( /((?:https?|file):\/\/[^\s)]+?)(?::\d+){0,2}\)?\s*$/.exec( frameOf( stack ) ) || [] )[ 1 ] || '';

// A page that could not be read was never checked, so it must not pass.
const verdictOf = ( status, info, redirect = '' ) => {
	if ( info === null ) return 'UNCHECKED';
	if ( info.needsBuild ) return 'NEEDS-BUILD';
	if ( info.fatal ) return 'FATAL';
	if ( status !== 200 ) return `HTTP ${ status }`;
	if ( redirect ) return `REDIRECT to ${ redirect }`;
	return info.empty ? 'EMPTY' : 'OK';
};

// The path that an admin page redirected to, or an empty string. Front-end pages can redirect to their permalink.
const adminRedirectOf = ( requestedUrl, finalUrl ) => {
	const finalPath = urlPathOf( finalUrl );
	const requestedPath = urlPathOf( requestedUrl );
	return requestedPath.includes( '/wp-admin/' ) && finalPath !== requestedPath ? finalPath : '';
};

const JAVASCRIPT_TYPE = /^(?:application\/(?:x-)?(?:java|ecma)script|text\/(?:(?:x-)?(?:java|ecma)script|javascript1\.[0-5]|jscript|livescript))$/i;

// Other hosts do not count, because main() answers them with an empty response.
const isBadScript = ( url, status, contentType, siteHost ) => {
	if ( new URL( url ).host !== siteHost || ( status >= 300 && status < 400 ) ) return false;
	return status >= 400 || ! JAVASCRIPT_TYPE.test( contentType.split( ';' )[ 0 ].trim() );
};

// php -S on PHP 7.3 and older answers one request at a time and now and then drops a connection.
const isConnectionError = ( error ) => /net::ERR_(?:CONNECTION_RESET|CONNECTION_REFUSED|EMPTY_RESPONSE)\b/.test( error?.message || '' );

const escapeAnnotation = ( text ) => text.replace( /%/g, '%25' ).replace( /\r/g, '%0D' ).replace( /\n/g, '%0A' );

// GitHub shows at most 10 error annotations per step; keep room for the browser-checks.sh summary lines.
const annotationsOf = ( problems ) => [
	...problems.slice( 0, 7 ).map( ( problem ) => `::error::${ escapeAnnotation( problem ) }` ),
	...( problems.length > 7 ? [ `::error::${ problems.length - 7 } more problems, see result.json` ] : [] ),
];

// Based on package_smoke_functional_result() in core-release-utils package-smoke.php, with the same problem texts.
// Here a bad script response also fails without a console error: Chrome logs none for an empty script with status 200.
const judge = ( result ) => {
	const problems = [];
	if ( true !== result?.login?.logged_in ) {
		problems.push( 'admin login failed' );
	}
	if ( true !== result?.logout?.confirmed ) {
		problems.push( 'logout was not confirmed' );
	}
	if ( ! Array.isArray( result?.flows ) || ! result.flows.length ) {
		problems.push( 'no page flows were recorded' );
	} else {
		for ( const flow of result.flows ) {
			if ( ! flow || typeof flow !== 'object' ) {
				problems.push( 'a page flow had an invalid result' );
				continue;
			}
			const slug = typeof flow.slug === 'string' ? flow.slug : 'unknown page';
			if ( 'OK' !== flow.verdict ) {
				problems.push( `${ slug } returned ${ typeof flow.verdict === 'string' ? flow.verdict : 'an unknown verdict' }` );
			}
			if ( 0 !== ( flow.console_errors ?? 0 ) ) {
				const messages = Array.isArray( flow.console_error_messages )
					? flow.console_error_messages.filter( ( message ) => typeof message === 'string' )
					: [];
				problems.push( `${ slug } logged console errors${ messages.length ? ': ' + messages.slice( 0, 3 ).join( ' | ' ) : '' }` );
			}
			const failures = flow.script_failures ?? [];
			for ( const failure of Array.isArray( failures ) ? failures : [ null ] ) {
				const fields = failure && typeof failure === 'object' ? [ failure.url, failure.status, failure.content_type ] : [];
				if ( fields.length !== 3 || ! fields.every( ( field ) => [ 'string', 'number', 'boolean' ].includes( typeof field ) ) ) {
					problems.push( `${ slug } recorded an invalid script failure` );
					continue;
				}
				problems.push( `${ slug } script response: ${ fields[ 0 ] } (${ fields[ 1 ] } ${ fields[ 2 ] })` );
			}
		}
	}
	if ( Array.isArray( result?.new_fatals ) && result.new_fatals.length ) {
		problems.push( 'debug.log recorded a new PHP fatal' );
	}
	const unique = [ ...new Set( problems ) ];
	return { ok: ! unique.length, problems: unique };
};

const PUBLIC_FLOWS = [
	[ '01-home', '/' ],
	[ '02-single-post', '/?p=1' ],
	[ '03-sample-page', '/?page_id=2' ],
];
const ADMIN_FLOWS = [
	[ '05-dashboard', '/wp-admin/' ],
	[ '06-posts-list', '/wp-admin/edit.php' ],
	[ '07-post-editor', '/wp-admin/post-new.php' ],
	[ '08-pages', '/wp-admin/edit.php?post_type=page' ],
	[ '09-media', '/wp-admin/upload.php' ],
	[ '10-users', '/wp-admin/users.php' ],
	[ '11-settings-general', '/wp-admin/options-general.php' ],
	[ '12-permalinks', '/wp-admin/options-permalink.php' ],
];

const main = async () => {
	const env = process.env;
	const { chromium } = require( env.PW_PATH || 'playwright-core' );
	const BASE = env.SMOKE_BASE || 'http://localhost:8889';
	const USER = env.SMOKE_USER || 'admin';
	const PASS = env.SMOKE_PASS || 'password';
	const OUT = process.argv[ 2 ] || './smoke-out';
	const DEBUG_LOG = env.DEBUG_LOG || null;
	const sleep = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );
	const logSize = () => {
		try {
			return fs.statSync( DEBUG_LOG ).size;
		} catch {
			return 0;
		}
	};
	const newFatals = ( fromByte ) => {
		try {
			const buf = fs.readFileSync( DEBUG_LOG );
			return buf.slice( fromByte ).toString( 'utf8' ).split( '\n' ).filter( ( l ) => /PHP Fatal error/i.test( l ) ).map( ( l ) => l.slice( 0, 200 ) );
		} catch {
			return [];
		}
	};

	fs.mkdirSync( OUT, { recursive: true } );
	const logBaseline = DEBUG_LOG ? logSize() : 0;
	// Playwright's own SIGTERM handler closes Chrome but keeps Node running, and the rest of the walk would
	// then record false page failures. Exit instead; Playwright's exit handler still kills Chrome.
	process.on( 'SIGTERM', () => process.exit( 1 ) );
	const browser = await chromium.launch( { headless: true, handleSIGTERM: false, channel: env.SMOKE_CHANNEL || undefined, args: connectArgs( env.SMOKE_CONNECT_TO ) } );
	const ctx = await browser.newContext( { viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2 } );
	// Avatars and theme fonts come from other hosts. A network problem there is not a broken site, and an
	// aborted request would log a console error, so answer them with an empty response.
	const siteHost = new URL( BASE ).host;
	await ctx.route( ( url ) => url.host !== siteHost, ( route ) => route.fulfill( { status: 204, body: '' } ) );
	const page = await ctx.newPage();
	const goto = ( url, options ) => page.goto( url, options ).catch( ( error ) => {
		if ( ! isConnectionError( error ) ) throw error;
		return page.goto( url, options );
	} );
	const out = { base: BASE, flows: [] };

	const visit = async ( slug, path ) => {
		const consoleErrs = [];
		const scriptFailures = [];
		let ignoredConsoleErrs = 0;
		const onmsg = ( m ) => {
			if ( m.type() !== 'error' ) return;
			const location = m.location();
			if ( isIgnored( m.text(), urlPathOf( location.url ), env ) ) {
				ignoredConsoleErrs++;
				return;
			}
			consoleErrs.push( m.text().slice( 0, 1000 ) + ( location.url ? ` (at ${ location.url }:${ location.lineNumber + 1 })` : '' ) );
		};
		const onerr = ( e ) => {
			const frame = frameOf( e.stack );
			if ( isIgnored( e.message, urlPathOf( frameUrlOf( e.stack ) ), env ) ) {
				ignoredConsoleErrs++;
				return;
			}
			consoleErrs.push( 'pageerror: ' + e.message.slice( 0, 1000 ) + ( frame ? ` (${ frame.trim() })` : '' ) );
		};
		const onresponse = ( r ) => {
			if ( r.request().resourceType() !== 'script' || scriptFailures.length >= 10 ) return;
			const contentType = r.headers()[ 'content-type' ] || '';
			if ( isBadScript( r.url(), r.status(), contentType, siteHost ) ) scriptFailures.push( { url: r.url(), status: r.status(), content_type: contentType } );
		};
		page.on( 'console', onmsg );
		page.on( 'pageerror', onerr );
		page.on( 'response', onresponse );
		let status = 'ERR';
		let redirect = '';
		try {
			// Wait for load, because async scripts can still be on their way at domcontentloaded.
			const r = await goto( BASE + path, { waitUntil: 'load', timeout: 25000 } );
			status = r ? r.status() : 'ERR';
			redirect = r ? adminRedirectOf( BASE + path, r.url() ) : '';
		} catch ( e ) {}
		await sleep( 900 );
		const info = await page.evaluate( () => {
			const html = document.body ? document.body.innerHTML : '';
			const text = document.body ? document.body.innerText : '';
			return {
				title: document.title,
				empty: ! html.trim(),
				fatal: /Fatal error|There has been a critical error|call to undefined/i.test( html ),
				needsBuild: /without JavaScript and CSS files/i.test( text ),
				snippet: text.replace( /\s+/g, ' ' ).slice( 0, 120 ),
			};
		} ).catch( () => null );
		await page.screenshot( { path: `${ OUT }/${ slug }.png` } ).catch( () => {} );
		page.off( 'console', onmsg );
		page.off( 'pageerror', onerr );
		page.off( 'response', onresponse );
		const verdict = verdictOf( status, info, redirect );
		out.flows.push( {
			slug,
			path,
			status,
			verdict,
			console_errors: consoleErrs.length,
			console_error_messages: consoleErrs.slice( 0, 3 ),
			ignored_console_errors: ignoredConsoleErrs,
			script_failures: scriptFailures,
		} );
		return verdict;
	};

	for ( const [ slug, path ] of PUBLIC_FLOWS ) await visit( slug, path );

	await goto( `${ BASE }/wp-login.php`, { waitUntil: 'domcontentloaded', timeout: 25000 } ).catch( () => {} );
	// wp-login.php focuses and selects #user_login 200ms after load; fill after that or the password lands in the wrong field.
	await page.waitForFunction( () => document.activeElement && document.activeElement.id === 'user_login', null, { timeout: 3000 } ).catch( () => {} );
	await page.fill( '#user_login', USER ).catch( () => {} );
	await page.fill( '#user_pass', PASS ).catch( () => {} );
	await page.click( '#wp-submit' ).catch( () => {} );
	// php -S answers one request at a time, so the redirect to the dashboard can take a while.
	await page.waitForSelector( '#wpadminbar, #correct-admin-email', { timeout: 25000 } ).catch( () => {} );
	// A site upgraded from before 5.3 has no admin_email_lifespan yet, so WordPress asks to confirm the admin email first.
	if ( await page.$( '#correct-admin-email' ).catch( () => null ) ) {
		await page.click( '#correct-admin-email' ).catch( () => {} );
		await page.waitForSelector( '#wpadminbar', { timeout: 25000 } ).catch( () => {} );
	}
	const loggedIn = await page.evaluate( () => !! document.getElementById( 'wpadminbar' ) || /Dashboard/i.test( document.title ) ).catch( () => false );
	await page.screenshot( { path: `${ OUT }/04-after-login.png` } ).catch( () => {} );
	out.login = { logged_in: loggedIn };

	if ( loggedIn ) {
		for ( const [ slug, path ] of ADMIN_FLOWS ) await visit( slug, path );
		if ( env.SMOKE_NETWORK === '1' ) await visit( '13-network-admin', '/wp-admin/network/' );
	}

	await goto( `${ BASE }/wp-admin/`, { waitUntil: 'domcontentloaded' } ).catch( () => {} );
	const logoutHref = await page.evaluate( () => {
		const a = [ ...document.querySelectorAll( 'a' ) ].find( ( link ) => /action=logout/.test( link.href ) );
		return a ? a.href : null;
	} ).catch( () => null );
	if ( logoutHref ) {
		await goto( logoutHref, { waitUntil: 'domcontentloaded' } ).catch( () => {} );
		const confirm = await page.$( 'a[href*="action=logout"][href*="_wpnonce"]' ).catch( () => null );
		if ( confirm ) await confirm.click().catch( () => {} );
		await page.waitForSelector( '#loginform', { timeout: 25000 } ).catch( () => {} );
		await page.screenshot( { path: `${ OUT }/14-logout.png` } ).catch( () => {} );
		// The login form also shows to a logged-in user, so check that wp-admin now asks to log in.
		const r = await goto( `${ BASE }/wp-admin/`, { waitUntil: 'domcontentloaded', timeout: 25000 } ).catch( () => null );
		out.logout = { confirmed: !! r && await page.evaluate( () => /\/wp-login\.php$/.test( location.pathname ) && !! document.getElementById( 'loginform' ) ).catch( () => false ) };
	} else out.logout = { confirmed: 'no-link' };

	if ( DEBUG_LOG ) {
		out.new_fatals = newFatals( logBaseline );
		// Kept for the result.json shape that core-release-utils reads; judge() uses new_fatals.
		if ( out.new_fatals.length ) out.verdict = 'FATALS-IN-LOG';
	}
	Object.assign( out, judge( out ) );
	fs.writeFileSync( `${ OUT }/result.json`, JSON.stringify( out, null, 2 ) );
	console.log( JSON.stringify( out, null, 2 ) );
	await browser.close().catch( () => {} );
	for ( const line of annotationsOf( out.problems ) ) console.log( line );
	process.exit( out.ok ? 0 : 1 );
};

if ( require.main === module ) {
	main().catch( ( e ) => {
		console.error( 'SMOKE ERR:', e.message );
		console.log( `::error::the browser walkthrough crashed: ${ escapeAnnotation( e.message ) }` );
		process.exit( 1 );
	} );
}

module.exports = { judge, isBadScript, adminRedirectOf, connectArgs, isIgnored, urlPathOf, frameOf, frameUrlOf, verdictOf, annotationsOf, isConnectionError, escapeAnnotation, UNLOAD_POLICY_ERROR, NOT_FOUND_ERROR, SYNC_XHR_ERROR };
