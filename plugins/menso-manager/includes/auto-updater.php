<?php
/**
 * Module Auto-Updater Natif 1-Clic WordPress — Menso
 * Vérifie `updates.json` sur le serveur SaaS et intègre les mises à jour dans
 * `pre_set_site_transient_update_plugins` et `plugins_api`.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function menso_is_allowed_update_url( $url ) {
    $parsed = wp_parse_url( trim( (string) $url ) );
    if ( ! is_array( $parsed ) || 'https' !== strtolower( (string) ( $parsed['scheme'] ?? '' ) ) ) {
        return false;
    }
    $host = strtolower( (string) ( $parsed['host'] ?? '' ) );
    return 'menso.example' === $host || ( strlen( $host ) > 14 && '.menso.example' === substr( $host, -14 ) );
}

function menso_record_package_hash( $url, $sha256 ) {
    if ( ! menso_is_allowed_update_url( $url ) || ! preg_match( '/^[a-f0-9]{64}$/i', (string) $sha256 ) ) {
        return false;
    }
    $map = get_option( 'menso_expected_pkg_hashes', array() );
    if ( ! is_array( $map ) ) {
        $map = array();
    }
    $map[ (string) $url ] = strtolower( (string) $sha256 );
    update_option( 'menso_expected_pkg_hashes', array_slice( $map, -10, 10, true ), false );
    return true;
}

function menso_get_updates_manifest_url() {
    $hardware = get_option( 'menso_hardware', array() );
    $node_url = rtrim( (string) ( $hardware['node_endpoint'] ?? '' ), '/' );
    if ( '' === $node_url || ! menso_is_allowed_update_url( $node_url ) ) {
        $node_url = 'https://pizza.menso.example';
    }
    return $node_url . '/downloads/updates.json';
}

add_filter( 'upgrader_pre_download', 'menso_verify_package_sha256', 10, 3 );
function menso_verify_package_sha256( $reply, $package, $upgrader ) {
    $pkg_url = (string) $package;
    if ( false === strpos( $pkg_url, 'menso-manager.zip' ) && false === strpos( $pkg_url, 'menso-storefront.zip' ) ) {
        return $reply;
    }
    if ( ! menso_is_allowed_update_url( $pkg_url ) ) {
        return new WP_Error( 'untrusted_update_url', 'Source de mise à jour non autorisée (HTTPS *.menso.example requis).' );
    }
    $map      = get_option( 'menso_expected_pkg_hashes', array() );
    $expected = is_array( $map ) ? strtolower( (string) ( $map[ $pkg_url ] ?? '' ) ) : '';
    if ( ! preg_match( '/^[a-f0-9]{64}$/', $expected ) ) {
        return new WP_Error( 'missing_sha256', 'Empreinte SHA-256 absente dans updates.json — mise à jour bloquée par sécurité.' );
    }
    $tmp = download_url( $pkg_url );
    if ( is_wp_error( $tmp ) ) {
        return $tmp;
    }
    $actual = hash_file( 'sha256', $tmp );
    if ( ! $actual || ! hash_equals( $expected, strtolower( $actual ) ) ) {
        @unlink( $tmp );
        return new WP_Error( 'checksum_mismatch', 'Intégrité ZIP compromise (SHA-256 invalide) — installation annulée.' );
    }
    return $tmp;
}

function menso_fetch_updates_manifest( $force = false ) {
    $cache_key = 'menso_updates_manifest_' . sanitize_key( defined( 'MENSO_VERSION' ) ? MENSO_VERSION : '1' );
    if ( ! $force ) {
        $cached = get_transient( $cache_key );
        if ( is_array( $cached ) ) {
            return $cached;
        }
    }

    $url = menso_get_updates_manifest_url();
    $res = wp_remote_get( $url, array(
        'timeout'   => 8,
        'sslverify' => ( function_exists( 'menso_ssl_verify' ) ? menso_ssl_verify() : true ),
        'headers'   => array( 'Accept' => 'application/json' ),
    ) );
    if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
        return null;
    }

    $data = json_decode( wp_remote_retrieve_body( $res ), true );
    if ( ! is_array( $data ) ) {
        return null;
    }

    set_transient( $cache_key, $data, 6 * HOUR_IN_SECONDS );
    return $data;
}

add_filter( 'pre_set_site_transient_update_plugins', 'menso_check_plugin_update' );
function menso_check_plugin_update( $transient ) {
    if ( empty( $transient->checked ) || ! is_object( $transient ) ) {
        return $transient;
    }

    $manifest = menso_fetch_updates_manifest( false );
    $info     = is_array( $manifest['menso-manager'] ?? null ) ? $manifest['menso-manager'] : null;
    if ( ! $info || empty( $info['version'] ) || empty( $info['download_url'] ) ) {
        return $transient;
    }

    $plugin_file = 'menso-manager/menso-manager.php';
    $current_ver = defined( 'MENSO_VERSION' ) ? MENSO_VERSION : ( $transient->checked[ $plugin_file ] ?? '0.0.0' );

    if ( version_compare( (string) $info['version'], (string) $current_ver, '>' ) ) {
        $pkg_url  = (string) $info['download_url'];
        $pkg_hash = (string) ( $info['sha256'] ?? '' );
        if ( ! menso_record_package_hash( $pkg_url, $pkg_hash ) ) {
            return $transient;
        }
        $home_url         = menso_is_allowed_update_url( $info['homepage'] ?? '' ) ? (string) $info['homepage'] : 'https://pizza.menso.example/';
        $obj              = new stdClass();
        $obj->slug        = 'menso-manager';
        $obj->plugin      = $plugin_file;
        $obj->new_version = (string) $info['version'];
        $obj->url         = $home_url;
        $obj->package     = $pkg_url;
        $obj->tested      = (string) ( $info['tested'] ?? '6.7' );
        $obj->requires    = (string) ( $info['requires'] ?? '6.0' );
        $transient->response[ $plugin_file ] = $obj;
    } else {
        unset( $transient->response[ $plugin_file ] );
    }

    return $transient;
}

add_filter( 'plugins_api', 'menso_plugin_update_info', 20, 3 );
function menso_plugin_update_info( $result, $action, $args ) {
    if ( 'plugin_information' !== $action || empty( $args->slug ) || 'menso-manager' !== $args->slug ) {
        return $result;
    }

    $manifest = menso_fetch_updates_manifest( false );
    $info     = is_array( $manifest['menso-manager'] ?? null ) ? $manifest['menso-manager'] : null;
    if ( ! $info ) {
        return $result;
    }

    $res                = new stdClass();
    $res->name          = 'Menso — Suite Restaurant Tout-en-Un';
    $res->slug          = 'menso-manager';
    $res->version       = (string) ( $info['version'] ?? MENSO_VERSION );
    $res->author        = '<a href="https://www.linkedin.com/in/ernest-ozkale/" target="_blank" rel="noopener">Ernest OZKALE</a>';
    $res->homepage      = menso_is_allowed_update_url( $info['homepage'] ?? '' ) ? (string) $info['homepage'] : 'https://pizza.menso.example/';
    $res->download_link = menso_is_allowed_update_url( $info['download_url'] ?? '' ) ? (string) $info['download_url'] : '';
    $res->requires      = (string) ( $info['requires'] ?? '6.0' );
    $res->tested        = (string) ( $info['tested'] ?? '6.7' );
    $res->last_updated  = (string) ( $info['released_at'] ?? '' );
    $res->sections      = array(
        'description' => 'Pilotez votre restaurant sans commission depuis WordPress : commande en ligne, borne tactile, caisse POS, écran cuisine KDS, TV 4K, studio menu papier A4, SEO local, optimisation auto des photos et formation équipe.',
        'changelog'   => nl2br( esc_html( (string) ( $info['changelog'] ?? 'Améliorations et correctifs.' ) ) ),
    );
    return $res;
}

add_action( 'wp_ajax_menso_check_updates', 'menso_ajax_check_updates' );
function menso_ajax_check_updates() {
    check_ajax_referer( 'menso_ajax_nonce', 'nonce' );
    if ( ! current_user_can( 'update_plugins' ) ) {
        wp_send_json_error( array( 'message' => 'Permission insuffisante.' ), 403 );
    }

    delete_transient( 'menso_updates_manifest_v1' );
    delete_transient( 'menso_updates_manifest_' . sanitize_key( defined( 'MENSO_VERSION' ) ? MENSO_VERSION : '1' ) );
    delete_site_transient( 'update_plugins' );
    delete_site_transient( 'update_themes' );

    $manifest = menso_fetch_updates_manifest( true );
    if ( ! is_array( $manifest ) ) {
        wp_send_json_error( array( 'message' => 'Impossible de joindre le serveur de mises à jour (' . menso_get_updates_manifest_url() . ').' ), 502 );
    }

    if ( function_exists( 'wp_update_plugins' ) ) {
        wp_update_plugins();
    }
    if ( function_exists( 'wp_update_themes' ) ) {
        wp_update_themes();
    }

    $plugin_cur = defined( 'MENSO_VERSION' ) ? MENSO_VERSION : '0.0.0';
    $plugin_new = (string) ( $manifest['menso-manager']['version'] ?? $plugin_cur );
    $theme_obj  = wp_get_theme( 'menso-storefront' );
    $theme_cur  = $theme_obj->exists() ? (string) $theme_obj->get( 'Version' ) : '—';
    $theme_new  = (string) ( $manifest['menso-storefront']['version'] ?? $theme_cur );

    $has_update = version_compare( $plugin_new, $plugin_cur, '>' )
        || ( $theme_obj->exists() && version_compare( $theme_new, $theme_cur, '>' ) );

    wp_send_json_success( array(
        'has_update'   => $has_update,
        'plugin'       => array( 'current' => $plugin_cur, 'latest' => $plugin_new ),
        'theme'        => array( 'current' => $theme_cur, 'latest' => $theme_new ),
        'updates_url'  => admin_url( 'update-core.php' ),
        'message'      => $has_update
            ? 'Mise à jour disponible ! Plugin v' . $plugin_new . ' / Thème v' . $theme_new . ' — cliquez sur « Mises à jour WordPress » pour installer en 1 clic.'
            : '✓ Tout est à jour (Plugin v' . $plugin_cur . ' • Thème v' . $theme_cur . ').',
    ) );
}
