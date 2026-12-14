/**
 * @output wp-includes/js/wp-command-palette-loader.js
 */

/**
 * Opens the Command Palette, loading its assets on first use.
 *
 * On screens that do not load the Command Palette up front, its scripts and
 * styles are printed into an inert template by
 * wp_print_command_palette_assets_template(). For someone who has not used the
 * palette yet, they are only downloaded once the page is idle, and added to the
 * page when the palette is first requested, with the keyboard shortcut or the
 * toolbar button, so that they do not delay every admin page load. For someone
 * who has used it before, they are added to the page once it is idle, so that
 * the palette opens right away.
 *
 * @since 7.3.0
 */
( function ( window, document ) {
	const TEMPLATE_ID = 'wp-command-palette-assets';
	const TOOLBAR_ITEM_ID = 'wp-admin-bar-command-palette';
	const TOOLBAR_LINK_SELECTOR = '#' + TOOLBAR_ITEM_ID + ' > .ab-item';
	const USED_PALETTE_SETTING = 'commandpalette';
	const IS_APPLE_OS = /Mac|iPod|iPhone|iPad/.test( window.navigator.platform );

	/** @type {Promise<boolean>|null} */
	let paletteAssetsLoading = null;
	/** @type {HTMLScriptElement[]|null} */
	let paletteScriptsNotYetRun = null;
	/** @type {Promise<unknown>} */
	let paletteStylesLoading = Promise.resolve();
	let arePaletteAssetsLoaded = false;
	let isWaitingToOpen = false;

	/**
	 * Tells whether a key press is the shortcut that opens the Command Palette.
	 *
	 * @param {KeyboardEvent} event The key press.
	 * @return {boolean} Whether the key press is Cmd+K on Apple devices or Ctrl+K elsewhere.
	 */
	function isOpenPaletteShortcut( event ) {
		const primaryModifier = IS_APPLE_OS ? event.metaKey : event.ctrlKey;

		return primaryModifier && ! event.altKey && ! event.shiftKey && 'k' === event.key?.toLowerCase();
	}

	/**
	 * Tells whether the Command Palette assets have not finished loading into the page yet.
	 *
	 * @return {boolean} Whether the assets are still in their template or still loading.
	 */
	function arePaletteAssetsPending() {
		return ! arePaletteAssetsLoaded && ( null !== paletteScriptsNotYetRun || null !== document.getElementById( TEMPLATE_ID ) );
	}

	/**
	 * Tells whether the current user has opened the Command Palette before.
	 *
	 * @return {boolean} Whether the user setting records an earlier use.
	 */
	function hasUserUsedPalette() {
		return 'function' === typeof window.getUserSetting && 'used' === window.getUserSetting( USED_PALETTE_SETTING );
	}

	/**
	 * Records in the user settings that the current user has opened the Command Palette.
	 */
	function rememberUserUsedPalette() {
		if ( ! hasUserUsedPalette() && 'function' === typeof window.setUserSetting ) {
			window.setUserSetting( USED_PALETTE_SETTING, 'used' );
		}
	}

	/**
	 * Adds a script to the page and waits until it has run.
	 *
	 * A script added with the DOM runs as soon as it is inserted when it is
	 * inline, but only after it has loaded when it has a source. Waiting for
	 * each one keeps the order in which they were printed.
	 *
	 * @param {HTMLScriptElement} templateScript The script as printed in the template.
	 * @return {Promise<boolean>} Resolves to whether the script loaded and ran.
	 */
	function insertScript( templateScript ) {
		const script = document.createElement( 'script' );

		for ( const attribute of templateScript.attributes ) {
			script.setAttribute( attribute.name, attribute.value );
		}
		script.text = templateScript.text;

		if ( ! script.hasAttribute( 'src' ) ) {
			document.body.appendChild( script );
			return Promise.resolve( true );
		}

		return new Promise( ( resolve ) => {
			script.onload = () => resolve( true );
			script.onerror = () => {
				script.remove();
				resolve( false );
			};
			document.body.appendChild( script );
		} );
	}

	/**
	 * Adds a stylesheet to the page and waits until it has loaded.
	 *
	 * @param {HTMLLinkElement|HTMLStyleElement} templateStyle The style as printed in the template.
	 * @return {Promise<void>} Resolves once the stylesheet has loaded or failed to load.
	 */
	function insertStyle( templateStyle ) {
		const style = document.importNode( templateStyle, true );

		if ( 'LINK' !== style.tagName ) {
			document.head.appendChild( style );
			return Promise.resolve();
		}

		return new Promise( ( resolve ) => {
			style.onload = () => resolve();
			style.onerror = () => resolve();
			document.head.appendChild( style );
		} );
	}

	/**
	 * Asks the browser to start downloading a script before it is inserted.
	 *
	 * @param {string} url The script URL.
	 */
	function preloadScript( url ) {
		const link = document.createElement( 'link' );

		link.rel = 'preload';
		link.as = 'script';
		link.href = url;
		document.head.appendChild( link );
	}

	/**
	 * Asks the browser to download a file into its cache without running it.
	 *
	 * @param {string} url The file URL.
	 */
	function prefetchFile( url ) {
		const link = document.createElement( 'link' );

		link.rel = 'prefetch';
		link.href = url;
		document.head.appendChild( link );
	}

	/**
	 * Downloads the Command Palette's scripts and styles without running them.
	 *
	 * This takes the download off the first time the palette is opened, while the page itself
	 * still does not parse or run the palette's scripts until then.
	 */
	function prefetchPaletteAssets() {
		const template = /** @type {HTMLTemplateElement|null} */ ( document.getElementById( TEMPLATE_ID ) );

		if ( ! template ) {
			return;
		}

		for ( const asset of template.content.querySelectorAll( 'script[src], link[rel="stylesheet"][href]' ) ) {
			const url = asset.getAttribute( 'src' ) || asset.getAttribute( 'href' );

			if ( url ) {
				prefetchFile( url );
			}
		}
	}

	/**
	 * Runs a callback once the page has loaded and the browser is idle.
	 *
	 * @param {Function} callback The callback.
	 */
	function whenPageIsIdle( callback ) {
		const scheduleWhenIdle = () => {
			if ( 'requestIdleCallback' in window ) {
				window.requestIdleCallback( () => callback() );
			} else {
				setTimeout( callback, 1 );
			}
		};

		if ( 'complete' === document.readyState ) {
			scheduleWhenIdle();
		} else {
			window.addEventListener( 'load', scheduleWhenIdle, { once: true } );
		}
	}

	/**
	 * Shows that the Command Palette is loading, or that it has finished loading.
	 *
	 * @param {boolean} isPaletteLoading Whether the palette is loading.
	 */
	function showPaletteLoading( isPaletteLoading ) {
		const toolbarItem = document.getElementById( TOOLBAR_ITEM_ID );

		if ( toolbarItem ) {
			toolbarItem.classList.toggle( 'is-loading', isPaletteLoading );
			toolbarItem.querySelector( '.ab-item' )?.setAttribute( 'aria-busy', isPaletteLoading ? 'true' : 'false' );
		}

		if ( isPaletteLoading ) {
			window.wp.a11y.speak( window.wp.i18n.__( 'Loading the command palette.' ) );
		}
	}

	/**
	 * Takes the Command Palette's assets out of the template and adds its styles to the page.
	 *
	 * @return {HTMLScriptElement[]} The palette's scripts, in the order they were printed.
	 */
	function takePaletteAssetsFromTemplate() {
		const template = /** @type {HTMLTemplateElement|null} */ ( document.getElementById( TEMPLATE_ID ) );

		if ( ! template ) {
			return [];
		}

		template.remove();

		paletteStylesLoading = Promise.all(
			Array.from(
				template.content.querySelectorAll( 'link[rel="stylesheet"], style' ),
				( style ) => insertStyle( /** @type {HTMLLinkElement|HTMLStyleElement} */ ( style ) )
			)
		);

		return Array.from( template.content.querySelectorAll( 'script' ) );
	}

	/**
	 * Runs the Command Palette's scripts that have not run yet, in their printed order.
	 *
	 * All of them are preloaded at once and then run one after the other. When one fails to
	 * load, the ones from there on are kept, so that the next attempt continues with them.
	 *
	 * @param {HTMLScriptElement[]} scripts The scripts that have not run yet. Emptied as they run.
	 * @return {Promise<boolean>} Resolves to whether every script has run.
	 */
	async function runPaletteScripts( scripts ) {
		for ( const script of scripts ) {
			const url = script.getAttribute( 'src' );

			if ( url ) {
				preloadScript( url );
			}
		}

		while ( scripts.length ) {
			if ( ! ( await insertScript( scripts[ 0 ] ) ) ) {
				return false;
			}

			scripts.shift();
		}

		return true;
	}

	/**
	 * Adds the Command Palette's assets to the page, or retries the scripts that failed to load.
	 *
	 * @return {Promise<boolean>} Resolves to whether the palette is ready to open.
	 */
	function loadPaletteAssets() {
		if ( ! paletteAssetsLoading ) {
			if ( null === paletteScriptsNotYetRun ) {
				paletteScriptsNotYetRun = takePaletteAssetsFromTemplate();
			}

			paletteAssetsLoading = Promise.all( [
				runPaletteScripts( paletteScriptsNotYetRun ),
				paletteStylesLoading,
			] ).then( ( [ arePaletteScriptsRun ] ) => {
				arePaletteAssetsLoaded = arePaletteScriptsRun;

				if ( ! arePaletteScriptsRun ) {
					paletteAssetsLoading = null;
				}

				return arePaletteScriptsRun;
			} );
		}

		return paletteAssetsLoading;
	}

	/**
	 * Opens the Command Palette, adding its assets to the page first if needed.
	 */
	async function openPalette() {
		if ( isWaitingToOpen ) {
			return;
		}

		rememberUserUsedPalette();

		if ( ! arePaletteAssetsLoaded ) {
			isWaitingToOpen = true;
			showPaletteLoading( true );
			const isPaletteReady = await loadPaletteAssets();
			showPaletteLoading( false );
			isWaitingToOpen = false;

			if ( ! isPaletteReady ) {
				window.wp.a11y.speak( window.wp.i18n.__( 'The command palette could not be loaded. Please try again.' ), 'assertive' );
				return;
			}
		}

		window.wp.data.dispatch( 'core/commands' ).open();
	}

	/**
	 * Prepares the Command Palette once the page is idle.
	 *
	 * Someone who has used the palette before gets it added to the page, so it opens
	 * right away. Everyone else only gets its files downloaded.
	 */
	function preparePaletteWhenIdle() {
		if ( hasUserUsedPalette() ) {
			loadPaletteAssets();
		} else {
			prefetchPaletteAssets();
		}
	}

	document.addEventListener( 'keydown', ( event ) => {
		if ( event.defaultPrevented || ! isOpenPaletteShortcut( event ) || ! arePaletteAssetsPending() ) {
			return;
		}

		event.preventDefault();
		openPalette();
	} );

	document.addEventListener( 'click', ( event ) => {
		if ( ! ( event.target instanceof Element ) || ! event.target.closest( TOOLBAR_LINK_SELECTOR ) ) {
			return;
		}

		event.preventDefault();
		openPalette();
	} );

	whenPageIsIdle( preparePaletteWhenIdle );
}( window, document ) );
