<?php

namespace OblioSoftware\Tests;

defined('OBLIO_TESTS') || exit;

use WP_Error;
use WP_REST_Request;

/**
 * /wp-json/oblio/v1/card/confirm: who may call it and which orders it completes.
 */
class CardWebhookTest extends TestCase {

    private const KEY = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private function request(array $headers = [], array $query = []): WP_REST_Request {
        $request = new WP_REST_Request('POST', '/oblio/v1/card/confirm');
        foreach ($headers as $name => $value) {
            $request->set_header($name, $value);
        }
        $request->set_query_params($query);
        $request->set_body(wp_json_encode(['data' => ['seriesName' => 'TSP', 'number' => '1']]));
        $request->set_header('content-type', 'application/json');
        return $request;
    }

    private function assertRejected(int $status, $response): void {
        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertSame($status, $response->get_error_data()['status'] ?? null);
    }

    private function orderWithProforma(string $status): \WC_Order {
        $order = $this->makeOrder([[$this->makeProduct('Card', 100), 1]], ['status' => $status]);
        $order->update_meta_data('oblio_proforma_series_name', 'TSP');
        $order->update_meta_data('oblio_proforma_number', '1');
        $order->save();
        return $order;
    }

    public function test_disabled_feature_answers_404(): void {
        update_option('oblio_webhook_card_complete', 0);
        update_option('oblio_webhook_api_key', self::KEY);

        $this->assertRejected(404, _wp_oblio_card_confirm($this->request(['x-api-key' => self::KEY])));
    }

    public function test_no_stored_key_answers_401_even_with_the_legacy_hash(): void {
        update_option('oblio_webhook_card_complete', 1);
        update_option('oblio_webhook_api_key', '');

        $legacyHash = sha1(get_option('oblio_email'));
        $this->assertRejected(401, _wp_oblio_card_confirm($this->request([], ['hash' => $legacyHash])));
        $this->assertRejected(401, _wp_oblio_card_confirm($this->request(['x-api-key' => $legacyHash])));
    }

    public function test_wrong_or_missing_key_answers_401(): void {
        update_option('oblio_webhook_card_complete', 1);
        update_option('oblio_webhook_api_key', self::KEY);

        $this->assertRejected(401, _wp_oblio_card_confirm($this->request()));
        $this->assertRejected(401, _wp_oblio_card_confirm($this->request(['x-api-key' => 'wrong'])));
    }

    /**
     * @dataProvider awaiting_payment
     */
    public function test_orders_awaiting_payment_are_completed(string $status): void {
        $order = $this->orderWithProforma($status);

        $done = _wp_oblio_card_confirm_process([
            'seriesName' => 'TSP',
            'number'     => '1',
            'invoicedBy' => ['seriesName' => 'TST', 'number' => '7', 'link' => 'https://www.oblio.eu/utils/show_file/?id=1'],
        ]);

        $order = wc_get_order($order->get_id());
        $this->assertTrue($done);
        $this->assertSame('completed', $order->get_status());
        $this->assertSame('TST', $order->get_meta('oblio_invoice_series_name'));
        $this->assertSame('7', $order->get_meta('oblio_invoice_number'));
    }

    public function awaiting_payment(): array {
        return [['pending'], ['on-hold']];
    }

    /**
     * @dataProvider not_awaiting_payment
     */
    public function test_other_orders_are_left_alone(string $status): void {
        $order = $this->orderWithProforma($status);

        $done = _wp_oblio_card_confirm_process(['seriesName' => 'TSP', 'number' => '1']);

        $this->assertFalse($done);
        $this->assertSame($status, wc_get_order($order->get_id())->get_status());
    }

    public function not_awaiting_payment(): array {
        return [['cancelled'], ['refunded'], ['failed'], ['processing']];
    }

    public function test_invoice_link_outside_oblio_is_not_stored(): void {
        $order = $this->orderWithProforma('pending');

        _wp_oblio_card_confirm_process([
            'seriesName' => 'TSP',
            'number'     => '1',
            'invoicedBy' => ['seriesName' => 'TST', 'number' => '7', 'link' => 'https://attacker.example/inv'],
        ]);

        $this->assertSame('', wc_get_order($order->get_id())->get_meta('oblio_invoice_link'));
    }

    public function test_unknown_proforma_does_nothing(): void {
        $this->assertFalse(_wp_oblio_card_confirm_process(['seriesName' => 'TSP', 'number' => '999']));
        $this->assertFalse(_wp_oblio_card_confirm_process('not an array'));
    }
}
