<?php
/**
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/**
 * A CC address that unsubscribed from a ticket, kept as the sha256 hash of the lower-case address only.
 */
class ticketsystemCcRefusal extends ticketsystemRow
{
    public static function definition()
    {
        return self::makeDefinition( 'ticketsystemCcRefusal', 'ticketsystem_cc_refusal', array(
            'id' => 'int', 'ticket_id' => 'int', 'email_hash' => 'string', 'created' => 'int' ) );
    }
}
