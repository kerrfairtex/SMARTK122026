<?php
/**
 * StudentList.php — students enrolled this school year.
 *
 * Search by name, username, student ID or LRN; filter by grade and section.
 * Teachers only see students scheduled in their own classes.
 * Server-rendered with no inline JavaScript, so it passes the
 * Content Security Policy plugin's rules.
 *
 * @package SmartCampus
 * @since   1.3
 */

// Direct-access guard: this file requires the RosarioSIS bootstrap.
if ( ! function_exists( 'AllowUse' ) ) {
	if ( PHP_SAPI !== 'cli' ) {
		header( 'Location: ../../Modules.php?modname=SmartCampus/' . basename( __FILE__ ) );
	}
	exit;
}

if ( ! AllowUse() ) {
	exit;
}

require_once 'ProgramFunctions/SmartCampusEnrollment.fnc.php';

const SMARTCAMPUS_STUDENT_LIST_PER_PAGE = 25;

/**
 * Link back to this page, keeping the current filters.
 *
 * @param array $filters search, grade_id, section_id.
 * @param int   $page    Page number.
 *
 * @return string Escaped URL.
 */
function SmartCampusStudentListUrl( array $filters, int $page ): string
{
	$query = array_filter( $filters + [ 'page' => $page ], fn( $value ) => $value !== '' && $value !== 0 );

	return URLEscape( 'Modules.php?modname=SmartCampus/StudentList.php' .
		( $query ? '&' . http_build_query( $query ) : '' ) );
}

$is_teacher = User( 'PROFILE' ) === 'teacher';

$filters = [
	'search' => mb_substr( trim( (string) ( $_REQUEST['search'] ?? '' ) ), 0, 100 ),
	'grade_id' => (int) ( $_REQUEST['grade_id'] ?? 0 ),
	'section_id' => (int) ( $_REQUEST['section_id'] ?? 0 ),
];

$page = max( 1, (int) ( $_REQUEST['page'] ?? 1 ) );

DrawHeader( ProgramTitle() );

$conn = db_start( false );

$result = null;
$sections = [];

if ( $conn !== false ) {
	try {
		$context = SmartCampusSchoolContext( $conn );

		// Sections belong to a grade, so only offer them once a grade is chosen.
		if ( $filters['grade_id'] > 0 ) {
			$sections = SmartCampusGradeSections( $conn, $context, $filters['grade_id'] );
		}

		if ( ! isset( $sections[ $filters['section_id'] ] ) ) {
			$filters['section_id'] = 0;
		}

		$result = SmartCampusListStudents(
			$conn,
			$filters['search'],
			$filters['grade_id'],
			$page,
			SMARTCAMPUS_STUDENT_LIST_PER_PAGE,
			$is_teacher ? (int) User( 'STAFF_ID' ) : 0,
			$filters['section_id']
		);
	} catch ( Exception $e ) {
		$result = null;
	}
}

if ( ! $result ) {
	echo ErrorMessage( [ _( 'Could not load the student list. Please try again.' ) ] );

	return;
}

