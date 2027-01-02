<?php
/**
 * Fixture for WpdbQueryVisitor and WpdbQueryDynamicMethodReturnTypeExtension.
 *
 * @package WordPress
 */

declare(strict_types=1);

use function PHPStan\Testing\assertType;

/**
 * The query methods, with each output format.
 *
 * `get_var()` gives null for an empty string, and `get_col()` gets each value
 * with `get_var()`, so neither gives an empty string. Each assertion is of a
 * column which is never empty, so that it differs from the declared type.
 */
function wp_tests_wpdb_methods( wpdb $wpdb, int $id ): void {
	assertType( '(object{ID: decimal-int-string, post_title: string}&stdClass)|null', $wpdb->get_row( $wpdb->prepare( "SELECT ID, post_title FROM $wpdb->posts WHERE ID = %d", $id ) ) );
	assertType( 'array{option_name: string, option_value: string}|null', $wpdb->get_row( "SELECT option_name, option_value FROM $wpdb->options", ARRAY_A ) );
	assertType( 'array{string, string}|null', $wpdb->get_row( "SELECT option_name, option_value FROM $wpdb->options", ARRAY_N ) );
	assertType( '(list<object{option_name: string, option_value: string}&stdClass>)|null', $wpdb->get_results( "SELECT option_name, option_value FROM $wpdb->options" ) );
	assertType( 'list<array{option_name: string, option_value: string}>', $wpdb->get_results( "SELECT option_name, option_value FROM $wpdb->options", ARRAY_A ) );
	assertType( 'list<array{string, string}>', $wpdb->get_results( "SELECT option_name, option_value FROM $wpdb->options", ARRAY_N ) );
	// The keys are not taken to be integers, since a `BIGINT UNSIGNED` past `PHP_INT_MAX` is a string key.
	assertType( 'array<object{ID: decimal-int-string, post_name: string}&stdClass>', $wpdb->get_results( "SELECT ID, post_name FROM $wpdb->posts", OBJECT_K ) );
	assertType( 'non-falsy-string|null', $wpdb->get_var( "SELECT post_date FROM $wpdb->posts" ) );
	assertType( 'decimal-int-string|null', $wpdb->get_var( "SELECT post_title, ID FROM $wpdb->posts", 1 ) );
	assertType( 'null', $wpdb->get_var( "SELECT ID, post_title FROM $wpdb->posts", 2 ) );
	assertType( 'list<decimal-int-string>', $wpdb->get_col( "SELECT post_id FROM $wpdb->postmeta" ) );
	assertType( 'list<non-falsy-string>', $wpdb->get_col( "SELECT post_title, post_date FROM $wpdb->posts", 1 ) );
	// A value which may be an empty string is given as null.
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( "SELECT post_title FROM $wpdb->posts" ) );
	// The index of the column is not known.
	assertType( 'non-empty-string|null', $wpdb->get_var( "SELECT ID, post_parent FROM $wpdb->posts", $id ) );
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( "SELECT ID, post_parent FROM $wpdb->posts", $id ) );
}

/**
 * `query()` gives true for a few statements, and the number of rows otherwise.
 */
function wp_tests_wpdb_query( wpdb $wpdb, int $id, string $unknown ): void {
	assertType( 'bool', $wpdb->query( "CREATE TABLE {$wpdb->prefix}custom ( id bigint(20) )" ) );
	assertType( 'bool', $wpdb->query( "  alter TABLE $wpdb->posts ADD extra text" ) );
	assertType( 'bool', $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}custom" ) );
	assertType( 'bool', $wpdb->query( "DROP TABLE IF EXISTS $unknown" ) );
	assertType( 'int<0, max>|false', $wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->postmeta WHERE post_id = %d", $id ) ) );
	assertType( 'int<0, max>|false', $wpdb->query( "UPDATE $wpdb->posts SET post_status = 'draft'" ) );
	assertType( 'int<0, max>|false', $wpdb->query( "SELECT ID FROM $wpdb->posts" ) );
	assertType( 'int<0, max>|false', $wpdb->query( "SHOW TABLES LIKE '$unknown'" ) );
	assertType( 'int<0, max>|false', $wpdb->query( 'START TRANSACTION' ) );

	// Statements told apart by `query()` only by a keyword followed by whitespace.
	assertType( 'int<0, max>|false', $wpdb->query( 'DROP' ) );
	assertType( 'int<0, max>|false', $wpdb->query( "/* comment */ DROP TABLE $unknown" ) );

	// Unknown text which could begin the query, or complete a keyword.
	assertType( 'bool|int<0, max>',$wpdb->query( $unknown ) );
	assertType( 'bool|int<0, max>',$wpdb->query( "$unknown FROM $wpdb->posts" ) );
	assertType( 'bool|int<0, max>',$wpdb->query( "DRO$unknown" ) );
	assertType( 'bool|int<0, max>',$wpdb->query( "DROP$unknown" ) );
	assertType( 'int<0, max>|false', $wpdb->query( "DROPS$unknown" ) );

	// Built up in a variable.
	$query  = "DELETE FROM $wpdb->posts";
	$query .= $wpdb->prepare( ' WHERE ID = %d', $id );
	assertType( 'int<0, max>|false', $wpdb->query( $query ) );
}

/**
 * An output format which is not one constant leaves the rows as declared.
 *
 * @param 'ARRAY_A'|'ARRAY_N' $array_output Either array format.
 * @param string              $output       Any format.
 */
function wp_tests_wpdb_output( wpdb $wpdb, string $array_output, string $output ): void {
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT ID FROM $wpdb->posts", $array_output ) );
	assertType( 'list<array<mixed>>', $wpdb->get_results( "SELECT ID FROM $wpdb->posts", $array_output ) );
	assertType( 'array<mixed>|stdClass|null', $wpdb->get_row( "SELECT ID FROM $wpdb->posts", $output ) );
}

/**
 * The columns of core tables are typed from the schema.
 */
function wp_tests_wpdb_schema( wpdb $wpdb, string $unknown ): void {
	// Every column of the table, with those without `NOT NULL` nullable.
	assertType( '(object{signup_id: decimal-int-string, domain: string, path: string, title: string, user_login: string, user_email: string, registered: non-falsy-string, activated: non-falsy-string, active: decimal-int-string, activation_key: string, meta: string|null}&stdClass)|null', $wpdb->get_row( "SELECT * FROM $wpdb->signups" ) );

	// The columns which `users` only has on multisite are optional, so the position of each value is not known.
	assertType( '(object{ID: decimal-int-string, user_login: string, user_pass: string, user_nicename: string, user_email: string, user_url: string, user_registered: non-falsy-string, user_activation_key: string, user_status: decimal-int-string, display_name: string, spam?: decimal-int-string, deleted?: decimal-int-string}&stdClass)|null', $wpdb->get_row( "SELECT * FROM $wpdb->users" ) );
	assertType( 'list<mixed>|null', $wpdb->get_row( "SELECT * FROM $wpdb->users", ARRAY_N ) );
	assertType( 'non-empty-string|null', $wpdb->get_var( "SELECT * FROM $wpdb->users", 10 ) );

	// But a column the query names is there, or else the query fails.
	assertType( '(object{ID: decimal-int-string, spam: decimal-int-string}&stdClass)|null', $wpdb->get_row( "SELECT ID, spam FROM $wpdb->users" ) );
	assertType( 'list<decimal-int-string>', $wpdb->get_col( "SELECT spam FROM $wpdb->users" ) );

	// The columns of a table which is not a core table are unknown.
	assertType( '(object{foo: string|null, c: decimal-int-string}&stdClass)|null', $wpdb->get_row( "SELECT foo, COUNT(*) AS c FROM {$wpdb->prefix}custom" ) );
	assertType( 'stdClass|null', $wpdb->get_row( "SELECT * FROM {$wpdb->prefix}custom" ) );
	assertType( 'stdClass|null', $wpdb->get_row( "SELECT c.*, p.ID FROM {$wpdb->prefix}custom c JOIN $wpdb->posts p ON p.ID = c.post_id" ) );

	// A core table name extended by more text is another table.
	assertType( '(object{ID: string|null, extra: string|null}&stdClass)|null', $wpdb->get_row( "SELECT ID, extra FROM {$wpdb->posts}_archive" ) );
	assertType( '(object{ID: string|null}&stdClass)|null', $wpdb->get_row( "SELECT ID FROM {$wpdb->posts}{$unknown}" ) );
	assertType( '(object{ID: string|null}&stdClass)|null', $wpdb->get_row( "SELECT ID FROM `{$wpdb->posts}_archive`" ) );

	// A core table in backticks.
	assertType( "array{option_name: string, autoload: string}|null", $wpdb->get_row( "SELECT option_name, o.autoload FROM `$wpdb->options` AS o", ARRAY_A ) );
	assertType( "array{option_value: string}|null", $wpdb->get_row( "SELECT `o`.`option_value` FROM `$wpdb->options` `o`", ARRAY_A ) );

	// A column qualified by its database is not read, and neither is a `*`.
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT wordpress.{$wpdb->posts}.ID FROM wordpress.$wpdb->posts", ARRAY_A ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT wordpress.wp_posts.* FROM wordpress.wp_posts", ARRAY_A ) );
	assertType( 'list<mixed>|null', $wpdb->get_row( "SELECT wordpress.{$wpdb->posts}.* FROM wordpress.$wpdb->posts", ARRAY_N ) );

	// A keyword after a dot is a name.
	assertType( 'array{ID: decimal-int-string, order: string|null, name: string|null}|null', $wpdb->get_row( "SELECT p.ID, t.order, t.name FROM $wpdb->posts p JOIN {$wpdb->prefix}custom t ON t.id = p.ID", ARRAY_A ) );
	assertType( 'array{ID: decimal-int-string, comment_ID: decimal-int-string}|null', $wpdb->get_row( "SELECT p.ID, c.comment_ID FROM $wpdb->posts p JOIN {$wpdb->prefix}custom t ON t.order = p.ID AND t.left = t.right JOIN $wpdb->comments c ON c.comment_post_ID = p.ID", ARRAY_A ) );
	assertType( 'array{x: string|null, ID: decimal-int-string}|null', $wpdb->get_row( "SELECT 1. AS x, ID FROM $wpdb->posts", ARRAY_A ) );
	assertType( 'decimal-int-string|null', $wpdb->get_var( "SELECT ID, 1. FROM $wpdb->posts" ) );

	// Unknown text in the `FROM` clause may join more tables, whose columns `*` would include.
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT * FROM $wpdb->terms $unknown WHERE 1=1", ARRAY_A ) );
	assertType( 'array{term_id: decimal-int-string, name: string, slug: string, term_group: decimal-int-string}|null', $wpdb->get_row( "SELECT t.* FROM $wpdb->terms t $unknown WHERE 1=1", ARRAY_A ) );
	assertType( 'array{name: string}|null', $wpdb->get_row( "SELECT name FROM $wpdb->terms $unknown WHERE 1=1", ARRAY_A ) );
}

