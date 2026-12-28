/**
 * Globals which the TypeScript `dom` lib does not declare.
 *
 * Each is optional, because none of them can be assumed to exist. Code must guard every one of them
 * with a `typeof` check, or reach it as a property of `window`, before use.
 */

/**
 * Present only when the script is running inside a Worker.
 *
 * This is declared by the `webworker` lib, which cannot be added alongside the `dom` lib because the
 * two conflict. Code which may run in either context therefore has to declare it.
 */
declare var WorkerGlobalScope: Function | undefined;

/**
 * Localized onto `zxcvbn-async` by `WP_Scripts::localize()`.
 * Present only when that script is enqueued.
 */
declare var _zxcvbnSettings: { src: string } | undefined;

/**
 * Localized onto `wp-api-request` by `WP_Scripts::localize()`.
 * Present only when that script is enqueued.
 */
declare var wpApiSettings: {
	root: string;
	nonce: string;
	versionString: string;
} | undefined;

/**
 * WordPress admin AJAX endpoint URL, printed in admin headers.
 */
declare var ajaxurl: string | undefined;

/**
 * Admin page hook suffix, such as `post-php`, printed in admin headers.
 */
declare var adminpage: string | undefined;

/**
 * Current post ID printed on legacy media-upload screens.
 */
declare var post_id: number | undefined;

interface Window {
	dialogArguments?: Window;
	WPSetAsThumbnail?: ( id: string | number, nonce: string ) => void;
	WPSetThumbnailID?: ( id: string | number ) => void;
	WPSetThumbnailHTML?: ( html: string ) => void;

	/**
	 * The zxcvbn library, loaded on demand by `zxcvbn-async`.
	 * Present only once that script has loaded it.
	 */
	zxcvbn?: ( password: string, userInputs?: string[] ) => { score: number };

	/**
	 * Deprecated alias of `wp.passwordStrength.meter()`, set by `password-strength-meter`.
	 */
	passwordStrength?: ( password1: string, disallowedList: string[] | string, password2?: string ) => number;
}
