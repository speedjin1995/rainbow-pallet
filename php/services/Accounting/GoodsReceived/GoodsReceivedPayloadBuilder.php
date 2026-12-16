<?php
require_once __DIR__ . '/../SqlPayloadBuilder.php';

/**
 * Builds SQL Connector goods received: [{PO_NUMBER, items: [...]}], one entry per PO.
 * SQL Account makes a GR by converting a PO, so every weighing needs one.
 */
class GoodsReceivedPayloadBuilder extends SqlPayloadBuilder {

    /**
     * Weighings as GRs: one item per weighing, QTY = nett weight in MT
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
            $qty       = (float) $row['nett_weight1'] / 1000;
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
                'QTY'          => round($qty, 2),
                'UOM'          => self::UOM,
                'PROJECT'      => $plantCode,
                'LOCATION'     => $plantCode,
                'UNITPRICE'    => round($unitPrice, 2),
                'AMOUNT'       => round($qty * $unitPrice, 2),
            ];
        }
        return array_values($orders);
    }
}
?>
