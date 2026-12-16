<?php

namespace OblioSoftware\Tests;

defined('OBLIO_TESTS') || exit;

use OblioSoftware\Products;

/**
 * Products::find(): how stock sync matches an Oblio product to a WooCommerce one.
 */
class ProductsFindTest extends TestCase {

    private function find(array $oblioProduct) {
        return (new Products())->find($oblioProduct + ['code' => '', 'name' => '']);
    }

    public function test_finds_by_sku(): void {
        $product = $this->makeProduct('Cu SKU', 10, '', 'OBLIO-SKU-1');

        $this->assertSame($product->get_id(), $this->find(['code' => 'OBLIO-SKU-1', 'name' => 'Alt nume'])->ID);
    }

    /** Imports that write postmeta directly leave wc_product_meta_lookup empty. */
    public function test_finds_by_sku_missing_from_the_lookup_table(): void {
        global $wpdb;
        $product = $this->makeProduct('Import direct', 10, '', 'OBLIO-SKU-2');
        $wpdb->delete($wpdb->wc_product_meta_lookup, ['product_id' => $product->get_id()]);
        $this->assertSame(0, (int) wc_get_product_id_by_sku('OBLIO-SKU-2'));

        $this->assertSame($product->get_id(), $this->find(['code' => 'OBLIO-SKU-2'])->ID);
    }

    public function test_finds_by_name_when_oblio_has_no_code(): void {
        $product = $this->makeProduct('Produs fara cod', 10);

        $this->assertSame($product->get_id(), $this->find(['name' => 'Produs fara cod'])->ID);
    }

    public function test_finds_by_name_when_the_code_is_unknown_and_the_product_has_no_sku(): void {
        $product = $this->makeProduct('Produs local fara SKU', 10);

        $this->assertSame($product->get_id(), $this->find(['code' => 'NECUNOSCUT', 'name' => 'Produs local fara SKU'])->ID);
    }

    /** Same name, different SKU: a different product, its stock must not be overwritten. */
    public function test_does_not_match_by_name_a_product_with_another_sku(): void {
        $this->makeProduct('Acelasi nume', 10, '', 'SKU-LOCAL');

        $this->assertNull($this->find(['code' => 'SKU-OBLIO', 'name' => 'Acelasi nume']));
    }

    public function test_trashed_products_are_ignored(): void {
        $product = $this->makeProduct('Sters', 10, '', 'OBLIO-SKU-3');
        wp_trash_post($product->get_id());

        $this->assertNull($this->find(['code' => 'OBLIO-SKU-3']));
    }
}
