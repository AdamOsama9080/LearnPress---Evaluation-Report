<?php

/**
 * Main add-on class.
 *
 * @package learnpress-evaluation-report
 */

defined( 'ABSPATH' ) || exit;

class LP_Addon_Evaluation_Report extends LP_Addon {
	/**
	 * Add-on version.
	 *
	 * @var string
	 */
	public $version = LP_ADDON_EVAL_REPORT_VER;

	/**
	 * LearnPress required version.
	 *
	 * @var string
	 */
	public $require_version = LP_ADDON_EVAL_REPORT_REQUIRE_VER;

	/**
	 * Plugin file.
	 *
	 * @var string
	 */
	public $plugin_file = LP_ADDON_EVAL_REPORT_PLUGIN_FILE;

	/**
	 * Slug.
	 */
	const SLUG = 'lp-evaluation-report';

	/**
	 * Nonce action.
	 */
	const NONCE_ACTION = 'lp_eval_report_export';

	/**
	 * Nonce field name.
	 */
	const NONCE_NAME = 'lp_eval_report_nonce';

	public function __construct() {
		parent::__construct();

		add_action( 'admin_menu', array( $this, 'register_menu' ), 99 );
		add_action( 'admin_post_lp_eval_report_export', array( $this, 'handle_export' ) );
		add_action( 'admin_post_lp_eval_report_export_quiz_questions', array( $this, 'handle_export_quiz_questions' ) );
		add_action( 'admin_post_lp_eval_report_import_quiz_questions', array( $this, 'handle_import_quiz_questions' ) );
		add_action( 'admin_post_lp_eval_report_template_quiz_questions', array( $this, 'handle_download_quiz_template' ) );
	}

	/**
	 * Not used.
	 */
	protected function _includes() {
		// No extra files.
	}

	/**
	 * Capability check.
	 *
	 * Gradebook add-on uses teachers/admin. We reuse the same permission filter if available.
	 */
	protected function current_user_can_access() {
		$permission = false;

		// Admins.
		$admin_role = defined( 'ADMIN_ROLE' ) ? ADMIN_ROLE : 'administrator';
		if ( current_user_can( 'manage_options' ) || current_user_can( $admin_role ) ) {
			$permission = true;
		}

		// LP Instructor/Teacher.
		$teacher_role = defined( 'LP_TEACHER_ROLE' ) ? LP_TEACHER_ROLE : 'lp_teacher';
		if ( current_user_can( $teacher_role ) ) {
			$permission = true;
		}

		// Course editors.
		if ( current_user_can( 'edit_published_lp_courses' ) ) {
			$permission = true;
		}

		/**
		 * Allow 3rd-parties (and the Gradebook add-on) to control permission.
		 */
		if ( has_filter( 'learnpress/gradebook/rest-api/permission' ) ) {
			$permission = apply_filters( 'learnpress/gradebook/rest-api/permission', $permission );
		}

		return (bool) $permission;
	}

	public function register_menu() {
		if ( ! $this->current_user_can_access() ) {
			return;
		}

		// Parent menu slug is LearnPress.
		add_submenu_page(
			'learn_press',
			esc_html__( 'Evaluation Report', 'learnpress-evaluation-report' ),
			esc_html__( 'Evaluation Report', 'learnpress-evaluation-report' ),
			'read',
			self::SLUG,
			array( $this, 'render_page' )
		);
	}

