<?php
/** Removes the plugin's settings, log and daily counters when it is deleted from wp-admin. */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
global $wpdb;
delete_option( 'stb_settings' );
delete_option( 'stb_log' );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'stb\\_count\\_%' OR option_name LIKE 'stb\\_spend\\_%' OR option_name LIKE '\\_transient\\_stb\\_ip\\_%' OR option_name LIKE '\\_transient\\_timeout\\_stb\\_ip\\_%'" ); // phpcs:ignore WordPress.DB
