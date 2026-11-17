/**
 * Attempts to re-color SVG icons used in the admin menu or the toolbar.
 *
 * SVG menu icons are provided as base64-encoded data URIs in the
 * `background-image` CSS property. This script decodes them, replaces
 * their fill colors with the colors of the current admin color scheme,
 * and encodes them back.
 *
 * @since 3.8.0
 *
 * @output wp-admin/js/svg-painter.js
 */

window.wp = window.wp || {};

/**
 * Paints the SVG icons of the admin menu and the toolbar.
 *
 * @since 3.8.0
 *
 * @namespace wp.svgPainter
 */
wp.svgPainter = ( function( $, window, document, undefined ) {
	'use strict';
	var selector, painter,
		colorscheme = {},
		elements = [];

	$( function() {
		wp.svgPainter.init();
	});

	return {
		/**
		 * Initializes the SVG painter.
		 *
		 * Finds the menu and toolbar icons, loads the current color scheme
		 * and paints the icons.
		 *
		 * @since 3.8.0
		 */
		init: function() {
			painter = this;
			selector = $( '#adminmenu .wp-menu-image, #wpadminbar .ab-item' );

			painter.setColors();
			painter.findElements();
			painter.paint();
		},

		/**
		 * Sets the colors used to paint the icons.
		 *
		 * If no colors are passed, the colors of the current admin color
		 * scheme from `window._wpColorScheme` are used. The colors are only
		 * applied when the `base`, `current` and `focus` icon colors are set.
		 *
		 * @since 3.8.0
		 *
		 * @param {Object} [colors]             Optional. The color scheme to use.
		 * @param {Object} colors.icons         The icon colors.
		 * @param {string} colors.icons.base    Color for icons in their default state.
		 * @param {string} colors.icons.current Color for the icon of the current menu item.
		 * @param {string} colors.icons.focus   Color for icons on hover.
		 */
		setColors: function( colors ) {
			if ( typeof colors === 'undefined' && typeof window._wpColorScheme !== 'undefined' ) {
				colors = window._wpColorScheme;
			}

			if ( colors && colors.icons && colors.icons.base && colors.icons.current && colors.icons.focus ) {
				colorscheme = colors.icons;
			}
		},

		/**
		 * Finds the menu and toolbar elements that use a base64-encoded SVG
		 * as background image, and stores them to be painted.
		 *
		 * @since 3.8.0
		 */
		findElements: function() {
			selector.each( function() {
				var $this = $(this), bgImage = $this.css( 'background-image' );

				if ( bgImage && bgImage.indexOf( 'data:image/svg+xml;base64' ) != -1 ) {
					elements.push( $this );
				}
			});
		},

		/**
		 * Paints all the stored SVG icons.
		 *
		 * The icon of the current menu item is painted with the `current`
		 * color. All other icons are painted with the `base` color, and
		 * switch to the `focus` color on hover.
		 *
		 * @since 3.8.0
		 */
		paint: function() {
			// Loop through all elements.
			$.each( elements, function( index, $element ) {
				var $menuitem = $element.parent().parent();

				if ( $menuitem.hasClass( 'current' ) || $menuitem.hasClass( 'wp-has-current-submenu' ) ) {
					// Paint icon in 'current' color.
					painter.paintElement( $element, 'current' );
				} else {
					// Paint icon in base color.
					painter.paintElement( $element, 'base' );

					// Set hover callbacks.
					$menuitem.on( 'mouseenter', function() {
						painter.paintElement( $element, 'focus' );
					} ).on( 'mouseleave', function() {
						// Match the delay from hoverIntent.
						window.setTimeout( function() {
							painter.paintElement( $element, 'base' );
						}, 100 );
					} );
				}
			});
		},

		/**
		 * Paints a single SVG icon with a color from the color scheme.
		 *
		 * Decodes the base64-encoded SVG in the element's background image,
		 * replaces its fill colors and encodes it again. The result is cached
		 * on the element for each color, so each icon is only processed once
		 * per color.
		 *
		 * @since 3.8.0
		 *
		 * @param {jQuery} $element  The element whose background SVG to paint.
		 * @param {string} colorType The color to use: 'base', 'current' or 'focus'.
		 */
		paintElement: function( $element, colorType ) {
			var xml, encoded, color;

			if ( ! colorType || ! colorscheme.hasOwnProperty( colorType ) ) {
				return;
			}

			color = colorscheme[ colorType ];

			// Only accept hex colors: #101 or #101010.
			if ( ! color.match( /^(#[0-9a-f]{3}|#[0-9a-f]{6})$/i ) ) {
				return;
			}

			xml = $element.data( 'wp-ui-svg-' + color );

			if ( xml === 'none' ) {
				return;
			}

			if ( ! xml ) {
				encoded = $element.css( 'background-image' ).match( /.+data:image\/svg\+xml;base64,([A-Za-z0-9\+\/\=]+)/ );

				if ( ! encoded || ! encoded[1] ) {
					$element.data( 'wp-ui-svg-' + color, 'none' );
					return;
				}

				try {
					xml = window.atob( encoded[1] );
				} catch ( error ) {}

				if ( xml ) {
					// Replace `fill` attributes.
					xml = xml.replace( /fill="(.+?)"/g, 'fill="' + color + '"');

					// Replace `style` attributes.
					xml = xml.replace( /style="(.+?)"/g, 'style="fill:' + color + '"');

					// Replace `fill` properties in `<style>` tags.
					xml = xml.replace( /fill:.*?;/g, 'fill: ' + color + ';');

					xml = window.btoa( xml );

					$element.data( 'wp-ui-svg-' + color, xml );
				} else {
					$element.data( 'wp-ui-svg-' + color, 'none' );
					return;
				}
			}

			$element.attr( 'style', 'background-image: url("data:image/svg+xml;base64,' + xml + '") !important;' );
		}
	};

})( jQuery, window, document );
