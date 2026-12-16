<?php

namespace OblioSoftware\Tests;

defined('OBLIO_TESTS') || exit;

/**
 * The invoice data sent to Oblio: totals must match the order and each line
 * must carry the VAT rate WooCommerce charged.
 */
class InvoiceDataTest extends TestCase {

    public function test_without_taxes_totals_match_and_no_vat_is_sent(): void {
        $order = $this->makeOrder([
            [$this->makeProduct('Produs A', 100), 2],
            [$this->makeProduct('Produs B', 49.99), 1],
        ], ['shipping' => 15]);

        $data = $this->captureInvoiceData($order->get_id());

        $this->assertSame((float) $order->get_total(), $this->invoiceTotal($data));
        foreach ($data['products'] as $line) {
            $this->assertNull($line['vatPercentage'] ?? null);
        }
    }

    public function test_mixed_rates_shipping_fee_and_coupon(): void {
        $this->enableTaxes();
        $order = $this->makeOrder([
            [$this->makeProduct('Standard', 100), 2],
            [$this->makeProduct('Redus', 40, 'reduced-rate'), 3],
        ], ['shipping' => 20, 'fee' => 5, 'coupon' => 10]);

        $data = $this->captureInvoiceData($order->get_id());

        $this->assertSame((float) $order->get_total(), $this->invoiceTotal($data));
        $this->assertEquals(21, $this->line($data, 'Standard')['vatPercentage']);
        $this->assertEquals(11, $this->line($data, 'Redus')['vatPercentage']);
        $this->assertEquals(21, $this->line($data, 'Transport')['vatPercentage']);
        $this->assertEquals(21, $this->line($data, 'Taxa ambalare')['vatPercentage']);
    }

    public function test_prices_including_tax(): void {
        $this->enableTaxes(true);
        $order = $this->makeOrder([
            [$this->makeProduct('Cu TVA 21', 121), 1],
            [$this->makeProduct('Cu TVA 11', 11.10, 'reduced-rate'), 2],
        ], ['shipping' => 12.10]);

        $data = $this->captureInvoiceData($order->get_id());

        $this->assertSame((float) $order->get_total(), $this->invoiceTotal($data));
        $this->assertEquals(21, $this->line($data, 'Cu TVA 21')['vatPercentage']);
        $this->assertEquals(11, $this->line($data, 'Cu TVA 11')['vatPercentage']);
    }

    /** round(tax / net * 100) gave 20% for 0.02 / 0.10 */
    public function test_small_amount_keeps_the_real_rate(): void {
        $this->enableTaxes();
        $order = $this->makeOrder([[$this->makeProduct('Mic', 0.10), 1]]);

        $data = $this->captureInvoiceData($order->get_id());

        $this->assertEquals(21, $this->line($data, 'Mic')['vatPercentage']);
    }

    /** An order placed before a rate change is invoiced at the rate it was charged. */
    public function test_rate_saved_on_the_order_wins_over_the_current_rate(): void {
        [$std] = $this->enableTaxes(false, '19');
        $order = $this->makeOrder([[$this->makeProduct('Vechi', 100), 1]]);
        $this->assertSame(19.0, (float) $order->get_total_tax());

        \WC_Tax::_update_tax_rate($std, ['tax_rate' => '21']);
        \WC_Cache_Helper::invalidate_cache_group('taxes');

        $data = $this->captureInvoiceData($order->get_id());

        $this->assertEquals(19, $this->line($data, 'Vechi')['vatPercentage']);
    }

    /** The rounding line used to take the VAT of whichever line was processed last. */
    public function test_rounding_line_gets_the_majority_rate(): void {
        $this->enableTaxes();
        $order = $this->makeOrder([
            [$this->makeProduct('Majoritar', 300), 1],
            [$this->makeProduct('Minoritar', 10, 'reduced-rate'), 1], // processed last
        ]);
        $order->set_total((float) $order->get_total() + 0.03);
        $order->save();

        $data = $this->captureInvoiceData($order->get_id());

        $rounding = $this->line($data, 'Alte taxe');
        $this->assertEqualsWithDelta(0.03, (float) $rounding['price'], 0.001);
        $this->assertEquals(21, $rounding['vatPercentage']);
        $this->assertSame((float) $order->get_total(), $this->invoiceTotal($data));
    }

    public function test_zero_value_order_is_refused(): void {
        $order = $this->makeOrder([[$this->makeProduct('Gratuit', 0), 1]]);

        $result = _wp_oblio_generate_invoice($order->get_id());

        $this->assertSame('Comanda are valoare 0.00', $result['error'] ?? null);
    }
}
