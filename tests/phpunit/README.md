# PHPUnit Tests

PHPUnit is the official testing framework chosen by the core team to test PHP code.

For more information, please review the relevant Core Handbook pages:
- [PHP: PHPUnit](https://make.wordpress.org/core/handbook/testing/automated-testing/phpunit/)
- [Writing PHP Tests](https://make.wordpress.org/core/handbook/testing/automated-testing/writing-phpunit-tests/)

## Run on a host that prohibits loopback listening

Set `WP_TESTS_SKIP_HTTP_LOOPBACK=1` in the PHPUnit process environment if the host prohibits listening on a local TCP port. When PHP cannot reserve a port, PHPUnit skips only the HTTP transport tests that need the local fixture server. If PHP reserves a port, the tests run normally and server startup errors still fail.

## Keep the REST API client fixture unchanged

Set `WP_TESTS_SKIP_REST_API_CLIENT_FIXTURE_WRITE=1` in the PHPUnit process environment when a PHPUnit run must leave `tests/qunit/fixtures/wp-api-generated.js` unchanged. The REST API schema test still runs its assertions.

For Docker runs with `npm run test:php`, copy `phpunit.xml.dist` to `phpunit.xml`, which Git ignores and PHPUnit loads in its place, then add this entry inside its `<php>` section. Runs that pass `-c` read the file it names instead. The Docker command does not forward this variable from your shell.

```xml
<env name="WP_TESTS_SKIP_REST_API_CLIENT_FIXTURE_WRITE" value="1" />
```

## Run the full matrix on a pull request

Add the `Full PHPUnit Matrix` label to a pull request in `WordPress/wordpress-develop` to run the same PHP and database combinations as the weekly scheduled run. The label-triggered workflow uses the same path filters as normal PHPUnit runs.

If you cannot apply labels, leave a PR comment asking a reviewer with triage access to add it. Fork PRs follow GitHub's usual workflow approval requirements.

Adding the label starts a separate run without another code push. An existing reduced-matrix run continues alongside it; its checks and results are preserved. New commits run the full matrix while the label remains. Remove and reapply it to request another run for the current revision, or remove it to return subsequent runs to the reduced matrix.

Unrelated labels skip only the label-triggered workflow's `full-matrix` job and do not replace or cancel PHPUnit checks.

Look for `PHPUnit Tests (full matrix)` in GitHub Actions and the PHPUnit checks on the PR. Each run tests the PR's merge commit and retains its own logs and results, so check the revision before relying on an older run.
