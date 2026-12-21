<?php
require_once __DIR__ . '/../SqlPayloadBuilder.php';

/**
 * Builds SQL Connector goods received: [{PO_NUMBER, items: [...]}], one entry per PO.
 * Posted to /goods_receive/no_po: PO_NUMBER is required but only a reference, not looked up in SQL Account.
 */
class GoodsReceivedPayloadBuilder extends SqlPayloadBuilder {

    /**
     * Weighings as GRs: one item per weighing, QTY = nett weight in the item's UOM
     * Rows come from GoodsReceivedService::prepareForPost (qty_mt, sql_uom, uom_per_mt, project_code).
     * unit_price is per MT: QTY and UNITPRICE are both converted to the item's UOM, so AMOUNT stays the same.
     */
    public function fromWeighings($rows) {
        $missingPo = [];
        foreach ($rows as $row) {
            if (trim((string) ($row['purchase_order'] ?? '')) === '') {
                $missingPo[] = $row['transaction_id'];
            }
        }
        if (!empty($missingPo)) {
            throw new Exception('Please fill in the P/O No first: ' . htmlspecialchars(implode(', ', $missingPo)));
        }

        $orders = [];
        foreach ($rows as $row) {
            $qtyMt     = round((float) $row['qty_mt'], 2);
            $uomPerMt  = $row['uom_per_mt'];
            $unitPrice = (float) ($row['unit_price'] ?? 0);
            $plantCode = $row['plant_code'];
            $poNumber  = trim($row['purchase_order']);

            $orders[$poNumber]['PO_NUMBER'] = $poNumber;
            $orders[$poNumber]['items'][] = [
                'DOCREF2'      => $row['transaction_id'],
                'DOCDATE'      => self::formatDocDate($row['transaction_date']),
                'DESCRIPTION2' => $row['lorry_plate_no1'],
                'CODE'         => $row['supplier_code'] ?? '',
                'COMPANYNAME'  => $row['supplier_name'],
                'ITEMCODE'     => $row['raw_mat_code'],
                'DESCRIPTION'  => $row['raw_mat_name'],
                'REMARK2'      => $row['destination'] ?? '-',
                'SHIPPER'      => $row['transporter_code'] ?? '',
                'DOCREF1'      => '',
                'DOCNOEX'      => $poNumber,
                'REMARK1'      => $row['delivery_no'],
                'QTY'          => round($qtyMt * $uomPerMt, 2),
                'UOM'          => $row['sql_uom'],
                'PROJECT'      => $row['project_code'],
                'LOCATION'     => $plantCode,
                'UNITPRICE'    => round($unitPrice / $uomPerMt, 8),
                'AMOUNT'       => round($qtyMt * $unitPrice, 2),
            ];
        }
        return array_values($orders);
    }
}
?>