/**
 * Select expressions are named and typed as MySQL does.
 */
function wp_tests_wpdb_expressions( wpdb $wpdb ): void {
	assertType( 'decimal-int-string|null', $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts" ) );
	assertType( "array{'COUNT(*)': decimal-int-string, total: numeric-string|null, 'AVG(menu_order)': numeric-string|null, 'MIN(post_date)': non-falsy-string|null, 'MAX(post_parent)': decimal-int-string|null}|null", $wpdb->get_row( "SELECT COUNT(*), SUM(comment_count) AS total, AVG(menu_order), MIN(post_date), MAX(post_parent) FROM $wpdb->posts", ARRAY_A ) );
	assertType( '(object{term_id: decimal-int-string, name: string, slug: string, term_group: decimal-int-string, tax: string}&stdClass)|null', $wpdb->get_row( "SELECT t.*, tt.taxonomy AS tax FROM $wpdb->terms AS t INNER JOIN $wpdb->term_taxonomy AS tt ON t.term_id = tt.term_id" ) );

	// Date functions, which give NULL only for a value which is not a date or time.
	assertType( "array{year: decimal-int-string, month: decimal-int-string, 'DAYOFMONTH(post_date_gmt)': decimal-int-string, 'HOUR(post_modified)': decimal-int-string}|null", $wpdb->get_row( "SELECT YEAR(post_date) AS `year`, MONTH( post_date ) AS month, DAYOFMONTH(post_date_gmt), HOUR(post_modified) FROM $wpdb->posts", ARRAY_A ) );
	assertType( "array{'YEAR(post_title)': decimal-int-string|null, 'YEAR(NOW())': decimal-int-string|null, 'MONTH(foo)': decimal-int-string|null}|null", $wpdb->get_row( "SELECT YEAR(post_title), YEAR(NOW()), MONTH(foo) FROM $wpdb->posts", ARRAY_A ) );
	assertType( "array{'YEAR(p.post_date)': decimal-int-string, 'MONTH(c.comment_date)': decimal-int-string|null}|null", $wpdb->get_row( "SELECT YEAR(p.post_date), MONTH(c.comment_date) FROM $wpdb->posts p LEFT JOIN $wpdb->comments c ON c.comment_post_ID = p.ID", ARRAY_A ) );

	// Any other function may give any value.
	assertType( "array{'DAYOFWEEK(post_date)': string|null, 'VERSION()': string|null}|null", $wpdb->get_row( "SELECT DAYOFWEEK(post_date), VERSION() FROM $wpdb->posts", ARRAY_A ) );

	// An expression which only begins with a function call.
	assertType( 'array{half: string|null}|null', $wpdb->get_row( "SELECT COUNT(*) / (2) AS half FROM $wpdb->posts", ARRAY_A ) );

	// A column in parentheses is still named and typed by the column.
	assertType( 'array{post_author: decimal-int-string, ID: decimal-int-string, \'(ID) + (1)\': string|null}|null', $wpdb->get_row( "SELECT DISTINCT(post_author), ((p.ID)), (ID) + (1) FROM $wpdb->posts p", ARRAY_A ) );

	// A query with a comment is not read, since the server may run what is in it, as in the second. A string is not one.
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( "SELECT ID FROM $wpdb->posts /* comment */" ) );
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( "SELECT ID FROM $wpdb->posts /*! UNION ALL SELECT post_title FROM $wpdb->posts */" ) );
	assertType( 'stdClass|null', $wpdb->get_row( "SELECT ID, # post_name\n post_title FROM $wpdb->posts" ) );
	assertType( 'stdClass|null', $wpdb->get_row( "SELECT ID, -- post_name\n post_title FROM $wpdb->posts" ) );
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( "SELECT ID FROM $wpdb->posts # comment" ) );
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( "SELECT ID FROM $wpdb->posts -- comment" ) );
	assertType( 'list<decimal-int-string>', $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_title = '#1 -- /* title */'" ) );

	// The subtotal rows of `WITH ROLLUP` have NULL for the columns grouped by, so the query is left as declared.
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT post_type, COUNT(*) AS c FROM $wpdb->posts GROUP BY post_type WITH ROLLUP", ARRAY_A ) );

	// Neither is a union, even of queries without a `FROM` clause.
	assertType( 'array<mixed>|null', $wpdb->get_row( 'SELECT 1 UNION SELECT 2', ARRAY_A ) );

	// Quoted aliases.
	assertType( 'array{id: decimal-int-string, title: string, name: string}|null', $wpdb->get_row( "SELECT ID AS 'id', post_title AS \"title\", post_name AS `name` FROM $wpdb->posts", ARRAY_A ) );
	assertType( "array{answer: '42', t: string|null}|null", $wpdb->get_row( "SELECT 42 AS 'answer', TIME '10:00:00' AS t FROM $wpdb->posts", ARRAY_A ) );

	// A name with an escaped backtick, or a backslash, which may begin an escape sequence, is unknown.
	assertType( 'array{"it\'s": decimal-int-string}|null', $wpdb->get_row( "SELECT ID AS 'it''s' FROM $wpdb->posts", ARRAY_A ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT ID AS `a``b` FROM $wpdb->posts", ARRAY_A ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT p.`a``b` FROM $wpdb->posts p", ARRAY_A ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT ID AS 'a\\nb' FROM $wpdb->posts", ARRAY_A ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT 'a\\nb' FROM $wpdb->posts", ARRAY_A ) );

	// Without `AS`, a name or string at the end may be an alias, or part of the expression, so the column's name is unknown.
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT ID page_id FROM $wpdb->posts", ARRAY_A ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT COUNT(*) `total` FROM $wpdb->posts", ARRAY_A ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT post_date + INTERVAL 1 DAY FROM $wpdb->posts", ARRAY_A ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT post_title COLLATE utf8mb4_bin FROM $wpdb->posts", ARRAY_A ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT NOT ID FROM $wpdb->posts", ARRAY_A ) );
	assertType( 'array{next: string|null}|null', $wpdb->get_row( "SELECT post_date + INTERVAL 1 DAY AS next FROM $wpdb->posts", ARRAY_A ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT 42 'answer' FROM $wpdb->posts", ARRAY_A ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT post_title \"title\" FROM $wpdb->posts", ARRAY_A ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT 'a' 'b' FROM $wpdb->posts", ARRAY_A ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT DATE '2020-01-01' FROM $wpdb->posts", ARRAY_A ) );

	// Literals. Only an integer written as MySQL gives it back is typed as a constant.
	assertType( "array{abc: 'abc', day: '1', 42: '42', '007': string|null, '1.5': string|null, '0x41': string|null, '1e3': string|null}|null", $wpdb->get_row( "SELECT 'abc', 1 AS day, 42, 007, 1.5, 0x41, 1e3 FROM $wpdb->posts", ARRAY_A ) );
	assertType( 'list<mixed>|null', $wpdb->get_row( "SELECT x'41', _utf8mb4'abc' FROM $wpdb->posts", ARRAY_N ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT _utf8mb4'a' 'b' FROM $wpdb->posts", ARRAY_A ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT N'a' 'b' FROM $wpdb->posts", ARRAY_A ) );

	// A column name repeated, which holds the last value of that name, so the position of each value is not that of its column.
	assertType( '(object{ID: decimal-int-string}&stdClass)|null', $wpdb->get_row( "SELECT post_title AS ID, ID FROM $wpdb->posts" ) );
	assertType( 'non-empty-string|null', $wpdb->get_var( "SELECT ID, post_title AS ID FROM $wpdb->posts" ) );
	assertType( 'list<mixed>|null', $wpdb->get_row( "SELECT t.*, tt.* FROM $wpdb->terms t INNER JOIN $wpdb->term_taxonomy tt ON t.term_id = tt.term_id", ARRAY_N ) );
	assertType( 'array<object{ID: string}&stdClass>', $wpdb->get_results( "SELECT ID, post_title AS ID FROM $wpdb->posts", OBJECT_K ) );
	// The column of `users`, which is optional, does not make that of `blogs` so.
	assertType( 'array{spam: decimal-int-string}|null', $wpdb->get_row( "SELECT b.spam, u.spam FROM $wpdb->blogs b INNER JOIN $wpdb->users u", ARRAY_A ) );
}

