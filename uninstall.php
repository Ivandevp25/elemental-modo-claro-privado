<?php
/* Al eliminar el plugin desde WordPress se borran sus ajustes. */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'ea_tema_ajustes' );
