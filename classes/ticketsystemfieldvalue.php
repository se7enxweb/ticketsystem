<?php
/**
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/**
 * The value of one custom field on one ticket. An empty value has no row. write() is the one write path; set() adds
 * the rights and the validation in front of it.
 */
class ticketsystemFieldValue extends ticketsystemRow
{
    const REFUSED = 'You cannot change this field.';

    public static function definition()
    {
        return self::makeDefinition( 'ticketsystemFieldValue', 'ticketsystem_field_value', array(
            'id' => 'int', 'ticket_id' => 'int', 'field_id' => 'int', 'value_text' => 'string', 'value_search' => 'string',
            'value_int' => 'int', 'modified' => 'int', 'modified_by' => 'int' ) );
    }

    /**
     * The values of one ticket.
     *
     * @return ticketsystemFieldValue[] field id => row
     */
    public static function forTicket( $ticketId )
    {
        $out = array();
        foreach ( self::fetchBy( array( 'ticket_id' => (int)$ticketId ) ) as $row )
            $out[(int)$row->attribute( 'field_id' )] = $row;
        return $out;
    }

    /**
     * The values of several tickets, read in chunks.
     *
     * @return ticketsystemFieldValue[][] ticket id => field id => row
     */
    public static function forTickets( array $ticketIds )
    {
        $ids = array_values( array_unique( array_filter( array_map( 'intval', $ticketIds ) ) ) );
        $out = array();
        $db = eZDB::instance();
        foreach ( array_chunk( $ids, 500 ) as $chunk )
        {
            $rows = $db->arrayQuery( 'SELECT * FROM ticketsystem_field_value WHERE ticket_id IN ( ' . implode( ', ', $chunk ) . ' ) ORDER BY id' );
            foreach ( (array)$rows as $r )
                $out[(int)$r['ticket_id']][(int)$r['field_id']] = new self( $r );
        }
        return $out;
    }

    public static function countForField( $fieldId )
    {
        return self::countBy( array( 'field_id' => (int)$fieldId ) );
    }

    /**
     * Inserts, updates or deletes the row of a ticket and a field from a normalised value (an empty value deletes).
     * Rights and validation are the caller's job.
     *
     * @param array $field the field as an array (ticketsystemField::asArray())
     * @param array $norm result of ticketsystemFieldType::normalise()
     * @return bool whether anything changed
     */
    public static function write( ticketsystemTicket $t, array $field, array $norm, $actorId, $withEvent )
    {
        $ticketId = (int)$t->attribute( 'id' );
        $fieldId = (int)$field['id'];
        $rows = self::fetchBy( array( 'ticket_id' => $ticketId, 'field_id' => $fieldId ), null, 0, 1 );
        $row = $rows ? $rows[0] : null;
        $old = $row ? (string)$row->attribute( 'value_text' ) : '';
        $new = $norm['empty'] ? '' : (string)$norm['value_text'];

        if ( $norm['empty'] )
        {
            if ( !$row )
                return false;
            $row->remove();
        }
        else
        {
            if ( $row && $old === $new && (string)$row->attribute( 'value_search' ) === (string)$norm['value_search']
                 && (int)$row->attribute( 'value_int' ) === (int)$norm['value_int'] )
                return false;
            $values = array( 'ticket_id' => $ticketId, 'field_id' => $fieldId, 'value_text' => $new,
                             'value_search' => (string)$norm['value_search'], 'value_int' => (int)$norm['value_int'],
                             'modified' => time(), 'modified_by' => (int)$actorId );
            if ( $row )
            {
                foreach ( $values as $k => $v )
                    $row->setAttribute( $k, $v );
            }
            else
                $row = self::make( $values );
            $row->store();
        }
        if ( $withEvent )
            ticketsystemService::event( $t, $actorId, 'cf_' . $field['identifier'], mb_substr( $old, 0, 255 ), mb_substr( $new, 0, 255 ) );
        return true;
    }