/**
 * Outer joins make the columns of the tables which may have no row nullable.
 */
function wp_tests_wpdb_joins( wpdb $wpdb, bool $flag ): void {
	assertType( '(object{ID: decimal-int-string, post_id: decimal-int-string|null, meta_id: decimal-int-string|null}&stdClass)|null', $wpdb->get_row( "SELECT p.ID, pm.post_id, pm.meta_id FROM $wpdb->posts p LEFT JOIN $wpdb->postmeta pm ON p.ID = pm.post_id" ) );
	assertType( '(object{term_id: decimal-int-string|null, meta_id: decimal-int-string|null, meta_key: string|null, meta_value: string|null}&stdClass)|null', $wpdb->get_row( "SELECT t.term_id, tm.* FROM $wpdb->terms t LEFT OUTER JOIN $wpdb->termmeta tm ON t.term_id = tm.term_id" ) );
	assertType( 'list<decimal-int-string|null>', $wpdb->get_col( "SELECT meta_id FROM $wpdb->posts p LEFT JOIN $wpdb->postmeta pm ON p.ID = pm.post_id" ) );

	// A column which several tables have is that of the table it is qualified by, even if its type is not known.
	assertType( 'array{a: decimal-int-string, b: decimal-int-string|null}|null', $wpdb->get_row( "SELECT t.term_id AS a, tm.term_id AS b FROM $wpdb->terms t LEFT JOIN $wpdb->termmeta tm ON t.term_id = tm.term_id", ARRAY_A ) );
	assertType( 'array{ID: string|null}|null', $wpdb->get_row( "SELECT c.ID FROM $wpdb->posts p JOIN {$wpdb->prefix}custom c ON c.post_id = p.ID", ARRAY_A ) );

	// A `STRAIGHT_JOIN` is an inner join.
	assertType( 'array{term_id: decimal-int-string, meta_id: decimal-int-string}|null', $wpdb->get_row( "SELECT t.term_id, tm.meta_id FROM $wpdb->terms t STRAIGHT_JOIN $wpdb->termmeta tm ON t.term_id = tm.term_id", ARRAY_A ) );

	// Every table after a `LEFT JOIN` is taken to be nullable, since it may be nested on its outer side, as in the first.
	assertType( 'array{ID: decimal-int-string, object_id: decimal-int-string|null, name: string|null}|null', $wpdb->get_row( "SELECT p.ID, tr.object_id, t.name FROM $wpdb->posts p LEFT JOIN $wpdb->term_relationships tr INNER JOIN $wpdb->terms t ON t.term_id = tr.term_taxonomy_id ON tr.object_id = p.ID", ARRAY_A ) );
	assertType( 'array{ID: decimal-int-string, object_id: decimal-int-string|null, name: string|null}|null', $wpdb->get_row( "SELECT p.ID, tr.object_id, t.name FROM $wpdb->posts p LEFT JOIN $wpdb->term_relationships tr ON tr.object_id = p.ID JOIN $wpdb->terms t ON t.term_id = tr.term_taxonomy_id", ARRAY_A ) );

	// So is every table after unknown text, which may be or hold a `LEFT`.
	$type = $flag ? 'INNER' : 'LEFT';
	assertType( 'array{ID: decimal-int-string, meta_id: decimal-int-string|null}|null', $wpdb->get_row( "SELECT p.ID, pm.meta_id FROM $wpdb->posts p $type JOIN $wpdb->postmeta pm ON p.ID = pm.post_id", ARRAY_A ) );

	// The rarer joins are not read, though one in a subquery does not affect the outer query.
	assertType( 'stdClass|null', $wpdb->get_row( "SELECT p.ID, pm.meta_id FROM $wpdb->posts p RIGHT JOIN $wpdb->postmeta pm ON p.ID = pm.post_id" ) );
	assertType( 'non-empty-string|null', $wpdb->get_var( "SELECT * FROM $wpdb->postmeta p JOIN $wpdb->termmeta t USING (meta_key)" ) );
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( "SELECT t.term_id FROM $wpdb->terms t JOIN $wpdb->term_taxonomy tt USING (term_id)" ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT * FROM $wpdb->postmeta p NATURAL JOIN $wpdb->termmeta t", ARRAY_A ) );
	assertType( 'array{ID: decimal-int-string}|null', $wpdb->get_row( "SELECT ID FROM $wpdb->posts WHERE ID IN ( SELECT post_id FROM $wpdb->postmeta RIGHT JOIN $wpdb->termmeta USING (meta_key) )", ARRAY_A ) );

	// The `LEFT()` function only makes the tables after it nullable, as a `LEFT JOIN` does.
	assertType( 'array{meta_id: decimal-int-string, comment_ID: decimal-int-string|null}|null', $wpdb->get_row( "SELECT pm.meta_id, c.comment_ID FROM $wpdb->posts p JOIN $wpdb->postmeta pm ON LEFT(p.post_name, 3) = pm.meta_key JOIN $wpdb->comments c ON c.comment_post_ID = p.ID", ARRAY_A ) );
}

/**
 * Unknown text in the select list.
 */
function wp_tests_wpdb_unknown( wpdb $wpdb, string $unknown ): void {
	assertType( 'list<stdClass>|null', $wpdb->get_results( "SELECT $unknown FROM $wpdb->posts" ) );
	// The unknown text could be `post_title AS ID`, which replaces the value of `ID` in the first position.
	assertType( 'non-empty-string|null', $wpdb->get_var( "SELECT ID, $unknown FROM $wpdb->posts" ) );
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( "SELECT ID, $unknown FROM $wpdb->posts" ) );
	assertType( 'array<stdClass>', $wpdb->get_results( "SELECT ID, $unknown FROM $wpdb->posts", OBJECT_K ) );
	assertType( 'stdClass|null', $wpdb->get_row( "SELECT `$unknown`, ID FROM $wpdb->posts" ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT '$unknown', ID FROM $wpdb->posts", ARRAY_A ) );
	assertType( 'list<stdClass>|null', $wpdb->get_results( $unknown ) );

	// In parentheses, it can only be part of the one value.
	assertType( 'array{c: decimal-int-string, ID: decimal-int-string}|null', $wpdb->get_row( "SELECT COUNT( $unknown ) AS c, ID FROM $wpdb->posts", ARRAY_A ) );

	// A `sprintf()` conversion is unknown text, which may be any number of values.
	assertType( '(list<object{ID: decimal-int-string, post_parent: decimal-int-string}&stdClass>)|null', $wpdb->get_results( sprintf( "SELECT $wpdb->posts.ID, $wpdb->posts.post_parent FROM $wpdb->posts WHERE ID IN (%s)", $unknown ) ) );
	assertType( 'list<array{option_name: string, option_value: string}>|null', $wpdb->get_results( $wpdb->prepare( sprintf( "SELECT option_name, option_value FROM $wpdb->options WHERE option_name IN (%s)", $unknown ), 'a' ), ARRAY_A ) );
	assertType( 'list<stdClass>|null', $wpdb->get_results( sprintf( "SELECT ID, %s FROM $wpdb->posts", $unknown ) ) );
	assertType( '(object{ID: decimal-int-string, 100%: string|null}&stdClass)|null', $wpdb->get_row( sprintf( "SELECT ID, '100%%' FROM $wpdb->posts" ) ) );

	/*
	 * A `prepare()` placeholder is a single unknown value. Without an alias, a string value names its column, so it
	 * could be named `ID`, and the positions of the values are not known.
	 */
	assertType( '(object{ID: decimal-int-string, x: string|null}&stdClass)|null', $wpdb->get_row( $wpdb->prepare( "SELECT ID, %s AS x FROM $wpdb->posts WHERE post_title LIKE '100%%'", 'a' ) ) );
	assertType( 'list<mixed>|null', $wpdb->get_row( $wpdb->prepare( "SELECT ID, %d AS x, %s FROM $wpdb->posts", 1, 'a' ), ARRAY_N ) );
	assertType( "array{'100%': string|null, x: string|null}|null", $wpdb->get_row( $wpdb->prepare( "SELECT '100%%', %d AS x FROM $wpdb->posts", 1 ), ARRAY_A ) );

	/*
	 * A string placeholder which is numbered or formatted is not quoted, so it is unknown text, which may be any number
	 * of values. Others still are a single value.
	 */
	assertType( 'stdClass|null', $wpdb->get_row( $wpdb->prepare( "SELECT %1\$s AS chosen FROM $wpdb->posts", 'post_title, ID' ) ) );
	assertType( 'stdClass|null', $wpdb->get_row( $wpdb->prepare( "SELECT %5s AS chosen FROM $wpdb->posts", 'post_title, ID' ) ) );
	assertType( 'stdClass|null', $wpdb->get_row( $wpdb->prepare( "SELECT %'x-5s AS chosen FROM $wpdb->posts", 'post_title, ID' ) ) );
	assertType( '(object{chosen: string|null}&stdClass)|null', $wpdb->get_row( $wpdb->prepare( "SELECT %1\$d AS chosen FROM $wpdb->posts", 1 ) ) );
	assertType( '(object{chosen: string|null}&stdClass)|null', $wpdb->get_row( $wpdb->prepare( "SELECT %s AS chosen FROM $wpdb->posts WHERE post_title LIKE '%%%s%%'", 'a', 'b' ) ) );
	assertType('(object{ID: decimal-int-string, x: string|null}&stdClass)|null', $wpdb->get_row( $wpdb->prepare( "SELECT ID, '%s' AS x FROM $wpdb->posts", 'a' ) ) );
}

/**
 * A query built up in variables is followed, or read from its type if that is a constant string.
 *
 * @param 'SHOW TABLES' $constant Query.
 */
function wp_tests_wpdb_variables( wpdb $wpdb, int $id, string $unknown, bool $flag, string $constant ): void {
	assertType( 'list<non-empty-string>', $wpdb->get_col( $constant ) );

	$from   = "FROM $wpdb->comments AS r INNER JOIN $wpdb->comments AS n";
	$from  .= ' ON n.comment_ID = r.comment_parent';
	$where  = "WHERE r.comment_type = 'reaction' AND ";
	$where .= $wpdb->prepare( 'r.comment_parent IN (' . $unknown . ')', $id );
	$query  = "SELECT r.comment_parent, COUNT(*) AS reaction_count $from $where GROUP BY r.comment_parent";
	assertType( '(list<object{comment_parent: decimal-int-string, reaction_count: decimal-int-string}&stdClass>)|null', $wpdb->get_results( $query ) );

	// Appended to in a branch, which the query may also be run in.
	$query = "SELECT MAX(post_date) AS latest FROM $wpdb->posts WHERE 1=1";
	if ( $flag ) {
		$query .= ' AND post_author = 1';
		assertType( '(object{latest: non-falsy-string|null}&stdClass)|null', $wpdb->get_row( $query ) );
	}
	assertType( '(object{latest: non-falsy-string|null}&stdClass)|null', $wpdb->get_row( $query ) );

	// Not followed past a branch which assigns it.
	$query = "SELECT ID FROM $wpdb->posts WHERE 1=1";
	if ( $flag ) {
		$query = "SELECT post_title FROM $wpdb->posts WHERE 1=1";
	}
	assertType( 'non-empty-string|null', $wpdb->get_var( $query ) );

	// Not followed through a loop which writes to it.
	$query = "SELECT ID FROM $wpdb->posts";
	foreach ( array( 1 ) as $i ) {
		assertType( 'non-empty-string|null', $wpdb->get_var( $query ) );
		$query = $unknown;
	}

	// Not followed past a condition which assigns it.
	$query = "SELECT ID FROM $wpdb->posts";
	if ( $query = get_option( 'query' ) ) {
		assertType( 'stdClass|null', $wpdb->get_row( $query ) );
	}

	// Followed into a branch which does not write to it.
	$query = "SELECT ID FROM $wpdb->posts";
	if ( $flag ) {
		assertType( '(object{ID: decimal-int-string}&stdClass)|null', $wpdb->get_row( $query ) );
	}

	// Not followed past a write in the same statement.
	$query  = "SELECT ID FROM $wpdb->posts";
	$result = array( $query = "SELECT post_title FROM $wpdb->posts", assertType( 'non-empty-string|null', $wpdb->get_var( $query ) ) );

	// Followed when the prepared query, or the result, is assigned to the query variable itself.
	$query = "SELECT ID FROM $wpdb->posts WHERE post_author = %d";
	$query = $wpdb->prepare( $query, $id );
	assertType( 'decimal-int-string|null', $wpdb->get_var( $query ) );
	$query = "SELECT ID FROM $wpdb->posts";
	$query = assertType( 'decimal-int-string|null', $wpdb->get_var( $query ) );
}

/**
 * With a null query, the methods return a value of the last query's result, so a query which may be null is not
 * followed.
 */
function wp_tests_wpdb_nullable_query( wpdb $wpdb, bool $run ): void {
	$query = $run ? "SELECT ID FROM $wpdb->posts" : null;
	assertType( 'non-empty-string|null', $wpdb->get_var( $query ) );
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( $run ? "SELECT ID FROM $wpdb->posts" : null ) );
	assertType( 'stdClass|null', $wpdb->get_row( $run ? "SELECT ID FROM $wpdb->posts" : null ) );
	assertType( 'non-empty-string|null', $wpdb->get_var( $run ? 'SELECT 42' : null ) );
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( $run ? 'SELECT 42' : null ) );
	assertType( '\'42\'|null', $wpdb->get_var( 'SELECT 42' ) );
}

