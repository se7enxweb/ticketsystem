<?php
/**
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/**
 * The stored mail preferences of one user; no row means the default of the user's role.
 */
class ticketsystemNotifyPref extends ticketsystemRow
{
    public static function definition()
    {
        return self::makeDefinition( 'ticketsystemNotifyPref', 'ticketsystem_notify', array(
            'id' => 'int', 'user_id' => 'int', 'post_scope' => 'string', 'delivery' => 'string', 'assign_notice' => 'string', 'sla_alerts' => 'string', 'modified' => 'int' ) );
    }
}
