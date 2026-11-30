<?php
/**
 * DisciplineShell.inc.php — outputs the discipline.html fragment.
 * See PortalShell.inc.php.
 */
?>
<div id="smartcampus-root">
        <?php
        $client_path = __DIR__ . '/../discipline.html';
        if ( is_file( $client_path ) ) {
                readfile( $client_path );
        } else {
                echo '<p>discipline.html not found at ' . AttrEscape( $client_path ) . '</p>';
        }
        ?>
</div>