/**
 * A variable is followed in a function which declares it `global`, or takes it by reference.
 */
function wp_tests_wpdb_global_query( wpdb $wpdb, ?string &$parameter ): void {
	global $query;
	$query = "SELECT ID FROM $wpdb->posts";
	assertType( 'decimal-int-string|null', $wpdb->get_var( $query ) );

	$parameter = "SELECT ID FROM $wpdb->posts";
	assertType( 'decimal-int-string|null', $wpdb->get_var( $parameter ) );
}

/**
 * A variable is not followed past any other statement which writes to it.
 *
 * @param array<string, string> $values Queries.
 */
function wp_tests_wpdb_other_writes( wpdb $wpdb, array $values ): void {
	$query = "SELECT ID FROM $wpdb->posts";
	foreach ( $values as $query ) {
		continue;
	}
	assertType( 'non-empty-string|null', $wpdb->get_var( $query ) );

	$query = "SELECT ID FROM $wpdb->posts";
	foreach ( $values as $query => $value ) {
		continue;
	}
	assertType( 'non-empty-string|null', $wpdb->get_var( $query ) );

	$query = "SELECT ID FROM $wpdb->posts";
	list( 'query' => $query ) = $values;
	assertType( 'non-empty-string|null', $wpdb->get_var( $query ) );

	$query = "SELECT ID FROM $wpdb->posts";
	$query ??= $values['query'];
	assertType( 'non-empty-string|null', $wpdb->get_var( $query ) );

	$query = "SELECT ID FROM $wpdb->posts";
	global $query;
	assertType( 'non-empty-string|null', $wpdb->get_var( $query ) );

	$other = "SELECT ID FROM $wpdb->posts";
	static $other;
	assertType( 'non-empty-string|null', $wpdb->get_var( $other ) );

	$query = "SELECT ID FROM $wpdb->posts";
	unset( $query );
	assertType( 'non-empty-string|null', $wpdb->get_var( $query ) );
}

