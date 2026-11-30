<?php
/**
 * DisciplineLog.php — standalone discipline referral log.
 * Uses Ajax.php: discipline_list.
 *
 * @package SmartCampus
 * @since   1.2
 */

// Direct-access guard: this file requires the RosarioSIS bootstrap. If opened directly,
// route to the proper in-app entry instead of fatalling.
if ( ! function_exists( 'AllowUse' ) ) {
	if ( PHP_SAPI !== 'cli' ) {
		$modfunc = isset( $_REQUEST['modfunc'] ) && $_REQUEST['modfunc'] !== '' ? '&modfunc=' . urlencode( (string) $_REQUEST['modfunc'] ) : '';
		header( 'Location: ../Modules.php?modname=SmartCampus/' . basename( __FILE__ ) . $modfunc );
	}
	exit;
}

if ( ! isset( $_REQUEST['modfunc'] ) ) {
        $_REQUEST['modfunc'] = false;
}

if ( ! AllowUse() ) {
        exit;
}

$school_id = UserSchool();
$syear     = UserSyear();

switch ( $_REQUEST['modfunc'] ) {

        case 'list':
        default:

                // Page settings for the SmartCampus scripts, as data (not an inline
                // <script>) so the page passes the Content Security Policy.
                ?>
                <div id="smartcampus-boot" hidden data-boot="<?php echo AttrEscape( json_encode( [
                        'schoolId' => (int) $school_id,
                        'syear' => (int) $syear,
                        'ajaxUrl' => 'Modules.php?modname=SmartCampus/Ajax.php',
                        'token' => $_SESSION['token'],
                ] ) ); ?>"></div>
                <?php
                include 'includes/DisciplineShell.inc.php';

                break;
}
