
<div class="oblio-ajax-response" role="status" aria-atomic="true"></div>
<?php
use Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore;

$order = new OblioSoftware\Order(method_exists($post, 'get_id') ? $post->get_id() : $post->ID);
if ((int) get_option('oblio_gen_date') === 2) {
	$date        = $order->get_date_created();
	$invoiceDate = $date ? $date->format('Y-m-d') : date('Y-m-d');
} else {
	$invoiceDate = date('Y-m-d');
}
$invoiceDateClass = '';
if ($order->get_data_info('oblio_invoice_link')) {
	$invoiceDateClass = 'hidden';
}
?>
<input type="date" id="oblio_invoice_date" class="<?php echo $invoiceDateClass; ?>" value="<?php echo $invoiceDate; ?>" />
<?php
$displayDocument = function ( $post, $options = [] ) use ( $wpdb, $order ) {
	if ( empty( $options['docType'] ) ) {
		$options['docType'] = 'invoice';
	}

	$series_name_key = 'oblio_' . $options['docType'] . '_series_name';
	$number_key      = 'oblio_' . $options['docType'] . '_number';
	$link_key        = 'oblio_' . $options['docType'] . '_link';

	$series_name = $order->get_data_info( $series_name_key );
	$number      = $order->get_data_info( $number_key );
	$link        = _wp_oblio_document_url( $order->get_data_info( $link_key ) );

    $order_meta_table = OblioSoftware\Order::get_meta_table_name();
    $order_id_field   = OblioSoftware\Order::get_meta_table_field_name();
    $meta_id_field    = $order_id_field === 'post_id' ? 'meta_id' : 'id';

	$sql = $wpdb->prepare( "
        SELECT {$order_id_field}  FROM (
            SELECT pmn.{$order_id_field}, pmn.meta_value
            FROM `{$order_meta_table}` pmn
            JOIN `{$order_meta_table}` pms
                ON pmn.{$order_id_field} = pms.{$order_id_field} 
                AND pmn.meta_key = %s AND pms.meta_key = %s
            WHERE pmn.meta_value <> '' AND pms.meta_value = %s
            ORDER BY pmn.{$meta_id_field} DESC
            LIMIT 100
        ) AS tab
        ORDER BY CAST(meta_value AS UNSIGNED) DESC
        LIMIT 1
    ", $number_key, $series_name_key, $series_name );

	$lastInvoice = $wpdb->get_var( $sql );

	if ( $link ) {
		echo sprintf(
			'<p><a class="button" href="%s" target="_blank">%s</a></p>',
			esc_url( _wp_oblio_build_url( 'oblio-view-' . $options['docType'], $post ) ),
			esc_html( sprintf( __( 'Vezi %s %s %d', 'woocommerce-oblio' ), $options['name'], $series_name, $number ) )
		);

        parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $query );
        if ( isset( $query['id'] ) && is_string( $query['id'] ) && $query['id'] !== '' ) {
            $viewLink = OblioSoftware\Api::BASE_URL . '/docs/preview/' . $options['docType'] . '/' . rawurlencode( $query['id'] );
            printf(
                '<p><a class="button" href="%s" target="_blank" rel="noopener noreferrer">%s</a></p>',
                esc_url( $viewLink ),
                esc_html( sprintf( __( 'Editeaza %s %s %d', 'woocommerce-oblio' ), $options['name'], $series_name, $number ) )
            );
        }
	} else {
		echo sprintf(
			'<p><a class="button oblio-generate-%s" href="%s" target="_blank">%s</a></p>',
			$options['docType'],
			_wp_oblio_build_url( 'oblio-generate-' . $options['docType'] . '-stock', $post ),
			__( 'Emite ' . $options['name'], 'woocommerce-oblio' )
		);

		if ( $options['docType'] === 'invoice' && intval( get_option( 'oblio_use_stock' ) ) === 1) {
			echo sprintf(
				'<p><a class="button oblio-generate-%s" href="%s" target="_blank">%s</a></p>',
				$options['docType'],
				_wp_oblio_build_url( 'oblio-generate-' . $options['docType'], $post ),
				__( 'Emite ' . $options['name'] . ' fara Descarcare', 'woocommerce-oblio' )
			);
		}
	}

	if ( ! $link || $lastInvoice == (method_exists($post, 'get_id') ? $post->get_id() : $post->ID) || $options['docType'] === 'proforma' ) {
		$hidden = $link ? '' : 'hidden';
		echo sprintf(
			'<p><a class="button oblio-delete-%s %s" href="%s" target="_blank">%s</a></p>',
			$options['docType'],
			$hidden,
			_wp_oblio_build_url( 'oblio-delete-' . $options['docType'], $post ),
			__( 'Sterge ' . $options['name'], 'woocommerce-oblio' )
		);
	}

	if ( isset( $options['fn'] ) && is_callable( $options['fn'] ) ) {
		$options['fn']( [
			'series_name' => $series_name,
			'number'      => $number,
			'link'        => $link,
		] );
	}

	?>
    <script type="text/javascript">
        "use strict";
        (function ($) {
            $(document).ready(function () {
                var buttons = $('.oblio-generate-<?php echo $options['docType']; ?>'),
                    deleteButton = $('.oblio-delete-<?php echo $options['docType']; ?>'),
                    nonce = <?php echo wp_json_encode(wp_create_nonce('oblio_invoice_' . $order->get_id())); ?>,
                    responseContainer = $('#oblio_order_details_box .oblio-ajax-response');

                function showNotice(message, type) {
                    var notice = $('<div>').addClass('notice inline notice-' + type);
                    notice.append($('<p>').text(message));
                    responseContainer.empty().append(notice);
                }
                buttons.on('click', function (e) {
                    var self = $(this);
                    if (self.hasClass('disabled')) {
                        return false;
                    }
                    if (!self.hasClass('oblio-generate-<?php echo $options['docType']; ?>')) {
                        return true;
                    }
                    e.preventDefault();
                    self.addClass('disabled');
                    jQuery.ajax({
                        dataType: 'json',
                        method: 'POST',
                        url: self.attr('href'),
                        data: { _ajax_nonce: nonce, date: $('#oblio_invoice_date').val() },
                        error: function () {
                            self.removeClass('disabled');
                            showNotice(<?php echo wp_json_encode(__('Cererea de facturare a eșuat. Reîncarcă pagina și încearcă din nou.', 'woocommerce-oblio'), JSON_HEX_TAG); ?>, 'error');
                        },
                        success: function (response) {
                            self.removeClass('disabled');

                            if ('link' in response) {
                                buttons
                                    .not(self)
                                    .hide();
                                self
                                    .attr('href', <?php echo wp_json_encode(_wp_oblio_build_url('oblio-view-' . $options['docType'], $post), JSON_HEX_TAG); ?>)
                                    .removeClass('oblio-generate-<?php echo $options['docType']; ?>')
                                    .text(<?php echo wp_json_encode(sprintf(__('Vezi %s', 'woocommerce-oblio'), $options['name']), JSON_HEX_TAG); ?>
                                        + ' ' + response.seriesName + ' ' + response.number);
                                showNotice(<?php echo wp_json_encode(
                                    $options['docType'] === 'invoice'
                                        ? __('Factura a fost emisă.', 'woocommerce-oblio')
                                        : __('Proforma a fost emisă.', 'woocommerce-oblio'),
                                    JSON_HEX_TAG
                                ); ?>, 'success');
                                deleteButton.removeClass('hidden');

								<?php if ($options['docType'] === 'invoice') { ?>
                                $('#oblio_invoice_date').addClass('hidden');
								<?php } ?>
                            } else if ('error' in response) {
                                showNotice(response.error, 'error');
                            }
                        }
                    });
                });
                deleteButton.on('click', function (e) {
                    e.preventDefault();
                    var self = $(this);
                    if (self.hasClass('disabled')) {
                        return false;
                    }
                    self.addClass('disabled');
                    jQuery.ajax({
                        dataType: 'json',
                        method: 'POST',
                        url: self.attr('href'),
                        data: { _ajax_nonce: nonce },
                        error: function () {
                            self.removeClass('disabled');
                            showNotice(<?php echo wp_json_encode(__('Cererea de facturare a eșuat. Reîncarcă pagina și încearcă din nou.', 'woocommerce-oblio'), JSON_HEX_TAG); ?>, 'error');
                        },
                        success: function (response) {
                            if (response.type == 'success') {
                                location.reload();
                            } else {
                                showNotice(response.message, 'error');
                                self.removeClass('disabled');
                            }
                        }
                    });
                });
            });
        })(jQuery);
    </script>
	<?php
};

$displayDocument( $post, [
	'docType' => 'invoice',
	'name'    => 'factura',
	'fn'      => function ( $data ) use ( $displayDocument, $post ) {
		if ( ! $data['link'] ) {
			$displayDocument( $post, [
				'docType' => 'proforma',
				'name'    => 'proforma',
			] );
		}
	}
] );
?>
<style type="text/css">
#oblio_order_details_box .oblio-ajax-response .notice {
    margin: 0 0 12px;
}
#oblio_order_details_box .oblio-ajax-response .notice p {
    white-space: pre-line;
    overflow-wrap: anywhere;
}
</style>