/**
 * A variable is not followed past a write which is not an assignment.
 *
 * @param array<string, string> $values Variables to extract.
 */
function wp_tests_wpdb_indirect_writes( wpdb $wpdb, string $unknown, array $values ): void {
	$query     = "SELECT ID FROM $wpdb->posts";
	$reference = &$query;
	$reference = $unknown;
	assertType( 'non-empty-string|null', $wpdb->get_var( $query ) );

	$query   = "SELECT ID FROM $wpdb->posts";
	$closure = function () use ( &$query ): void {};
	assertType( 'non-empty-string|null', $wpdb->get_var( $query ) );

	$query = "SELECT ID FROM $wpdb->posts";
	do_action_ref_array( 'wp_tests_query', array( &$query ) );
	assertType( 'non-empty-string|null', $wpdb->get_var( $query ) );

	$query = "SELECT ID FROM $wpdb->posts";
	do_action_ref_array( 'wp_tests_query', array( $query ) );
	assertType( 'decimal-int-string|null', $wpdb->get_var( $query ) );

	$query = "SELECT ID FROM $wpdb->posts";
	extract( $values );
	assertType( 'non-empty-string|null', $wpdb->get_var( $query ) );

	$query     = "SELECT ID FROM $wpdb->posts";
	$$unknown  = $unknown;
	assertType( 'non-empty-string|null', $wpdb->get_var( $query ) );

	$query = "SELECT ID FROM $wpdb->posts";
	include $unknown;
	assertType( 'non-empty-string|null', $wpdb->get_var( $query ) );

	$query = "SELECT ID FROM $wpdb->posts";
	eval( $unknown ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
	assertType( 'non-empty-string|null', $wpdb->get_var( $query ) );
}

/**
 * A call which only reads the variable does not write to it.
 */
function wp_tests_wpdb_reads( wpdb $wpdb ): void {
	$query = "SELECT ID FROM $wpdb->posts";
	$key   = md5( $query );
	assertType( 'decimal-int-string|null', $wpdb->get_var( $query ) );
}

/**
 * A variable outside an arrow function is not followed in it, since it may be a parameter of the same name.
 */
function wp_tests_wpdb_arrow_function( wpdb $wpdb ): void {
	$query = "SELECT ID FROM $wpdb->posts";
	$f     = fn( $query ) => assertType( 'non-empty-string|null', $wpdb->get_var( $query ) );
	$g     = fn() => assertType( 'non-empty-string|null', $wpdb->get_var( $query ) );
	$h     = fn() => assertType( 'decimal-int-string|null', $wpdb->get_var( "SELECT ID FROM $wpdb->posts" ) );
}

/**
 * A union's columns may take their values from any of its queries, so it is left as declared, but a union in a
 * subquery does not affect the outer query.
 */
function wp_tests_wpdb_unions( wpdb $wpdb ): void {
	assertType( 'non-empty-string|null', $wpdb->get_var( "SELECT ID FROM $wpdb->posts UNION SELECT comment_ID FROM $wpdb->comments" ) );
	assertType( 'non-empty-string|null', $wpdb->get_var( "(SELECT ID FROM $wpdb->posts) UNION (SELECT comment_ID FROM $wpdb->comments)" ) );
	assertType( 'decimal-int-string|null', $wpdb->get_var( "SELECT ID FROM $wpdb->posts WHERE ID IN ( SELECT post_id FROM $wpdb->postmeta UNION SELECT comment_post_ID FROM $wpdb->comments )" ) );
	assertType( 'array{ID: decimal-int-string, x: string|null}|null', $wpdb->get_row( "SELECT ID, ( SELECT 1 UNION SELECT 2 LIMIT 1 ) AS x FROM $wpdb->posts", ARRAY_A ) );
}

/**
 * Unknown text after the `FROM` clause is taken not to change the columns, unless what is written to the variable
 * holding it is seen to have a clause which may, like a `UNION`.
 */
function wp_tests_wpdb_result_clauses( wpdb $wpdb, bool $flag, int $author ): void {
	$query = "SELECT ID FROM $wpdb->posts WHERE 1=1";
	if ( $flag ) {
		$query .= " UNION SELECT post_title FROM $wpdb->posts";
	}
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( $query ) );

	$where = 'WHERE 1=1';
	if ( $flag ) {
		$where = "WHERE 1=0 UNION SELECT post_title FROM $wpdb->posts";
	}
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( "SELECT ID FROM $wpdb->posts $where" ) );

	$group = '';
	if ( $flag ) {
		$group .= ' GROUP BY post_author WITH ROLLUP';
	}
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( "SELECT post_author FROM $wpdb->posts $group" ) );

	$comment = '';
	if ( $flag ) {
		$comment .= "/*! UNION SELECT post_title FROM $wpdb->posts */";
	}
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( "SELECT ID FROM $wpdb->posts $comment" ) );

	// Text appended to a variable whose value before that is not known is still seen.
	$where = 'WHERE 1=1';
	if ( $flag ) {
		$where = 'WHERE 1=0';
	}
	$where .= " UNION SELECT post_title FROM $wpdb->posts";
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( "SELECT ID FROM $wpdb->posts $where" ) );

	// So does an expression that is not followed, like a ternary or a call, or the arguments of a conversion.
	$query  = "SELECT ID FROM $wpdb->posts ";
	$query .= $flag ? "UNION SELECT post_title FROM $wpdb->posts" : '';
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( $query ) );
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( "SELECT ID FROM $wpdb->posts " . implode( ' UNION ', array( 'WHERE 1=1', "SELECT post_title FROM $wpdb->posts" ) ) ) );
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( sprintf( "SELECT ID FROM $wpdb->posts %s", "UNION SELECT post_title FROM $wpdb->posts" ) ) );
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts %1\$s", "UNION SELECT post_title FROM $wpdb->posts" ) ) );
	assertType( 'list<decimal-int-string>', $wpdb->get_col( "SELECT ID FROM $wpdb->posts " . ( $flag ? 'ORDER BY ID' : '' ) ) );

	// A join which is not read where it is written out is not read here either.
	$type = $flag ? 'INNER' : 'RIGHT';
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( "SELECT p.ID FROM $wpdb->posts p $type JOIN $wpdb->postmeta pm ON pm.post_id = p.ID" ) );
	$join = '';
	if ( $flag ) {
		$join .= "NATURAL JOIN $wpdb->comments";
	}
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT p.* FROM $wpdb->posts p $join", ARRAY_A ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT p.* FROM $wpdb->posts p " . ( $flag ? "JOIN $wpdb->comments c USING (ID)" : '' ), ARRAY_A ) );

	$conditions = 'WHERE 1=1';
	if ( $flag ) {
		$conditions .= $wpdb->prepare( ' AND post_author = %d', $author );
	}
	assertType( 'list<decimal-int-string>', $wpdb->get_col( "SELECT ID FROM $wpdb->posts $conditions" ) );
}

