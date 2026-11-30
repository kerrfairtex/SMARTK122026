<?php
/**
 * PortalShell.inc.php
 *
 * Outputs the SmartCampus client markup inside RosarioSIS's normal
 * page chrome (Warehouse( 'header' ) has already run in SmartCampus.php
 * by the time Modules.php reaches this include; Warehouse( 'footer' )
 * runs after Modules.php returns).
 *
 * The *.html files are HTML fragments with no inline JavaScript: their
 * scripts live in assets/js/csp/modules/smartcampus/ and read the page
 * settings from <div id="smartcampus-boot" data-boot="...">, so the
 * pages pass the Content Security Policy (Warehouse.php). Keep it that
 * way: no inline <script> and no onclick="" attributes.
 *
 * @package SmartCampus
 * @since   1.0
 */
?>
<div id="smartcampus-root">
	<?php
	$client_path = __DIR__ . '/../client.html';

	if ( is_file( $client_path ) ) {
		readfile( $client_path );
	} else {
		echo '<p>SmartCampus client.html not found at ' . AttrEscape( $client_path ) . '</p>';
	}
	?>
</div>
