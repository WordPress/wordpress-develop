/**
 * Cookie functions.
 *
 * Provides helpers to read and write cookies, and to store the user settings
 * of the admin screens in the `wp-settings-{user_id}` cookie.
 *
 * @since 2.7.0
 *
 * @output wp-includes/js/utils.js
 */

/* global userSettings, getAllUserSettings, wpCookies, setUserSetting */
/* exported getUserSetting, setUserSetting, deleteUserSetting */

/**
 * Helper functions to read and write cookies.
 *
 * @since 2.7.0
 *
 * @namespace wpCookies
 */
window.wpCookies = {
// The following functions are from Cookie.js class in TinyMCE 3, Moxiecode, used under LGPL.

	/**
	 * Calls a function for each item of an array or each property of an object.
	 *
	 * The loop stops when the callback returns false.
	 *
	 * @since 2.7.0
	 *
	 * @param {(Array|Object)} obj     The array or object to loop through.
	 * @param {Function}       cb      The callback to call. Receives the value, the index
	 *                                 or key, and the array or object.
	 * @param {Object}         [scope] Optional. The value of `this` in the callback.
	 *                                 Default is the array or object itself.
	 * @return {number} 1 when all items were looped through, 0 when the loop stopped
	 *                  or there was nothing to loop through.
	 */
	each: function( obj, cb, scope ) {
		var n, l;

		if ( ! obj ) {
			return 0;
		}

		scope = scope || obj;

		if ( typeof( obj.length ) !== 'undefined' ) {
			for ( n = 0, l = obj.length; n < l; n++ ) {
				if ( cb.call( scope, obj[n], n, obj ) === false ) {
					return 0;
				}
			}
		} else {
			for ( n in obj ) {
				if ( obj.hasOwnProperty(n) ) {
					if ( cb.call( scope, obj[n], n, obj ) === false ) {
						return 0;
					}
				}
			}
		}
		return 1;
	},

	/**
	 * Get a multi-values cookie.
	 * Returns a JS object with the name: 'value' pairs.
	 *
	 * @since 2.7.0
	 *
	 * @param {string} name The name of the cookie.
	 * @return {(Object|undefined)} The cookie values as a JS object, or undefined
	 *                              when the cookie is not set or is empty.
	 */
	getHash: function( name ) {
		var cookie = this.get( name ), values;

		if ( cookie ) {
			this.each( cookie.split('&'), function( pair ) {
				pair = pair.split('=');
				values = values || {};
				values[pair[0]] = pair[1];
			});
		}

		return values;
	},

	/**
	 * Set a multi-values cookie.
	 *
	 * 'values_obj' is the JS object that is stored. It is encoded as URI in wpCookies.set().
	 *
	 * @since 2.7.0
	 *
	 * @param {string}      name       The name of the cookie.
	 * @param {Object}      values_obj The values to store in the cookie.
	 * @param {number|Date} [expires]  Optional. Expiration time in seconds or a Date object.
	 * @param {string}      [path]     Optional. The path on the server in which the cookie will be available on.
	 * @param {string}      [domain]   Optional. The domain that the cookie is available to.
	 * @param {boolean}     [secure]   Optional. Whether the cookie should only be transmitted over a secure HTTPS connection.
	 */
	setHash: function( name, values_obj, expires, path, domain, secure ) {
		var str = '';

		this.each( values_obj, function( val, key ) {
			str += ( ! str ? '' : '&' ) + key + '=' + val;
		});

		this.set( name, str, expires, path, domain, secure );
	},

	/**
	 * Get a cookie.
	 *
	 * @since 2.7.0
	 *
	 * @param {string} name The name of the cookie.
	 * @return {(string|null|undefined)} The cookie value. Null when the cookie
	 *                                   is not set, or undefined when there are
	 *                                   no cookies at all.
	 */
	get: function( name ) {
		var e, b,
			cookie = document.cookie,
			p = name + '=';

		if ( ! cookie ) {
			return;
		}

		b = cookie.indexOf( '; ' + p );

		if ( b === -1 ) {
			b = cookie.indexOf(p);

			if ( b !== 0 ) {
				return null;
			}
		} else {
			b += 2;
		}

		e = cookie.indexOf( ';', b );

		if ( e === -1 ) {
			e = cookie.length;
		}

		return decodeURIComponent( cookie.substring( b + p.length, e ) );
	},

	/**
	 * Set a cookie.
	 *
	 * The 'expires' arg can be either a JS Date() object set to the expiration date (back-compat)
	 * or the number of seconds until expiration.
	 *
	 * @since 2.7.0
	 *
	 * @param {string}      name      The name of the cookie.
	 * @param {string}      value     The value of the cookie.
	 * @param {number|Date} [expires] Optional. Expiration time in seconds or a Date object.
	 * @param {string}      [path]    Optional. The path on the server in which the cookie will be available on.
	 * @param {string}      [domain]  Optional. The domain that the cookie is available to.
	 * @param {boolean}     [secure]  Optional. Whether the cookie should only be transmitted over a secure HTTPS connection.
	 */
	set: function( name, value, expires, path, domain, secure ) {
		var d = new Date();

		if ( typeof( expires ) === 'object' && expires.toGMTString ) {
			expires = expires.toGMTString();
		} else if ( parseInt( expires, 10 ) ) {
			d.setTime( d.getTime() + ( parseInt( expires, 10 ) * 1000 ) ); // Time must be in milliseconds.
			expires = d.toGMTString();
		} else {
			expires = '';
		}

		document.cookie = name + '=' + encodeURIComponent( value ) +
			( expires ? '; expires=' + expires : '' ) +
			( path    ? '; path=' + path       : '' ) +
			( domain  ? '; domain=' + domain   : '' ) +
			( secure  ? '; secure'             : '' );
	},

	/**
	 * Remove a cookie.
	 *
	 * This is done by setting it to an empty value and setting the expiration time in the past.
	 *
	 * @since 2.7.0
	 * @since 4.0.0 Added the `domain` and `secure` parameters.
	 *
	 * @param {string}  name     The name of the cookie.
	 * @param {string}  [path]   Optional. The path on the server in which the cookie will be available on.
	 * @param {string}  [domain] Optional. The domain that the cookie is available to.
	 * @param {boolean} [secure] Optional. Whether the cookie should only be transmitted over a secure HTTPS connection.
	 */
	remove: function( name, path, domain, secure ) {
		this.set( name, '', -1000, path, domain, secure );
	}
};

