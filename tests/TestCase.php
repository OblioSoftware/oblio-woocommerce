<?php

namespace OblioSoftware\Tests;

defined('OBLIO_TESTS') || exit;

use WC_Coupon;
use WC_Order;
use WC_Order_Item_Fee;
use WC_Order_Item_Shipping;
use WC_Product_Simple;
use WC_Tax;

/**
 * Thrown from the woocommerce_oblio_invoice_data filter to stop before the API call.
 */
class InvoiceCaptured extends \Exception {
    public $data;

    public function __construct(array $data) {
        parent::__construct('captured');
        $this->data = $data;
    }
}

abstract class TestCase extends \PHPUnit\Framework\TestCase {

    protected function setUp(): void {
        global $wpdb;
        parent::setUp();
        $wpdb->query('SET autocommit = 0');
        $wpdb->query('START TRANSACTION');
        wp_cache_flush();

        // plugin configured, independent of the local site's settings
        update_option('oblio_email', 'tests@example.com');
        update_option('oblio_api_secret', 'test-secret');
        update_option('oblio_cui', 'RO00000000');
        update_option('oblio_series_name', 'TST');
        update_option('oblio_series_name_proforma', 'TSP');
        update_option('oblio_use_stock', 0);
        update_option('oblio_gen_date', 1);
        update_option('oblio_auto_collect', 0);
        update_option('oblio_invoice_discount_in_product', 0);
        update_option('oblio_hide_description', 1);
        update_option('woocommerce_calc_taxes', 'no');
        update_option('woocommerce_prices_include_tax', 'no');
        update_option('woocommerce_tax_based_on', 'base');
        update_option('woocommerce_shipping_tax_class', 'inherit');
        update_option('woocommerce_default_country', 'RO:CT');
        update_option('woocommerce_currency', 'RON');
        update_option('woocommerce_price_num_decimals', 2);

        // guard: no test may reach the Oblio API when generating a document
        add_filter('woocommerce_oblio_invoice_data', function ($data) {
            throw new InvoiceCaptured($data);
        }, PHP_INT_MAX);
    }

    protected function tearDown(): void {
        global $wpdb;
        $wpdb->query('ROLLBACK');
        $wpdb->query('SET autocommit = 1');
        wp_cache_flush();
        remove_all_filters('woocommerce_oblio_invoice_data');
        parent::tearDown();
    }

    /**
     * Turns taxes on with a 21% standard and an 11% reduced rate.
     *
     * @return array{0: int, 1: int} standard and reduced rate ids
     */
    protected function enableTaxes(bool $pricesIncludeTax = false, string $standard = '21'): array {
        update_option('woocommerce_calc_taxes', 'yes');
        update_option('woocommerce_prices_include_tax', $pricesIncludeTax ? 'yes' : 'no');
        $std = $this->addTaxRate($standard, 'TVA', '');
        $red = $this->addTaxRate('11', 'TVA redus', 'reduced-rate', 0);
        return [$std, $red];
    }

    protected function addTaxRate(string $rate, string $name, string $class, int $shipping = 1): int {
        $id = WC_Tax::_insert_tax_rate([
            'tax_rate_country'  => 'RO',
            'tax_rate_state'    => '',
            'tax_rate'          => $rate,
            'tax_rate_name'     => $name,
            'tax_rate_priority' => 1,
            'tax_rate_compound' => 0,
            'tax_rate_shipping' => $shipping,
            'tax_rate_order'    => 0,
            'tax_rate_class'    => $class,
        ]);
        \WC_Cache_Helper::invalidate_cache_group('taxes');
        return (int) $id;
    }

    protected function makeProduct(string $name, $price, string $taxClass = '', string $sku = ''): WC_Product_Simple {
        $product = new WC_Product_Simple();
        $product->set_name($name);
        $product->set_regular_price((string) $price);
        $product->set_tax_status('taxable');
        $product->set_tax_class($taxClass);
        $product->set_status('private');
        if ($sku !== '') {
            $product->set_sku($sku);
        }
        $product->save();
        return $product;
    }

    /**
     * @param array $lines [[WC_Product, qty], ...]
     * @param array $opts  shipping, fee, coupon (percent), status, payment_method
     */
    protected function makeOrder(array $lines, array $opts = []): WC_Order {
        $order = wc_create_order();
        $order->set_billing_first_name('Client');
        $order->set_billing_last_name('Test');
        $order->set_billing_country('RO');
        $order->set_billing_state('CT');
        $order->set_billing_city('Constanta');
        $order->set_billing_email('client@example.com');
        $order->set_payment_method($opts['payment_method'] ?? 'bacs');
        foreach ($lines as [$product, $qty]) {
            $order->add_product($product, $qty);
        }
        if (!empty($opts['shipping'])) {
            $item = new WC_Order_Item_Shipping();
            $item->set_method_title('Curier');
            $item->set_method_id('flat_rate');
            $item->set_total($opts['shipping']);
            $order->add_item($item);
        }
        if (!empty($opts['fee'])) {
            $fee = new WC_Order_Item_Fee();
            $fee->set_name('Taxa ambalare');
            $fee->set_amount($opts['fee']);
            $fee->set_total($opts['fee']);
            $fee->set_tax_status('taxable');
            $order->add_item($fee);
        }
        $order->calculate_totals(true);
        if (!empty($opts['coupon'])) {
            $coupon = new WC_Coupon();
            $coupon->set_code('test' . wp_rand(10000, 99999));
            $coupon->set_discount_type('percent');
            $coupon->set_amount($opts['coupon']);
            $coupon->save();
            $order->apply_coupon($coupon->get_code());
        }
        if (!empty($opts['status'])) {
            $order->set_status($opts['status']);
        }
        $order->save();
        return wc_get_order($order->get_id());
    }

    /**
     * Runs _wp_oblio_generate_invoice() and returns the data it would send to Oblio.
     */
    protected function captureInvoiceData(int $orderId, array $options = []): array {
        try {
            $result = _wp_oblio_generate_invoice($orderId, $options);
        } catch (InvoiceCaptured $e) {
            return $e->data;
        }
        $this->fail('The invoice data was not built: ' . wp_json_encode($result));
    }

    /** Invoice total: product lines minus discount lines. */
    protected function invoiceTotal(array $data): float {
        $total = 0.0;
        foreach ($data['products'] as $line) {
            if (isset($line['discount'])) {
                $total -= (float) $line['discount'];
            } else {
                $total += (float) $line['price'] * (float) $line['quantity'];
            }
        }
        return round($total, 2);
    }

    /** @return array the first invoice line whose name contains $name */
    protected function line(array $data, string $name): array {
        foreach ($data['products'] as $line) {
            if (!isset($line['discount']) && strpos($line['name'], $name) !== false) {
                return $line;
            }
        }
        $this->fail("No invoice line named \"{$name}\"");
    }
}
