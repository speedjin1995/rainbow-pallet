<?php
require_once __DIR__ . '/../SqlPayloadBuilder.php';

/**
 * Builds SQL Connector delivery orders: [{DO_NUMBER, items: [one item]}], one DO per row (in row order),
 * so each weighing / sawn timber detail is its own DO in SQL. DO_NUMBER = delivery_no, so entries can share it;
 * results are matched back to rows by the entry's index.
 */
class DeliveryOrderPayloadBuilder extends SqlPayloadBuilder {

    /**
     * Weighings as DOs: one item per weighing, QTY = nett weight in the item's UOM
     * Rows come from DeliveryOrderService::prepareForPost (qty_mt, sql_uom, uom_per_mt, project_code)
     */
    public function fromWeighings($rows) {
        $orders = [];
        foreach ($rows as $row) {
            $this->addItem($orders, $row, $row['product_name'], 2, $row['transaction_date']);
        }
        return $orders;
    }

    /**
     * Sawn timber details as DOs: one item per detail, QTY = the detail's tons in the item's UOM
     * (4 decimals, so a small item doesn't round to 0), DESCRIPTION = sawnTimberDescription()
     */
    public function fromSawnTimber($rows) {
        $orders = [];
        foreach ($rows as $row) {
            $this->addItem($orders, $row, $this->sawnTimberDescription($row), 4, $row['transaction_date'] ?: $row['record_date']);
        }
        return $orders;
    }

    /**
     * Add one DO holding this one item. A DO needs a DO number.
     * unit_price is per MT: QTY and UNITPRICE are both converted to the item's UOM, so AMOUNT stays the same.
     */
    private function addItem(&$orders, $row, $description, $qtyDecimals, $docDate) {
        $doNumber = trim((string) ($row['delivery_no'] ?? ''));
        if ($doNumber === '') {
            throw new Exception($row['transaction_id'] . ': no DO number');
        }

        $plantCode = $row['plant_code'];
        $unitPrice = (float) ($row['unit_price'] ?? 0);
        $qtyMt     = round((float) $row['qty_mt'], $qtyDecimals);
        $uomPerMt  = $row['uom_per_mt'];
        $orders[] = ['DO_NUMBER' => $doNumber, 'items' => [[
            'DOCREF2'      => $row['transaction_id'],
            'DOCDATE'      => self::formatDocDate($docDate),
            'DESCRIPTION2' => $row['lorry_plate_no1'],
            'CODE'         => $row['customer_code'] ?? '',
            'COMPANYNAME'  => $row['customer_name'],
            'ITEMCODE'     => $row['product_code'],
            'DESCRIPTION'  => $description,
            'REMARK2'      => $row['destination'] ?? '-',
            'SHIPPER'      => $row['transporter_code'] ?? '',
            'DOCREF1'      => '',
            'DOCNOEX'      => trim((string) ($row['purchase_order'] ?? '')),
            'REMARK1'      => $doNumber,
            'QTY'          => round($qtyMt * $uomPerMt, $qtyDecimals),
            'UOM'          => $row['sql_uom'],
            'PROJECT'      => $row['project_code'],
            'LOCATION'     => $plantCode,
            'UNITPRICE'    => round($unitPrice / $uomPerMt, 8),
            'AMOUNT'       => round($qtyMt * $unitPrice, 2),
            'SO_NUMBER'    => '',
        ]]];
    }

    /**
     * "lot, species (L X W X H X nPCS)", H = thickness, sizes without trailing zeros,
     * empty lot / species left out - e.g. "A123, ST01 (5 X 2 X 1 X 1PCS)"
     */
    private function sawnTimberDescription($row) {
        $size  = ((float) $row['length']) . ' X ' . ((float) $row['width']) . ' X ' . ((float) $row['thick']) . ' X ' . intval($row['pieces']) . 'PCS';
        $names = array_filter([trim((string) $row['lot']), trim((string) $row['species'])], 'strlen');
        return trim(implode(', ', $names) . ' (' . $size . ')');
    }
}
?>
