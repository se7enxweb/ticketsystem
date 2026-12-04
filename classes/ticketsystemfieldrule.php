<?php
/**
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/**
 * The right a role has on a field in a queue and status ('*' as queue or status: every one).
 */
class ticketsystemFieldRule extends ticketsystemRow
{
    /** The wildcard for every queue or any status. */
    const ANY = '*';

    public static function definition()
    {
        return self::makeDefinition( 'ticketsystemFieldRule', 'ticketsystem_field_rule', array(
            'id' => 'int', 'role_id' => 'int', 'queue' => 'string', 'status' => 'string', 'field_key' => 'string',
            'field_mode' => 'string', 'modified' => 'int', 'modified_by' => 'int' ) );
    }

    /**
     * The rows of the given queues.
     *
     * @param string[] $queues
     * @return ticketsystemFieldRule[]
     */
    public static function forQueues( array $queues )
    {
        if ( !$queues )
            return array();
        return self::fetchBy( array( 'queue' => array( array_values( $queues ) ) ) );
    }
}
