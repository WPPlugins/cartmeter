<?php
/**
 * Removes the settings when the plugin is deleted, if the shop owner asked for it (Help tab).
 *
 * @package FreeShippingProgressBar
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$fspbar_options = get_option( 'fspbar_options', array() );
if ( is_array( $fspbar_options ) && ! empty( $fspbar_options['delete_data'] ) ) {
	delete_option( 'fspbar_options' );
}
