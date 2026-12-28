# E2E Tests

End-To-End (E2E) tests for WordPress.


## Running the tests

The e2e tests require a production-like environment to run. By default, the development site remains at `http://localhost:8889`, and the E2E site uses the next port, `http://localhost:8890`. The E2E port defaults to `LOCAL_PORT + 1`; set `LOCAL_E2E_PORT` to choose another port. The E2E site runs from a disposable `build-e2e` document tree copied from the configured `LOCAL_DIR` at the start of each run. In UI mode, restart the command to test later changes to WordPress files.

If you don't already have an environment ready, you can set one up by following [these instructions](https://github.com/WordPress/wordpress-develop/blob/master/README.md).

Then you can launch the tests by running:

```
npm run test:e2e
```

which will run the test suite using a headless browser.

The E2E site has its own document tree, `wp-config.php`, `wordpress_develop_e2e` database server, `uploads-e2e` directory, and Memcached service when persistent caching is enabled. Its Docker Compose project is scoped to the checkout. The development URL keeps using its original files, database, and configuration throughout the run. E2E setup checks that the E2E port serves the copied site and database before it clears any content. It preserves an existing `build-e2e` directory and copies the targets of symlinks as regular files.

The suite uses the local E2E document tree for HTTP, WP-CLI, and filesystem operations. Custom external `WP_BASE_URL` values are not supported because the suite cannot verify that its CLI and filesystem operations target the same isolated site. A local development URL in `WP_BASE_URL` is normalized to the configured E2E port. Set the base URL, username, and password only for the isolated local E2E site:

```
WP_BASE_URL=http://localhost:8890 WP_USERNAME=admin WP_PASSWORD=password npm run test:e2e
```
The E2E setup clears test posts, blocks, and preferences in the disposable E2E site. It refuses unsupported targets before making HTTP, WP-CLI, or filesystem changes.

The local E2E setup holds a lock before starting Compose and until teardown finishes. A second E2E run in the same checkout exits before changing services or configuration. Interrupted runs discard the owned partial E2E tree before the next run creates a clean copy. If recovery itself was interrupted, check the owner of the recovery lock before removing it manually. PHPUnit continues to use `wordpress_develop_tests`.

After an interrupted run, use `npm run env:e2e:stop` to remove this checkout's E2E containers and network and release the E2E port. The development environment remains running. The command leaves the saved state and document tree for recovery on the next E2E run. Avoid stopping the services while tests are running. `npm run env:stop` stops the development project independently.

For debugging purposes, you might want to follow the test visually. You can do so by running the tests in an interactive mode:

```
npm run test:e2e -- --ui
```

