<?php

function _oblio_read_update_response($remote) {
    if (wp_remote_retrieve_response_code($remote) != 200) {
        return null;
    }

    $response = json_decode(wp_remote_retrieve_body($remote));
    if (!is_object($response)
        || !is_string($response->version ?? null) || $response->version === ''
        || !is_string($response->requires ?? null) || $response->requires === ''
        || !is_string($response->download_url ?? null) || $response->download_url === '') {
        return null;
    }

    return $response;
}

function _oblio_get_update_info() {
    $response = _oblio_read_update_response(get_transient('oblio_update'));
    if ($response !== null) {
        return $response;
    }

    $remote = wp_remote_get('https://obliosoftware.github.io/builds/woocommerce/info.json', [
        'timeout' => 1,
        'headers' => ['Accept' => 'application/json'],
    ]);
    $response = _oblio_read_update_response($remote);
    if ($response !== null) {
        set_transient('oblio_update', $remote, 43200);
    }

    return $response;
}

add_filter('plugins_api', '_oblio_plugin_info', 20, 3);

function _oblio_plugin_info($res, $action, $args) {
    if ($action !== 'plugin_information' || ($args->slug ?? '') !== 'woocommerce-oblio') {
        return $res;
    }

    $remote = _oblio_get_update_info();
    if ($remote === null) {
        return $res;
    }

    $res = new stdClass();
    $res->name = $remote->name ?? 'WooCommerce Oblio';
    $res->slug = 'woocommerce-oblio';
    $res->version = $remote->version;
    $res->tested = $remote->tested ?? '';
    $res->requires = $remote->requires;
    $res->author = '<a href="https://www.oblio.eu">Oblio Software</a>';
    $res->author_profile = 'https://www.oblio.eu';
    $res->download_link = $remote->download_url;
    $res->trunk = $remote->download_url;
    $res->requires_php = $remote->requires_php ?? '';
    $res->last_updated = $remote->last_updated ?? '';
    $res->sections = [
        'description' => $remote->sections->description ?? '',
        'installation' => $remote->sections->installation ?? '',
        'changelog' => $remote->sections->changelog ?? '',
    ];

    if (!empty($remote->sections->screenshots)) {
        $res->sections['screenshots'] = $remote->sections->screenshots;
    }

    return $res;
}

add_filter('site_transient_update_plugins', '_oblio_push_update', 1000);

function _oblio_push_update($transient) {
    if (!is_object($transient) || OBLIO_VERSION === '[PLUGIN_VERSION]') {
        return $transient;
    }

    $response = _oblio_get_update_info();
    if ($response === null
        || !version_compare(OBLIO_VERSION, $response->version, '<')
        || !version_compare($response->requires, get_bloginfo('version'), '<')) {
        return $transient;
    }

    $res = new stdClass();
    $res->slug = 'woocommerce-oblio';
    $res->url = $response->url ?? '';
    $res->plugin = 'woocommerce-oblio/woocommerce-oblio.php';
    $res->new_version = $response->version;
    $res->tested = $response->tested ?? '';
    $res->package = $response->download_url;
    $res->icons = (array) ($response->icons ?? []);
    $res->banners = (array) ($response->banners ?? []);
    if (!is_array($transient->response ?? null)) {
        $transient->response = [];
    }
    $transient->response[$res->plugin] = $res;
    $transient->checked[$res->plugin] = $response->version;
    return $transient;
}
