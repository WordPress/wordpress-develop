declare var wp: any;
declare var jQuery: import('jquery').JQueryStatic;
declare var _: import('underscore');
declare var HTMLHint: import('htmlhint').HTMLHint;

/**
 * Methods available on a jQuery UI widget instance, such as `wp.wpdialog`.
 *
 * Only the surface `dialog.js` relies on is described.
 */
interface JQueryUIWidgetInstance {
	element: JQuery;
	isOpen(): boolean;
	_trigger( type: string ): boolean;
	_super( ...args: unknown[] ): unknown;
}

/**
 * Constructor created by `jQuery.widget()`.
 *
 * The factory assigns this constructor to `jQuery.wp.wpdialog` and returns it.
 * Only the surface `dialog.js` relies on is described.
 */
interface JQueryUIWidgetConstructor {
	prototype: JQueryUIWidgetInstance & {
		options: {
			closeOnEscape: boolean;
		};
	};
}

/**
 * jQuery with the widget factory and WordPress dialog widget used by `dialog.js`.
 *
 * Present when `jquery-ui-dialog` and `wpdialogs` are enqueued.
 * Only the surface `dialog.js` relies on is described.
 */
interface JQueryDialogStatic extends JQueryStatic {
	widget(
		name: string,
		base: object,
		prototype: {
			open?: ( this: JQueryUIWidgetInstance ) => void;
		}
	): JQueryUIWidgetConstructor;
	ui: {
		dialog: object;
	};
	wp: {
		wpdialog: JQueryUIWidgetConstructor;
	};
}
