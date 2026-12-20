<?php
/**
 * Base of the builders that turn weighings into SQL Connector request bodies
 */
abstract class SqlPayloadBuilder {
    const UOM = 'MT';

    /**
     * DOCDATE format of a DB datetime (Y-m-d H:i:s -> Y-m-d), '' when not a datetime
     */
    public static function formatDocDate($value) {
        $dateTime = DateTime::createFromFormat('Y-m-d H:i:s', $value);
        return $dateTime ? $dateTime->format('Y-m-d') : '';
    }

    /**
     * SQL UOM of an item unit and how many of it make 1 MT. Weight units convert directly.
     * Any other unit (e.g. L) uses the item's UOM conversion to a weight unit:
     * $conversions = [['unit' => 'KG', 'rate' => 1.15]] means 1 KG = 1.15 of the item's unit.
     * With neither, it is sent as MT.
     */
    public static function uomPerMt($unit, $conversions = []) {
        $perMt = ['KG' => 1000, 'G' => 1000000, 'MT' => 1, 'TON' => 1];
        $uom   = strtoupper(trim((string) $unit));
        if (isset($perMt[$uom])) {
            return ['uom' => $uom, 'perMt' => $perMt[$uom]];
        }
        foreach ($conversions as $conversion) {
            $convUnit = strtoupper(trim((string) ($conversion['unit'] ?? '')));
            $rate     = (float) ($conversion['rate'] ?? 0);
            if (isset($perMt[$convUnit]) && $rate > 0) {
                return ['uom' => trim((string) $unit), 'perMt' => round($perMt[$convUnit] * $rate, 6)];
            }
        }
        return ['uom' => self::UOM, 'perMt' => 1];
    }
}
?>
