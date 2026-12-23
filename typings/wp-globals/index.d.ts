declare var wp: any;
declare var jQuery: import('jquery').JQueryStatic;
declare var _: import('underscore');
declare var HTMLHint: import('htmlhint').HTMLHint;

/**
 * Methods available on a jQuery UI widget instance, such as `wp.wpdialog`.
 */
interface JQueryUIWidgetInstance {
	element: JQuery;
	isOpen(): boolean;
	_trigger( type: string ): boolean;
	_super( ...args: unknown[] ): unknown;
}

/**
 * jQuery UI widget factory and the WordPress dialog widget built on it.
 *
 * Present when `jquery-ui-dialog` and `wpdialogs` are enqueued.
 */
interface JQueryStatic {
	widget(
		name: string,
		base: object,
		prototype: {
			open?: ( this: JQueryUIWidgetInstance ) => void;
		}
	): JQueryStatic;
	ui: {
		dialog: object;
	};
	wp: {
		wpdialog: {
			prototype: {
				options: {
					closeOnEscape: boolean;
				};
			};
		};
	};
}
