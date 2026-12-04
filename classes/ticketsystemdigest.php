<?php
/**
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/**
 * A mail item waiting for the digest of a user (sent = 0 while it waits).
 */
class ticketsystemDigest extends ticketsystemRow
{
    public static function definition()
    {
        return self::makeDefinition( 'ticketsystemDigest', 'ticketsystem_digest', array(
            'id' => 'int', 'user_id' => 'int', 'ticket_id' => 'int', 'kind' => 'string', 'post_id' => 'int', 'created' => 'int', 'claimed' => 'int', 'run_key' => 'string', 'attempts' => 'int', 'sent' => 'int', 'result' => 'string' ) );
    }
}
