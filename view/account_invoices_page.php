<table cellspacing="0" class="display_meta">
    <tr>
        <th><?php esc_html_e('Comanda', 'woocommerce-oblio'); ?></th>
        <th><?php esc_html_e('Factura', 'woocommerce-oblio'); ?></th>
    </tr>
    <?php if (count($invoices) === 0): ?>
        <tr>
            <td colspan="2"><?php esc_html_e('Nu exista nici o factura', 'woocommerce-oblio'); ?></td>
        </tr>
    <?php else: ?>
    <?php foreach ($invoices as $invoice): ?>
        <?php
        $link = _wp_oblio_document_url($invoice->link);
        $label = $invoice->series_name . ' ' . $invoice->number;
        ?>
        <tr>
            <td>#<?php echo esc_html($invoice->ID); ?></td>
            <td>
                <?php if ($link) : ?>
                    <a href="<?php echo esc_url($link); ?>" target="_blank" rel="noopener noreferrer" title="<?php echo esc_attr($label); ?>"><?php echo esc_html($label); ?></a>
                <?php else : ?>
                    <?php echo esc_html($label); ?>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php endif; ?>
</table>