// Filters (GET form: RosarioSIS loads it in place, like its own search forms).
?>
<form action="<?php echo URLEscape( 'Modules.php?modname=SmartCampus/StudentList.php' ); ?>" method="GET" class="sc-student-filters">
	<input type="hidden" name="modname" value="SmartCampus/StudentList.php">
	<label>
		<?php echo _( 'Search' ); ?>
		<input type="search" name="search" value="<?php echo AttrEscape( $filters['search'] ); ?>"
			placeholder="<?php echo AttrEscape( _( 'Name, username, ID or LRN' ) ); ?>" maxlength="100">
	</label>
	<label>
		<?php echo _( 'Grade Level' ); ?>
		<select name="grade_id">
			<option value="0"><?php echo _( 'All' ); ?></option>
			<?php foreach ( $result['grades'] as $grade ) : ?>
				<option value="<?php echo (int) $grade['id']; ?>"<?php echo $grade['id'] === $filters['grade_id'] ? ' selected' : ''; ?>>
					<?php echo htmlspecialchars( $grade['title'], ENT_QUOTES ); ?>
				</option>
			<?php endforeach; ?>
		</select>
	</label>
	<?php if ( $sections ) : ?>
		<label>
			<?php echo _( 'Section' ); ?>
			<select name="section_id">
				<option value="0"><?php echo _( 'All' ); ?></option>
				<?php foreach ( $sections as $section_id => $section ) : ?>
					<option value="<?php echo (int) $section_id; ?>"<?php echo $section_id === $filters['section_id'] ? ' selected' : ''; ?>>
						<?php echo htmlspecialchars( $section['name'], ENT_QUOTES ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</label>
	<?php endif; ?>
	<?php echo Buttons( _( 'Search' ) ); ?>
	<?php if ( $filters['search'] !== '' || $filters['grade_id'] ) : ?>
		<a href="<?php echo SmartCampusStudentListUrl( [], 1 ); ?>"><?php echo _( 'Clear' ); ?></a>
	<?php endif; ?>
</form>
<?php

$total = (int) $result['total_count'];

DrawHeader( sprintf( ngettext( '%d student', '%d students', $total ), $total ) );

if ( ! $result['students'] ) {
	echo '<p>' . ( $filters['search'] !== '' || $filters['grade_id']
		? _( 'No students match these filters.' )
		: _( 'No students are enrolled this school year yet.' ) ) . '</p>';

	return;
}
?>
<div class="sc-student-table-wrap">
<table class="widefat width-100p">
	<caption class="a11y-hidden"><?php echo _( 'Enrolled students' ); ?></caption>
	<thead>
		<tr>
			<th scope="col"><?php echo _( 'Student' ); ?></th>
			<th scope="col"><?php echo _( 'LRN' ); ?></th>
			<th scope="col"><?php echo _( 'Grade Level' ); ?></th>
			<th scope="col"><?php echo _( 'Section' ); ?></th>
			<th scope="col"><?php echo _( 'Student ID' ); ?></th>
			<th scope="col"><?php echo _( 'Enrolled' ); ?></th>
		</tr>
	</thead>
	<tbody>
	<?php foreach ( $result['students'] as $student ) : ?>
		<tr>
			<td>
				<a href="<?php echo URLEscape( 'Modules.php?modname=Students/Student.php&student_id=' . (int) $student['id'] ); ?>">
					<?php echo htmlspecialchars( $student['name'], ENT_QUOTES ); ?>
				</a>
			</td>
			<td><?php echo htmlspecialchars( $student['lrn'], ENT_QUOTES ); ?></td>
			<td><?php echo htmlspecialchars( $student['grade'], ENT_QUOTES ); ?></td>
			<td><?php echo htmlspecialchars( $student['section'], ENT_QUOTES ); ?></td>
			<td><?php echo (int) $student['id']; ?></td>
			<td><?php echo $student['enrolled_on'] !== '' ? ProperDate( $student['enrolled_on'] ) : ''; ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
</div>
<?php

if ( $result['total_pages'] > 1 ) :
	$current = (int) $result['page'];
	?>
	<nav class="sc-student-pages" aria-label="<?php echo AttrEscape( _( 'Pages' ) ); ?>">
		<?php if ( $current > 1 ) : ?>
			<a href="<?php echo SmartCampusStudentListUrl( $filters, $current - 1 ); ?>">&larr; <?php echo _( 'Previous' ); ?></a>
		<?php endif; ?>
		<span><?php echo sprintf( _( 'Page %d of %d' ), $current, (int) $result['total_pages'] ); ?></span>
		<?php if ( $current < $result['total_pages'] ) : ?>
			<a href="<?php echo SmartCampusStudentListUrl( $filters, $current + 1 ); ?>"><?php echo _( 'Next' ); ?> &rarr;</a>
		<?php endif; ?>
	</nav>
	<?php
endif;
