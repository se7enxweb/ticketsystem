<?php
/**
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/**
 * The definition of a custom ticket field: its label, type, options and the queues it applies to. The rules of the
 * types are in ticketsystemFieldType; the values on tickets are ticketsystemFieldValue.
 */
class ticketsystemField extends ticketsystemRow
{
    /** @var ticketsystemField[]|null all definitions, in display order (request cache) */
    protected static $cache = null;

    public static function definition()
    {
        return self::makeDefinition( 'ticketsystemField', 'ticketsystem_field', array(
            'id' => 'int', 'identifier' => 'string', 'name' => 'string', 'description' => 'string', 'field_type' => 'string',
            'categories' => 'string', 'options' => 'string', 'required' => 'int', 'staff_only' => 'int', 'searchable' => 'int',
            'retired' => 'int', 'position' => 'int', 'created' => 'int', 'modified' => 'int', 'modified_by' => 'int' ),
            array( 'position' => 'asc', 'id' => 'asc' ) );
    }

    /**
     * Every definition by position, then id.
     *
     * @return ticketsystemField[]
     */
    public static function all( $withRetired = false )
    {
        if ( self::$cache === null )
            self::$cache = self::fetchBy( array() );
        if ( $withRetired )
            return self::$cache;
        return array_values( array_filter( self::$cache, function ( $f ) { return (int)$f->attribute( 'retired' ) === 0; } ) );
    }

    /**
     * The fields that apply to a queue: not retired, by position then id.
     *
     * @return ticketsystemField[]
     */
    public static function forQueue( $category, $includeStaffOnly = true )
    {
        $out = array();
        foreach ( self::all() as $f )
        {
            if ( !$includeStaffOnly && (int)$f->attribute( 'staff_only' ) )
                continue;
            if ( ticketsystemFieldType::appliesTo( (string)$f->attribute( 'categories' ), (string)$category ) )
                $out[] = $f;
        }
        return $out;
    }

    /** @return ticketsystemField|null */
    public static function fetchByIdentifier( $identifier )
    {
        $rows = self::fetchBy( array( 'identifier' => (string)$identifier ), null, 0, 1 );
        return $rows ? $rows[0] : null;
    }

    /** The row values with the options decoded and the queues as a list (category_list). */
    public function asArray()
    {
        return ticketsystemFieldType::withOptions( $this->values() );
    }

    /** The name of the field as a list filter, search parameter, CSV header and history kind. */
    public function filterName()
    {
        return 'cf_' . $this->attribute( 'identifier' );
    }

    /** Drops the request cache; call after a definition changed. */
    public static function forget()
    {
        self::$cache = null;
    }
}
