<?php
/**
 * Data layer for TBT Students.
 *
 * One table, one row per student. `user_id` is the PRIMARY KEY on purpose:
 * a student belongs to exactly one teacher, the same rule TBT Notes applies
 * to class membership. Reassigning a student is therefore an update, never a
 * second row, and "who teaches this student" has one answer by construction.
 */

defined( 'ABSPATH' ) || exit;

class TBT_Students_DB {

	/**
	 * The canonical level scale. Seven bands; six of them carry three
	 * intermediate steps, and C2 is terminal — there is no C2.3, because
	 * there is nothing above C2 to be on the way to.
	 *
	 * The order is the slider order: index 0 is A0, index 24 is C2. The
	 * INDEX IS A UI CONCERN and must never reach the database — rows store
	 * the string.
	 */
	const LEVELS = array(
		'A0', 'A0.3', 'A0.5', 'A0.7',
		'A1', 'A1.3', 'A1.5', 'A1.7',
		'A2', 'A2.3', 'A2.5', 'A2.7',
		'B1', 'B1.3', 'B1.5', 'B1.7',
		'B2', 'B2.3', 'B2.5', 'B2.7',
		'C1', 'C1.3', 'C1.5', 'C1.7',
		'C2',
	);

	/**
	 * Skill key => column name, in CEFR self-assessment grid order.
	 *
	 * The ONE place a skill column name is written down. Everything else —
	 * the SELECT, the update, the row's data attributes, the panel, the
	 * public API — goes through skills() or skill_column(), so adding or
	 * renaming a skill is an edit to this array rather than a search across
	 * the plugin.
	 */
	const SKILL_COLUMNS = array(
		'listening'          => 'skill_listening',
		'reading'            => 'skill_reading',
		'spoken_interaction' => 'skill_spoken_interaction',
		'spoken_production'  => 'skill_spoken_production',
		'writing'            => 'skill_writing',
	);

	/**
	 * The user role a student account must have to be listed.
	 */
	const STUDENT_ROLE = 'customer';