	public function render_page() {
		if ( ! $this->current_user_can_access() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'learnpress-evaluation-report' ) );
		}

		// Simple notices after import.
		if ( isset( $_GET['lp_er_imported'] ) || isset( $_GET['lp_er_failed'] ) ) {
			$imported = isset( $_GET['lp_er_imported'] ) ? absint( $_GET['lp_er_imported'] ) : 0;
			$failed   = isset( $_GET['lp_er_failed'] ) ? absint( $_GET['lp_er_failed'] ) : 0;
			$message  = sprintf(
				/* translators: 1: imported 2: failed */
				esc_html__( 'Import finished. Imported: %1$d. Failed: %2$d.', 'learnpress-evaluation-report' ),
				$imported,
				$failed
			);
			$cls = $failed > 0 ? 'notice notice-warning' : 'notice notice-success';
			echo '<div class="' . esc_attr( $cls ) . '"><p>' . esc_html( $message ) . '</p></div>';
		}

		// Fetch courses for dropdown (up to 500).
		$courses = get_posts(
			array(
				'post_type'      => 'lp_course',
				'post_status'    => array( 'publish', 'private', 'draft' ),
				'posts_per_page' => 500,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);

		$selected_course   = isset( $_GET['course_id'] ) ? absint( $_GET['course_id'] ) : 0;
		$selected_types    = isset( $_GET['item_types'] ) ? (array) $_GET['item_types'] : array( 'lp_quiz', 'lp_assignment' );
		$include_percent   = isset( $_GET['include_percent'] ) ? (bool) absint( $_GET['include_percent'] ) : true;
		$include_max       = isset( $_GET['include_max'] ) ? (bool) absint( $_GET['include_max'] ) : true;
		$include_status    = isset( $_GET['include_status'] ) ? (bool) absint( $_GET['include_status'] ) : false;
		$include_raw_json  = isset( $_GET['include_raw_json'] ) ? (bool) absint( $_GET['include_raw_json'] ) : false;
		$include_raw_meta  = isset( $_GET['include_raw_meta'] ) ? (bool) absint( $_GET['include_raw_meta'] ) : false;
		$only_with_results = isset( $_GET['only_with_results'] ) ? (bool) absint( $_GET['only_with_results'] ) : false;
		$latest_only       = isset( $_GET['latest_only'] ) ? (bool) absint( $_GET['latest_only'] ) : true;

		// Quiz questions export (question bank) UI defaults.
		$selected_quiz_q     = isset( $_GET['quiz_id_questions'] ) ? absint( $_GET['quiz_id_questions'] ) : 0;
		$q_include_content   = isset( $_GET['q_include_content'] ) ? (bool) absint( $_GET['q_include_content'] ) : true;
		$q_include_explain   = isset( $_GET['q_include_explain'] ) ? (bool) absint( $_GET['q_include_explain'] ) : false;
		$q_include_hint      = isset( $_GET['q_include_hint'] ) ? (bool) absint( $_GET['q_include_hint'] ) : false;

		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Evaluation Report', 'learnpress-evaluation-report' ); ?></h1>
			<p><?php echo esc_html__( 'Export numeric grades (points) for LearnPress quizzes and assignments into a CSV file you can open in Excel.', 'learnpress-evaluation-report' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="lp_eval_report_export" />
				<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME ); ?>

				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="course_id"><?php echo esc_html__( 'Course', 'learnpress-evaluation-report' ); ?></label></th>
							<td>
								<select name="course_id" id="course_id">
									<option value="0"><?php echo esc_html__( 'All courses', 'learnpress-evaluation-report' ); ?></option>
									<?php foreach ( $courses as $course ) : ?>
										<option value="<?php echo esc_attr( $course->ID ); ?>" <?php selected( $selected_course, $course->ID ); ?>>
											<?php echo esc_html( $course->post_title ); ?> (<?php echo esc_html( $course->ID ); ?>)
										</option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php echo esc_html__( 'Choose a course to export, or export all courses.', 'learnpress-evaluation-report' ); ?></p>
							</td>
						</tr>

						<tr>
							<th scope="row"><?php echo esc_html__( 'Item types', 'learnpress-evaluation-report' ); ?></th>
							<td>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="item_types[]" value="lp_quiz" <?php checked( in_array( 'lp_quiz', $selected_types, true ) ); ?> />
									<?php echo esc_html__( 'Quizzes', 'learnpress-evaluation-report' ); ?>
								</label>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="item_types[]" value="lp_assignment" <?php checked( in_array( 'lp_assignment', $selected_types, true ) ); ?> />
									<?php echo esc_html__( 'Assignments', 'learnpress-evaluation-report' ); ?>
								</label>
								<p class="description"><?php echo esc_html__( 'If your Assignment add-on uses another item type, you can add it via a filter: learnpress/evaluation-report/item-types.', 'learnpress-evaluation-report' ); ?></p>
							</td>
						</tr>

						<tr>
							<th scope="row"><?php echo esc_html__( 'Data selection', 'learnpress-evaluation-report' ); ?></th>
							<td>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="latest_only" value="1" <?php checked( $latest_only ); ?> />
									<?php echo esc_html__( 'Latest attempt only (recommended)', 'learnpress-evaluation-report' ); ?>
								</label>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="only_with_results" value="1" <?php checked( $only_with_results ); ?> />
									<?php echo esc_html__( 'Only rows that already have a saved result (results/meta)', 'learnpress-evaluation-report' ); ?>
								</label>
								<p class="description">
									<?php echo esc_html__( 'If you see empty grades, keep Latest attempt only enabled. Many sites have old attempts without results.', 'learnpress-evaluation-report' ); ?>
								</p>
							</td>
						</tr>

						<tr>
							<th scope="row"><?php echo esc_html__( 'Columns', 'learnpress-evaluation-report' ); ?></th>
							<td>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="include_max" value="1" <?php checked( $include_max ); ?> />
									<?php echo esc_html__( 'Include max points', 'learnpress-evaluation-report' ); ?>
								</label>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="include_percent" value="1" <?php checked( $include_percent ); ?> />
									<?php echo esc_html__( 'Include percent', 'learnpress-evaluation-report' ); ?>
								</label>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="include_status" value="1" <?php checked( $include_status ); ?> />
									<?php echo esc_html__( 'Include status / graduation text (optional)', 'learnpress-evaluation-report' ); ?>
								</label>

								<hr style="max-width:520px;">

								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="include_raw_json" value="1" <?php checked( $include_raw_json ); ?> />
									<?php echo esc_html__( 'Include raw result JSON (debug)', 'learnpress-evaluation-report' ); ?>
								</label>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="include_raw_meta" value="1" <?php checked( $include_raw_meta ); ?> />
									<?php echo esc_html__( 'Include raw user_itemmeta JSON (debug)', 'learnpress-evaluation-report' ); ?>
								</label>
								<p class="description">
									<?php echo esc_html__( 'If Assignment grades are blank, enable these debug columns and you can see where the grade is stored.', 'learnpress-evaluation-report' ); ?>
								</p>
							</td>
						</tr>
					</tbody>
				</table>

				<?php submit_button( esc_html__( 'Download CSV', 'learnpress-evaluation-report' ) ); ?>
			</form>

			<hr style="margin:24px 0;">
			<h2><?php echo esc_html__( 'Export Quiz Questions & Answers', 'learnpress-evaluation-report' ); ?></h2>
			<p><?php echo esc_html__( 'Export the quiz question bank (questions, choices, and correct answers) into CSV for Excel.', 'learnpress-evaluation-report' ); ?></p>

			<?php
			// Build quiz dropdown (filter by course if selected).
			$quiz_posts = array();
			if ( $selected_course > 0 ) {
				$quiz_ids = $this->get_quiz_ids_for_course( $selected_course );
				if ( ! empty( $quiz_ids ) ) {
					$quiz_posts = get_posts(
						array(
							'post_type'      => 'lp_quiz',
							'post_status'    => array( 'publish', 'private', 'draft' ),
							'posts_per_page' => 500,
							'post__in'       => $quiz_ids,
							'orderby'        => 'title',
							'order'          => 'ASC',
						)
					);
				}
			} else {
				$quiz_posts = get_posts(
					array(
						'post_type'      => 'lp_quiz',
						'post_status'    => array( 'publish', 'private', 'draft' ),
						'posts_per_page' => 500,
						'orderby'        => 'title',
						'order'          => 'ASC',
					)
				);
			}
			?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="lp_eval_report_export_quiz_questions" />
				<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME ); ?>

				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="course_id_q"><?php echo esc_html__( 'Course (optional)', 'learnpress-evaluation-report' ); ?></label></th>
							<td>
								<select name="course_id" id="course_id_q">
									<option value="0"><?php echo esc_html__( 'All courses', 'learnpress-evaluation-report' ); ?></option>
									<?php foreach ( $courses as $course ) : ?>
										<option value="<?php echo esc_attr( $course->ID ); ?>" <?php selected( $selected_course, $course->ID ); ?>>
											<?php echo esc_html( $course->post_title ); ?> (<?php echo esc_html( $course->ID ); ?>)
										</option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php echo esc_html__( 'If selected, the quiz dropdown is filtered to quizzes inside this course.', 'learnpress-evaluation-report' ); ?></p>
							</td>
						</tr>

						<tr>
							<th scope="row"><label for="quiz_id_questions"><?php echo esc_html__( 'Quiz', 'learnpress-evaluation-report' ); ?></label></th>
							<td>
								<select name="quiz_id" id="quiz_id_questions">
									<option value="0"><?php echo esc_html__( 'All quizzes (based on course filter)', 'learnpress-evaluation-report' ); ?></option>
									<?php foreach ( $quiz_posts as $q ) : ?>
										<option value="<?php echo esc_attr( $q->ID ); ?>" <?php selected( $selected_quiz_q, $q->ID ); ?>>
											<?php echo esc_html( $q->post_title ); ?> (<?php echo esc_html( $q->ID ); ?>)
										</option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php echo esc_html__( 'Export one quiz or all quizzes in the selected course.', 'learnpress-evaluation-report' ); ?></p>
							</td>
						</tr>

						<tr>
							<th scope="row"><?php echo esc_html__( 'Columns', 'learnpress-evaluation-report' ); ?></th>
							<td>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="q_include_content" value="1" <?php checked( $q_include_content ); ?> />
									<?php echo esc_html__( 'Include question content (HTML stripped)', 'learnpress-evaluation-report' ); ?>
								</label>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="q_include_explain" value="1" <?php checked( $q_include_explain ); ?> />
									<?php echo esc_html__( 'Include explanation (if set)', 'learnpress-evaluation-report' ); ?>
								</label>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="q_include_hint" value="1" <?php checked( $q_include_hint ); ?> />
									<?php echo esc_html__( 'Include hint (if set)', 'learnpress-evaluation-report' ); ?>
								</label>
								<p class="description"><?php echo esc_html__( 'Choices and correct answers are always included for question types that support options (MCQ, True/False, etc.).', 'learnpress-evaluation-report' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>

				<?php submit_button( esc_html__( 'Download Quiz Questions CSV', 'learnpress-evaluation-report' ), 'secondary' ); ?>
			</form>

		<hr style="margin:24px 0;">
		<h2><?php echo esc_html__( 'Import Quiz Questions from Excel/CSV', 'learnpress-evaluation-report' ); ?></h2>
		<p><?php echo esc_html__( 'Create many questions at once (for example 180 questions) by uploading a CSV file exported from Excel.', 'learnpress-evaluation-report' ); ?></p>
		<p>
			<?php
			$template_url = wp_nonce_url(
				admin_url( 'admin-post.php?action=lp_eval_report_template_quiz_questions' ),
				self::NONCE_ACTION,
				self::NONCE_NAME
			);
			?>
			<a class="button" href="<?php echo esc_url( $template_url ); ?>"><?php echo esc_html__( 'Download Import Template CSV', 'learnpress-evaluation-report' ); ?></a>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
			<input type="hidden" name="action" value="lp_eval_report_import_quiz_questions" />
			<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME ); ?>

			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><label for="course_id_import"><?php echo esc_html__( 'Course (optional)', 'learnpress-evaluation-report' ); ?></label></th>
						<td>
							<select name="course_id" id="course_id_import">
								<option value="0"><?php echo esc_html__( 'All courses', 'learnpress-evaluation-report' ); ?></option>
								<?php foreach ( $courses as $course ) : ?>
									<option value="<?php echo esc_attr( $course->ID ); ?>" <?php selected( $selected_course, $course->ID ); ?>>
										<?php echo esc_html( $course->post_title ); ?> (<?php echo esc_html( $course->ID ); ?>)
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php echo esc_html__( 'Only used to filter the quiz dropdown. If you create a NEW quiz, you can add it to the course curriculum manually after import.', 'learnpress-evaluation-report' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="quiz_id_import"><?php echo esc_html__( 'Existing Quiz (optional)', 'learnpress-evaluation-report' ); ?></label></th>
						<td>
							<select name="quiz_id" id="quiz_id_import">
								<option value="0"><?php echo esc_html__( 'Select a quiz...', 'learnpress-evaluation-report' ); ?></option>
								<?php foreach ( $quiz_posts as $q ) : ?>
									<option value="<?php echo esc_attr( $q->ID ); ?>" <?php selected( $selected_quiz_q, $q->ID ); ?>>
										<?php echo esc_html( $q->post_title ); ?> (<?php echo esc_html( $q->ID ); ?>)
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php echo esc_html__( 'Choose an existing quiz to add questions to it.', 'learnpress-evaluation-report' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="new_quiz_name"><?php echo esc_html__( 'Or create NEW quiz', 'learnpress-evaluation-report' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" name="new_quiz_name" id="new_quiz_name" placeholder="<?php echo esc_attr__( 'New quiz name (optional)', 'learnpress-evaluation-report' ); ?>" />
							<p class="description"><?php echo esc_html__( 'If you enter a name here, the plugin creates a new LearnPress quiz and imports all questions into it.', 'learnpress-evaluation-report' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="questions_file"><?php echo esc_html__( 'CSV file', 'learnpress-evaluation-report' ); ?></label></th>
						<td>
							<input type="file" name="questions_file" id="questions_file" accept=".csv,text/csv" required />
							<p class="description"><?php echo esc_html__( 'Create your Excel sheet using the template, then Save As CSV (UTF-8). Upload the CSV here.', 'learnpress-evaluation-report' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php echo esc_html__( 'Options', 'learnpress-evaluation-report' ); ?></th>
						<td>
							<label style="display:block;margin-bottom:6px;">
								<input type="checkbox" name="replace_existing" value="1" />
								<?php echo esc_html__( 'Replace existing questions in the selected quiz (does not delete question posts)', 'learnpress-evaluation-report' ); ?>
							</label>
							<p class="description"><?php echo esc_html__( 'Use with caution. This only clears quiz-question links, it does not delete old questions from WordPress.', 'learnpress-evaluation-report' ); ?></p>
						</td>
					</tr>
				</tbody>
			</table>

			<?php submit_button( esc_html__( 'Import Questions', 'learnpress-evaluation-report' ), 'primary' ); ?>
		</form>
		</div>

		<?php
	}


	/**
	 * Get quiz IDs in a course (from curriculum items).
	 *
	 * @param int $course_id
	 * @return int[]
	 */
	protected function get_quiz_ids_for_course( $course_id ) {
		$course_id = absint( $course_id );
		if ( ! $course_id || ! function_exists( 'learn_press_get_course' ) ) {
			return array();
		}

		$course = learn_press_get_course( $course_id );
		if ( ! $course || ! method_exists( $course, 'get_item_ids' ) ) {
			return array();
		}

		$item_ids = (array) $course->get_item_ids();
		$quiz_ids = array();
		foreach ( $item_ids as $id ) {
			$id = absint( $id );
			if ( $id && get_post_type( $id ) === 'lp_quiz' ) {
				$quiz_ids[] = $id;
			}
		}

		$quiz_ids = array_values( array_unique( array_filter( $quiz_ids ) ) );
		return $quiz_ids;
	}

	/**
	 * Sanitize text for CSV cells.
	 *
	 * @param string $text
	 * @return string
	 */
	protected function csv_text( $text ) {
		$text = (string) $text;
		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		// Replace new lines to keep CSV single-cell.
		$text = preg_replace( "/\r\n|\r|\n/", ' ', $text );
		return trim( $text );
	}

	/**
	 * Normalize LearnPress question type strings.
	 *
	 * LearnPress uses: true_or_false, multi_choice, single_choice, fill_in_blanks.
	 * Some code paths (and older add-ons) use multiple_choice / multiple_choice.
	 *
	 * @param string $type
	 * @return string
	 */
	protected function normalize_question_type( $type ) {
		$type = strtolower( trim( (string) $type ) );
		$type = str_replace( array( '-', ' ' ), '_', $type );

		$map = array(
			'mcq'            => 'multi_choice',
			'multi'          => 'multi_choice',
			'multi_choice'   => 'multi_choice',
			'multiple_choice'=> 'multi_choice',
			'multiple_choice'=> 'multi_choice',
			'single_choice'  => 'single_choice',
			'true_false'     => 'true_or_false',
			'true_or_false'  => 'true_or_false',
			'truefalse'      => 'true_or_false',
			'fill_in_blanks' => 'fill_in_blanks',
			'fib'            => 'fill_in_blanks',
		);

		return isset( $map[ $type ] ) ? $map[ $type ] : $type;
	}

	/**
	 * Get question type reliably across LearnPress 4.0+.
	 *
	 * Some sites report that learn_press_get_question()->get_type() always returns
	 * a default (e.g. true_or_false). We therefore read the stored post meta as a
	 * source of truth.
	 *
	 * @param int   $question_id
	 * @param mixed $question_obj
	 * @return string
	 */
	protected function get_question_type_safe( $question_id, $question_obj = null ) {
		$question_id = absint( $question_id );
		$type        = '';

		// 1) Prefer the new model if available.
		if ( class_exists( '\\LearnPress\\Models\\Question\\QuestionPostModel' ) ) {
			try {
				$model = \LearnPress\Models\Question\QuestionPostModel::find( $question_id, true );
				if ( $model && method_exists( $model, 'get_type' ) ) {
					$type = (string) $model->get_type();
				}
			} catch ( Exception $e ) {
				// ignore.
			}
		}

		// 2) Fallback to question object.
		if ( $type === '' && $question_obj && method_exists( $question_obj, 'get_type' ) ) {
			$type = (string) $question_obj->get_type();
		}

		// 3) Source of truth: post meta.
		$meta_type = get_post_meta( $question_id, '_lp_type', true );
		if ( ! empty( $meta_type ) ) {
			$type = (string) $meta_type;
		} else {
			// Older/3rd-party keys seen in the wild.
			$alt_keys = array( '_lp_question_type', 'lp_question_type', 'question_type', '_question_type', 'type' );
			foreach ( $alt_keys as $k ) {
				$v = get_post_meta( $question_id, $k, true );
				if ( ! empty( $v ) ) {
					$type = (string) $v;
					break;
				}
			}
		}

		$type = $this->normalize_question_type( $type );

		// Guard: keep only known values when possible.
		$known = array( 'true_or_false', 'multi_choice', 'single_choice', 'fill_in_blanks' );
		if ( ! in_array( $type, $known, true ) ) {
			// Last-ditch inference based on stored answers.
			$answers_count = 0;
			if ( $question_obj && method_exists( $question_obj, 'get_answers' ) ) {
				$answers_count = count( (array) $question_obj->get_answers() );
			}
			if ( $answers_count === 2 ) {
				// If unknown but only 2 options, many sites use it for true/false.
				$type = 'true_or_false';
			}
		}

		return (string) $type;
	}

	/**
	 * Decode a LearnPress result string (normally JSON, sometimes double-encoded or serialized).
	 *
	 * @param mixed $raw
	 * @return array|null
	 */
	protected function decode_result( $raw ) {
		if ( empty( $raw ) || ! is_string( $raw ) ) {
			return null;
		}

		$raw = trim( $raw );
		if ( $raw === '' ) {
			return null;
		}

		// 1) Try JSON decode (most common).
		$decoded = json_decode( $raw, true );
		if ( is_array( $decoded ) ) {
			return $decoded;
		}

		// 2) Sometimes the DB string is a JSON-encoded string (double encoded).
		if ( is_string( $decoded ) ) {
			$decoded2 = json_decode( $decoded, true );
			if ( is_array( $decoded2 ) ) {
				return $decoded2;
			}
		}

		// 3) Try WP unserialize as a fallback.
		if ( function_exists( 'maybe_unserialize' ) ) {
			$maybe = maybe_unserialize( $raw );
			if ( is_array( $maybe ) ) {
				return $maybe;
			}
			if ( is_object( $maybe ) ) {
				return json_decode( wp_json_encode( $maybe ), true );
			}
		}

		return null;
	}

	/**
	 * Get a (lightweight) meta map for user_item_ids.
	 *
	 * @param int[] $user_item_ids
	 * @return array<int, array<string, array{meta_value:string,extra_value:string}>>
	 */
	protected function get_user_item_meta_map( $user_item_ids ) {
		$map = array();

		$user_item_ids = array_values( array_filter( array_map( 'absint', (array) $user_item_ids ) ) );
		if ( empty( $user_item_ids ) ) {
			return $map;
		}

		if ( ! class_exists( 'LP_Database' ) ) {
			return $map;
		}

		$lp_db = LP_Database::getInstance();
		$tb    = $lp_db->tb_lp_user_itemmeta;

		global $wpdb;

		$placeholders = implode( ',', array_fill( 0, count( $user_item_ids ), '%d' ) );

		// Exclude big meta keys that can contain uploads/long notes.
		$excluded = array(
			'_lp_assignment_answer_note',
			'_lp_assignment_answer_upload',
			'_question_answers',
		);

		$excluded_sql = "'" . implode( "','", array_map( 'esc_sql', $excluded ) ) . "'";

		$sql = "
			SELECT learnpress_user_item_id, meta_key, meta_value, extra_value
			FROM {$tb}
			WHERE learnpress_user_item_id IN ({$placeholders})
			AND meta_key NOT IN ({$excluded_sql})
		";

		$prepared = $wpdb->prepare( $sql, $user_item_ids );
		$rows     = $wpdb->get_results( $prepared, ARRAY_A );

		if ( empty( $rows ) ) {
			return $map;
		}

		foreach ( $rows as $row ) {
			$uid = isset( $row['learnpress_user_item_id'] ) ? absint( $row['learnpress_user_item_id'] ) : 0;
			$key = isset( $row['meta_key'] ) ? (string) $row['meta_key'] : '';

			if ( ! $uid || $key === '' ) {
				continue;
			}

			if ( ! isset( $map[ $uid ] ) ) {
				$map[ $uid ] = array();
			}

			$map[ $uid ][ $key ] = array(
				'meta_value'  => isset( $row['meta_value'] ) ? (string) $row['meta_value'] : '',
				'extra_value' => isset( $row['extra_value'] ) ? (string) $row['extra_value'] : '',
			);
		}

		return $map;
	}

	/**
	 * Try to extract points/max/percent from the stored result array + meta map.
	 *
	 * You can override/extend this via:
	 * apply_filters( 'learnpress/evaluation-report/extract-grade', $grade, $result, $context )
	 *
	 * @param array|null $result
	 * @param array      $context
	 * @param array      $meta_map_for_item
	 * @return array
	 */
	protected function extract_grade( $result, $context = array(), $meta_map_for_item = array() ) {
		$grade = array(
			'points'  => '',
			'max'     => '',
			'percent' => '',
		);

		// Helper: search nested arrays for the first numeric value of preferred keys.
		$find_numeric = function( $arr, $keys, $depth = 4 ) use ( &$find_numeric ) {
			if ( $depth < 0 || ! is_array( $arr ) ) {
				return '';
			}

			foreach ( $keys as $k ) {
				if ( isset( $arr[ $k ] ) && is_numeric( $arr[ $k ] ) ) {
					return (string) ( 0 + $arr[ $k ] );
				}
			}

			foreach ( $arr as $v ) {
				if ( is_array( $v ) ) {
					$found = $find_numeric( $v, $keys, $depth - 1 );
					if ( $found !== '' ) {
						return $found;
					}
				}
			}

			return '';
		};

		// 1) Result JSON (quizzes usually store marks here).
		if ( ! empty( $result ) && is_array( $result ) ) {
			// Common LearnPress quiz keys.
			if ( isset( $result['user_mark'] ) && is_numeric( $result['user_mark'] ) ) {
				$grade['points'] = (string) ( 0 + $result['user_mark'] );
			}
			if ( isset( $result['mark'] ) && is_numeric( $result['mark'] ) ) {
				$grade['max'] = (string) ( 0 + $result['mark'] );
			}
			if ( isset( $result['result'] ) && is_numeric( $result['result'] ) ) {
				$grade['percent'] = (string) ( 0 + $result['result'] );
			}

			// Percent in other keys.
			if ( $grade['percent'] === '' ) {
				$grade['percent'] = $find_numeric( $result, array( 'percent', 'percentage' ) );
			}

			// Points in other keys.
			if ( $grade['points'] === '' ) {
				$grade['points'] = $find_numeric(
					$result,
					array(
						'grade',
						'score',
						'points',
						'point',
						'user_score',
						'earned',
						'earned_points',
						'obtained',
						'obtained_points',
					)
				);
			}

			// Max in other keys.
			if ( $grade['max'] === '' ) {
				$grade['max'] = $find_numeric(
					$result,
					array(
						'max_mark',
						'max',
						'total',
						'total_points',
						'mark_total',
						'total_mark',
						'points_total',
						'passing_grade',
					)
				);
			}
		}

		// 2) If assignment add-ons store grades in user_itemmeta, try there.
		if ( ( $grade['points'] === '' || $grade['max'] === '' || $grade['percent'] === '' ) && ! empty( $meta_map_for_item ) && is_array( $meta_map_for_item ) ) {
			$flat_meta = array();
			$extra     = array();

			foreach ( $meta_map_for_item as $key => $vals ) {
				if ( ! is_array( $vals ) ) {
					continue;
				}

				$meta_value = isset( $vals['meta_value'] ) ? (string) $vals['meta_value'] : '';
				$extra_val  = isset( $vals['extra_value'] ) ? (string) $vals['extra_value'] : '';

				if ( $meta_value !== '' ) {
					$flat_meta[ $key ] = $meta_value;
				}

				if ( $extra_val !== '' ) {
					$extra[ $key ] = $extra_val;
				}
			}

			// Try points first (do NOT prefer 'mark' here because it's ambiguous).
			if ( $grade['points'] === '' ) {
				$grade['points'] = $find_numeric(
					$flat_meta,
					array(
						'grade',
						'score',
						'user_mark',
						'earned',
						'earned_points',
						'points',
						'point',
						'result_mark',
						'assignment_mark',
						'assignment_grade',
						'_lp_assignment_mark',
						'_lp_assignment_grade',
						'mark', // fallback (ambiguous)
					)
				);
			}

			// Try max points.
			if ( $grade['max'] === '' ) {
				$grade['max'] = $find_numeric(
					$flat_meta,
					array(
						'max_mark',
						'max',
						'total',
						'total_mark',
						'total_points',
						'mark_total',
						'points_total',
						'passing_grade',
						'mark',
					)
				);
			}

			// Try percent.
			if ( $grade['percent'] === '' ) {
				$grade['percent'] = $find_numeric(
					$flat_meta,
					array(
						'percent',
						'percentage',
						'result',
					)
				);
			}

			// If still missing, try decoding JSON/serialized in extra_value.
			if ( $grade['points'] === '' || $grade['max'] === '' || $grade['percent'] === '' ) {
				foreach ( $extra as $k => $raw ) {
					$decoded_extra = $this->decode_result( $raw );
					if ( ! is_array( $decoded_extra ) ) {
						continue;
					}

					if ( $grade['points'] === '' ) {
						$grade['points'] = $find_numeric(
							$decoded_extra,
							array(
								'grade',
								'score',
								'user_mark',
								'points',
								'earned',
								'assignment_mark',
								'mark',
							)
						);
					}
					if ( $grade['max'] === '' ) {
						$grade['max'] = $find_numeric(
							$decoded_extra,
							array(
								'mark',
								'max_mark',
								'max',
								'total',
								'total_mark',
							)
						);
					}
					if ( $grade['percent'] === '' ) {
						$grade['percent'] = $find_numeric(
							$decoded_extra,
							array(
								'result',
								'percent',
								'percentage',
							)
						);
					}

					if ( $grade['points'] !== '' && ( $grade['max'] !== '' || $grade['percent'] !== '' ) ) {
						break;
					}
				}
			}
		}

		// Provide meta in context for custom filters.
		$context['user_itemmeta'] = $meta_map_for_item;

		// Final customization hook.
		$grade = apply_filters( 'learnpress/evaluation-report/extract-grade', $grade, $result, $context );

		// If percent is missing but we have points/max, calculate it.
		if ( $grade['percent'] === '' && $grade['points'] !== '' && $grade['max'] !== '' ) {
			if ( is_numeric( $grade['points'] ) && is_numeric( $grade['max'] ) && floatval( $grade['max'] ) > 0 ) {
				$grade['percent'] = (string) round( ( floatval( $grade['points'] ) / floatval( $grade['max'] ) ) * 100, 2 );
			}
		}

		return $grade;
	}


	/**
	 * Get quiz IDs in a course (from curriculum items).
	 *
	 * @param int $course_id
	 * @return int[]
	 */
	protected function clean_output_buffer() {
		while ( ob_get_level() ) {
			ob_end_clean();
		}
	}

	/**
	 * Convert DB time (GMT) to site time string, like Gradebook does.
	 *
	 * @param string $gmt_time
	 * @return string
	 */
	protected function format_time_site_tz( $gmt_time ) {
		$gmt_time = (string) $gmt_time;

		if ( empty( $gmt_time ) ) {
			return '';
		}

		$ts = strtotime( $gmt_time );
		if ( ! $ts ) {
			return $gmt_time;
		}

		// Convert GMT to site timezone.
		return get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $ts ), 'Y-m-d H:i:s' );
	}

	protected function status_label( $status ) {
		$status = (string) $status;

		$map = array(
			'started'     => __( 'Started', 'learnpress-evaluation-report' ),
			'completed'   => __( 'Completed', 'learnpress-evaluation-report' ),
			'in-progress' => __( 'In Progress', 'learnpress-evaluation-report' ),
			'evaluated'   => __( 'Evaluated', 'learnpress-evaluation-report' ),
			'finished'    => __( 'Finished', 'learnpress-evaluation-report' ),
			'enrolled'    => __( 'Enrolled', 'learnpress-evaluation-report' ),
		);

		return isset( $map[ $status ] ) ? $map[ $status ] : $status;
	}



	public function handle_export_quiz_questions() {
		if ( ! $this->current_user_can_access() ) {
			wp_die( esc_html__( 'You do not have permission to export.', 'learnpress-evaluation-report' ) );
		}

		check_admin_referer( self::NONCE_ACTION, self::NONCE_NAME );

		$course_id        = isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0;
		$quiz_id          = isset( $_POST['quiz_id'] ) ? absint( $_POST['quiz_id'] ) : 0;
		$include_content  = ! empty( $_POST['q_include_content'] );
		$include_explain  = ! empty( $_POST['q_include_explain'] );
		$include_hint     = ! empty( $_POST['q_include_hint'] );

		$quiz_ids = array();
		if ( $quiz_id ) {
			$quiz_ids = array( $quiz_id );
		} elseif ( $course_id ) {
			$quiz_ids = $this->get_quiz_ids_for_course( $course_id );
		} else {
			$all = get_posts(
				array(
					'post_type'      => 'lp_quiz',
					'post_status'    => array( 'publish', 'private', 'draft' ),
					'posts_per_page' => 1000,
					'fields'         => 'ids',
				)
			);
			$quiz_ids = array_map( 'absint', (array) $all );
		}

		$quiz_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $quiz_ids ) ) ) );

		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$filename  = 'quiz-questions-' . sanitize_file_name( (string) $site_host ) . '-' . gmdate( 'Y-m-d-His' ) . '.csv';

		$this->clean_output_buffer();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// UTF-8 BOM for Excel.
		echo "\xEF\xBB\xBF";

		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			wp_die( esc_html__( 'Could not open output stream.', 'learnpress-evaluation-report' ) );
		}

		$headers = array(
			'Course ID',
			'Course Name',
			'Quiz ID',
			'Quiz Name',
			'Question Order',
			'Question ID',
			'Question Title',
			'Question Type',
			'Question Points',
			'Choices',
			'Correct Answer(s)',
		);

		if ( $include_content ) {
			$headers[] = 'Question Content';
		}
		if ( $include_explain ) {
			$headers[] = 'Explanation';
		}
		if ( $include_hint ) {
			$headers[] = 'Hint';
		}

		fputcsv( $out, $headers );

		@set_time_limit( 0 );

		foreach ( $quiz_ids as $qid ) {
			$qid = absint( $qid );
			if ( ! $qid ) {
				continue;
			}

			$quiz_post = get_post( $qid );
			if ( ! $quiz_post ) {
				continue;
			}

			$quiz = function_exists( 'learn_press_get_quiz' ) ? learn_press_get_quiz( $qid ) : false;

			// Determine course (best effort).
			$course_for_row = $course_id;
			if ( ! $course_for_row && $quiz && method_exists( $quiz, 'get_course_id' ) ) {
				$course_for_row = absint( $quiz->get_course_id() );
			}
			$course_title = '';
			if ( $course_for_row ) {
				$course_title = get_the_title( $course_for_row );
			}

			// Question ids in order.
			$question_ids = array();
			if ( $quiz && method_exists( $quiz, 'get_question_ids' ) ) {
				$question_ids = (array) $quiz->get_question_ids( 'edit' );
				if ( empty( $question_ids ) ) {
					$question_ids = (array) $quiz->get_question_ids();
				}
			}

			$question_ids = array_values( array_filter( array_map( 'absint', (array) $question_ids ) ) );
			$order = 0;

			foreach ( $question_ids as $question_id ) {
				$order++;
				$question = function_exists( 'learn_press_get_question' ) ? learn_press_get_question( $question_id ) : false;

				$question_title = get_the_title( $question_id );
				$question_type  = '';
				$question_mark  = '';
				$content        = '';
				$explain        = '';
				$hint           = '';

				if ( $question ) {
					// Some sites return a wrong default type via learn_press_get_question().
					$question_type = $this->get_question_type_safe( $question_id, $question );
					if ( method_exists( $question, 'get_mark' ) ) {
						$question_mark = (string) ( 0 + $question->get_mark() );
					}
					if ( $include_content ) {
						if ( method_exists( $question, 'get_content' ) ) {
							$content = $question->get_content();
						} else {
							$content = get_post_field( 'post_content', $question_id );
						}
					}
					if ( $include_explain ) {
						$explain = $question->get_data( 'explanation', '' );
					}
					if ( $include_hint ) {
						$hint = $question->get_data( 'hint', '' );
					}
				}

				// Choices + correct answers (best-effort for option-based questions).
				$choices_str = '';
				$correct_str = '';
				if ( $question && method_exists( $question, 'get_answers' ) ) {
					$opts = (array) $question->get_answers();
					$letters = range( 'A', 'Z' );
					$choices = array();
					$correct = array();
					$i = 0;
					foreach ( $opts as $opt ) {
						$title = '';
						$is_true = false;
						if ( is_object( $opt ) ) {
							if ( method_exists( $opt, 'get_title' ) ) {
								$title = $opt->get_title( 'display' );
							}
							if ( method_exists( $opt, 'is_true' ) ) {
								$is_true = (bool) $opt->is_true();
							}
						}

						$title = $this->csv_text( $title );
						if ( $title === '' ) {
							continue;
						}
						$prefix = isset( $letters[ $i ] ) ? $letters[ $i ] . ') ' : '';
						$choices[] = $prefix . $title;
						if ( $is_true ) {
							$correct[] = $title;
						}
						$i++;
					}

					$choices_str = implode( ' | ', $choices );
					$correct_str = implode( ' | ', $correct );
				}

				$row = array(
					$course_for_row,
					$this->csv_text( $course_title ),
					$qid,
					$this->csv_text( $quiz_post->post_title ),
					$order,
					$question_id,
					$this->csv_text( $question_title ),
					$question_type,
					$question_mark,
					$choices_str,
					$correct_str,
				);

				if ( $include_content ) {
					$row[] = $this->csv_text( $content );
				}
				if ( $include_explain ) {
					$row[] = $this->csv_text( $explain );
				}
				if ( $include_hint ) {
					$row[] = $this->csv_text( $hint );
				}

				fputcsv( $out, $row );
			}
		}

		fclose( $out );
		exit;
	}

	/**
	 * Read a CSV file into an array of associative rows (using the header row).
	 *
	 * @param string $file_path
	 * @return array<int, array<string,string>>
	 */
	protected function read_csv_file( $file_path ) {
		$rows = array();
		if ( empty( $file_path ) || ! file_exists( $file_path ) ) {
			return $rows;
		}

		$fh = fopen( $file_path, 'r' );
		if ( ! $fh ) {
			return $rows;
		}

		$header = null;
		while ( ( $data = fgetcsv( $fh ) ) !== false ) {
			if ( $header === null ) {
				// Remove UTF-8 BOM from first header cell if present.
				if ( isset( $data[0] ) ) {
					$data[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $data[0] );
				}
				$header = array_map(
					function( $h ) {
						return strtolower( trim( (string) $h ) );
					},
					$data
				);
				continue;
			}

			// Skip empty lines.
			$is_empty = true;
			foreach ( $data as $cell ) {
				if ( trim( (string) $cell ) !== '' ) {
					$is_empty = false;
					break;
				}
			}
			if ( $is_empty ) {
				continue;
			}

			$row = array();
			foreach ( $header as $i => $key ) {
				if ( $key === '' ) {
					continue;
				}
				$row[ $key ] = isset( $data[ $i ] ) ? (string) $data[ $i ] : '';
			}
			$rows[] = $row;
		}

		fclose( $fh );
		return $rows;
	}

	/**
	 * Create a LearnPress question (and its answers) from a template CSV row.
	 *
	 * @param array<string,string> $row
	 * @return int Question ID
	 */
	protected function create_question_from_import_row( $row ) {
		$title = isset( $row['question_title'] ) ? sanitize_text_field( $row['question_title'] ) : '';
		if ( $title === '' ) {
			return 0;
		}

		$type = isset( $row['question_type'] ) ? $this->normalize_question_type( $row['question_type'] ) : 'multi_choice';
		if ( $type === '' ) {
			$type = 'multi_choice';
		}

		$points   = isset( $row['points'] ) ? floatval( str_replace( ',', '.', (string) $row['points'] ) ) : 1;
		$content  = isset( $row['question_content'] ) ? (string) $row['question_content'] : '';
		$explain  = isset( $row['explanation'] ) ? (string) $row['explanation'] : '';
		$hint     = isset( $row['hint'] ) ? (string) $row['hint'] : '';

		$question_id = wp_insert_post(
			array(
				'post_type'   => 'lp_question',
				'post_title'  => $title,
				'post_content'=> $content,
				'post_status' => 'publish',
			)
		);
		if ( is_wp_error( $question_id ) ) {
			return 0;
		}
		$question_id = absint( $question_id );
		if ( ! $question_id ) {
			return 0;
		}

		// Core meta keys (LearnPress 4+).
		update_post_meta( $question_id, '_lp_type', $type );
		update_post_meta( $question_id, '_lp_mark', $points );
		if ( $explain !== '' ) {
			update_post_meta( $question_id, '_lp_explanation', $explain );
		}
		if ( $hint !== '' ) {
			update_post_meta( $question_id, '_lp_hint', $hint );
		}

		// Build answer options.
		$choices_raw = array();
		for ( $i = 1; $i <= 50; $i++ ) {
			$k = 'choice_' . $i;
			if ( isset( $row[ $k ] ) && trim( (string) $row[ $k ] ) !== '' ) {
				$choices_raw[] = (string) $row[ $k ];
			}
		}

		// Support a single "choices" column like our export format: A) ... | B) ...
		if ( empty( $choices_raw ) && ! empty( $row['choices'] ) ) {
			$parts = array_map( 'trim', explode( '|', (string) $row['choices'] ) );
			foreach ( $parts as $p ) {
				// Remove optional leading "A)" etc.
				$p = preg_replace( '/^[A-Z]\)\s*/', '', $p );
				if ( $p !== '' ) {
					$choices_raw[] = $p;
				}
			}
		}

		$correct_raw = '';
		foreach ( array( 'correct_answers', 'correct_answer', 'correct' ) as $ck ) {
			if ( isset( $row[ $ck ] ) && trim( (string) $row[ $ck ] ) !== '' ) {
				$correct_raw = (string) $row[ $ck ];
				break;
			}
		}

		// Normalize options by type.
		if ( $type === 'true_or_false' ) {
			$choices_raw = array( 'True', 'False' );
		}

		// Insert answers for choice-based questions only.
		if ( in_array( $type, array( 'multi_choice', 'single_choice', 'true_or_false' ), true ) ) {
			$this->insert_question_answers( $question_id, $choices_raw, $correct_raw );
		}

		return $question_id;
	}

	/**
	 * Insert question answers into learnpress_question_answers table.
	 *
	 * @param int    $question_id
	 * @param array  $choices
	 * @param string $correct_raw
	 * @return void
	 */
	protected function insert_question_answers( $question_id, $choices, $correct_raw ) {
		global $wpdb;
		$question_id = absint( $question_id );
		$choices     = array_values( array_filter( array_map( 'trim', (array) $choices ) ) );
		if ( ! $question_id || empty( $choices ) ) {
			return;
		}

		// Resolve table name.
		$table = $wpdb->prefix . 'learnpress_question_answers';
		if ( class_exists( 'LP_Database' ) ) {
			$lp_db = LP_Database::getInstance();
			if ( ! empty( $lp_db->tb_lp_question_answers ) ) {
				$table = $lp_db->tb_lp_question_answers;
			}
		}

		// Determine correct indices.
		$correct_indices = $this->resolve_correct_indices( $choices, (string) $correct_raw );
		$order           = 1;
		foreach ( $choices as $idx => $choice_title ) {
			$is_true = in_array( $idx, $correct_indices, true ) ? 1 : 0;
			$wpdb->insert(
				$table,
				array(
					'question_id' => $question_id,
					'title'       => $choice_title,
					'value'       => wp_generate_password( 12, false, false ) . '-' . wp_rand( 100, 999 ),
					'is_true'     => $is_true,
					'order'       => $order,
				),
				array( '%d', '%s', '%s', '%d', '%d' )
			);
			$order++;
		}
	}

	/**
	 * Resolve correct answer indices from a user-friendly string.
	 *
	 * Supports:
	 * - Letters: A|B|D
	 * - Numbers: 1|2
	 * - Text: Cairo
	 * - True/False
	 *
	 * @param string[] $choices
	 * @param string   $correct_raw
	 * @return int[] 0-based indices
	 */
	protected function resolve_correct_indices( $choices, $correct_raw ) {
		$choices     = array_values( (array) $choices );
		$correct_raw = trim( (string) $correct_raw );
		if ( $correct_raw === '' ) {
			return array();
		}

		// Normalize separators.
		$tokens = preg_split( '/\s*[\|,;]+\s*/', $correct_raw );
		$tokens = array_values( array_filter( array_map( 'trim', (array) $tokens ) ) );
		if ( empty( $tokens ) ) {
			return array();
		}

		$indices = array();
		foreach ( $tokens as $t ) {
			$u = strtoupper( $t );
			// TRUE/FALSE.
			if ( $u === 'TRUE' || $u === 'T' ) {
				$indices[] = 0;
				continue;
			}
			if ( $u === 'FALSE' || $u === 'F' ) {
				$indices[] = 1;
				continue;
			}

			// Letter index.
			if ( preg_match( '/^[A-Z]$/', $u ) ) {
				$idx = ord( $u ) - ord( 'A' );
				if ( isset( $choices[ $idx ] ) ) {
					$indices[] = $idx;
				}
				continue;
			}

			// 1-based numeric index.
			if ( preg_match( '/^[0-9]+$/', $u ) ) {
				$idx = intval( $u ) - 1;
				if ( isset( $choices[ $idx ] ) ) {
					$indices[] = $idx;
				}
				continue;
			}

			// Text match.
			foreach ( $choices as $i => $c ) {
				if ( strtolower( trim( $c ) ) === strtolower( trim( $t ) ) ) {
					$indices[] = $i;
					break;
				}
			}
		}

		$indices = array_values( array_unique( array_map( 'intval', $indices ) ) );
		sort( $indices );
		return $indices;
	}

	/**
	 * Add an existing question to a quiz.
	 */
	protected function add_question_to_quiz( $quiz_id, $question_id ) {
		$quiz_id     = absint( $quiz_id );
		$question_id = absint( $question_id );
		if ( ! $quiz_id || ! $question_id ) {
			return;
		}

		if ( class_exists( 'LP_Quiz_CURD' ) ) {
			$curd = new LP_Quiz_CURD();
			$curd->add_question( $quiz_id, $question_id, array( 'order' => -1 ) );
			return;
		}

		// Fallback for very old installs: insert directly.
		global $wpdb;
		$table = $wpdb->prefix . 'learnpress_quiz_questions';
		$wpdb->insert(
			$table,
			array(
				'quiz_id'        => $quiz_id,
				'question_id'    => $question_id,
				'question_order' => 0,
			),
			array( '%d', '%d', '%d' )
		);
	}

	/**
	 * Clear quiz-question relations (does not delete question posts).
	 */
	protected function clear_quiz_questions( $quiz_id ) {
		$quiz_id = absint( $quiz_id );
		if ( ! $quiz_id ) {
			return;
		}
		global $wpdb;
		$table = $wpdb->prefix . 'learnpress_quiz_questions';
		$wpdb->delete( $table, array( 'quiz_id' => $quiz_id ), array( '%d' ) );
	}

	/**
	 * Download a ready-to-use CSV template for bulk importing quiz questions.
	 */
	public function handle_download_quiz_template() {
		if ( ! $this->current_user_can_access() ) {
			wp_die( esc_html__( 'You do not have permission to download templates.', 'learnpress-evaluation-report' ) );
		}

		check_admin_referer( self::NONCE_ACTION, self::NONCE_NAME );

		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$filename  = 'quiz-import-template-' . sanitize_file_name( (string) $site_host ) . '-' . gmdate( 'Y-m-d' ) . '.csv';

		$this->clean_output_buffer();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// UTF-8 BOM for Excel.
		echo "\xEF\xBB\xBF";

		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			wp_die( esc_html__( 'Could not open output stream.', 'learnpress-evaluation-report' ) );
		}

		$headers = array(
			'question_title',
			'question_type',
			'points',
			'question_content',
			'explanation',
			'hint',
			'choice_1',
			'choice_2',
			'choice_3',
			'choice_4',
			'choice_5',
			'correct_answers',
		);

		fputcsv( $out, $headers );

		// Example rows.
		fputcsv(
			$out,
			array(
				'Capital of Egypt?',
				'multi_choice',
				'1',
				'Choose the correct answer.',
				'',
				'',
				'Cairo',
				'Alexandria',
				'Giza',
				'Aswan',
				'',
				'A',
			)
		);

		fputcsv(
			$out,
			array(
				'2 + 2 = 4',
				'true_or_false',
				'1',
				'',
				'',
				'',
				'',
				'',
				'',
				'',
				'',
				'TRUE',
			)
		);

		fputcsv(
			$out,
			array(
				'Select the prime numbers',
				'multi_choice',
				'2',
				'You can select more than one correct answer.',
				'',
				'',
				'2',
				'3',
				'4',
				'5',
				'',
				'A|B|D',
			)
		);

		fputcsv(
			$out,
			array(
				'What is 3 x 3?',
				'single_choice',
				'1',
				'',
				'',
				'',
				'6',
				'9',
				'12',
				'',
				'',
				'B',
			)
		);

		fclose( $out );
		exit;
	}

	/**
	 * Import questions from a CSV (Excel) into an existing quiz, or into a newly created quiz.
	 */
	public function handle_import_quiz_questions() {
		if ( ! $this->current_user_can_access() ) {
			wp_die( esc_html__( 'You do not have permission to import.', 'learnpress-evaluation-report' ) );
		}

		check_admin_referer( self::NONCE_ACTION, self::NONCE_NAME );

		$course_id        = isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0;
		$quiz_id          = isset( $_POST['quiz_id'] ) ? absint( $_POST['quiz_id'] ) : 0;
		$new_quiz_name    = isset( $_POST['new_quiz_name'] ) ? sanitize_text_field( wp_unslash( $_POST['new_quiz_name'] ) ) : '';
		$replace_existing = ! empty( $_POST['replace_existing'] );

		if ( ! empty( $new_quiz_name ) ) {
			$quiz_id = wp_insert_post(
				array(
					'post_type'   => 'lp_quiz',
					'post_title'  => $new_quiz_name,
					'post_status' => 'publish',
				)
			);
			$quiz_id = is_wp_error( $quiz_id ) ? 0 : absint( $quiz_id );
		}

		if ( ! $quiz_id ) {
			wp_die( esc_html__( 'Please select an existing quiz or enter a NEW quiz name.', 'learnpress-evaluation-report' ) );
		}

		if ( empty( $_FILES['questions_file'] ) || empty( $_FILES['questions_file']['tmp_name'] ) ) {
			wp_die( esc_html__( 'Please upload a CSV file.', 'learnpress-evaluation-report' ) );
		}

		$tmp_name = (string) $_FILES['questions_file']['tmp_name'];
		$imported = 0;
		$failed   = 0;

		if ( $replace_existing ) {
			$this->clear_quiz_questions( $quiz_id );
		}

		$rows = $this->read_csv_file( $tmp_name );
		if ( empty( $rows ) ) {
			wp_die( esc_html__( 'CSV file is empty or could not be read.', 'learnpress-evaluation-report' ) );
		}

		@set_time_limit( 0 );

		foreach ( $rows as $row ) {
			try {
				$question_id = $this->create_question_from_import_row( $row );
				if ( ! $question_id ) {
					$failed++;
					continue;
				}

				$this->add_question_to_quiz( $quiz_id, $question_id );
				$imported++;
			} catch ( Exception $e ) {
				$failed++;
			}
		}

		$redirect = add_query_arg(
			array(
				'page'           => self::SLUG,
				'course_id'      => $course_id,
				'lp_er_imported' => $imported,
				'lp_er_failed'   => $failed,
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	public function handle_export() {
		if ( ! $this->current_user_can_access() ) {
			wp_die( esc_html__( 'You do not have permission to export.', 'learnpress-evaluation-report' ) );
		}

		check_admin_referer( self::NONCE_ACTION, self::NONCE_NAME );

		$course_id         = isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0;
		$item_types        = isset( $_POST['item_types'] ) ? array_values( array_filter( array_map( 'sanitize_text_field', (array) $_POST['item_types'] ) ) ) : array();
		$include_percent   = ! empty( $_POST['include_percent'] );
		$include_max       = ! empty( $_POST['include_max'] );
		$include_status    = ! empty( $_POST['include_status'] );
		$include_raw_json  = ! empty( $_POST['include_raw_json'] );
		$include_raw_meta  = ! empty( $_POST['include_raw_meta'] );
		$only_with_results = ! empty( $_POST['only_with_results'] );
		$latest_only       = ! empty( $_POST['latest_only'] );

		if ( empty( $item_types ) ) {
			$item_types = array( 'lp_quiz', 'lp_assignment' );
		}

		// Allow other add-ons to append item types.
		$item_types = apply_filters( 'learnpress/evaluation-report/item-types', $item_types, $course_id );
		$item_types = array_values( array_unique( array_filter( $item_types ) ) );

		if ( empty( $item_types ) ) {
			$item_types = array( 'lp_quiz', 'lp_assignment' );
		}

		if ( ! class_exists( 'LP_Database' ) ) {
			wp_die( esc_html__( 'LearnPress database class not found.', 'learnpress-evaluation-report' ) );
		}

		// Prepare filename.
		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$filename  = 'evaluation-report-' . sanitize_file_name( (string) $site_host ) . '-' . gmdate( 'Y-m-d-His' ) . '.csv';

		$lp_db = LP_Database::getInstance();

		$tb_user_items        = $lp_db->tb_lp_user_items;
		$tb_user_item_results = $lp_db->tb_lp_user_item_results;

		global $wpdb;

		$placeholders_types = implode( ',', array_fill( 0, count( $item_types ), '%s' ) );

		$params = $item_types;

		// Base condition: quiz/assignment user items.
		$cond_base = "item_type IN ({$placeholders_types})";

		// For a selected course, items are stored with ref_id = course_id (Gradebook uses ref_id too).
		if ( $course_id > 0 ) {
			$cond_base .= ' AND ref_id = %d';
			$params[]   = $course_id;
		} else {
			// Avoid unrelated user_items that have no course reference.
			$cond_base .= ' AND ref_id > 0';
		}

		// When latest_only is enabled, select one latest user_item_id per user+course+item.
		if ( $latest_only ) {
			$subquery = "SELECT MAX(user_item_id) AS user_item_id
				FROM {$tb_user_items}
				WHERE {$cond_base}
				GROUP BY user_id, ref_id, item_id, item_type";

			$from_sql  = "FROM {$tb_user_items} ui
				INNER JOIN ({$subquery}) latest ON latest.user_item_id = ui.user_item_id";
			$where_sql = 'WHERE 1=1';
		} else {
			$from_sql  = "FROM {$tb_user_items} ui";
			$where_sql = "WHERE ui.{$cond_base}";
		}

		if ( $only_with_results ) {
			// Consider a row valid if it has either a result_json OR any meta rows (for assignment add-ons storing grades in meta).
			$where_sql .= " AND (
				EXISTS (SELECT 1 FROM {$tb_user_item_results} r WHERE r.user_item_id = ui.user_item_id)
				OR EXISTS (SELECT 1 FROM {$lp_db->tb_lp_user_itemmeta} m WHERE m.learnpress_user_item_id = ui.user_item_id AND m.meta_key NOT IN ('_lp_assignment_answer_note','_lp_assignment_answer_upload','_question_answers'))
			)";
		}

		$select_latest_result = "(SELECT r.result FROM {$tb_user_item_results} r WHERE r.user_item_id = ui.user_item_id ORDER BY r.id DESC LIMIT 1)";

		$sql = "
			SELECT
				ui.user_item_id,
				ui.user_id,
				u.display_name,
				u.user_email,
				ui.ref_id AS course_id,
				course.post_title AS course_title,
				ui.item_id AS item_id,
				item.post_title AS item_title,
				ui.item_type,
				ui.status,
				ui.graduation,
				ui.start_time,
				ui.end_time,
				{$select_latest_result} AS result_json
			{$from_sql}
			INNER JOIN {$wpdb->users} u ON u.ID = ui.user_id
			LEFT JOIN {$wpdb->posts} item   ON item.ID = ui.item_id
			LEFT JOIN {$wpdb->posts} course ON course.ID = ui.ref_id
			{$where_sql}
			ORDER BY ui.ref_id ASC, ui.item_id ASC, ui.user_id ASC, ui.user_item_id ASC
		";

		$sql_prepared = $wpdb->prepare( $sql, $params );

		// Output headers.
		$this->clean_output_buffer();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// UTF-8 BOM for Excel.
		echo "\xEF\xBB\xBF";

		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			wp_die( esc_html__( 'Could not open output stream.', 'learnpress-evaluation-report' ) );
		}

		$headers = array(
			'Student ID',
			'Student Name',
			'Student Email',
			'Course ID',
			'Course Name',
			'Item Type',
			'Item ID',
			'Item Name',
			'Grade (Points)',
		);

		if ( $include_max ) {
			$headers[] = 'Max Points';
		}
		if ( $include_percent ) {
			$headers[] = 'Percent';
		}
		if ( $include_status ) {
			$headers[] = 'Status';
			$headers[] = 'Graduation';
		}

		$headers[] = 'Start Time (Site TZ)';
		$headers[] = 'End Time (Site TZ)';

		if ( $include_raw_json ) {
			$headers[] = 'Result JSON';
		}
		if ( $include_raw_meta ) {
			$headers[] = 'User Item Meta JSON';
		}

		fputcsv( $out, $headers );

		// Stream results in pages to avoid memory issues.
		@set_time_limit( 0 );
		$limit  = 500;
		$offset = 0;

		while ( true ) {
			$sql_paged = $sql_prepared . $wpdb->prepare( ' LIMIT %d OFFSET %d', $limit, $offset );
			$rows      = $wpdb->get_results( $sql_paged, ARRAY_A );

			if ( empty( $rows ) ) {
				break;
			}

			// Fetch meta for these rows in one query (assignment add-ons often store grades in meta).
			$user_item_ids = array();
			foreach ( $rows as $r ) {
				if ( isset( $r['user_item_id'] ) ) {
					$user_item_ids[] = absint( $r['user_item_id'] );
				}
			}
			$meta_map = $this->get_user_item_meta_map( $user_item_ids );

			foreach ( $rows as $row ) {
				$item_type_label = $row['item_type'];

				if ( function_exists( 'learn_press_course_get_support_item_types' ) ) {
					$support_types = learn_press_course_get_support_item_types();
					if ( isset( $support_types[ $row['item_type'] ] ) ) {
						$item_type_label = $support_types[ $row['item_type'] ];
					}
				} else {
					if ( $row['item_type'] === 'lp_quiz' ) {
						$item_type_label = 'Quiz';
					} elseif ( $row['item_type'] === 'lp_assignment' ) {
						$item_type_label = 'Assignment';
					}
				}

				$result_arr = $this->decode_result( $row['result_json'] ?? '' );

				$meta_for_item = array();
				$user_item_id  = isset( $row['user_item_id'] ) ? absint( $row['user_item_id'] ) : 0;
				if ( $user_item_id && isset( $meta_map[ $user_item_id ] ) ) {
					$meta_for_item = $meta_map[ $user_item_id ];
				}

				$grade = $this->extract_grade(
					$result_arr,
					array(
						'item_type'    => $row['item_type'] ?? '',
						'item_id'      => isset( $row['item_id'] ) ? absint( $row['item_id'] ) : 0,
						'course_id'    => isset( $row['course_id'] ) ? absint( $row['course_id'] ) : 0,
						'user_id'      => isset( $row['user_id'] ) ? absint( $row['user_id'] ) : 0,
						'user_item_id' => $user_item_id,
					),
					$meta_for_item
				);

				$csv_row = array(
					$row['user_id'] ?? '',
					$row['display_name'] ?? '',
					$row['user_email'] ?? '',
					$row['course_id'] ?? '',
					$row['course_title'] ?? '',
					$item_type_label,
					$row['item_id'] ?? '',
					$row['item_title'] ?? '',
					$grade['points'],
				);

				if ( $include_max ) {
					$csv_row[] = $grade['max'];
				}
				if ( $include_percent ) {
					$csv_row[] = $grade['percent'];
				}
				if ( $include_status ) {
					$csv_row[] = $this->status_label( $row['status'] ?? '' );
					if ( function_exists( 'learn_press_get_graduation_text' ) && ! empty( $row['graduation'] ) ) {
						$csv_row[] = learn_press_get_graduation_text( (string) $row['graduation'] );
					} else {
						$csv_row[] = $row['graduation'] ?? '';
					}
				}

				$csv_row[] = $this->format_time_site_tz( $row['start_time'] ?? '' );
				$csv_row[] = $this->format_time_site_tz( $row['end_time'] ?? '' );

				if ( $include_raw_json ) {
					$csv_row[] = $row['result_json'] ?? '';
				}
				if ( $include_raw_meta ) {
					$csv_row[] = wp_json_encode( $meta_for_item );
				}

				fputcsv( $out, $csv_row );
			}

			$offset += $limit;
			if ( function_exists( 'flush' ) ) {
				flush();
			}
		}

		fclose( $out );
		exit;
	}
}

return LP_Addon_Evaluation_Report::instance();