/**
 * Text appended to a parameter, or to a variable an enclosing loop writes to, is seen after the unknown value.
 *
 * @param string[] $clauses Clauses.
 */
function wp_tests_wpdb_appended_to_unknown( wpdb $wpdb, bool $flag, string $where, string $order, string $limit, array $clauses ): void {
	$where .= " UNION SELECT post_title FROM $wpdb->posts";
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( "SELECT ID FROM $wpdb->posts $where" ) );

	if ( $flag ) {
		$order .= ' WITH ROLLUP';
	}
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( "SELECT ID FROM $wpdb->posts GROUP BY ID $order" ) );

	$limit .= ' LIMIT 1';
	assertType( 'list<decimal-int-string>', $wpdb->get_col( "SELECT ID FROM $wpdb->posts $limit" ) );

	$union = " UNION SELECT post_title FROM $wpdb->posts";
	foreach ( $clauses as $clause ) {
		if ( $flag ) {
			$clause .= $union;
			assertType( 'list<non-empty-string|null>', $wpdb->get_col( "SELECT ID FROM $wpdb->posts $clause" ) );
		}
	}
}

/**
 * A filter of a whole query is taken not to change its columns, unlike a filter of a part of it.
 */
function wp_tests_wpdb_filters( wpdb $wpdb, int $id ): void {
	$query = $wpdb->prepare( "SELECT ID, post_title FROM $wpdb->posts WHERE post_author = %d", $id );
	$query = apply_filters( 'wp_tests_query', $query, $id );
	assertType( '(list<object{ID: decimal-int-string, post_title: string}&stdClass>)|null', $wpdb->get_results( $query ) );
	assertType( 'list<decimal-int-string>', $wpdb->get_col( apply_filters( 'wp_tests_query', "SELECT ID FROM $wpdb->posts" ) ) );

	$fields = apply_filters( 'wp_tests_fields', 'ID, post_title' );
	assertType( 'list<stdClass>|null', $wpdb->get_results( "SELECT $fields FROM $wpdb->posts" ) );
	$select = apply_filters( 'wp_tests_select', 'SELECT ID, post_title' );
	assertType( 'list<stdClass>|null', $wpdb->get_results( "$select FROM $wpdb->posts" ) );

	// A join adds the columns of its table to a `*`, though not to a list of columns.
	$join = apply_filters( 'wp_tests_join', '' );
	assertType( 'list<stdClass>|null', $wpdb->get_results( "SELECT * FROM $wpdb->posts $join" ) );
	assertType( 'list<decimal-int-string>', $wpdb->get_col( "SELECT ID FROM $wpdb->posts $join" ) );

	// The query is not read even without the filter.
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( apply_filters( 'wp_tests_query', "SELECT ID FROM $wpdb->posts UNION SELECT post_title FROM $wpdb->posts" ) ) );
}

