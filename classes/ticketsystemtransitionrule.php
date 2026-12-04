<?php
/**
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/**
 * A status change a role may make in a queue ('*' as queue: every queue, as from status: any status).
 */
class ticketsystemTransitionRule extends ticketsystemRow
{
    /** The wildcard for every queue or any status. */
    const ANY = '*';

    public static function definition()
    {
        return self::makeDefinition( 'ticketsystemTransitionRule', 'ticketsystem_transition', array(
            'id' => 'int', 'role_id' => 'int', 'queue' => 'string', 'from_status' => 'string', 'to_status' => 'string',
            'modified' => 'int', 'modified_by' => 'int' ) );
    }

    /**
     * The rows of the given queues.
     *
     * @param string[] $queues
     * @return ticketsystemTransitionRule[]
     */
    public static function forQueues( array $queues )
    {
        if ( !$queues )
            return array();
        return self::fetchBy( array( 'queue' => array( array_values( $queues ) ) ) );
    }
}
