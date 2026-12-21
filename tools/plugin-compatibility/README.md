# Plugin compatibility tests

Checks that plugins from the WordPress.org directory can be activated against a version of WordPress without fataling. The Plugin Compatibility Tests workflow runs these scripts against the most popular plugins. The same scripts run locally, which is how to test far more plugins than CI should.

| Script | What it does |
| --- | --- |
| `test-plugins.sh` | Tests a list of plugins against one version of WordPress. This is what each workflow shard runs. |
| `list-plugins.sh` | Prints plugin slugs from the directory: the most popular, all of them, or those updated since a date. |
| `compare-results.sh` | Compares a baseline run with a candidate run and reports the plugins that regressed. |
| `test-all-plugins.sh` | Runs all of the above for a large list, in parallel, resumable. |
| `fixtures/` | Plugins built to break in one specific way each, with the result each must get. |

All of them need Docker. The list scripts also need curl and jq.

## Comparing against a baseline

Across the whole directory, thousands of plugins fail on a current PHP whatever version of WordPress they run on. A list of failures from one run is mostly noise. What matters before a release is the plugins that **pass on the current release and fail on the next one**.

So a large run tests every plugin twice, and compares:

```
plugins.txt ──┬── test-plugins.sh --wp-version=latest  ──► latest.tsv  ──┐
              │                                                          ├── compare-results.sh ──► report.md
              └── test-plugins.sh --wp-version=7.2-RC1 ──► 7.2-RC1.tsv ──┘
```

The report lists plugins that regressed (passed on the baseline, failed on the candidate) and plugins the candidate fixed. Plugins that fail on both are counted but not listed. A plugin whose version changed between the two runs is flagged, since the plugin changed too.

## Testing the whole directory

```
# The 5,000 most popular plugins, 8 at a time, against 7.2-RC1 compared with the current release.
tools/plugin-compatibility/test-all-plugins.sh --count=5000 --wp-version=7.2-RC1 --jobs=8

# Every plugin updated in the last two years.
tools/plugin-compatibility/test-all-plugins.sh --updated-since=2024-11-01 --wp-version=7.2-RC1 --jobs=8

# Everything.
tools/plugin-compatibility/test-all-plugins.sh --all --wp-version=7.2-RC1 --jobs=8
```

Everything is written to `plugin-compatibility-results/`: the plugin list, a results file and log per copy, the download cache, and `report.md`. If the run is interrupted, run the same command again to carry on where it stopped. Pass an exact version rather than `nightly` for a run that may be resumed on another day, because nightly moves. The release `latest` stands for is looked up once and saved as `latest-version.txt`, so a resumed run keeps testing against it after a new release. `--php-image`, `--db-image` and `--timeout` are saved as `run-options.txt`, and a run that passes different ones stops instead of reusing results from another environment. Use a different `--out` for those.

The download cache keeps a zip of every plugin tested, and is never pruned. For `--all` that adds up to many gigabytes, so check the free space before starting, and remove `cache/` once the run is done if nothing else will reuse it.

A line in `--plugins-file` that is not a WordPress.org slug is left out with a warning, and anything after a `#` is ignored.

The script exits 1 when a plugin regressed, 2 when some plugins were left without a result and the comparison is incomplete, and 0 otherwise.

Rough sizes, at the roughly 7 seconds per plugin measured on the most popular plugins. Smaller plugins are likely quicker.

| List | Plugins | One version, 8 jobs | Baseline and candidate, 8 jobs |
| --- | --- | --- | --- |
| `--count=1000` | 1,000 | 15 minutes | 30 minutes |
| `--updated-since` two years ago | about 42,000 | 10 hours | 20 hours |
| `--all` | about 78,000 | 19 hours | 38 hours |

Each job runs its own database and PHP containers, so memory is usually what limits `--jobs`.

### What a plugin can reach

A plugin under test runs whatever its author wrote, so the checks run in a container and are handed as little as possible:

```
fetch container  ── writes ──► cache/ ── read only ──► checks container ── stdout ──► part-N.tsv
(downloads only, never                                 (installs and activates     (appended by
 unpacks or loads a plugin)                             the plugins)                test-plugins.sh)
```

The download cache is shared by every plugin, every job and both versions, and WP-CLI installs a cached archive without checking it. So it is filled ahead of the checks by a container that only downloads, and the checks get it read only. A plugin cannot swap the archive another plugin, or WordPress itself, is installed from.

Inside the checks container the checks run as root, and WP-CLI and the web server, which are what run a plugin's code, run as `www-data`. The results file is not mounted there at all: each result is sent back on the checks' own stdout, which `www-data` cannot write to, and appended to the file on the host. So a plugin cannot add, change or remove a result, its own or another plugin's.

With `--no-docker` there is no such separation. The plugins run as the user running the script, and can rewrite the whole results file, earlier rows included.

The checks container still has the network. Run a large list on a machine that holds nothing you would mind a stranger's code reaching.

## Testing a few plugins

```
tools/plugin-compatibility/test-plugins.sh --wp-version=nightly woocommerce classic-editor
```

Run `test-plugins.sh --help` for every option, including `--results` and `--cache-dir` for long runs and `--no-docker` to use a PHP, WP-CLI and database you already have.
