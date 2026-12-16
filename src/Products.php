<?php

namespace OblioSoftware;

use Exception;
use WC_Product;
use WP_Query;

class Products {
    /**
     *  Finds product if it exists
     *  @param array $data
     *  @return object $post
     */
    public function find($data) {
        $code = trim((string) ($data['code'] ?? ''));
        if ($code !== '') {
            $product_id = (int) wc_get_product_id_by_sku($code);
            if ($product_id === 0) {
                // wc_get_product_id_by_sku() reads wc_product_meta_lookup, which is empty
                // for products whose meta was written directly (imports, older code)
                $product_id = $this->findIdBySkuMeta($code);
            }
            if ($product_id > 0) {
                return $this->get($product_id);
            }
        }

        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            return null;
        }

        // by name, but only products without a SKU: one with a different SKU is a different product
        $query = new WP_Query([
            'post_type'      => 'product',
            'post_status'    => ['publish', 'private', 'draft', 'pending', 'future'], // like the SKU lookup: any but trash
            'title'          => $name,
            'posts_per_page' => 1,
            'no_found_rows'  => true,
            'meta_query'     => [
                'relation' => 'OR',
                ['key' => '_sku', 'compare' => 'NOT EXISTS'],
                ['key' => '_sku', 'value' => ''],
            ],
        ]);
        return !empty($query->post) ? $query->post : null;
    }

    /**
     * @param string $sku
     * @return int product or variation id, 0 if not found
     */
    protected function findIdBySkuMeta($sku) {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p " .
            "INNER JOIN {$wpdb->postmeta} m ON (m.post_id = p.ID AND m.meta_key = '_sku') " .
            "WHERE m.meta_value = %s AND p.post_type IN ('product', 'product_variation') AND p.post_status <> 'trash' " .
            "ORDER BY p.ID ASC LIMIT 1",
            $sku
        ));
    }
    
    /**
     *  Finds product by id
     *  @param int $product_id
     *  @return object $post
     */
    public function get($product_id) {
        return get_post($product_id);
    }
    
    /**
     *  Insert product
     *  @param array $data
     *  @param array $ordersQty
     *  @return void
     */
    public function insert($data, $ordersQty = []) {
        if (empty($data['name']) || empty($data['price'])) {
            return;
        }
        $post = array(
            'post_author'   => get_current_user_id(),
            'post_content'  => $data['description'],
            'post_excerpt'  => $data['description'],
            'post_status'   => 'publish',
            'post_title'    => $data['name'],
            'post_parent'   => '',
            'post_type'     => 'product',
        );

        // Create post
        $post_id = wp_insert_post($post);
        if ($post_id === 0) {
            return;
        }
        
        switch ((int) $data['vatPercentage']) {
            case  9: $_tax_class = 'reduced-rate'; break;
            case  0: $_tax_class = 'zero-rate'; break;
            default: $_tax_class = '';
        }
        
        update_post_meta($post_id, '_visibility', 'visible');
        update_post_meta($post_id, '_stock_status', 'instock');
        update_post_meta($post_id, 'total_sales', '0');
        update_post_meta($post_id, '_downloadable', 'no');
        update_post_meta($post_id, '_virtual', 'no');
        update_post_meta($post_id, '_purchase_note', '');
        update_post_meta($post_id, '_featured', 'no');
        update_post_meta($post_id, '_weight', '');
        update_post_meta($post_id, '_length', '');
        update_post_meta($post_id, '_width', '');
        update_post_meta($post_id, '_height', '');
        update_post_meta($post_id, '_sku', isset($data['code']) ? $data['code'] : '');
        update_post_meta($post_id, '_product_attributes', array());
        update_post_meta($post_id, '_tax_status', 'taxable');
        update_post_meta($post_id, '_tax_class', $_tax_class);
        update_post_meta($post_id, '_regular_price', $data['price']);
        update_post_meta($post_id, '_sale_price', '');
        update_post_meta($post_id, '_sale_price_dates_from', '');
        update_post_meta($post_id, '_sale_price_dates_to', '');
        update_post_meta($post_id, '_price', $data['price']);
        update_post_meta($post_id, '_sold_individually', '');
        update_post_meta($post_id, '_manage_stock', isset($data['quantity']) ? 'yes' : 'no');
        update_post_meta($post_id, '_backorders', 'no');
        update_post_meta($post_id, '_stock', isset($data['quantity']) ? $data['quantity'] : '');
    }
    
    /**
     *  Update product
     *  @param int $product_id
     *  @param array $data
     *  @param array $ordersQty
     *  @return void
     */
    public function update($product_id, $data, $ordersQty = []) {
        $post = $this->get($product_id);

        if ($post) {
            $post_id = $post->ID;
            
            switch ((int) $data['vatPercentage']) {
                case  9: $_tax_class = 'reduced-rate'; break;
                case  0: $_tax_class = 'zero-rate'; break;
                default: $_tax_class = '';
            }
            $meta = get_post_meta($post_id);
            if ($meta['_manage_stock'][0] !== 'yes') {
                return;
            }
            
            $package_number = 0;
            if ($post->post_type === 'product_variation') {
                if (!empty($meta['cfwc_package_number'][0])) {
                    $package_number = (int) $meta['cfwc_package_number'][0];
                } else {
                    $parent_id = $post->post_parent;
                    $package_number = (int) get_post_meta($parent_id, 'custom_package_number', true);
                }
            } else if (!empty($meta['custom_package_number'][0])) {
                $package_number = (int) $meta['custom_package_number'][0];
            }
            
            if ($package_number === 0) { // not set
                $package_number = 1;
            }

            $price = floatval($data['price']);
            $vatPercentage = floatval($data['vatPercentage']);
            
            $oblioHasVat = (bool)$data['vatIncluded'];
            $wcPricesIncludeTax = wc_prices_include_tax();

            if ($oblioHasVat && !$wcPricesIncludeTax) {
                    $price = $price / (1 + $vatPercentage / 100);
            } elseif (!$oblioHasVat && $wcPricesIncludeTax) {
                $price = $price * (1 + $vatPercentage / 100);
            }
            
            // $price = floatval($data['price']);
            // if (!$data['vatIncluded']) {
            //     $price *= 1 + (floatval($data['vatPercentage']) / 100);
            // }
            
            $stock_quantity = isset($data['quantity']) ? floor($data['quantity'] / $package_number) : '';

            // stock adjusments for orders
            if (isset($ordersQty[$post_id])) {
                $stock_quantity -= $ordersQty[$post_id];
            }

            $stock_status   = $stock_quantity > 0 ? 'instock' : 'outofstock';
			$oblio_update_price = get_option('oblio_update_price') == 1;

            // update_post_meta($post_id, '_sku', isset($data['code']) ? $data['code'] : '');
            // update_post_meta($post_id, '_tax_class', $_tax_class);
            if ($oblio_update_price) {
                update_post_meta($post_id, '_regular_price', $price * $package_number);
                update_post_meta($post_id, '_price', $price * $package_number);
				update_post_meta($post_id, '_sale_price', "");
            }
            // update_post_meta($post_id, '_manage_stock', isset($data['quantity']) ? 'yes' : 'no');
            update_post_meta($post_id, '_stock', $stock_quantity);
            update_post_meta($post_id, '_stock_status', $stock_status);

            try {
                $terms = [];
                foreach (wp_get_post_terms($post_id, 'product_visibility') as $WP_Term) {
                    if ('outofstock' === $WP_Term->name) {
                        continue;
                    }
                    $terms[] = $WP_Term->name;
                }

                if ($stock_status === 'outofstock') {
                    $terms[] = 'outofstock';
                }

                $product = new WC_Product($post_id);
                $product->set_stock_quantity($stock_quantity);
                $product->set_stock_status($stock_status);
                if ($oblio_update_price) {
					$product->set_price($price * $package_number);
					$product->set_regular_price($price * $package_number);
					$product->set_sale_price("");
				}

                if (!is_wp_error(wp_set_post_terms($post_id, $terms, 'product_visibility', false))) {
                    do_action('woocommerce_product_set_visibility', $post_id, $product->get_catalog_visibility());
                }
            } catch (\Exception $e) {
                // 
            }
        }
    }
    
    /**
     *  Delete product
     *  @param int $product_id
     *  @return void
     */
    public function delete($product_id) {
        wp_delete_post($product_id, true);
    }

    /**
     * Retrive a list of product quantities from orders
     * @param array $options
     * @return array [product_id => quantity]
     */
    public function getOrdersQty($options = []) {
        global $wpdb, $table_prefix;

        $options['where'] = isset($options['where'])
            ? ' AND ' . (is_array($options['where']) ? implode(' AND ', $options['where']) : $options['where'])
            : '';

        $sql = "SELECT p.ID, CONCAT('{', GROUP_CONCAT(CONCAT('\"', woim.meta_key, '\"', ':', '\"', woim.meta_value, '\"')), '}') AS info FROM `{$table_prefix}wc_orders` p " .
            "JOIN {$table_prefix}woocommerce_order_items woi ON(woi.order_id = p.ID AND woi.order_item_type = 'line_item') " . 
            "JOIN {$table_prefix}woocommerce_order_itemmeta woim ON(woim.order_item_id = woi.order_item_id AND woim.meta_key IN('_product_id', '_qty', '_variation_id')) " . 
            "WHERE p.`type` = 'shop_order' {$options['where']}
            GROUP BY woi.order_item_id";

        $products = [];
        $result = $wpdb->get_results($sql);
        foreach ($result as $item) {
            $info = json_decode($item->info, true);
            $item_id = intval($info['_variation_id']) === 0 ? $info['_product_id'] : $info['_variation_id'];
            if (!isset($products[$item_id])) {
                $products[$item_id] = 0;
            }
            $products[$item_id] += (int) $info['_qty'];
        }
        return $products;
    }
}
