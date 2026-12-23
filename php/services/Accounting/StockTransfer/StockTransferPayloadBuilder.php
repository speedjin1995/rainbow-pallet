<?php
require_once __DIR__ . '/../SqlPayloadBuilder.php';

/**
 * Builds SQL Connector stock transfers: one document with one line per weighing (in row order).
 * DOCNO is left out, so SQL Accounting assigns it; REMARK = the weighing's transaction id
 * (stock transfers have no DOCREF1 in SQL Accounting), DESCRIPTION = its remarks.
 */
class StockTransferPayloadBuilder extends SqlPayloadBuilder {

    /**
     * Rows come from StockTransferService::prepareForPost (qty_mt, sql_uom, uom_per_mt)
     */
    public function fromWeighings($rows) {
        $transfers = [];
        foreach ($rows as $row) {
            $description = trim((string) ($row['remarks'] ?? ''));
            if ($description === '') {
                $description = 'Stock Transfer ' . date('d/m/Y', strtotime($row['transaction_date']));
            }
            $transfers[] = [
                'DOCDATE'     => self::formatDocDate($row['transaction_date']),
                'REMARK'      => $row['transaction_id'],
                'DESCRIPTION' => $description,
                'items'       => [[
                    'ITEMCODE'     => $row['product_code'],
                    'DESCRIPTION'  => $row['product_name'],
                    'QTY'          => self::qty($row['qty_mt'], $row['uom_per_mt']),
                    'UOM'          => $row['sql_uom'],
                    'FROMLOCATION' => $row['port_from_location'],
                    'TOLOCATION'   => $row['port_location'],
                ]],
            ];
        }
        return $transfers;
    }

    /**
     * Quantity in the item's UOM, 4 decimals as SQL Accounting keeps it
     */
    public static function qty($qtyMt, $uomPerMt) {
        return round($qtyMt * $uomPerMt, 4);
    }
}
?>
