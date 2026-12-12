<?php
/**
 * Deinstallation: entfernt nur die eigenen Einstellungen des Plugins
 * (Protokoll, Sperre, Berichte, Durchgang). Importierte Seiten, Templates, Formulare und
 * ihre Post-Metas bleiben erhalten; sie gehören zur Website, und die Metas
 * halten importierte Inhalte bei einer Neuinstallation wiedererkennbar.
 *
 * @package bebuilder-seiten-import
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'bsi_protokoll' );
delete_option( 'bsi_import.lock' );
delete_option( 'bsi_einstellungen_vorher' );
delete_option( 'bsi_durchgang' );
foreach ( get_users( array( 'fields' => 'ID' ) ) as $bsi_nutzer ) {
	delete_transient( 'bsi_bericht_' . $bsi_nutzer );
}