/**
 * The columns of a derived table are not known, and the tables in a subquery are not those of the outer query.
 */
function wp_tests_wpdb_subqueries( wpdb $wpdb ): void {
	assertType( 'array{c: string|null}|null', $wpdb->get_row( "SELECT d.c FROM ( SELECT COUNT(*) AS c FROM $wpdb->posts ) d", ARRAY_A ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( "SELECT * FROM ( SELECT ID FROM $wpdb->posts ) AS d", ARRAY_A ) );
	assertType( 'array{ID: decimal-int-string, c: string|null}|null', $wpdb->get_row( "SELECT p.ID, d.c FROM $wpdb->posts p INNER JOIN ( SELECT post_id, COUNT(*) c FROM $wpdb->postmeta GROUP BY post_id ) d ON d.post_id = p.ID", ARRAY_A ) );
	assertType( 'array{post_title: string, post_name: string}|null', $wpdb->get_row( "SELECT p.post_title, p.post_name FROM $wpdb->posts p INNER JOIN ( SELECT post_id FROM $wpdb->postmeta ) d ON d.post_id = p.ID", ARRAY_A ) );
	assertType( 'array{ID: decimal-int-string, n: string|null}|null', $wpdb->get_row( "SELECT ID, ( SELECT COUNT(*) FROM $wpdb->comments WHERE comment_post_ID = ID ) AS n FROM $wpdb->posts", ARRAY_A ) );
	assertType( 'array{post_title: string}|null', $wpdb->get_row( "SELECT post_title FROM $wpdb->posts WHERE ID IN ( SELECT post_id FROM $wpdb->postmeta )", ARRAY_A ) );
}

/**
 * A `%i` placeholder is an identifier which is not known.
 */
function wp_tests_wpdb_identifier_placeholders( wpdb $wpdb, string $column, string $table, string $value ): void {
	/*
	 * A column whose name is not known. It could be `ID`, which would make one value of the two columns, so the
	 * position of each value is not known either.
	 */
	assertType( 'array<mixed>|null', $wpdb->get_row( $wpdb->prepare( "SELECT %i, ID FROM $wpdb->posts", $column ), ARRAY_A ) );
	assertType( 'list<mixed>|null', $wpdb->get_row( $wpdb->prepare( "SELECT %i, ID FROM $wpdb->posts", $column ), ARRAY_N ) );
	assertType( 'non-empty-string|null', $wpdb->get_var( $wpdb->prepare( "SELECT %i, ID FROM $wpdb->posts", $column ), 1 ) );
	assertType( 'non-empty-string|null', $wpdb->get_var( $wpdb->prepare( "SELECT ID, post_title AS %i FROM $wpdb->posts", $column ) ) );
	assertType( 'list<non-empty-string|null>', $wpdb->get_col( $wpdb->prepare( "SELECT ID, post_title AS %i FROM $wpdb->posts", $column ) ) );
	assertType( 'array<stdClass>|null', $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title AS %i FROM $wpdb->posts", $column ), OBJECT_K ) );

	// A column alone is in the first position, whatever its name.
	assertType( 'non-falsy-string|null', $wpdb->get_var( "SELECT post_date AS `{$column}` FROM $wpdb->posts" ) );
	assertType( 'array{string|null}|null', $wpdb->get_row( $wpdb->prepare( "SELECT %i FROM $wpdb->posts", $column ), ARRAY_N ) );

	// A table, which is not a core table.
	assertType( 'array{ID: string|null}|null', $wpdb->get_row( $wpdb->prepare( "SELECT ID FROM %i", $table ), ARRAY_A ) );
	assertType( 'array{ID: string|null}|null', $wpdb->get_row( $wpdb->prepare( "SELECT p.ID FROM %i p", $table ), ARRAY_A ) );
	assertType( 'array<mixed>|null', $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i", $table ), ARRAY_A ) );

	// Outside the select list and the `FROM` clause.
	assertType( 'array{post_title: string}|null', $wpdb->get_row( $wpdb->prepare( "SELECT post_title FROM $wpdb->posts WHERE %i = %s", $column, $value ), ARRAY_A ) );
}

/**
 * Tables joined with commas.
 */
function wp_tests_wpdb_comma_joins( wpdb $wpdb ): void {
	assertType( 'array{ID: decimal-int-string, meta_value: string|null}|null', $wpdb->get_row( "SELECT p.ID, pm.meta_value FROM $wpdb->posts p, $wpdb->postmeta pm WHERE pm.post_id = p.ID", ARRAY_A ) );
	assertType( 'array{term_id: decimal-int-string, name: string, slug: string, term_group: decimal-int-string, term_taxonomy_id: decimal-int-string, taxonomy: string, description: string, parent: decimal-int-string, count: decimal-int-string}|null', $wpdb->get_row( "SELECT * FROM $wpdb->terms t, $wpdb->term_taxonomy tt", ARRAY_A ) );
	assertType( 'array{ID: decimal-int-string, comment_ID: decimal-int-string|null}|null', $wpdb->get_row( "SELECT p.ID, c.comment_ID FROM $wpdb->posts p, $wpdb->postmeta pm LEFT JOIN $wpdb->comments c ON c.comment_post_ID = pm.post_id", ARRAY_A ) );
	assertType( 'array{ID: decimal-int-string, c: string|null}|null', $wpdb->get_row( "SELECT ID, c FROM $wpdb->posts, ( SELECT 1 AS c ) d", ARRAY_A ) );
}

/**
 * A core table by its name after the prefix, including the prefix of another site.
 *
 * @param list<int> $blog_ids Site IDs.
 */
function wp_tests_wpdb_prefixes( wpdb $wpdb, int $blog_id, array $blog_ids ): void {
	assertType( 'list<decimal-int-string>', $wpdb->get_col( "SELECT ID FROM {$wpdb->prefix}posts" ) );
	assertType( 'list<decimal-int-string>', $wpdb->get_col( "SELECT ID FROM {$wpdb->base_prefix}posts" ) );
	assertType( 'list<decimal-int-string>', $wpdb->get_col( 'SELECT ID FROM ' . $wpdb->get_blog_prefix( $blog_id ) . 'posts' ) );

	$prefix = $wpdb->get_blog_prefix( $blog_id );
	assertType( 'array{ID: decimal-int-string, post_date_gmt: non-falsy-string}|null', $wpdb->get_row( $wpdb->prepare( "SELECT ID, post_date_gmt FROM {$prefix}posts WHERE post_author = %d", $blog_id ), ARRAY_A ) );

	foreach ( $blog_ids as $id ) {
		$prefix = $wpdb->get_blog_prefix( $id );
		assertType( 'array{ID: decimal-int-string, post_date_gmt: non-falsy-string}|null', $wpdb->get_row( "SELECT ID, post_date_gmt FROM {$prefix}posts", ARRAY_A ) );
	}

	// Another method's result is not a prefix.
	assertType( 'array{ID: string|null}|null', $wpdb->get_row( 'SELECT ID FROM ' . $wpdb->get_charset_collate() . 'posts', ARRAY_A ) );
}

/**
 * `SHOW` and `DESCRIBE` statements, whose columns are fixed.
 */
function wp_tests_wpdb_show( wpdb $wpdb, string $table, string $name ): void {
	$columns = 'object{Field: non-empty-string, Type: non-empty-string, Null: \'NO\'|\'YES\', Key: \'\'|\'MUL\'|\'PRI\'|\'UNI\', Default: string|null, Extra: string}&stdClass';
	assertType( "(list<$columns>)|null", $wpdb->get_results( "DESCRIBE $wpdb->posts" ) );
	assertType( "(list<$columns>)|null", $wpdb->get_results( "DESCRIBE {$table};" ) );
	assertType( "(list<$columns>)|null", $wpdb->get_results( "DESC `$table` post_title" ) );
	assertType( "(list<$columns>)|null", $wpdb->get_results( "SHOW COLUMNS FROM $wpdb->posts LIKE 'post_%'" ) );
	assertType( "(list<$columns>)|null", $wpdb->get_results( "SHOW FIELDS IN $wpdb->posts" ) );
	assertType( 'list<non-empty-string>', $wpdb->get_col( "DESC $table", 0 ) );
	assertType( 'non-empty-string|null', $wpdb->get_var( "SHOW COLUMNS FROM $wpdb->posts LIKE 'post_category'" ) );
	assertType( 'list<\'NO\'|\'YES\'>', $wpdb->get_col( "SHOW COLUMNS FROM $wpdb->posts", 2 ) );
	assertType( '(list<object{Field: non-empty-string, Type: non-empty-string, Collation: non-empty-string|null, Null: \'NO\'|\'YES\', Key: \'\'|\'MUL\'|\'PRI\'|\'UNI\', Default: string|null, Extra: string, Privileges: string, Comment: string}&stdClass>)|null', $wpdb->get_results( "SHOW FULL COLUMNS FROM `$table`" ) );

	$indexes = '(list<object{Table: non-empty-string, Non_unique: \'0\'|\'1\', Key_name: non-empty-string, Seq_in_index: decimal-int-string, Column_name: non-empty-string|null, Collation: \'A\'|\'D\'|null, Cardinality: decimal-int-string|null, Sub_part: decimal-int-string|null, Packed: string|null, Null: \'\'|\'YES\', Index_type: non-empty-string, Comment: string, Index_comment: string, Visible?: \'NO\'|\'YES\', Expression?: non-empty-string|null, Ignored?: \'NO\'|\'YES\'}&stdClass>)|null';
	assertType( $indexes, $wpdb->get_results( "SHOW INDEX FROM {$table};" ) );
	assertType( $indexes, $wpdb->get_results( "SHOW INDEXES FROM $wpdb->signups" ) );
	assertType( $indexes, $wpdb->get_results( "SHOW KEYS IN $wpdb->termmeta WHERE Column_name = 'meta_key'" ) );
	// The number of values depends on the server.
	assertType( 'list<mixed>|null', $wpdb->get_row( "SHOW INDEX FROM $wpdb->posts", ARRAY_N ) );

	assertType( 'list<non-empty-string>', $wpdb->get_col( 'SHOW TABLES' ) );
	assertType( 'non-empty-string|null', $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) ) );
	assertType( 'non-empty-string|null', $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->termmeta}'" ) );
	// The name of the first column holds the name of the database, which is not known.
	assertType( 'stdClass|null', $wpdb->get_row( 'SHOW TABLES' ) );
	assertType( 'list<mixed>|null', $wpdb->get_row( 'SHOW FULL TABLES', ARRAY_N ) );

	$status = $wpdb->get_row( "SHOW TABLE STATUS LIKE '$table'", ARRAY_A );
	assertType( 'array{Name: non-empty-string, Engine: non-empty-string|null, Version: decimal-int-string|null, Row_format: non-empty-string|null, Rows: decimal-int-string|null, Avg_row_length: decimal-int-string|null, Data_length: decimal-int-string|null, Max_data_length: decimal-int-string|null, Index_length: decimal-int-string|null, Data_free: decimal-int-string|null, Auto_increment: decimal-int-string|null, Create_time: non-falsy-string|null, Update_time: non-falsy-string|null, Check_time: non-falsy-string|null, Collation: non-empty-string|null, Checksum: decimal-int-string|null, Create_options: string|null, Comment: string|null, Max_index_length?: decimal-int-string|null, Temporary?: \'N\'|\'Y\'|null}|null', $status );

	assertType( 'array{Variable_name: non-empty-string, Value: string|null}|null', $wpdb->get_row( $wpdb->prepare( 'SHOW VARIABLES LIKE %s', $name ), ARRAY_A ) );
	assertType( 'array{Variable_name: non-empty-string, Value: string|null}|null', $wpdb->get_row( "SHOW GLOBAL STATUS LIKE 'Uptime'", ARRAY_A ) );
	assertType( 'non-empty-string|null', $wpdb->get_var( "SHOW SESSION VARIABLES LIKE 'sql_mode'", 1 ) );

	// Other statements, and `DESCRIBE` of a statement, are left as declared.
	assertType( 'list<stdClass>|null', $wpdb->get_results( "DESCRIBE SELECT ID FROM $wpdb->posts" ) );
	assertType( 'list<stdClass>|null', $wpdb->get_results( 'SHOW PROCESSLIST' ) );
	assertType( 'list<stdClass>|null', $wpdb->get_results( "SHOW CREATE TABLE $wpdb->posts" ) );
	assertType( 'list<stdClass>|null', $wpdb->get_results( "SHOW {$name} FROM $wpdb->posts" ) );
	assertType( 'list<stdClass>|null', $wpdb->get_results( "SHOW FULL INDEX FROM $wpdb->posts" ) );
}