	/** Maximum characters a profile may hold. Counted as characters, not bytes. */
	const PROFILE_MAX = 300;

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'tbt_students';
	}

	/**
	 * The class profiles table: one row per TBT Notes class that has been
	 * given a profile. Keyed on the Notes class id, which this plugin never
	 * creates or deletes — classes belong to Notes.
	 */
	public static function class_profiles_table() {
		global $wpdb;
		return $wpdb->prefix . 'tbt_student_class_profiles';
	}

	public static function activate() {
		self::upgrade();
	}

	public static function maybe_upgrade() {
		if ( get_option( 'tbtstu_db_version' ) !== TBTSTU_DB_VERSION ) {
			self::upgrade();
		}
	}

	/**
	 * Bring the table up to the current schema, running any migration the
	 * stored version calls for.
	 *
	 * The previous version is read BEFORE create_tables(), because dbDelta is
	 * what makes the new columns exist and the option is what says where we
	 * came from — once either has run, the answer is gone. Activation goes
	 * through here too: register_activation_hook fires on a reactivation of an
	 * install that is already carrying rows, and that install needs the same
	 * migration a silent upgrade would have given it.
	 */
	private static function upgrade() {
		$from = get_option( 'tbtstu_db_version' );

		self::create_tables();

		// Non-empty means an existing install, not a fresh one. A fresh
		// install has no rows to backfill, but the guard is what makes that
		// true by design rather than by luck.
		if ( '' !== $from && false !== $from && (int) $from < 3 ) {
			self::backfill_level_manual();
		}

		update_option( 'tbtstu_db_version', TBTSTU_DB_VERSION );
	}

	/**
	 * The 2 -> 3 migration.
	 *
	 * dbDelta adds `level_manual` with a default of 0, which says "this level
	 * is the average of the skills". Every level that existed before version 3
	 * was typed in by a teacher, and there are no skills behind it to average,
	 * so left at 0 each one would read as "No level set" on the next page load.
	 * They are all manual, because at the time there was no other kind.
	 */
	private static function backfill_level_manual() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name, no user input.
		$wpdb->query( "UPDATE {$table} SET level_manual = 1 WHERE level IS NOT NULL" );
	}

	private static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$table           = self::table();

		// `level` is nullable on purpose: "no level set" is a first-class
		// state, not an empty string. A student who has never been assessed
		// and a student assessed at nothing are not the same thing, and NULL
		// is the only value that says so. `profile` is nullable for the same
		// reason: "no profile written" is not "a profile that says nothing".
		//
		// VARCHAR(400) for a field capped at 300 characters. A character is
		// not a byte, and the cap is counted in characters — the headroom is
		// against a future cap change rather than against an encoding bug,
		// and it costs nothing on a table this size.
		//
		// The five skill columns are nullable for the reason `level` is: an
		// unset skill is "not assessed", which is not A0. `level_manual` is
		// NOT NULL because it is a two-state answer with no third state —
		// either a teacher set the overall level by hand or the average did.
		dbDelta(
			"CREATE TABLE {$table} (
  user_id    BIGINT UNSIGNED NOT NULL,
  teacher_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  level      VARCHAR(6)      NULL DEFAULT NULL,
  level_manual TINYINT(1)    NOT NULL DEFAULT 0,
  skill_listening          VARCHAR(6) NULL DEFAULT NULL,
  skill_reading            VARCHAR(6) NULL DEFAULT NULL,
  skill_spoken_interaction VARCHAR(6) NULL DEFAULT NULL,
  skill_spoken_production  VARCHAR(6) NULL DEFAULT NULL,
  skill_writing            VARCHAR(6) NULL DEFAULT NULL,
  profile    VARCHAR(400)    NULL DEFAULT NULL,
  created_at DATETIME        NOT NULL,
  updated_at DATETIME        NOT NULL,
  PRIMARY KEY  (user_id),
  KEY teacher_id (teacher_id)
) {$charset_collate};"
		);

		// A class profile. The class itself lives in TBT Notes; this row only
		// holds what a teacher wrote about it. `teacher_id` records who last
		// saved it — it is NOT an ownership rule: who may write here is Notes'
		// own manage-class decision. `profile` is nullable and VARCHAR(400) for
		// the reasons the student column is.
		$class_profiles = self::class_profiles_table();
		dbDelta(
			"CREATE TABLE {$class_profiles} (
  class_id   BIGINT UNSIGNED NOT NULL,
  teacher_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  profile    VARCHAR(400)    NULL DEFAULT NULL,
  created_at DATETIME        NOT NULL,
  updated_at DATETIME        NOT NULL,
  PRIMARY KEY  (class_id),
  KEY teacher_id (teacher_id)
) {$charset_collate};"
		);
	}

	/* ------------------------------------------------------------------ *
	 * The level scale
	 * ------------------------------------------------------------------ */

	/**
	 * The 25 valid level strings, in slider order.
	 *
	 * @return string[]
	 */
	public static function valid_levels() {
		return self::LEVELS;
	}

	/**
	 * Is this one of the 25 valid levels?
	 *
	 * Strict comparison against the canonical list — nothing is normalised,
	 * upper-cased or trimmed into validity here. A value that is not already
	 * exactly one of the 25 is a bug on the way in, not something to repair.
	 *
	 * @param mixed $level Candidate level.
	 * @return bool
	 */
	public static function is_valid_level( $level ) {
		return is_string( $level ) && in_array( $level, self::LEVELS, true );
	}

	/**
	 * The seven band codes, in order. Used for the slider's tick legend.
	 *
	 * @return string[]
	 */
	public static function bands() {
		return array( 'A0', 'A1', 'A2', 'B1', 'B2', 'C1', 'C2' );
	}

	/**
	 * Band code => plain-English name.
	 *
	 * @return array<string,string>
	 */
	public static function band_names() {
		return array(
			'A0' => __( 'beginner', 'tbt-students' ),
			'A1' => __( 'elementary', 'tbt-students' ),
			'A2' => __( 'pre-intermediate', 'tbt-students' ),
			'B1' => __( 'intermediate', 'tbt-students' ),
			'B2' => __( 'upper-intermediate', 'tbt-students' ),
			'C1' => __( 'advanced', 'tbt-students' ),
			'C2' => __( 'proficient', 'tbt-students' ),
		);
	}

	/**
	 * The band a level sits in: 'B1.5' => 'B1'. '' for anything that is not
	 * one of the 25 levels.
	 *
	 * The PHP twin of bandOf() in frontend.js. Every level string starts with
	 * its two-character band code, so the band is those two characters.
	 *
	 * @param string $level A canonical level.
	 * @return string
	 */
	public static function band_of( $level ) {
		return self::is_valid_level( $level ) ? substr( $level, 0, 2 ) : '';
	}

	/**
	 * The slider index the level panel opens at for a student with no level.
	 *
	 * B1, not A0. Starting at the bottom would drag every new student through
	 * "beginner" on the way to their real level, which is both wrong on screen
	 * and one accidental release away from being wrong in the database.
	 *
	 * @return int
	 */
	public static function default_index() {
		$index = array_search( 'B1', self::LEVELS, true );
		return false === $index ? 0 : (int) $index;
	}

	/* ------------------------------------------------------------------ *
	 * Language skills
	 * ------------------------------------------------------------------ */

	/**
	 * Skill key => label, in grid order.
	 *
	 * Crosses to JS through wp_localize_script for the same reason the scale
	 * does: two copies of a five-item list is two lists that can disagree, and
	 * the one that disagrees silently is the one on the client.
	 *
	 * @return array<string,string>
	 */
	public static function skills() {
		return array(
			'listening'          => __( 'Listening', 'tbt-students' ),
			'reading'            => __( 'Reading', 'tbt-students' ),
			'spoken_interaction' => __( 'Spoken interaction', 'tbt-students' ),
			'spoken_production'  => __( 'Spoken production', 'tbt-students' ),
			'writing'            => __( 'Writing', 'tbt-students' ),
		);
	}

	/**
	 * The five skill keys, in grid order.
	 *
	 * @return string[]
	 */
	public static function skill_keys() {
		return array_keys( self::SKILL_COLUMNS );
	}

	/**
	 * The column holding a skill, or '' when the key is not a skill.
	 *
	 * @param string $key Skill key.
	 * @return string
	 */
	public static function skill_column( $key ) {
		return isset( self::SKILL_COLUMNS[ $key ] ) ? self::SKILL_COLUMNS[ $key ] : '';
	}

	/**
	 * An array with every skill key present, values '' unless supplied.
	 *
	 * Unknown keys are dropped and missing ones filled, so callers downstream
	 * can read all five without checking isset — the same reasoning behind
	 * get_level() returning '' rather than null.
	 *
	 * @param array $skills Loose key => level map.
	 * @return array<string,string>
	 */
	public static function normalize_skills( $skills ) {
		$out = array();
		foreach ( self::skill_keys() as $key ) {
			$value       = ( is_array( $skills ) && isset( $skills[ $key ] ) ) ? $skills[ $key ] : '';
			$out[ $key ] = is_string( $value ) ? $value : '';
		}
		return $out;
	}

	/**
	 * The overall level implied by a set of skills.
	 *
	 * Averages the slider indices of the skills that ARE set and ignores the
	 * ones that are not: three set skills average over three, not over five,
	 * and a student with one skill has an overall equal to that skill. An
	 * unset skill is "not assessed", so counting it as A0 would drag the
	 * overall down for a student nobody has finished assessing.
	 *
	 * PHP's round() is half away from zero. Indices are never negative, so
	 * that is the same as half up — which is what the JS preview does with
	 * Math.round(). The two must agree, because a preview that disagrees with
	 * what gets stored is worse than no preview.
	 *
	 * @param array $skills Skill key => level, '' for unset.
	 * @return string One of the 25 levels, or '' when no skill is set.
	 */
	public static function average_of_skills( array $skills ) {
		$indices = array();

		foreach ( self::normalize_skills( $skills ) as $level ) {
			if ( '' === $level ) {
				continue;
			}
			$index = array_search( $level, self::LEVELS, true );
			if ( false !== $index ) {
				$indices[] = (int) $index;
			}
		}

		if ( empty( $indices ) ) {
			return '';
		}

		$average = (int) round( array_sum( $indices ) / count( $indices ) );
		$average = max( 0, min( count( self::LEVELS ) - 1, $average ) );

		return self::LEVELS[ $average ];
	}

	/* ------------------------------------------------------------------ *
	 * Reads
	 * ------------------------------------------------------------------ */

	/**
	 * One student row, or null.
	 *
	 * @param int $user_id Student user ID.
	 * @return object|null
	 */
	public static function get( $user_id ) {
		global $wpdb;
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return null;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d", $user_id ) );
	}

	/**
	 * A teacher's students, joined to the display name and email, sorted by
	 * display name under Polish collation.
	 *
	 * The sort happens in PHP rather than in SQL: the table's collation is
	 * whatever the site was installed with, which on this install orders Ł
	 * as a variant of L. Polish alphabetical order is a display promise this
	 * plugin makes, so it is enforced where it can be relied on.
	 *
	 * @param int $teacher_id Teacher user ID.
	 * @return object[] Rows with user_id, teacher_id, level, profile,
	 *                  display_name, email.
	 */
	public static function for_teacher( $teacher_id ) {
		global $wpdb;
		$teacher_id = (int) $teacher_id;
		$table      = self::table();

		// Built from SKILL_COLUMNS rather than typed out, so a skill added to
		// that array reaches the page without a second edit here. The values
		// are class constants, never request data.
		$skill_select = '';
		foreach ( self::SKILL_COLUMNS as $column ) {
			$skill_select .= ", s.{$column}";
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table and column names.
				"SELECT s.user_id, s.teacher_id, s.level, s.level_manual{$skill_select},
				        s.profile, s.created_at, s.updated_at,
				        u.display_name, u.user_email AS email
				 FROM {$table} s
				 INNER JOIN {$wpdb->users} u ON u.ID = s.user_id
				 WHERE s.teacher_id = %d",
				$teacher_id
			)
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return self::sort_by_name( $rows );
	}

	/**
	 * Every user_id already in the table, whoever teaches them.
	 *
	 * Search excludes all of them, not just the current teacher's: a student
	 * already assigned elsewhere cannot be added here anyway, so offering
	 * them would only produce an error the teacher cannot act on.
	 *
	 * @return int[]
	 */
	public static function all_listed_user_ids() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
		$ids = $wpdb->get_col( "SELECT user_id FROM {$table}" );
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * The stored level for a user, or '' when none is set.
	 *
	 * '' is returned rather than null because this is the value the public
	 * API hands to other plugins, and a consumer that forgets to check gets
	 * a harmless empty string instead of a fatal on a null.
	 *
	 * @param int $user_id Student user ID.
	 * @return string
	 */
	public static function get_level( $user_id ) {
		$row = self::get( $user_id );
		if ( ! $row || null === $row->level ) {
			return '';
		}
		return (string) $row->level;
	}

	/**
	 * The overall level, the manual flag and the five skills for one student.
	 *
	 * One row read for all seven values, so the chip, the panel and the AJAX
	 * response cannot be built from three different reads of the same row.
	 *
	 * @param int $user_id Student user ID.
	 * @return array{level:string,level_manual:int,skills:array<string,string>}
	 */
	public static function get_levels( $user_id ) {
		return self::levels_from_row( self::get( $user_id ) );
	}

	/**
	 * The same block, from a row already in hand.
	 *
	 * The page has every row from for_teacher() already; going back to the
	 * database once per student to render a data attribute would be a query
	 * per row for values that are sitting right there.
	 *
	 * @param object|null $row Student row, or null for a user with no row.
	 * @return array{level:string,level_manual:int,skills:array<string,string>}
	 */
	public static function levels_from_row( $row ) {
		return array(
			'level'        => ( $row && null !== $row->level ) ? (string) $row->level : '',
			'level_manual' => ( $row && ! empty( $row->level_manual ) ) ? 1 : 0,
			'skills'       => self::skills_from_row( $row ),
		);
	}

	/**
	 * The five skills from a row, '' for each one that is not set.
	 *
	 * All five keys are always present — see normalize_skills().
	 *
	 * @param object|null $row Student row, or null.
	 * @return array<string,string>
	 */
	public static function skills_from_row( $row ) {
		$skills = array();
		foreach ( self::SKILL_COLUMNS as $key => $column ) {
			$value          = ( $row && isset( $row->$column ) && null !== $row->$column ) ? (string) $row->$column : '';
			$skills[ $key ] = $value;
		}
		return $skills;
	}

	/**
	 * The stored skills for a user, '' for each one not set.
	 *
	 * '' rather than null for the reason get_level() returns it: this is what
	 * the public API hands to other plugins.
	 *
	 * @param int $user_id Student user ID.
	 * @return array<string,string>
	 */
	public static function get_skills( $user_id ) {
		return self::skills_from_row( self::get( $user_id ) );
	}

	/**
	 * The stored profile for a user, or '' when none is written.
	 *
	 * '' rather than null for the same reason get_level() returns it: this is
	 * what the public API hands to other plugins, and a consumer that forgets
	 * to check gets a harmless empty string instead of a fatal on a null.
	 *
	 * @param int $user_id Student user ID.
	 * @return string
	 */
	public static function get_profile( $user_id ) {
		$row = self::get( $user_id );
		if ( ! $row || ! isset( $row->profile ) || null === $row->profile ) {
			return '';
		}
		return (string) $row->profile;
	}

	/**
	 * The stored profile for a TBT Notes class, or '' when none is written.
	 *
	 * '' rather than null for the reason get_profile() gives.
	 *
	 * @param int $class_id Notes class ID.
	 * @return string
	 */
	public static function get_class_profile( $class_id ) {
		global $wpdb;
		$class_id = (int) $class_id;
		if ( $class_id <= 0 ) {
			return '';
		}
		$table = self::class_profiles_table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
		$profile = $wpdb->get_var( $wpdb->prepare( "SELECT profile FROM {$table} WHERE class_id = %d", $class_id ) );
		return null === $profile ? '' : (string) $profile;
	}

	/**
	 * Is this profile longer than the cap?
	 *
	 * Characters, not bytes: the whole point of counting with mb_strlen() is
	 * that "ą" is one character the teacher typed, not two bytes MySQL stored.
	 *
	 * @param string $profile Candidate profile.
	 * @return bool
	 */
	public static function is_profile_too_long( $profile ) {
		return self::profile_length( (string) $profile ) > self::PROFILE_MAX;
	}

	/**
	 * Character length of a profile.
	 *
	 * Public because the row renders the counter's starting value from it, and
	 * one definition of "how long is this" is the point.
	 *
	 * @param string $profile Profile text.
	 * @return int
	 */
	public static function profile_length( $profile ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $profile, 'UTF-8' ) : strlen( $profile );
	}

	/* ------------------------------------------------------------------ *
	 * Writes
	 * ------------------------------------------------------------------ */

	/**
	 * Add a student to a teacher's list.
	 *
	 * @param int $user_id    The student's user ID.
	 * @param int $teacher_id The teacher's user ID.
	 * @return true|WP_Error
	 */
	public static function add( $user_id, $teacher_id ) {
		global $wpdb;

		$user_id    = (int) $user_id;
		$teacher_id = (int) $teacher_id;

		$user = $user_id > 0 ? get_userdata( $user_id ) : false;
		if ( ! $user ) {
			return new WP_Error( 'tbtstu_no_user', __( 'That account does not exist.', 'tbt-students' ) );
		}
		if ( ! self::is_student_account( $user_id ) ) {
			return new WP_Error( 'tbtstu_not_customer', __( 'Only student accounts can be added.', 'tbt-students' ) );
		}
		if ( self::get( $user_id ) ) {
			return new WP_Error( 'tbtstu_exists', __( 'That student is already on a list.', 'tbt-students' ) );
		}

		$now = current_time( 'mysql' );

		$done = $wpdb->insert(
			self::table(),
			array(
				'user_id'    => $user_id,
				'teacher_id' => $teacher_id,
				'level'      => null,
				'profile'    => null,
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s' )
		);

		if ( ! $done ) {
			return new WP_Error( 'tbtstu_insert_failed', __( 'Could not add that student.', 'tbt-students' ) );
		}

		return true;
	}

	/**
	 * Set a student's overall level, the manual flag and all five skills, as
	 * one write.
	 *
	 * This is the only path that writes `level`, and it is what keeps the
	 * column true: when `level_manual` is 0 the stored level IS the average of
	 * the stored skills, written through on every save rather than computed on
	 * read. TBT_Students::get_level() is a published contract other plugins
	 * call, so the answer stays in the column — one place, no read-path cost,
	 * and no second definition of "current level" to drift.
	 *
	 * The submitted level is IGNORED when the flag is 0. The client's average
	 * is a preview, and a preview must never be the thing that gets stored.
	 *
	 * @param int         $user_id Student user ID.
	 * @param string|null $level   One of the 25, or null/'' — used only when $manual.
	 * @param bool|int    $manual  Whether the overall level was set by hand.
	 * @param array       $skills  Skill key => level, '' for unset.
	 * @return array{level:string,level_manual:int,skills:array<string,string>}|WP_Error
	 *         The values the row now holds.
	 */
	public static function set_levels( $user_id, $level, $manual, array $skills ) {
		global $wpdb;

		$user_id = (int) $user_id;
		if ( ! self::get( $user_id ) ) {
			return new WP_Error( 'tbtstu_not_listed', __( 'That student is not on your list.', 'tbt-students' ) );
		}

		$manual = (bool) $manual;
		$skills = self::normalize_skills( $skills );

		// Re-validated here even though the AJAX layer has already checked:
		// this is the method that decides what the column holds, and the
		// guarantee belongs with the write rather than with one of its callers.
		foreach ( $skills as $value ) {
			if ( '' !== $value && ! self::is_valid_level( $value ) ) {
				return new WP_Error( 'tbtstu_bad_level', __( 'That is not a valid level.', 'tbt-students' ) );
			}
		}

		if ( $manual ) {
			$level = ( null === $level ) ? '' : (string) $level;
			if ( '' !== $level && ! self::is_valid_level( $level ) ) {
				return new WP_Error( 'tbtstu_bad_level', __( 'That is not a valid level.', 'tbt-students' ) );
			}
		} else {
			$level = self::average_of_skills( $skills );
		}

		$data = array(
			'level'        => ( '' === $level ) ? null : $level,
			'level_manual' => $manual ? 1 : 0,
		);

		// The format list is positional, so it is extended in step with $data.
		$formats = array( '%s', '%d' );

		foreach ( $skills as $key => $value ) {
			$data[ self::skill_column( $key ) ] = ( '' === $value ) ? null : $value;
			$formats[]                          = '%s';
		}

		$data['updated_at'] = current_time( 'mysql' );
		$formats[]          = '%s';

		$done = $wpdb->update( self::table(), $data, array( 'user_id' => $user_id ), $formats, array( '%d' ) );

		if ( false === $done ) {
			return new WP_Error( 'tbtstu_update_failed', __( 'Could not save those levels.', 'tbt-students' ) );
		}

		return array(
			'level'        => $level,
			'level_manual' => $manual ? 1 : 0,
			'skills'       => $skills,
		);
	}

	/**
	 * Set (or clear) a student's profile note.
	 *
	 * Contexts and interests only — see the hint rendered beside the field.
	 * Nothing here inspects what was written: a filter that half-detected
	 * prohibited content would imply a guarantee this plugin does not make.
	 *
	 * @param int         $user_id Student user ID.
	 * @param string|null $profile The note, or null/'' to clear it.
	 * @return true|WP_Error
	 */
	public static function set_profile( $user_id, $profile ) {
		global $wpdb;

		$user_id = (int) $user_id;
		if ( ! self::get( $user_id ) ) {
			return new WP_Error( 'tbtstu_not_listed', __( 'That student is not on your list.', 'tbt-students' ) );
		}

		// Sanitised before it is measured, not after. The cap is a promise
		// about what the column holds, so it is checked against the value that
		// is actually going in — a string that only fits once its markup has
		// been stripped was never within the cap.
		$profile = ( null === $profile ) ? '' : sanitize_textarea_field( (string) $profile );

		if ( '' === $profile ) {
			// Clearing is valid, and it is how a teacher removes a profile.
			// NULL, not '': "nothing written" is the same first-class state
			// that `level` uses.
			$profile = null;
		} elseif ( self::is_profile_too_long( $profile ) ) {
			return new WP_Error(
				'tbtstu_profile_too_long',
				sprintf(
					/* translators: %d: maximum number of characters. */
					__( 'A profile can be at most %d characters.', 'tbt-students' ),
					self::PROFILE_MAX
				)
			);
		}

		$done = $wpdb->update(
			self::table(),
			array(
				'profile'    => $profile,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'user_id' => $user_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		if ( false === $done ) {
			return new WP_Error( 'tbtstu_update_failed', __( 'Could not save that profile.', 'tbt-students' ) );
		}

		return true;
	}

	/**
	 * Set (or clear) a Notes class's profile.
	 *
	 * Insert or update in one statement, keyed on the class id. Permission is
	 * NOT checked here: the caller has already asked Notes whether this user
	 * may manage the class (TBT_Students_Frontend::user_can_edit_class()).
	 * The same sanitising, the same cap and the same NULL-for-empty rule as
	 * set_profile().
	 *
	 * @param int         $class_id   Notes class ID.
	 * @param string|null $profile    The note, or null/'' to clear it.
	 * @param int         $teacher_id Who is saving it.
	 * @return string|WP_Error The text now stored ('' when cleared).
	 */
	public static function set_class_profile( $class_id, $profile, $teacher_id ) {
		global $wpdb;

		$class_id   = (int) $class_id;
		$teacher_id = (int) $teacher_id;
		if ( $class_id <= 0 ) {
			return new WP_Error( 'tbtstu_no_class', __( 'No class was given.', 'tbt-students' ) );
		}

		$profile = ( null === $profile ) ? '' : sanitize_textarea_field( (string) $profile );

		if ( '' !== $profile && self::is_profile_too_long( $profile ) ) {
			return new WP_Error(
				'tbtstu_profile_too_long',
				sprintf(
					/* translators: %d: maximum number of characters. */
					__( 'A profile can be at most %d characters.', 'tbt-students' ),
					self::PROFILE_MAX
				)
			);
		}

		$table = self::class_profiles_table();
		$now   = current_time( 'mysql' );

		// NULL, not '', for "nothing written". $wpdb->prepare() has no NULL
		// placeholder, so the value is chosen in SQL rather than bound as ''.
		if ( '' === $profile ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
			$sql = $wpdb->prepare(
				"INSERT INTO {$table} (class_id, teacher_id, profile, created_at, updated_at)
				 VALUES (%d, %d, NULL, %s, %s)
				 ON DUPLICATE KEY UPDATE teacher_id = VALUES(teacher_id), profile = NULL, updated_at = VALUES(updated_at)",
				$class_id,
				$teacher_id,
				$now,
				$now
			);
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
			$sql = $wpdb->prepare(
				"INSERT INTO {$table} (class_id, teacher_id, profile, created_at, updated_at)
				 VALUES (%d, %d, %s, %s, %s)
				 ON DUPLICATE KEY UPDATE teacher_id = VALUES(teacher_id), profile = VALUES(profile), updated_at = VALUES(updated_at)",
				$class_id,
				$teacher_id,
				$profile,
				$now,
				$now
			);
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
		if ( false === $wpdb->query( $sql ) ) {
			return new WP_Error( 'tbtstu_update_failed', __( 'Could not save that profile.', 'tbt-students' ) );
		}

		return $profile;
	}

	/**
	 * Remove a student from the table. The WordPress account is untouched.
	 *
	 * @param int $user_id Student user ID.
	 * @return true|WP_Error
	 */
	public static function remove( $user_id ) {
		global $wpdb;

		$user_id = (int) $user_id;
		if ( ! self::get( $user_id ) ) {
			return new WP_Error( 'tbtstu_not_listed', __( 'That student is not on your list.', 'tbt-students' ) );
		}

		$done = $wpdb->delete( self::table(), array( 'user_id' => $user_id ), array( '%d' ) );
		if ( false === $done ) {
			return new WP_Error( 'tbtstu_delete_failed', __( 'Could not remove that student.', 'tbt-students' ) );
		}

		return true;
	}

	/* ------------------------------------------------------------------ *
	 * Permissions
	 * ------------------------------------------------------------------ */

	/**
	 * Does this account qualify as a student?
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_student_account( $user_id ) {
		$user = get_userdata( (int) $user_id );
		return $user && in_array( self::STUDENT_ROLE, (array) $user->roles, true );
	}

	/**
	 * May the current user modify this student's row?
	 *
	 * Holding the capability is not enough: a teacher may only touch students
	 * assigned to them. Administrators oversee every row. Mirrors
	 * TBTS_DB::user_can_edit_set() in TBT Swipe.
	 *
	 * @param int $user_id Student user ID.
	 * @return bool
	 */
	public static function user_can_edit_student( $user_id ) {
		if ( ! TBT_Students_Capabilities::user_can_manage() ) {
			return false;
		}
		$row = self::get( $user_id );
		if ( ! $row ) {
			return false;
		}
		if ( TBT_Students_Capabilities::user_can_manage_all() ) {
			return true;
		}
		return (int) $row->teacher_id === get_current_user_id();
	}

	/* ------------------------------------------------------------------ *
	 * Polish collation
	 * ------------------------------------------------------------------ */

	/**
	 * Sort rows by display_name in Polish alphabetical order.
	 *
	 * @param object[] $rows Rows carrying display_name.
	 * @return object[]
	 */
	public static function sort_by_name( $rows ) {
		usort(
			$rows,
			function ( $a, $b ) {
				return self::compare_names( (string) $a->display_name, (string) $b->display_name );
			}
		);
		return $rows;
	}

	/**
	 * Compare two names the way a Polish reader would order them.
	 *
	 * Three tiers, best first:
	 *
	 * 1. `Collator` (ext-intl) with pl_PL — the correct answer, and the one
	 *    this host has.
	 * 2. `strcoll` under a Polish LC_COLLATE locale, IF the locale is actually
	 *    installed. setlocale() returning false is the only way to know; on a
	 *    host without pl_PL.UTF-8 generated, strcoll silently falls back to
	 *    byte order and sorts every diacritic to the end, so it is never used
	 *    unguarded.
	 * 3. A hand-rolled rank over the Polish alphabet. Slower, but it keeps the
	 *    one rule that is visible on screen — Ł after L, not merged into it.
	 *
	 * @param string $a First name.
	 * @param string $b Second name.
	 * @return int
	 */
	public static function compare_names( $a, $b ) {
		$collator = self::collator();
		if ( $collator ) {
			$result = $collator->compare( $a, $b );
			if ( false !== $result ) {
				return (int) $result;
			}
		}

		if ( self::polish_locale() ) {
			return strcoll( $a, $b );
		}

		return strcmp( self::sort_key( $a ), self::sort_key( $b ) );
	}

	/**
	 * A pl_PL Collator, or null when ext-intl is not loaded.
	 *
	 * @return Collator|null
	 */
	private static function collator() {
		static $collator = false;
		if ( false !== $collator ) {
			return $collator;
		}
		$collator = null;
		if ( class_exists( 'Collator' ) ) {
			$made = collator_create( 'pl_PL' );
			if ( $made instanceof Collator ) {
				$made->setStrength( Collator::TERTIARY );
				$collator = $made;
			}
		}
		return $collator;
	}

	/**
	 * Is a Polish LC_COLLATE locale available on this host?
	 *
	 * @return bool
	 */
	private static function polish_locale() {
		static $available = null;
		if ( null !== $available ) {
			return $available;
		}
		$previous  = setlocale( LC_COLLATE, '0' );
		$available = false !== setlocale( LC_COLLATE, 'pl_PL.UTF-8', 'pl_PL.utf8', 'pl_PL', 'polish' );
		if ( ! $available && is_string( $previous ) ) {
			setlocale( LC_COLLATE, $previous );
		}
		return $available;
	}

	/**
	 * A byte string that sorts in Polish alphabetical order under strcmp.
	 *
	 * Each character becomes a two-byte rank: known Polish letters get their
	 * position in the alphabet, everything else sorts after them in code point
	 * order. Case is folded, so Ala and ALA stay adjacent.
	 *
	 * @param string $name Display name.
	 * @return string
	 */
	private static function sort_key( $name ) {
		$ranks  = self::letter_ranks();
		$name   = self::mb_upper( $name );
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $name, 'UTF-8' ) : strlen( $name );
		$key    = '';

		for ( $i = 0; $i < $length; $i++ ) {
			$char = function_exists( 'mb_substr' ) ? mb_substr( $name, $i, 1, 'UTF-8' ) : substr( $name, $i, 1 );
			if ( isset( $ranks[ $char ] ) ) {
				$key .= chr( 1 ) . chr( $ranks[ $char ] );
				continue;
			}
			// Unknown character: keep it, but behind every real letter, so a
			// name starting with a digit or a space cannot jump the queue.
			$key .= chr( 2 ) . substr( $char, 0, 1 );
		}

		return $key;
	}

	/**
	 * The Polish alphabet, uppercase, letter => rank.
	 *
	 * Ł is its own letter between L and M; Ą, Ć, Ę, Ń, Ó, Ś, Ź and Ż likewise
	 * follow the letters they resemble rather than merging into them. Q, V and
	 * X are not Polish letters but appear in names, so they are ranked after
	 * the alphabet rather than dropped.
	 *
	 * @return array<string,int>
	 */
	private static function letter_ranks() {
		static $ranks = null;
		if ( null !== $ranks ) {
			return $ranks;
		}
		$alphabet = array(
			'A', 'Ą', 'B', 'C', 'Ć', 'D', 'E', 'Ę', 'F', 'G', 'H', 'I', 'J',
			'K', 'L', 'Ł', 'M', 'N', 'Ń', 'O', 'Ó', 'P', 'Q', 'R', 'S', 'Ś',
			'T', 'U', 'V', 'W', 'X', 'Y', 'Z', 'Ź', 'Ż',
		);
		$ranks = array();
		foreach ( $alphabet as $index => $letter ) {
			$ranks[ $letter ] = $index + 1;
		}
		return $ranks;
	}

	/**
	 * Uppercase a UTF-8 string, diacritics included.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function mb_upper( $text ) {
		if ( function_exists( 'mb_convert_case' ) ) {
			return mb_convert_case( $text, MB_CASE_UPPER, 'UTF-8' );
		}
		return strtoupper( $text );
	}
}