[UI Mode](https://playwright.dev/docs/test-ui-mode) let's you explore, run and debug tests with a time travel experience complete with watch mode.
All test files are loaded into the testing sidebar where you can expand each file and describe block to individually run, view, watch and debug each test.

You can also run a single test file separately:

```
npm run test:e2e tests/e2e/specs/hello.test.js
```


## Projects

The suite has three Playwright projects, defined in `playwright.config.js`:

* `all`: every spec, one at a time on one worker. `npm run test:e2e` runs this project.
* `parallel`: specs that can share the site with other tests. Tests run at the same time on several workers, one for every two CPU cores. Run it with `npm run test:e2e -- --project=parallel`.
* `serial`: specs that break the site for other tests. They run one at a time on one worker. Run it with `npm run test:e2e -- --project=serial`.

CI runs `parallel` and `serial` in separate jobs.

New specs go in `parallel` by default. Add a spec to `SERIAL_SPECS` if it makes the site unusable for other tests. If it changes content or settings that other tests use, for example with `requestUtils.deleteAllPosts()`, follow [Parallel safety](#parallel-safety).

Before you open a pull request with a new spec, run its project a few times with `--shuffle`. Playwright then runs the spec files in a random order, so a spec that needs another spec to run first, or that breaks a spec that runs after it, fails:

```
npm run test:e2e -- --project=parallel --shuffle
```

Playwright prints the seed of each run, for example `shuffle seed 317753389`. To run the same order again, give the seed: `--shuffle 317753389`.

## Parallel safety

Specs in `parallel` share one site. A test that changes shared data can break another test that runs at the same time. The `parallel` project sets `fullyParallel: true`, so this can be a test in another file or a test in the same file. To make a spec safe, use the first of these that works:

1. Scope the data. Let the test create its own data, for example a post with a unique title, and read only that data.
2. If the test must change shared data, such as a site setting, give it a lock. Do this only if every spec that writes the same data holds the same lock.
3. If you cannot lock every spec that writes the data, add the spec to `SERIAL_SPECS`.

A lock is a name. Playwright never runs two tests that hold the same lock name at the same time. A lock on a `describe` group applies to each test in the group, not to the group as a whole. A lock only schedules tests. It does not isolate data: a test without the lock can still change the data while a locked test runs.

The lock names are in `utils/locks.js`. Import the constant, so that all specs use the same name. Playwright gives no error for a lock name that no other test uses, or for an import name that is not in `utils/locks.js`:

```
import { GENERAL_SETTINGS } from '../utils/locks';

test.describe( 'Settings -> General', { lock: GENERAL_SETTINGS }, () => {} );
```

A form save writes every field on the page, not only the field that the test changed. A spec that saves the General Settings form (`options-general.php`) must hold `GENERAL_SETTINGS`. A spec in `parallel` that changes a General Settings option in a different way, for example with `siteSettings` or `siteOptions`, must also hold it.

WordPress reads the full `active_plugins` list, changes it, and writes the full list back. If two tests turn plugins on or off at the same time, one change can be lost. A spec in `parallel` that installs, deletes, activates or deactivates a plugin must hold `PLUGINS`.

Before WordPress unzips an uploaded plugin or theme, it deletes everything in `wp-content/upgrade/`. This can delete the files of an upload in another test. A spec in `parallel` that uploads a plugin or theme zip must hold `UPGRADER`.

## Logged-out pages

Most specs run logged in as the admin user. There are two ways to run a test logged out:

* To make the `page` of a whole `describe` group logged out, add `test.use( { storageState: { cookies: [], origins: [] } } )` to the group. See `specs/dashboard.test.js`.
* To use a logged-out page next to the logged-in `page` in one test, import `test` and `expect` from `../fixtures` and use the `loggedOutPage` fixture. Its browser context has no cookies, and it closes when the test ends. Unlike `page`, it resolves a URL that starts with `/` against the host only, not the full `WP_BASE_URL`, so it does not work with a site in a subdirectory. See `specs/cache-control-headers-directives.test.js`.

## Fixtures

To create posts, pages or users, to upload attachments, or to change a setting, an option, or a must-use plugin, import `test` and `expect` from `../fixtures`, and use one of the fixtures below. Each fixture cleans up when the test ends, also if the test fails. If the cleanup fails, the test fails.

* `siteSettings`: reads and changes the settings of `/wp/v2/settings` through REST, with `get()`, `remember( keys )` and `set( patch )`. It restores only the keys passed to `remember` or `set`. See `specs/privacy.test.js`.
* `siteOptions`: reads and changes options through WP-CLI, with `get( names )`, `remember( names )` and `set( values )`. It reads and restores the stored `gmt_offset`, not the value calculated for a named timezone. It restores only the keys passed to `remember` or `set`. See `specs/general-settings-invalid-timezone.test.js`.
* `muPlugin`: writes a must-use plugin with `write( fileName, php )`. Unlike the other fixtures, it does not delete the file when the test ends, because a request from another worker can fail if a file goes away while WordPress loads it. Global setup deletes the files before the next run, so a plugin must not change requests from other tests. Call `write` before the test visits a page. See `specs/fatal-error-handler.test.js`.
* `postFactory`: creates posts with `create( data )` and pages with `createPage( data )`, and force-deletes them when the test ends. `uniqueTitle( prefix )` adds a UUID to the prefix. See `specs/edit-posts.test.js`.
* `attachments`: uploads a file with `upload( absolutePath )`, records an attachment that the browser uploaded with `track( id )`, and deletes them when the test ends. See `specs/media-new-client-side-upload.test.js`.
* `userFactory`: creates users with `create( { roles, ...data } )`, which returns `{ user, username, password }`. For a user that the test creates through a form, call `adopt( username )` before the form is submitted. When the test ends, it deletes each user and the user's auto-drafts. To log in as the user, import `signIn( page, username, password )` from `../fixtures/user`. See `specs/users.test.js`.

If the test changes a setting or an option through a form, first call `remember` with an array of the keys that the form changes. The fixture then reads the current value, without a write, and restores it when the test ends. `remember` returns the current values.

A fixture goes in `fixtures/` only when 2 or more spec files use it. A fixture that only one spec uses stays in that spec.

## Locators

Find elements with `getByRole`, `getByLabel` or `getByText`. Use a CSS selector only when the element has no unique accessible name. For example, the bulk action controls at the top and bottom of a list table have the same name. For admin screens, import the locators from `utils/admin.js`: `adminNotice`, `postRow`, `commentRow`, `bulkActionSelect` and `bulkActionApply`. See `specs/edit-posts.test.js`.

A locator goes in `utils/` only when 2 or more spec files use it.

## Documentation

* Block Editor Handbook end to end testing overview: https://developer.wordpress.org/block-editor/contributors/code/testing-overview/#end-to-end-testing

* Gutenberg e2e-test-utils-playwright package API docs: https://github.com/WordPress/gutenberg/tree/trunk/packages/e2e-test-utils-playwright

* Playwright API docs: https://playwright.dev/docs (the version we are using is indicated in the `@wordpress/scripts` package: https://github.com/WordPress/gutenberg/blob/trunk/packages/scripts/package.json)
