<?php
/**
 * EnrollmentShell.inc.php — outputs the enrollment.html fragment.
 * See PortalShell.inc.php.
 */
?>
<div id="smartcampus-root">
        <?php
        $client_path = __DIR__ . '/../enrollment.html';
        if ( is_file( $client_path ) ) {
                readfile( $client_path );
        } else {
                echo '<p>enrollment.html not found at ' . AttrEscape( $client_path ) . '</p>';
        }
        ?>
</div>
