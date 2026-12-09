<?php
/**
 * The [tbt_students] page: hero, filter bar, search box, and the teacher's
 * list.
 *
 * The list is server-rendered rather than fetched, so it paints in one pass
 * inside Divi with no loading flash. The PANELS are not: each row carries the
 * data its panels need in `data-` attributes, and JS builds a panel the first
 * time the teacher opens it. Rendering a level panel and a profile panel for
 * every student meant a slider, a tick legend and a textarea per row that most
 * of them would never see — and with five skill sliders added to the level
 * panel it would have meant six.
 */

defined( 'ABSPATH' ) || exit;

class TBT_Students_Frontend {

	const SHORTCODE = 'tbt_students';

	/**
	 * Assets are queued once per request whichever path gets there first.
	 */
	private static $enqueued = false;

	public function __construct() {
		add_shortcode( self::SHORTCODE, array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue' ) );
		// The Notes page lookup is cached; any page save may have added,
		// moved or removed the shortcode, so the answer is asked again.
		add_action( 'save_post_page', array( __CLASS__, 'forget_notes_page' ) );
	}

	/**
	 * Queue the assets when the page carries the shortcode AND the visitor can
	 * actually use it. A student landing on this page loads nothing.
	 */
	public function maybe_enqueue() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_post();
		if ( ! $post || ! has_shortcode( $post->post_content, self::SHORTCODE ) ) {
			return;
		}
		if ( ! TBT_Students_Capabilities::user_can_manage() ) {
			return;
		}
		self::enqueue();
	}

