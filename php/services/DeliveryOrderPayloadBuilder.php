<?php
/**
 * Builds SQL Connector delivery orders: [{DO_NUMBER, items: [...]}], one DO per delivery_no.
 * The API takes the DO header (customer, date, shipper) from the first item.
 */
class DeliveryOrderPayloadBuilder {
    const UOM = 'MT';

    /**
     * Weighings as DOs: one item per weighing, QTY = nett weight in MT
     */
    public function fromWeighings($rows) {
        $orders = [];
        foreach ($rows as $row) {
            $this->addItem($orders, $row, $row['product_name'], (float) $row['nett_weight1'] / 1000, 2, $row['transaction_date']);
        }
        return array_values($orders);
    }

    /**
     * Sawn timber details as DOs: one item per detail, QTY = the detail's tons
     * (4 decimals, so a small item doesn't round to 0), DESCRIPTION = sawnTimberDescription()
     */
    public function fromSawnTimber($rows) {
        $orders = [];
        foreach ($rows as $row) {
            $this->addItem($orders, $row, $this->sawnTimberDescription($row), (float) $row['tons'], 4, $row['transaction_date'] ?: $row['record_date']);
        }
        return array_values($orders);
    }

    /**
     * DOCDATE format of a DB datetime (Y-m-d H:i:s -> Y-m-d), '' when not a datetime
     */
    public static function formatDocDate($value) {
        $dateTime = DateTime::createFromFormat('Y-m-d H:i:s', $value);
        return $dateTime ? $dateTime->format('Y-m-d') : '';
    }

    /**
     * Add one item to its DO. A DO needs a DO number and belongs to one customer.
     */
    private function addItem(&$orders, $row, $description, $qty, $qtyDecimals, $docDate) {
        $doNumber = trim((string) ($row['delivery_no'] ?? ''));
        if ($doNumber === '') {
            throw new Exception($row['transaction_id'] . ': no DO number');
        }

        $customerCode = $row['customer_code'] ?? '';
        if (isset($orders[$doNumber]) && $orders[$doNumber]['items'][0]['CODE'] !== $customerCode) {
            throw new Exception($doNumber . ': used by more than one customer');
        }

        $plantCode = $row['plant_code'];
        $unitPrice = (float) ($row['unit_price'] ?? 0);
        $orders[$doNumber]['DO_NUMBER'] = $doNumber;
        $orders[$doNumber]['items'][] = [
            'DOCREF2'      => $row['transaction_id'],
            'DOCDATE'      => self::formatDocDate($docDate),
            'DESCRIPTION2' => $row['lorry_plate_no1'],
            'CODE'         => $customerCode,
            'COMPANYNAME'  => $row['customer_name'],
            'ITEMCODE'     => $row['product_code'],
            'DESCRIPTION'  => $description,
            'REMARK2'      => $row['destination'] ?? '-',
            'SHIPPER'      => $row['transporter_code'] ?? '',
            'DOCREF1'      => '',
            'DOCNOEX'      => trim((string) ($row['purchase_order'] ?? '')),
            'REMARK1'      => $doNumber,
            'QTY'          => round($qty, $qtyDecimals),
            'UOM'          => self::UOM,
            'PROJECT'      => $plantCode,
            'LOCATION'     => $plantCode,
            'UNITPRICE'    => round($unitPrice, 2),
            'AMOUNT'       => round($qty * $unitPrice, 2),
            'SO_NUMBER'    => '',
        ];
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