    /**
     * Changes one value on behalf of a user: checks the right, validates by the type, writes the row and the history.
     * A customer never changes a staff-only field or a user field, nor any field of a closed ticket.
     *
     * @param int $ticketId
     * @param int $fieldId
     * @param mixed $value the input (a list for a multichoice)
     * @param eZUser|int $user
     * @return array ok, message, errors (cf_<identifier> => message), changed
     */
    public static function set( $ticketId, $fieldId, $value, $user )
    {
        $result = array( 'ok' => false, 'message' => '', 'errors' => array(), 'changed' => false );
        if ( !$user instanceof eZUser )
            $user = eZUser::fetch( (int)$user );
        $ticket = ticketsystemTicket::fetch( $ticketId );
        if ( !$user instanceof eZUser || !$ticket )
        {
            $result['message'] = self::REFUSED;
            return $result;
        }
        $row = ticketsystemField::fetchByID( $fieldId );
        $access = new ticketsystemAccess( $user );
        $settings = ticketsystemSettings::instance();
        if ( !$row || (int)$row->attribute( 'retired' ) || !self::baseMayChange( $access, $settings, $ticket, $row ) )
        {
            $result['message'] = self::REFUSED;
            return $result;
        }
        $field = $row->asArray();
        $key = 'cf_' . $field['identifier'];
        $right = ( new ticketsystemRules( $access, $settings ) )->fieldRight( $ticket, $key );
        if ( $right === null || $right['mode'] !== 'editable' )
        {
            $message = $right === null ? ticketsystemRules::READ_ERROR : sprintf( 'You cannot change %s now.', $field['name'] );
            $result['message'] = $message;
            $result['errors'][$key] = $message;
            return $result;
        }
        $context = array( 'staff' => ( new ticketsystemService( $access ) )->staffMembers(), 'sent' => true,
                          'textarea_max' => (int)$settings->value( 'FieldSettings', 'TextareaMaxLength', 5000 ) );
        $norm = ticketsystemFieldType::normalise( $field, $value, $context );
        if ( $norm['error'] !== '' )
        {
            $result['message'] = $norm['error'];
            $result['errors']['cf_' . $field['identifier']] = $norm['error'];
            return $result;
        }
        // an unchecked required checkbox counts as empty
        $blank = $norm['empty'] || ( $field['field_type'] === 'checkbox' && (int)$norm['value_int'] === 0 );
        if ( $blank && ( (int)$field['required'] || $right['required'] ) )
        {
            $message = $field['name'] . ' is required.';
            $result['message'] = $message;
            $result['errors']['cf_' . $field['identifier']] = $message;
            return $result;
        }
        $result['changed'] = self::write( $ticket, $field, $norm, $access->userId(), true );
        $result['ok'] = true;
        return $result;
    }

    /**
     * Whether a user may change a field on a ticket: what the field allows without rules (baseMayChange()) narrowed by
     * the field rules of the user's roles. Unreadable rules allow nothing.
     */
    public static function mayChange( ticketsystemAccess $access, ticketsystemSettings $settings, ticketsystemTicket $ticket, ticketsystemField $field )
    {
        if ( !self::baseMayChange( $access, $settings, $ticket, $field ) )
            return false;
        $right = ( new ticketsystemRules( $access, $settings ) )->fieldRight( $ticket, 'cf_' . $field->attribute( 'identifier' ) );
        return $right !== null && $right['mode'] === 'editable';
    }

    /**
     * Whether a user may change a field on a ticket without any rules: staff who can read the ticket may change every
     * field of its queue; anyone else needs the right to reply, an open ticket, and a field that is neither staff-only
     * nor a user.
     */
    public static function baseMayChange( ticketsystemAccess $access, ticketsystemSettings $settings, ticketsystemTicket $ticket, ticketsystemField $field )
    {
        if ( !ticketsystemFieldType::appliesTo( (string)$field->attribute( 'categories' ), (string)$ticket->attribute( 'category' ) ) )
            return false;
        if ( $access->isStaff() )
            return $access->canRead( $ticket );
        return $access->canReply( $ticket )
            && !$settings->statusSet()->isClosed( $ticket->attribute( 'status' ) )
            && !(int)$field->attribute( 'staff_only' )
            && $field->attribute( 'field_type' ) !== 'user';
    }
}