	/**
	 * Register and queue the plugin's own CSS and JS.
	 *
	 * Every handle is plugin-prefixed, and the token file is a plugin-local
	 * vendored copy rather than a shared `tbt-tokens` / `tbts-tokens`. A handle
	 * shared with another TBT plugin is a race: whichever registers first wins,
	 * and this sheet then renders against a token file it was never written
	 * against. That has happened in this suite before.
	 *
	 * Public and idempotent because the shortcode calls it too — a cached page
	 * can render the shortcode after wp_enqueue_scripts has already run.
	 */
	public static function enqueue() {
		if ( self::$enqueued ) {
			return;
		}
		self::$enqueued = true;

		wp_enqueue_style( 'tbtstu-tokens', TBTSTU_URL . 'assets/css/tokens.css', array(), TBTSTU_VERSION );
		wp_enqueue_style( 'tbtstu-frontend', TBTSTU_URL . 'assets/css/frontend.css', array( 'tbtstu-tokens' ), TBTSTU_VERSION );
		wp_enqueue_script( 'tbtstu-frontend', TBTSTU_URL . 'assets/js/frontend.js', array(), TBTSTU_VERSION, true );

		// The scale and the band names cross to JS from here rather than being
		// written out a second time in the script. Two copies of a 25-value
		// list is two lists that can disagree, and the one that disagrees
		// silently is the one on the client.
		wp_localize_script(
			'tbtstu-frontend',
			'tbtstuFe',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( TBT_Students_Ajax::NONCE_ACTION ),
				'levels'       => TBT_Students_DB::valid_levels(),
				'bands'        => TBT_Students_DB::bands(),
				'bandNames'    => TBT_Students_DB::band_names(),
				'defaultIndex' => TBT_Students_DB::default_index(),
				// The five skills cross from PHP for the reason the scale does.
				// The panel, the row's data attributes and the column names all
				// come off one list, so a skill cannot exist on the client that
				// the server has never heard of.
				'skills'       => TBT_Students_DB::skills(),
				// The cap crosses from PHP for the same reason the scale does:
				// the textarea, the counter and the server must agree on one
				// number, and the one that drifts silently is the client's.
				'profileMax'   => TBT_Students_DB::PROFILE_MAX,
				'i18n'         => array(
					'noResults'      => __( 'No matching students', 'tbt-students' ),
					'searching'      => __( 'Searching…', 'tbt-students' ),
					'noLevel'        => __( 'No level set', 'tbt-students' ),
					'levels'         => __( 'Levels', 'tbt-students' ),
					'profile'        => __( 'Profile', 'tbt-students' ),
					'profileLabel'   => __( 'Student profile', 'tbt-students' ),
					'profileHint'    => __( 'Interests and context only. No names, no religion, health, ethnicity or politics.', 'tbt-students' ),
					'profileUse'     => __( 'Used for this student\'s one-to-one class, unless that class has its own profile.', 'tbt-students' ),
					'profileSet'     => __( 'This student has a profile', 'tbt-students' ),
					/* translators: 1: characters used, 2: maximum characters. */
					'profileCount'   => __( '%1$d / %2$d', 'tbt-students' ),
					'save'           => __( 'Save', 'tbt-students' ),
					'remove'         => __( 'Remove', 'tbt-students' ),
					'saving'         => __( 'Saving…', 'tbt-students' ),
					'saved'          => __( 'Saved', 'tbt-students' ),
					'notSaved'       => __( 'Not saved yet', 'tbt-students' ),
					'confirmRemove'  => __( 'Remove this student from your list? Their account is not deleted.', 'tbt-students' ),
					'networkError'   => __( 'Couldn\'t reach the server. Try again.', 'tbt-students' ),
					'genericError'   => __( 'Something went wrong. Try again.', 'tbt-students' ),
					'levelAria'      => __( 'Level', 'tbt-students' ),
					/* translators: %s: band code, e.g. B1 */
					'aLittleOver'    => __( 'a little over %s', 'tbt-students' ),
					/* translators: %s: band code, e.g. B1 */
					'halfwayThrough' => __( 'halfway through %s', 'tbt-students' ),
					/* translators: %s: the NEXT band code, e.g. B2 */
					'almost'         => __( 'almost %s', 'tbt-students' ),
					// The levels panel.
					'overallLevel'   => __( 'Overall level', 'tbt-students' ),
					'languageSkills' => __( 'Language skills', 'tbt-students' ),
					'badgeAverage'   => __( 'Skills average', 'tbt-students' ),
					'badgeManual'    => __( 'Set manually', 'tbt-students' ),
					'useAverage'     => __( 'Use average', 'tbt-students' ),
					'clear'          => __( 'Clear', 'tbt-students' ),
					/* translators: %s: skill name, e.g. Listening */
					'clearSkill'     => __( 'Clear %s', 'tbt-students' ),
					/* translators: %s: skill name, e.g. Listening */
					'skillAria'      => __( '%s level', 'tbt-students' ),
					// The library toolbar.
					/* translators: 1: students shown, 2: students in the list. */
					'countLine'      => __( '%1$d of %2$d students', 'tbt-students' ),
					'clearFilters'   => __( 'Clear filters', 'tbt-students' ),
					'noMatch'        => __( 'No students match.', 'tbt-students' ),
					'noStudents'     => __( 'No students yet. Add your first one.', 'tbt-students' ),
					// The group heads, which only a grouped sort draws. The band
					// head is two pieces the translator orders for themselves;
					// 'noLevel' above is reused as the level sort's last head.
					/* translators: %d: number of students in a group. */
					'groupOne'       => __( '%d student', 'tbt-students' ),
					/* translators: %d: number of students in a group. */
					'groupMany'      => __( '%d students', 'tbt-students' ),
					/* translators: 1: CEFR band code, e.g. B1. 2: band name, e.g. intermediate. */
					'bandGroup'      => __( '%1$s · %2$s', 'tbt-students' ),
					'notInClass'     => __( 'Not in a class', 'tbt-students' ),
					// Sentence case here, uppercase on screen: the toolbar CTA is
					// upper-cased in CSS, so a translator is never handed a
					// shouted string to translate.
					'addShow'        => __( 'Add a student', 'tbt-students' ),
					'addHide'        => __( 'Close', 'tbt-students' ),
					// The Classes tab (0.5.0).
					'tabStudents'       => __( 'Students', 'tbt-students' ),
					'tabClasses'        => __( 'Classes', 'tbt-students' ),
					'classProfileLabel' => __( 'Class profile', 'tbt-students' ),
					'classProfileUse'   => __( 'Used when Swipe and Notes make examples for this class.', 'tbt-students' ),
					/* translators: %s: the one student's first name. */
					'fallbackHas'       => __( 'Empty here? Tools use %s\'s own profile:', 'tbt-students' ),
					/* translators: %s: the one student's first name. */
					'fallbackNone'      => __( 'Empty here? Tools use %s\'s own profile. It isn\'t written yet either.', 'tbt-students' ),
					'usesLabel'         => __( 'AI examples use:', 'tbt-students' ),
					'usesClass'         => __( 'class profile', 'tbt-students' ),
					/* translators: %s: the one student's first name. */
					'usesStudent'       => __( '%s\'s profile', 'tbt-students' ),
					'usesNone'          => __( 'general contexts', 'tbt-students' ),
					/* translators: %s: the one student's full name. */
					'oneToOne'          => __( 'One-to-one · %s', 'tbt-students' ),
					/* translators: %d: number of students in the class. */
					'nStudents'         => __( '%d students', 'tbt-students' ),
					'noStudentsYet'     => __( 'No students yet', 'tbt-students' ),
					'searchClasses'     => __( 'Search by class or student', 'tbt-students' ),
					'noClassMatch'      => __( 'No classes match.', 'tbt-students' ),
					'noClasses'         => __( 'No classes yet. Create one in Notes.', 'tbt-students' ),
					'openNotes'         => __( 'Open Notes', 'tbt-students' ),
				),
			)
		);
	}

	/**
	 * The shortcode.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render( $atts = array() ) {
		if ( ! TBT_Students_Capabilities::user_can_manage() ) {
			// A short notice, and no assets: there is nothing here for a
			// student, and a blank space where a tool should be reads as a
			// broken page rather than as one that is not for them.
			return '<p class="tbtstu-locked">' . esc_html__( 'This page is for teachers.', 'tbt-students' ) . '</p>';
		}

		/*
		 * The Tool Hero is now supplied by the global Divi header row on the
		 * page. hero="no" suppresses the built-in one so the two do not stack.
		 * The default stays "yes" so a page that has not been migrated is
		 * never left without a header.
		 */
		$atts = shortcode_atts(
			array( 'hero' => 'yes' ),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);

		$show_hero = 'yes' === strtolower( trim( (string) $atts['hero'] ) );

		/**
		 * Filter whether the built-in Tool Hero is rendered.
		 *
		 * @param bool $show_hero Whether to render the hero.
		 */
		$show_hero = (bool) apply_filters( 'tbtstu_show_hero', $show_hero );

		$students = TBT_Students_DB::for_teacher( get_current_user_id() );
		$total    = count( $students );

		// The Classes tab exists only with a Notes that can list classes. With
		// Notes inactive the page is 0.4.2's, apart from its name: no tabs, no
		// sections, nothing to switch between.
		$tabs    = self::class_profiles_available();
		$classes = $tabs ? self::classes_for_current_teacher() : array();

		ob_start();
		?>
		<div class="tbtstu" id="tbtstu-app">
		<div class="tbtstu-page">
		<div class="tbtstu-wrap">

			<?php if ( $show_hero ) : ?>
			<?php
			/*
			 * The Tool Hero, replicated from TBT Swipe so the two tools read
			 * as one product — same gradient, same three text elements, same
			 * logo. The class names are this plugin's own: the markup is
			 * shared, the CSS namespace deliberately is not.
			 */
			?>
			<header class="tbtstu-hero">
				<div class="tbtstu-hero-content">
					<p class="tbtstu-hero-eyebrow"><?php esc_html_e( 'The Blue Tree Teacher Tools', 'tbt-students' ); ?></p>
					<h1 class="tbtstu-hero-title"><?php esc_html_e( 'Students and Classes', 'tbt-students' ); ?></h1>
					<p class="tbtstu-hero-sub">
						<span><?php esc_html_e( 'Your students, your classes and their levels.', 'tbt-students' ); ?></span>
					</p>
				</div>
				<img class="tbtstu-hero-logo"
					src="https://thebluetree.pl/wp-content/uploads/2020/12/TBT-white-logo.png"
					alt="<?php esc_attr_e( 'The Blue Tree', 'tbt-students' ); ?>"
					loading="lazy" decoding="async">
			</header>
			<?php endif; ?>

			<div class="tbtstu-notice tbtstu-notice--error" data-role="error" hidden></div>

			<?php if ( $tabs ) : ?>
			<?php
			/*
			 * Students | Classes. The look is TBT Test Maker's Learner/Teacher
			 * switch, copied into this plugin's own namespace; the behaviour is
			 * a WAI-ARIA tablist — ← / → move between the two, and the URL hash
			 * (#students / #classes) remembers which is open. Students opens by
			 * default, and both panels are on the page from the first paint.
			 */
			?>
			<div class="tbtstu-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Students or classes', 'tbt-students' ); ?>" data-role="tabs">
				<button type="button" class="tbtstu-tab" role="tab" id="tbtstu-tab-students" data-tab="students"
					aria-controls="tbtstu-view-students" aria-selected="true" tabindex="0">
					<?php esc_html_e( 'Students', 'tbt-students' ); ?>
					<span class="tbtstu-tab-count" data-role="count-students"><?php echo esc_html( (string) $total ); ?></span>
				</button>
				<button type="button" class="tbtstu-tab" role="tab" id="tbtstu-tab-classes" data-tab="classes"
					aria-controls="tbtstu-view-classes" aria-selected="false" tabindex="-1">
					<?php esc_html_e( 'Classes', 'tbt-students' ); ?>
					<span class="tbtstu-tab-count" data-role="count-classes"><?php echo esc_html( (string) count( $classes ) ); ?></span>
				</button>
			</div>

			<section class="tbtstu-view" id="tbtstu-view-students" role="tabpanel" aria-labelledby="tbtstu-tab-students" data-view="students">
			<?php endif; ?>

			<?php
			/*
			 * The library toolbar — the shared TBT pattern. One row: the title,
			 * the search box, the Sort dropdown, and the one button on this page
			 * that creates something.
			 *
			 * Search is `type="text"` rather than `type="search"` on purpose:
			 * every engine draws the search input's clear affordance differently
			 * and none of them can be styled to match the rest of this page, so
			 * the toolbar supplies its own ×.
			 *
			 * Searching and sorting are both entirely client-side over rows
			 * already on the page — there is no request behind either, and no
			 * state to keep on the server. The sort is not remembered between
			 * visits: every page load opens on Sort by name.
			 *
			 * Sorting GROUPS the list; it never hides anyone. That is why the
			 * dropdown has no selected state — blue on this page means something
			 * is hidden, and only the search box can do that.
			 */
			$has_classes = self::classes_available();
			$is_empty    = 0 === $total;
			?>
			<div class="tbtstu-libbar<?php echo $is_empty ? ' is-empty' : ''; ?>" data-role="libbar">
				<div class="tbtstu-libbar__title">
					<span class="tbtstu-section-title"><?php esc_html_e( 'Your students', 'tbt-students' ); ?></span>
					<?php
					/* The line joins the title to the next item; in an empty list it runs to the button. */
					?>
					<span class="tbtstu-libbar__line" aria-hidden="true"></span>
				</div>

				<div class="tbtstu-libbar__filter" role="search" data-role="libbar-filter"<?php echo $is_empty ? ' hidden' : ''; ?>>
					<div class="tbtstu-libbar__search">
						<label class="tbtstu-sr" for="tbtstu-filter"><?php esc_html_e( 'Search your students', 'tbt-students' ); ?></label>
						<svg class="tbtstu-libbar__icon" width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">
							<circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="2.2"/>
							<path d="m20 20-3.6-3.6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/>
						</svg>
						<input type="text" id="tbtstu-filter" class="tbtstu-input tbtstu-libbar__input" data-role="filter"
							autocomplete="off" spellcheck="false"
							placeholder="<?php echo esc_attr( $has_classes ? __( 'Search by name, email or class', 'tbt-students' ) : __( 'Search by name or email', 'tbt-students' ) ); ?>">
						<button type="button" class="tbtstu-libbar__clear" data-role="filter-clear"
							aria-label="<?php esc_attr_e( 'Clear search', 'tbt-students' ); ?>" hidden>&times;</button>
					</div>

					<span class="tbtstu-libbar__line" aria-hidden="true"></span>

					<label class="tbtstu-sr" for="tbtstu-sort"><?php esc_html_e( 'Sort students', 'tbt-students' ); ?></label>
					<select id="tbtstu-sort" class="tbtstu-libbar__select" data-role="sort">
						<option value="name"><?php esc_html_e( 'Sort by name', 'tbt-students' ); ?></option>
						<option value="level"><?php esc_html_e( 'Sort by level', 'tbt-students' ); ?></option>
						<?php if ( $has_classes ) : ?>
							<option value="class"><?php esc_html_e( 'Sort by class', 'tbt-students' ); ?></option>
						<?php endif; ?>
					</select>
				</div>

				<span class="tbtstu-libbar__line tbtstu-libbar__line--end" aria-hidden="true"></span>

				<?php
				/*
				 * The CTA carries its label as plain text: JS repaints it on
				 * open and close, where it becomes the outline pill and reads
				 * "Close" — see paintAddToggle() in frontend.js, which builds
				 * the same two states.
				 */
				?>
				<button type="button" class="tbtstu-btn tbtstu-btn--primary tbtstu-libbar__cta" data-role="add-toggle"
					aria-expanded="false" aria-controls="tbtstu-add">
					<?php esc_html_e( 'Add a student', 'tbt-students' ); ?>
				</button>
			</div>

			<?php
			/*
			 * The summary appears only while the teacher is searching: a count
			 * that is always on the page is a count nobody reads, and "24 of 24"
			 * says nothing. Clear filters empties the search box and leaves the
			 * sort exactly as it was — the two are not one control.
			 */
			?>
			<p class="tbtstu-libbar__summary" data-role="summary" aria-live="polite" hidden>
				<span data-role="summary-text"></span>
				<button type="button" class="tbtstu-libbar__link" data-role="filter-reset"><?php esc_html_e( 'Clear filters', 'tbt-students' ); ?></button>
			</p>

			<div class="tbtstu-add" id="tbtstu-add" hidden>
				<label class="tbtstu-label" for="tbtstu-search"><?php esc_html_e( 'Add a student', 'tbt-students' ); ?></label>
				<input type="text" id="tbtstu-search" class="tbtstu-input" data-role="search"
					autocomplete="off" spellcheck="false" role="combobox" aria-expanded="false"
					aria-controls="tbtstu-results" aria-autocomplete="list"
					placeholder="<?php esc_attr_e( 'Search by username, name or email…', 'tbt-students' ); ?>">
				<p class="tbtstu-help"><?php esc_html_e( 'Type to find a student to add.', 'tbt-students' ); ?></p>
				<ul class="tbtstu-results" id="tbtstu-results" data-role="results" role="listbox" hidden></ul>
			</div>

			<?php
			/*
			 * Flat and alphabetical. The rows arrive from for_teacher() already
			 * in Polish alphabetical order — Ł after L, not folded into it — and
			 * PHP decides the first paint: applyView() in frontend.js leaves this
			 * order alone while the sort is "by name" and nothing has regrouped
			 * the list. The browser's Polish collator orders rows only after a
			 * sort change or an insert, which is what insertStudent() has always
			 * done.
			 */
			?>
			<div class="tbtstu-list" data-role="list">
				<?php foreach ( $students as $row ) : ?>
					<?php self::render_student( $row ); ?>
				<?php endforeach; ?>
			</div>

			<?php
			/*
			 * One element, two states. "No students yet" is the teacher having
			 * added nobody; "No students match" is a filter hiding everyone. JS
			 * sets the wording, because only JS knows which of the two it is.
			 */
			?>
			<div class="tbtstu-empty" data-role="empty"<?php echo empty( $students ) ? '' : ' hidden'; ?>>
				<?php esc_html_e( 'No students yet. Add your first one.', 'tbt-students' ); ?>
			</div>

			<?php if ( $tabs ) : ?>
			</section>

			<section class="tbtstu-view" id="tbtstu-view-classes" role="tabpanel" aria-labelledby="tbtstu-tab-classes" data-view="classes" hidden>
				<?php self::render_classes_view( $classes, $students ); ?>
			</section>
			<?php endif; ?>

		</div>
		</div>
		</div>
		<?php
		$html = ob_get_clean();

		// A cached page can render the shortcode without wp_enqueue_scripts
		// having matched it, so make sure the assets are queued either way.
		self::enqueue();

		return $html;
	}

	/**
	 * Is TBT Notes present and able to name a student's class?
	 *
	 * Optional and read-only: Students never writes to Notes and never reads its
	 * tables directly. With Notes inactive, the class sort and the class search
	 * simply are not offered.
	 *
	 * @return bool
	 */
	public static function classes_available() {
		return class_exists( 'TBT_Notes_DB' ) && method_exists( 'TBT_Notes_DB', 'get_class_for_student' );
	}

	/**
	 * The title of the student's Notes HOME class, or '' for none.
	 *
	 * Since Notes 1.27.0 a student can be in several classes;
	 * get_class_for_student() answers with her home class (her earliest).
	 *
	 * @param int $user_id Student user ID.
	 * @return string
	 */
	public static function class_title( $user_id ) {
		if ( ! self::classes_available() ) {
			return '';
		}
		$class = TBT_Notes_DB::get_class_for_student( (int) $user_id );
		return ( is_array( $class ) && isset( $class['title'] ) ) ? (string) $class['title'] : '';
	}

	/**
	 * The titles of every Notes class a student belongs to, home class first.
	 *
	 * Uses get_classes_for_student() (Notes 1.27.0+) when it exists, and the
	 * one class otherwise. Empty with Notes inactive or for a student in no
	 * class.
	 *
	 * @param int $user_id Student user ID.
	 * @return string[]
	 */
	public static function class_titles( $user_id ) {
		if ( ! self::classes_available() ) {
			return array();
		}
		if ( ! method_exists( 'TBT_Notes_DB', 'get_classes_for_student' ) ) {
			$title = self::class_title( $user_id );
			return '' === $title ? array() : array( $title );
		}
		$titles = array();
		foreach ( (array) TBT_Notes_DB::get_classes_for_student( (int) $user_id ) as $class ) {
			if ( is_array( $class ) && isset( $class['title'] ) && '' !== (string) $class['title'] ) {
				$titles[] = (string) $class['title'];
			}
		}
		return $titles;
	}

	/* ------------------------------------------------------------------ *
	 * Classes (0.5.0) — the read-only Notes bridge, widened
	 * ------------------------------------------------------------------ */

	/**
	 * Can Notes list classes and their members for the Classes tab?
	 *
	 * The same optional, read-only bridge as classes_available(), checked
	 * method by method so an older Notes simply gets no Classes tab.
	 *
	 * @return bool
	 */
	public static function class_profiles_available() {
		return self::classes_available()
			&& method_exists( 'TBT_Notes_DB', 'get_class' )
			&& method_exists( 'TBT_Notes_DB', 'get_student_ids_for_class' )
			&& method_exists( 'TBT_Notes_DB', 'get_classes_for_teacher' )
			&& method_exists( 'TBT_Notes_DB', 'get_all_classes' );
	}

	/**
	 * The classes this teacher sees in Notes' own class list, A–Z by title.
	 *
	 * Notes' rule, asked of Notes: TBT_Notes_Roster::classes_for_user() is the
	 * function behind the Notes class list (an administrator sees every class,
	 * a teacher only her own). Without it, the same rule is applied here
	 * against the same two Notes reads. Fails open to no classes.
	 *
	 * @return array[] Each: id, title, teacher_id, student_ids.
	 */
	public static function classes_for_current_teacher() {
		if ( ! self::class_profiles_available() ) {
			return array();
		}

		$user_id = get_current_user_id();

		try {
			if ( class_exists( 'TBT_Notes_Roster' ) && method_exists( 'TBT_Notes_Roster', 'classes_for_user' ) ) {
				$rows = TBT_Notes_Roster::classes_for_user( $user_id );
			} elseif ( class_exists( 'TBT_Notes_Capabilities' ) && method_exists( 'TBT_Notes_Capabilities', 'user_can_manage_all' )
				&& TBT_Notes_Capabilities::user_can_manage_all( $user_id ) ) {
				$rows = TBT_Notes_DB::get_all_classes();
			} else {
				$rows = TBT_Notes_DB::get_classes_for_teacher( $user_id );
			}

			$classes = array();
			foreach ( (array) $rows as $row ) {
				if ( ! is_array( $row ) || empty( $row['id'] ) ) {
					continue;
				}
				$classes[] = array(
					'id'          => (int) $row['id'],
					'title'       => isset( $row['title'] ) ? (string) $row['title'] : '',
					'teacher_id'  => isset( $row['teacher_id'] ) ? (int) $row['teacher_id'] : 0,
					'student_ids' => array_map( 'intval', (array) TBT_Notes_DB::get_student_ids_for_class( (int) $row['id'] ) ),
				);
			}
		} catch ( \Throwable $e ) {
			return array();
		}

		usort(
			$classes,
			function ( $a, $b ) {
				return TBT_Students_DB::compare_names( $a['title'], $b['title'] );
			}
		);

		return $classes;
	}

	/**
	 * May the current user write this class's profile?
	 *
	 * Notes' manage rule, asked of Notes. With a Notes too old to answer, the
	 * same rule by hand: an administrator, or the class's own teacher.
	 *
	 * @param int $class_id Notes class ID.
	 * @return bool
	 */
	public static function user_can_edit_class( $class_id ) {
		$class_id = (int) $class_id;
		if ( $class_id <= 0 || ! self::class_profiles_available() ) {
			return false;
		}

		$user_id = get_current_user_id();

		try {
			$class = TBT_Notes_DB::get_class( $class_id );
			if ( ! is_array( $class ) ) {
				return false;
			}
			if ( class_exists( 'TBT_Notes_Rest' ) && method_exists( 'TBT_Notes_Rest', 'user_can_manage_class' ) ) {
				return (bool) TBT_Notes_Rest::user_can_manage_class( $class, $user_id );
			}
			if ( current_user_can( 'manage_options' ) ) {
				return true;
			}
			return isset( $class['teacher_id'] ) && (int) $class['teacher_id'] === $user_id;
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * The ids of the classes a student is the only member of.
	 *
	 * After her profile is saved on the Students tab, these are the class
	 * cards whose "AI examples use" line may have changed.
	 *
	 * @param int $user_id Student user ID.
	 * @return int[]
	 */
	public static function solo_class_ids_for_student( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 || ! self::class_profiles_available() ) {
			return array();
		}

		try {
			if ( method_exists( 'TBT_Notes_DB', 'get_classes_for_student' ) ) {
				$classes = (array) TBT_Notes_DB::get_classes_for_student( $user_id );
			} else {
				$home    = TBT_Notes_DB::get_class_for_student( $user_id );
				$classes = is_array( $home ) ? array( $home ) : array();
			}

			$ids = array();
			foreach ( $classes as $class ) {
				if ( ! is_array( $class ) || empty( $class['id'] ) ) {
					continue;
				}
				$members = array_map( 'intval', (array) TBT_Notes_DB::get_student_ids_for_class( (int) $class['id'] ) );
				if ( array( $user_id ) === $members ) {
					$ids[] = (int) $class['id'];
				}
			}
			return $ids;
		} catch ( \Throwable $e ) {
			return array();
		}
	}

	/**
	 * Which profile AI examples for a class use. The consumers' rule, written
	 * down once more here so the card can say it:
	 *
	 * 1. the class profile, when one is written;
	 * 2. otherwise, in a class with exactly one student, her own profile;
	 * 3. otherwise none — the examples use general contexts.
	 *
	 * Transcribed in usesOf() in frontend.js.
	 *
	 * @param string $class_profile The class's own profile.
	 * @param int    $member_count  Students in the class.
	 * @param string $solo_profile  The one student's profile, '' otherwise.
	 * @return string 'class', 'student' or 'none'.
	 */
	public static function uses_for( $class_profile, $member_count, $solo_profile ) {
		if ( '' !== trim( (string) $class_profile ) ) {
			return 'class';
		}
		if ( 1 === (int) $member_count && '' !== trim( (string) $solo_profile ) ) {
			return 'student';
		}
		return 'none';
	}

	/**
	 * The band spread of some levels: 'A2–B1', 'B1' when every band agrees,
	 * '' when none is set. Bands only — B1.5 counts as B1.
	 *
	 * @param string[] $levels Canonical levels; '' entries are skipped.
	 * @return string
	 */
	public static function band_spread( array $levels ) {
		$order   = TBT_Students_DB::bands();
		$indices = array();
		foreach ( $levels as $level ) {
			$band = TBT_Students_DB::band_of( (string) $level );
			if ( '' === $band ) {
				continue;
			}
			$index = array_search( $band, $order, true );
			if ( false !== $index ) {
				$indices[] = (int) $index;
			}
		}
		if ( ! $indices ) {
			return '';
		}
		$low  = $order[ min( $indices ) ];
		$high = $order[ max( $indices ) ];
		return $low === $high ? $low : $low . '–' . $high;
	}

	/**
	 * Everything a class card and its profile panel need.
	 *
	 * Only students on this teacher's own Students list contribute a level;
	 * anyone else counts as a member with no level. The one-to-one student's
	 * profile, though, is read through the public API whoever teaches her:
	 * that is what Swipe and Notes will use, and the card says what they do.
	 *
	 * @param array $class   One entry from classes_for_current_teacher().
	 * @param array $my_rows user_id => row from for_teacher().
	 * @return array
	 */
	public static function class_payload( array $class, array $my_rows ) {
		$members = array();
		$levels  = array();
		foreach ( (array) $class['student_ids'] as $student_id ) {
			$student_id = (int) $student_id;
			$user       = get_userdata( $student_id );
			if ( ! $user ) {
				continue;
			}
			$name  = $user->display_name ? (string) $user->display_name : (string) $user->user_login;
			$first = trim( (string) get_user_meta( $student_id, 'first_name', true ) );
			if ( '' === $first ) {
				$parts = preg_split( '/\s+/u', trim( $name ) );
				$first = $parts ? (string) $parts[0] : $name;
			}
			$members[] = array(
				'id'         => $student_id,
				'name'       => $name,
				'first_name' => $first,
			);
			if ( isset( $my_rows[ $student_id ] ) ) {
				$levels[] = TBT_Students_DB::levels_from_row( $my_rows[ $student_id ] )['level'];
			}
		}

		$profile      = TBT_Students::get_class_profile( (int) $class['id'] );
		$solo         = 1 === count( $members ) ? $members[0] : null;
		$solo_profile = $solo ? trim( TBT_Students::get_profile( $solo['id'] ) ) : '';

		return array(
			'id'              => (int) $class['id'],
			'title'           => (string) $class['title'],
			'profile'         => $profile,
			'members'         => $members,
			'band_spread'     => self::band_spread( $levels ),
			'solo_student_id' => $solo ? (int) $solo['id'] : 0,
			'solo_name'       => $solo ? $solo['first_name'] : '',
			'solo_profile'    => $solo_profile,
			'uses'            => self::uses_for( $profile, count( $members ), $solo_profile ),
		);
	}

	/**
	 * The page carrying [tbt_notes_page], or 0.
	 *
	 * Notes does not record where its page is, so it is looked up: one query
	 * for a published page whose content holds the shortcode, confirmed with
	 * has_shortcode(), cached for a day — "none found" included — and
	 * forgotten whenever a page is saved.
	 *
	 * @return int
	 */
	public static function notes_page_id() {
		$cached = get_transient( 'tbtstu_notes_page_id' );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		global $wpdb;
		$like = '%' . $wpdb->esc_like( '[tbt_notes_page' ) . '%';
		$ids  = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts}
				 WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s
				 ORDER BY menu_order ASC, ID ASC LIMIT 5",
				$like
			)
		);

		$found = 0;
		foreach ( (array) $ids as $id ) {
			$post = get_post( (int) $id );
			// has_shortcode() only knows a registered shortcode; with Notes
			// active it is. Otherwise the LIKE match is taken as it stands.
			if ( $post && ( ! shortcode_exists( 'tbt_notes_page' ) || has_shortcode( (string) $post->post_content, 'tbt_notes_page' ) ) ) {
				$found = (int) $post->ID;
				break;
			}
		}

		set_transient( 'tbtstu_notes_page_id', $found, DAY_IN_SECONDS );
		return $found;
	}

	/**
	 * The Notes page's URL, or '' when there is none to link to.
	 *
	 * @return string
	 */
	public static function notes_page_url() {
		$id = self::notes_page_id();
		if ( $id <= 0 || 'publish' !== get_post_status( $id ) ) {
			return '';
		}
		$url = get_permalink( $id );
		return $url ? (string) $url : '';
	}

	/**
	 * Drop the cached Notes page lookup.
	 */
	public static function forget_notes_page() {
		delete_transient( 'tbtstu_notes_page_id' );
	}

	/**
	 * The Classes tab: its toolbar, its cards and its empty state.
	 *
	 * @param array    $classes  From classes_for_current_teacher().
	 * @param object[] $students This teacher's rows, from for_teacher().
	 */
	private static function render_classes_view( array $classes, array $students ) {
		$my_rows = array();
		foreach ( $students as $row ) {
			$my_rows[ (int) $row->user_id ] = $row;
		}
		$notes_url = self::notes_page_url();
		$is_empty  = ! $classes;
		?>
		<?php
		/*
		 * The Students toolbar, minus its dropdown: classes have nothing to
		 * group by. The CTA leaves for Notes, where classes are made — and
		 * without a Notes page to go to there is no CTA, and the bar's line
		 * runs on to the end.
		 */
		?>
		<div class="tbtstu-libbar tbtstu-libbar--classes<?php echo $is_empty ? ' is-empty' : ''; ?>" data-role="class-libbar">
			<div class="tbtstu-libbar__title">
				<span class="tbtstu-section-title"><?php esc_html_e( 'Your classes', 'tbt-students' ); ?></span>
				<span class="tbtstu-libbar__line" aria-hidden="true"></span>
			</div>

			<div class="tbtstu-libbar__filter" role="search" data-role="class-libbar-filter"<?php echo $is_empty ? ' hidden' : ''; ?>>
				<div class="tbtstu-libbar__search">
					<label class="tbtstu-sr" for="tbtstu-class-filter"><?php esc_html_e( 'Search your classes', 'tbt-students' ); ?></label>
					<svg class="tbtstu-libbar__icon" width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">
						<circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="2.2"/>
						<path d="m20 20-3.6-3.6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/>
					</svg>
					<input type="text" id="tbtstu-class-filter" class="tbtstu-input tbtstu-libbar__input" data-role="class-filter"
						autocomplete="off" spellcheck="false"
						placeholder="<?php esc_attr_e( 'Search by class or student', 'tbt-students' ); ?>">
					<button type="button" class="tbtstu-libbar__clear" data-role="class-filter-clear"
						aria-label="<?php esc_attr_e( 'Clear search', 'tbt-students' ); ?>" hidden>&times;</button>
				</div>
			</div>

			<span class="tbtstu-libbar__line tbtstu-libbar__line--end" aria-hidden="true"></span>

			<?php if ( $notes_url ) : ?>
				<a class="tbtstu-btn tbtstu-btn--primary tbtstu-libbar__cta" href="<?php echo esc_url( $notes_url ); ?>">
					<?php esc_html_e( 'Open Notes', 'tbt-students' ); ?>
				</a>
			<?php endif; ?>
		</div>

		<div class="tbtstu-list" data-role="class-list">
			<?php foreach ( $classes as $class ) : ?>
				<?php self::render_class( self::class_payload( $class, $my_rows ) ); ?>
			<?php endforeach; ?>
		</div>

		<div class="tbtstu-empty" data-role="class-empty"<?php echo $is_empty ? '' : ' hidden'; ?>>
			<?php esc_html_e( 'No classes yet. Create one in Notes.', 'tbt-students' ); ?>
		</div>
		<?php
	}

	/**
	 * The muted members line: who is in the class.
	 *
	 * @param array $members From class_payload().
	 * @return string Plain text, unescaped.
	 */
	public static function members_line( array $members ) {
		$count = count( $members );
		if ( 0 === $count ) {
			return __( 'No students yet', 'tbt-students' );
		}
		if ( 1 === $count ) {
			/* translators: %s: the one student's full name. */
			return sprintf( __( 'One-to-one · %s', 'tbt-students' ), $members[0]['name'] );
		}
		$shown = array_slice( wp_list_pluck( $members, 'first_name' ), 0, 6 );
		$names = implode( ', ', $shown );
		if ( $count > 6 ) {
			$names .= ' +' . ( $count - 6 );
		}
		/* translators: 1: number of students, 2: their first names. */
		return sprintf( _n( '%1$d student · %2$s', '%1$d students · %2$s', $count, 'tbt-students' ), $count, $names );
	}

	/**
	 * What the "AI examples use:" line names.
	 *
	 * @param string $uses      'class', 'student' or 'none'.
	 * @param string $solo_name The one student's first name.
	 * @return string Plain text, unescaped.
	 */
	public static function uses_text( $uses, $solo_name ) {
		if ( 'class' === $uses ) {
			return __( 'class profile', 'tbt-students' );
		}
		if ( 'student' === $uses ) {
			/* translators: %s: the one student's first name. */
			return sprintf( __( '%s\'s profile', 'tbt-students' ), $solo_name );
		}
		return __( 'general contexts', 'tbt-students' );
	}

	/**
	 * One class card. The student row's card and colours, rotating on the
	 * class id rather than a user id; the panel's data rides on the card.
	 *
	 * @param array $class From class_payload().
	 */
	private static function render_class( array $class ) {
		$has_profile = '' !== $class['profile'];
		$spread      = $class['band_spread'];
		$profile_id  = 'tbtstu-class-profile-' . $class['id'];
		?>
		<div class="tbtstu-student tbtstu-class <?php echo esc_attr( self::colour_class( $class['id'] ) ); ?>"
			data-class-id="<?php echo esc_attr( (string) $class['id'] ); ?>"
			data-members="<?php echo esc_attr( implode( ' · ', wp_list_pluck( $class['members'], 'name' ) ) ); ?>"
			data-profile="<?php echo esc_attr( $class['profile'] ); ?>"
			data-member-count="<?php echo esc_attr( (string) count( $class['members'] ) ); ?>"
			data-solo-student-id="<?php echo esc_attr( (string) $class['solo_student_id'] ); ?>"
			data-solo-name="<?php echo esc_attr( $class['solo_name'] ); ?>"
			data-solo-profile="<?php echo esc_attr( $class['solo_profile'] ); ?>"
			data-uses="<?php echo esc_attr( $class['uses'] ); ?>">
			<div class="tbtstu-student-main">
				<div class="tbtstu-student-body">
					<div class="tbtstu-student-name"><?php echo esc_html( $class['title'] ); ?></div>
					<span class="tbtstu-chip<?php echo '' === $spread ? ' tbtstu-chip--none' : ''; ?>">
						<?php echo esc_html( '' === $spread ? __( 'No level set', 'tbt-students' ) : $spread ); ?>
					</span>
					<p class="tbtstu-class-meta"><?php echo esc_html( self::members_line( $class['members'] ) ); ?></p>
					<p class="tbtstu-class-uses" data-role="uses" data-src="<?php echo esc_attr( $class['uses'] ); ?>">
						<?php esc_html_e( 'AI examples use:', 'tbt-students' ); ?>
						<b data-role="uses-text"><?php echo esc_html( self::uses_text( $class['uses'], $class['solo_name'] ) ); ?></b>
					</p>
				</div>
				<div class="tbtstu-student-actions">
					<button type="button" class="tbtstu-btn" data-role="profile"
						aria-expanded="false" aria-controls="<?php echo esc_attr( $profile_id ); ?>">
						<?php esc_html_e( 'Profile', 'tbt-students' ); ?>
						<span class="tbtstu-dot" data-role="profile-dot"<?php echo $has_profile ? '' : ' hidden'; ?>>
							<span class="tbtstu-sr"><?php esc_html_e( 'This class has a profile', 'tbt-students' ); ?></span>
						</span>
					</button>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * The card's colour class.
	 *
	 * Three domain colours rotating on `user_id % 3`, never on the student's
	 * position in the list: a positional rotation re-colours every card below a
	 * newly added student, so a teacher who adds one person would watch their
	 * whole list change colour. Keyed on the id, a student's colour is theirs
	 * permanently — through adds, removes, filtering and reloads.
	 *
	 * The colours themselves live in frontend.css. Nothing here knows a hex
	 * value, and no gradient is ever written inline.
	 *
	 * Transcribed in colourClass() in frontend.js, which colours the row JS
	 * builds after an add.
	 *
	 * Since 0.5.0 a class card takes the same rotation on its Notes class id —
	 * the same rule for the same reason: a class's colour is its own.
	 *
	 * @param int $user_id Student user ID (or, for a class card, class ID).
	 * @return string
	 */
	public static function colour_class( $user_id ) {
		return 'tbtstu-student--c' . ( ( (int) $user_id % 3 ) + 1 );
	}

	/**
	 * The `data-` attribute a skill's level is carried in.
	 *
	 * Underscores become dashes, so `spoken_interaction` reads as
	 * `data-skill-spoken-interaction`. One transform, mirrored in the script.
	 *
	 * @param string $key Skill key.
	 * @return string
	 */
	public static function skill_attribute( $key ) {
		return 'data-skill-' . str_replace( '_', '-', (string) $key );
	}

	/**
	 * One student row: the name, the chip, the three buttons — and no panels.
	 *
	 * Everything a panel needs to build itself rides on the row instead. That
	 * is five short strings and a flag per student, against a slider, a tick
	 * legend, a textarea and two panels per student that most rows never open.
	 *
	 * @param object $row Student row from for_teacher().
	 */
	private static function render_student( $row ) {
		$levels    = TBT_Students_DB::levels_from_row( $row );
		$level     = $levels['level'];
		$has_level = '' !== $level;
		$panel_id  = 'tbtstu-panel-' . (int) $row->user_id;

		$profile     = ( ! isset( $row->profile ) || null === $row->profile ) ? '' : (string) $row->profile;
		$has_profile = '' !== $profile;
		$profile_id  = 'tbtstu-profile-' . (int) $row->user_id;

		// The search matches on the email and the Notes classes as well as the
		// name; the list itself shows neither. data-class carries every class
		// (so a search for either finds her), data-class-home only the first,
		// which is the one the class sort groups her under.
		$email   = isset( $row->email ) ? (string) $row->email : '';
		$classes = self::class_titles( $row->user_id );
		?>
		<div class="tbtstu-student <?php echo esc_attr( self::colour_class( $row->user_id ) ); ?>"
			data-student-id="<?php echo esc_attr( (int) $row->user_id ); ?>"
			data-email="<?php echo esc_attr( $email ); ?>"
			data-class="<?php echo esc_attr( implode( ' · ', $classes ) ); ?>"
			data-class-home="<?php echo esc_attr( $classes ? $classes[0] : '' ); ?>"
			data-level="<?php echo esc_attr( $level ); ?>"
			data-level-manual="<?php echo esc_attr( $levels['level_manual'] ? '1' : '0' ); ?>"
			<?php foreach ( $levels['skills'] as $key => $value ) : ?>
			<?php echo esc_attr( self::skill_attribute( $key ) ); ?>="<?php echo esc_attr( $value ); ?>"
			<?php endforeach; ?>
			data-profile="<?php echo esc_attr( $profile ); ?>">
			<div class="tbtstu-student-main">
				<div class="tbtstu-student-body">
					<div class="tbtstu-student-name"><?php echo esc_html( $row->display_name ); ?></div>
					<span class="tbtstu-chip<?php echo $has_level ? '' : ' tbtstu-chip--none'; ?>" data-role="chip">
						<?php echo esc_html( $has_level ? $level : __( 'No level set', 'tbt-students' ) ); ?>
					</span>
				</div>
				<div class="tbtstu-student-actions">
					<button type="button" class="tbtstu-btn" data-role="level"
						aria-expanded="false" aria-controls="<?php echo esc_attr( $panel_id ); ?>">
						<?php esc_html_e( 'Levels', 'tbt-students' ); ?>
					</button>
					<?php
					/*
					 * The dot says a profile has been written, so a teacher can
					 * see at a glance which students have one without opening
					 * every panel. The level uses a chip for this because a
					 * level is four characters and can simply be shown; a
					 * profile is up to 300, so the button gets a marker rather
					 * than the text. The dot carries a hidden label — a bare
					 * coloured circle says nothing to a screen reader.
					 */
					?>
					<button type="button" class="tbtstu-btn" data-role="profile"
						aria-expanded="false" aria-controls="<?php echo esc_attr( $profile_id ); ?>">
						<?php esc_html_e( 'Profile', 'tbt-students' ); ?>
						<span class="tbtstu-dot" data-role="profile-dot"<?php echo $has_profile ? '' : ' hidden'; ?>>
							<span class="tbtstu-sr"><?php esc_html_e( 'This student has a profile', 'tbt-students' ); ?></span>
						</span>
					</button>
					<?php
					/*
					 * The danger pill: a pale red surface rather than a solid
					 * fill, so it is findable without inviting a click. Its
					 * confirm step is what actually protects the row, and that
					 * is unchanged and stays mandatory — see removeStudent()
					 * in frontend.js.
					 */
					?>
					<button type="button" class="tbtstu-btn tbtstu-btn--danger" data-role="remove">
						<?php esc_html_e( 'Remove', 'tbt-students' ); ?>
					</button>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * The client-side shape of one student, for the row JS builds after an add.
	 *
	 * Every field the rendered row carries, so the two builders produce the
	 * same row — see buildRow() in frontend.js.
	 *
	 * @param int $user_id Student user ID.
	 * @return array
	 */
	public static function student_payload( $user_id ) {
		$user    = get_userdata( (int) $user_id );
		$levels  = TBT_Students_DB::get_levels( $user_id );
		$classes = self::class_titles( $user_id );

		return array(
			'user_id'      => (int) $user_id,
			'display_name' => $user ? $user->display_name : '',
			// The search matches on the email and the Notes classes as well as
			// the name, so the row has to carry both — the list shows neither.
			// class is every class, for the search; class_home the first, for
			// the class sort.
			'email'        => $user ? $user->user_email : '',
			'class'        => implode( ' · ', $classes ),
			'class_home'   => $classes ? $classes[0] : '',
			'level'        => $levels['level'],
			'level_manual' => $levels['level_manual'],
			'skills'       => $levels['skills'],
			'profile'      => TBT_Students_DB::get_profile( $user_id ),
		);
	}
}
