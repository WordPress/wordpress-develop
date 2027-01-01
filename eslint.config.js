/**
 * ESLint v10 flat config entry point.
 *
 * Replaces JSHint with a minimal baseline ESLint configuration and
 * includes JSDoc linting for core JavaScript files.
 */

const globals = require( 'globals' );
const jsdocPlugin = require( 'eslint-plugin-jsdoc' );
const wordpressPlugin = require( '@wordpress/eslint-plugin' );

module.exports = [
	{
		ignores: [
			'.cache/**',
			'.devcontainer/**',
			'.github/**',
			'artifacts/**',
			'build/**',
			'**/build/**',
			'coverage/**',
			'jsdoc/**',
			'node_modules/**',
			'src/js/_enqueues/vendor/**',
			'src/wp-admin/js/**',
			'src/wp-content/mu-plugins/**',
			'src/wp-content/plugins/**',
			'src/wp-content/themes/**/node_modules/**',
			'src/wp-content/themes/twentyeleven/**',
			'src/wp-content/themes/twentyfifteen/js/html5.js',
			'src/wp-content/themes/twentyfourteen/js/html5.js',
			'src/wp-content/themes/twentynineteen/postcss.config.js',
			'src/wp-content/themes/twentyseventeen/assets/js/html5.js',
			'src/wp-content/themes/twentyseventeen/assets/js/jquery.scrollTo.js',
			'src/wp-content/themes/twentysixteen/js/html5.js',
			'src/wp-content/themes/twentythirteen/**',
			'src/wp-content/themes/twentytwelve/**',
			'src/wp-content/themes/twentytwentyone/postcss.config.js',
			'src/wp-content/upgrade/**',
			'src/wp-content/uploads/**',
			'src/wp-includes/blocks/**/*.js',
			'src/wp-includes/js/**',
			'tests/phpunit/**',
			'tests/qunit/vendor/**',
			'typings/**',
			'vendor/**',
		],
	},
	{
		plugins: {
			'@wordpress': wordpressPlugin,
		},
		languageOptions: {
			ecmaVersion: 2020,
			sourceType: 'script',
			globals: {
				...globals.browser,
				_: 'readonly',
				Backbone: 'readonly',
				jQuery: 'readonly',
				wp: 'readonly',
			},
		},
		rules: {
			// Baseline rules matching the previous JSHint configuration.
			curly: 'error',
			eqeqeq: [ 'error', 'smart' ],
			'no-caller': 'error',
			'no-irregular-whitespace': 'error',
			'no-undef': 'error',
			'no-unused-vars': [
				'error',
				{
					caughtErrors: 'none',
					ignoreRestSiblings: true,
				},
			],
			quotes: [ 'error', 'single', { avoidEscape: true } ],
			'wrap-iife': [ 'error', 'any' ],

			// Additional core safety and bug-catching rules.
			'@wordpress/valid-sprintf': 'error',
			'array-callback-return': 'error',
			'constructor-super': 'error',
			'dot-notation': 'error',
			'no-bitwise': 'error',
			'no-cond-assign': [ 'error', 'except-parens' ],
			'no-console': 'error',
			'no-const-assign': 'error',
			'no-debugger': 'error',
			'no-dupe-args': 'error',
			'no-dupe-class-members': 'error',
			'no-dupe-keys': 'error',
			'no-duplicate-case': 'error',
			'no-duplicate-imports': 'error',
			'no-else-return': 'error',
			'no-eval': 'error',
			'no-extra-semi': 'error',
			'no-fallthrough': 'error',
			'no-lonely-if': 'error',
			'no-multi-str': 'error',
			'no-nested-ternary': 'error',
			'no-redeclare': 'error',
			'no-undef-init': 'error',
			'no-unreachable': 'error',
			'no-unsafe-negation': 'error',
			'no-unused-expressions': 'error',
			'no-useless-computed-key': 'error',
			'no-useless-constructor': 'error',
			'no-useless-return': 'error',
			'no-with': 'error',
			'prefer-const': [
				'error',
				{
					destructuring: 'all',
				},
			],
			'valid-typeof': 'error',

			// WordPress i18n rules (i18n-ellipsis left for a dedicated string-change PR).
			'@wordpress/i18n-hyphenated-range': 'error',
			'@wordpress/i18n-no-collapsible-whitespace': 'error',
			'@wordpress/i18n-no-flanking-whitespace': 'error',
			'@wordpress/i18n-no-placeholders-only': 'error',
			'@wordpress/i18n-no-variables': 'error',
			'@wordpress/i18n-translator-comments': 'error',
		},
	},
	{
		files: [ 'src/js/**/*.js' ],
		plugins: {
			jsdoc: jsdocPlugin,
		},
		settings: {
			jsdoc: {
				tagNamePreference: {
					arg: 'param',
					argument: 'param',
					extends: 'augments',
					returns: 'return',
				},
				preferredTypes: {
					array: 'Array',
					bool: 'boolean',
					Boolean: 'boolean',
					float: 'number',
					Float: 'number',
					function: 'Function',
					int: 'number',
					integer: 'number',
					Integer: 'number',
					Number: 'number',
					object: 'Object',
					String: 'string',
					Void: 'void',
				},
			},
		},
		rules: {
			// Core JS uses the default text domain; bundled themes have their own.
			'@wordpress/i18n-text-domain': [
				'error',
				{
					allowedTextDomain: 'default',
				},
			],
			'jsdoc/check-alignment': 'error',
			'jsdoc/check-indentation': [
				'error',
				{
					excludeTags: [
						'deprecated',
						'example',
						'param',
						'property',
						'return',
						'since',
						'todo',
					],
				},
			],
			'jsdoc/check-line-alignment': [
				'error',
				'always',
				{
					tags: [ 'param', 'property' ],
				},
			],
			'jsdoc/check-param-names': 'error',
			'jsdoc/check-property-names': 'error',
			'jsdoc/check-syntax': 'error',
			'jsdoc/check-tag-names': [
				'error',
				{
					definedTags: [ 'memberOf', 'output', 'ticket', 'link' ],
				},
			],
			'jsdoc/check-types': 'error',
			'jsdoc/no-blank-blocks': 'error',
			'jsdoc/no-blank-block-descriptions': 'error',
			'jsdoc/require-description': 'error',
			'jsdoc/require-hyphen-before-param-description': [
				'error',
				'never',
			],
			'jsdoc/require-jsdoc': 'error',
			'jsdoc/require-param': [
				'error',
				{
					enableFixer: false,
				},
			],
			'jsdoc/require-param-description': 'error',
			'jsdoc/require-param-name': 'error',
			'jsdoc/require-param-type': 'error',
			'jsdoc/require-property': 'error',
			'jsdoc/require-property-name': 'error',
			'jsdoc/require-property-description': 'error',
			'jsdoc/require-property-type': 'error',
			'jsdoc/require-returns': 'error',
			'jsdoc/require-returns-check': 'error',
			'jsdoc/require-returns-description': 'error',
			'jsdoc/require-returns-type': 'error',
			'jsdoc/valid-types': 'error',
		},
	},
	{
		files: [ 'src/js/_enqueues/**/*.js' ],
		rules: {
			// Remove once existing violations are resolved in follow-up commits.
			curly: 'off',
			eqeqeq: 'off',
		},
	},
	{
		files: [
			'src/js/media/**/*.js',
			'src/js/_enqueues/wp/media/**/*.js',
		],
		languageOptions: {
			sourceType: 'commonjs',
		},
	},
	{
		files: [ 'src/js/_enqueues/lib/codemirror/javascript-lint.js' ],
		languageOptions: {
			sourceType: 'module',
		},
	},
	{
		files: [ 'src/js/_enqueues/lib/emoji-loader.js' ],
		languageOptions: {
			globals: {
				...globals.worker,
			},
		},
	},
	{
		files: [
			'src/js/_enqueues/wp/customize/controls.js',
			'src/js/_enqueues/wp/customize/nav-menus.js',
			'src/js/_enqueues/wp/customize/selective-refresh.js',
		],
		rules: {
			'no-console': 'off',
		},
	},
	{
		files: [
			'.prettierrc.js',
			'eslint.config.js',
			'Gruntfile.js',
			'tests/qunit/playwright.config.js',
			'tools/**/*.js',
			'webpack.config.js',
		],
		languageOptions: {
			ecmaVersion: 'latest',
			sourceType: 'commonjs',
			globals: {
				...globals.node,
			},
		},
		rules: {
			'no-console': 'off',
		},
	},
	{
		files: [ 'tools/vendors/codemirror-entry.js' ],
		languageOptions: {
			sourceType: 'module',
		},
	},
	{
		files: [ 'tests/qunit/qunit.js' ],
		languageOptions: {
			ecmaVersion: 'latest',
			sourceType: 'commonjs',
			globals: {
				...globals.browser,
				...globals.node,
			},
		},
	},
	{
		files: [ 'tests/qunit/**/*.js' ],
		languageOptions: {
			globals: {
				...globals.qunit,
			},
		},
	},
	{
		files: [
			'tests/qunit/fixtures/js-widgets-endpoint.js',
			'tests/qunit/fixtures/wp-api-generated.js',
		],
		rules: {
			'no-unused-vars': 'off',
			quotes: 'off',
		},
	},
	...wordpressPlugin.configs[ 'test-playwright' ].map( ( config ) => ( {
		...config,
		files: [
			'tests/e2e/**/*.js',
			'tests/performance/**/*.js',
			'tests/visual-regression/**/*.js',
		],
	} ) ),
	{
		files: [
			'tests/e2e/**/*.js',
			'tests/performance/**/*.js',
			'tests/visual-regression/**/*.js',
		],
		languageOptions: {
			ecmaVersion: 'latest',
			sourceType: 'module',
			globals: {
				...globals.browser,
				...globals.node,
			},
		},
		rules: {
			'playwright/no-conditional-in-test': 'off',
			'playwright/no-skipped-test': [
				'error',
				{
					allowConditional: true,
				},
			],
		},
	},
	{
		files: [ 'tests/performance/**/*.js' ],
		rules: {
			'no-console': 'off',
			// Performance specs measure metrics rather than running assertions.
			'playwright/expect-expect': 'off',
		},
	},
];
