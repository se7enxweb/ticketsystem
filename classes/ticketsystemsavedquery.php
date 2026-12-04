<?php
/**
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/**
 * A saved ticket view: its name, who may see it and the filter as JSON.
 */
class ticketsystemSavedQuery extends ticketsystemRow
{
    const VISIBILITIES = array( 'private', 'group', 'staff' );

    public static function definition()
    {
        return self::makeDefinition( 'ticketsystemSavedQuery', 'ticketsystem_query', array(
            'id' => 'int', 'owner_id' => 'int', 'name' => 'string', 'visibility' => 'string', 'group_id' => 'int',
            'in_menu' => 'int', 'definition' => 'string', 'created' => 'int', 'modified' => 'int', 'modified_by' => 'int' ),
            array( 'name' => 'asc' ) );
    }

    /**
     * The stored filter as an array; an empty array when the JSON is missing or invalid.
     *
     * @return array
     */
    public function decoded()
    {
        $data = json_decode( (string)$this->attribute( 'definition' ), true );
        return is_array( $data ) ? $data : array();
    }
}
