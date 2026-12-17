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
}
?>
