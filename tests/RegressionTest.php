<?php

namespace OblioSoftware\Tests;

defined('OBLIO_TESTS') || exit;

use OblioSoftware\Order;

/**
 * Bugs that were fixed, so they don't come back.
 */
class RegressionTest extends TestCase {

    /** A document already issued: seriesName and number were swapped. */
    public function test_existing_document_returns_series_and_number_in_place(): void {
        $order = $this->makeOrder([[$this->makeProduct('Emis', 10), 1]]);
        $order->update_meta_data('oblio_invoice_series_name', 'TST');
        $order->update_meta_data('oblio_invoice_number', '0042');
        $order->update_meta_data('oblio_invoice_link', 'https://www.oblio.eu/utils/show_file/?id=1');
        $order->save();

        $result = _wp_oblio_generate_invoice($order->get_id());

        $this->assertSame('TST', $result['seriesName']);
        $this->assertSame('0042', $result['number']);
    }

    public function test_stored_link_outside_oblio_is_refused(): void {
        $order = $this->makeOrder([[$this->makeProduct('Emis', 10), 1]]);
        $order->update_meta_data('oblio_invoice_link', 'https://attacker.example/inv');
        $order->save();

        $result = _wp_oblio_generate_invoice($order->get_id());

        $this->assertArrayHasKey('error', $result);
    }

    /** @dataProvider document_urls */
    public function test_document_url_accepts_only_oblio_https($url, string $expected): void {
        $this->assertSame($expected, _wp_oblio_document_url($url));
    }

    public function document_urls(): array {
        $ok = 'https://www.oblio.eu/utils/show_file/?id=1';
        return [
            'oblio https'   => [$ok, $ok],
            'oblio http'    => ['http://www.oblio.eu/utils/show_file/?id=1', ''],
            'other host'    => ['https://attacker.example/x', ''],
            'lookalike'     => ['https://www.oblio.eu.attacker.example/x', ''],
            'credentials'   => ['https://user:pass@www.oblio.eu/x', ''],
            'javascript'    => ['javascript:alert(1)', ''],
            'not a string'  => [['x'], ''],
        ];
    }

    /** Invoice numbers were sorted as strings: "9" came after "10". */
    public function test_last_invoiced_order_sorts_numbers_numerically(): void {
        $ids = [];
        foreach (['9', '10', '2'] as $number) {
            $order = $this->makeOrder([[$this->makeProduct('Nr ' . $number, 10), 1]]);
            $order->update_meta_data('oblio_invoice_number', $number);
            $order->save();
            $ids[$number] = $order->get_id();
        }

        $this->assertSame($ids['10'], (int) Order::get_last_invoiced_order_id('invoice'));
    }

    /** The Reg. Com. lookup matched any meta key ending in "rc", e.g. utm_src. */
    public function test_reg_com_lookup_ignores_keys_that_merely_end_in_rc(): void {
        $order = $this->makeOrder([[$this->makeProduct('RC', 10), 1]]);
        $order->update_meta_data('_wc_order_attribution_utm_src', 'google');
        $order->save();
        $this->assertSame('', _wp_oblio_find_client_data('rc', new Order($order->get_id())));

        $order->update_meta_data('_billing_rc', 'J13/123/2020');
        $order->save();
        $this->assertSame('J13/123/2020', _wp_oblio_find_client_data('rc', new Order($order->get_id())));
    }

    /** [issue_date] in the email used the order date instead of the document date. */
    public function test_email_uses_the_document_issue_date(): void {
        update_option('oblio_invoice_send_email_subject', 'Factura');
        update_option('oblio_invoice_send_email_message', 'Emisa [issue_date], scadenta [due_date]');
        update_option('oblio_invoice_due', 5);
        $order = $this->makeOrder([[$this->makeProduct('Mail', 10), 1]]);
        $order->set_date_created('2026-01-10 10:00:00');
        $order->update_meta_data('oblio_invoice_series_name', 'TST');
        $order->update_meta_data('oblio_invoice_number', '1');
        $order->update_meta_data('oblio_invoice_link', 'https://www.oblio.eu/utils/show_file/?id=1');
        $order->update_meta_data('oblio_invoice_date', '2026-02-20');
        $order->save();

        $sent = null;
        add_filter('pre_wp_mail', function ($short, $atts) use (&$sent) {
            $sent = $atts;
            return true; // don't send
        }, 10, 2);
        _wp_oblio_send_email_invoice($order->get_id());
        remove_all_filters('pre_wp_mail');

        $this->assertNotNull($sent, 'no email was built');
        $this->assertStringContainsString('Emisa 20.02.2026', $sent['message']);
        $this->assertStringContainsString('scadenta 25.02.2026', $sent['message']);
    }

    /** The card webhook route exists only while the feature is enabled. */
    public function test_webhook_route_registered_only_when_enabled(): void {
        global $wp_rest_server;

        update_option('oblio_webhook_card_complete', 0);
        $wp_rest_server = null;
        $this->assertArrayNotHasKey('/oblio/v1/card/confirm', rest_get_server()->get_routes());

        update_option('oblio_webhook_card_complete', 1);
        $wp_rest_server = null;
        $this->assertArrayHasKey('/oblio/v1/card/confirm', rest_get_server()->get_routes());

        $wp_rest_server = null;
    }
}
