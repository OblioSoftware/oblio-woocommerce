<?php

namespace OblioSoftware;

use WC_Order;
use Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore;

class Order extends WC_Order {
    public function get_data_info($key_name) {
        $data = get_post_meta($this->get_id(), $key_name, true);

        if (empty($data) && method_exists($this, 'get_meta')) {
            return $this->get_meta($key_name);
        }

        return $data;
    }

    public function set_data_info($key_name, $value) {
        if (method_exists($this, 'update_meta_data')) {
            $this->add_meta_data($key_name, $value, true);
            return;
        }

        update_post_meta($this->get_id(), $key_name, $value);
    }

    public function get_data_info_array() {
        $data = [];
        $temp = $this->get_meta_data();
        foreach ($temp as $tmp) {
            if (!isset($data[$tmp->key])) {
                $data[$tmp->key] = [];
            }
            $data[$tmp->key][] = $tmp->value;
        }

        $data = array_merge($data, get_post_meta($this->get_id()));

        return $data;
    }

    public function select_for_update() {
        global $wpdb;
        $order_table = self::get_orders_table_name();
        $id = (int) $this->get_id();
        $sql = "SELECT id FROM `{$order_table}` WHERE id={$id} FOR UPDATE";
        return $wpdb->get_row($sql);
    }

    public static function get_order_by_proforma($seriesName, $number) {
        global $wpdb;
        if ((!is_string($seriesName) && !is_int($seriesName)) || $seriesName === ''
            || (!is_string($number) && !is_int($number)) || $number === '') {
            return null;
        }

        $field_name = self::get_meta_table_field_name();
        $order_meta_table = self::get_meta_table_name();

        $sql = "SELECT pma.{$field_name} AS id FROM `{$order_meta_table}` pma " .
            "JOIN `{$order_meta_table}` pmb ON(pma.{$field_name}=pmb.{$field_name} AND pma.meta_key='oblio_proforma_series_name' AND pmb.meta_key='oblio_proforma_number') " .
            "WHERE pma.meta_value=%s AND pmb.meta_value=%s " .
            "LIMIT 1";
        $result = $wpdb->get_row($wpdb->prepare($sql, $seriesName, $number));
        if ($result === null) {
            return null;
        }
        return new self($result->id);
    }

    public static function get_last_invoiced_order_id($type) {
        global $wpdb;

        $order_meta_table = self::get_meta_table_name();
        $order_meta_field = self::get_meta_table_field_name();
        $number_key = 'oblio_' . $type . '_number';

        // numeric sort: as strings "9" > "10"
        $sql = $wpdb->prepare(
            "SELECT {$order_meta_field} FROM `{$order_meta_table}` WHERE meta_key=%s AND meta_value<>'' " .
            "ORDER BY CAST(`meta_value` AS UNSIGNED) DESC, {$order_meta_field} DESC LIMIT 1",
            $number_key
        );
        return $wpdb->get_var($sql);
    }

    public static function get_meta_table_name() {
        global $wpdb;
        return self::custom_tables_enabled() ? OrdersTableDataStore::get_meta_table_name() : $wpdb->postmeta;
    }

    public static function get_orders_table_name() {
        global $wpdb;
        return self::custom_tables_enabled() ? OrdersTableDataStore::get_orders_table_name() : $wpdb->posts;
    }

    public static function get_meta_table_field_name() {
        return self::custom_tables_enabled() ? 'order_id' : 'post_id';
    }

    public static function custom_tables_enabled() {
        return get_option('woocommerce_custom_orders_table_enabled') === 'yes';
    }
}