/**
 * Gets a user setting stored in the `wp-settings-{user_id}` cookie.
 *
 * @since 2.7.0
 *
 * @param {string} name  The name of the setting.
 * @param {*}      [def] Optional. The value to return when the setting is not set.
 * @return {*} The value of the setting as a string. The default value, or an empty
 *             string, when the setting is not set.
 */
window.getUserSetting = function( name, def ) {
	var settings = getAllUserSettings();

	if ( settings.hasOwnProperty( name ) ) {
		return settings[name];
	}

	if ( typeof def !== 'undefined' ) {
		return def;
	}

	return '';
};

/**
 * Saves a user setting in the `wp-settings-{user_id}` cookie.
 *
 * Both name and value must be only ASCII letters, numbers, underscore or hyphen
 * and the shorter, the better (cookies can store maximum 4KB). Not suitable to store text.
 * The value is converted and stored as string.
 *
 * @since 2.7.0
 *
 * @param {string}           name   The name of the setting.
 * @param {(string|number)}  value  The value of the setting.
 * @param {(boolean|number)} [_del] Optional. Whether to delete the setting instead.
 *                                  Used by deleteUserSetting(). Default false.
 * @return {(string|boolean)} The name of the setting, or false when the user
 *                            settings are not available.
 */
window.setUserSetting = function( name, value, _del ) {
	if ( 'object' !== typeof userSettings ) {
		return false;
	}

	var uid = userSettings.uid,
		settings = wpCookies.getHash( 'wp-settings-' + uid ),
		path = userSettings.url,
		secure = !! userSettings.secure;

	name = name.toString().replace( /[^A-Za-z0-9_-]/g, '' );

	if ( typeof value === 'number' ) {
		value = parseInt( value, 10 );
	} else {
		value = value.toString().replace( /[^A-Za-z0-9_-]/g, '' );
	}

	settings = settings || {};

	if ( _del ) {
		delete settings[name];
	} else {
		settings[name] = value;
	}

	wpCookies.setHash( 'wp-settings-' + uid, settings, 31536000, path, '', secure );
	wpCookies.set( 'wp-settings-time-' + uid, userSettings.time, 31536000, path, '', secure );

	return name;
};

/**
 * Deletes a user setting from the `wp-settings-{user_id}` cookie.
 *
 * @since 2.7.0
 *
 * @param {string} name The name of the setting to delete.
 * @return {(string|boolean)} The name of the setting, or false when the user
 *                            settings are not available.
 */
window.deleteUserSetting = function( name ) {
	return setUserSetting( name, '', 1 );
};

/**
 * Gets all the user settings stored in the `wp-settings-{user_id}` cookie.
 *
 * @since 2.7.0
 *
 * @return {Object} All the user settings as a JS object, or an empty object
 *                  when there are none.
 */
window.getAllUserSettings = function() {
	if ( 'object' !== typeof userSettings ) {
		return {};
	}

	return wpCookies.getHash( 'wp-settings-' + userSettings.uid ) || {};
};
