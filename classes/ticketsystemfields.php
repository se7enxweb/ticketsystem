<?php
/**
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/**
 * Custom ticket fields for one reader: which fields the reader may fill in or see, the form rows, validation and
 * storage. The rules of the types are in ticketsystemFieldType; the rows are ticketsystemField and ticketsystemFieldValue.
 */
class ticketsystemFields
{
    /** @var ticketsystemAccess */
    protected $access;
    /** @var ticketsystemSettings */
    protected $settings;
    /** @var array|null user id => name of the staff members, read when a field needs it */
    protected $staff = null;
    /** @var ticketsystemRules|null */
    protected $rules = null;

    public function __construct( ticketsystemAccess $access, ?ticketsystemSettings $settings = null )
    {
        $this->access = $access;
        $this->settings = $settings ?: ticketsystemSettings::instance();
    }

    /** The field rules of the reader (one instance per object). */
    protected function rules()
    {
        if ( $this->rules === null )
            $this->rules = new ticketsystemRules( $this->access, $this->settings );
        return $this->rules;
    }

    /**
     * The fields the reader may fill in: for a new ticket (no $t) the fields of the queue; on a ticket the fields
     * the reader may change there. Customers never get staff-only or user fields. A field the rules make hidden or
     * read-only for the reader is left out (on a new ticket by the rules of the opening status); a field a rule makes
     * required on a ticket carries rule_required. Unreadable rules leave every field out.
     *
     * @return array[] field arrays (ticketsystemFieldType::withOptions())
     */
    public function editableFields( $category, ?ticketsystemTicket $t = null )
    {
        $staff = $this->access->isStaff();
        if ( $t !== null )
        {
            $allowed = $staff ? $this->access->canRead( $t )
                : $this->access->canReply( $t ) && !$this->settings->statusSet()->isClosed( $t->attribute( 'status' ) );
            if ( !$allowed )
                return array();
        }
        $out = array();
        foreach ( ticketsystemField::forQueue( (string)$category, $staff ) as $f )
        {
            if ( !$staff && $f->attribute( 'field_type' ) === 'user' )
                continue;
            $key = 'cf_' . $f->attribute( 'identifier' );
            $right = $t !== null ? $this->rules()->fieldRight( $t, $key )
                                 : $this->rules()->fieldRightIn( (string)$category, $this->settings->statusSet()->role( 'Default' ), $key, true );
            if ( $right === null || $right['mode'] !== 'editable' )
                continue;
            $out[] = $f->asArray() + ( $t !== null ? array( 'rule_required' => (int)$right['required'] ) : array() );
        }
        return $out;
    }

    /**
     * The fields whose values the reader may see: every field of the queue for staff, otherwise the ones that are
     * not staff-only.
     *
     * @return array[]
     */
    public function visibleFields( $category )
    {
        $out = array();
        foreach ( ticketsystemField::forQueue( (string)$category, $this->access->isStaff() ) as $f )
            $out[] = $f->asArray();
        return $out;
    }

    /**
     * The list filters the reader has: searchable, not retired fields; staff-only and staff member fields for staff alone.
     *
     * @return array cf_<identifier> => array( label, type 'field', field )
     */
    public function filterSpec()
    {
        $staff = $this->access->isStaff();
        $out = array();
        foreach ( ticketsystemField::all() as $f )
        {
            if ( !(int)$f->attribute( 'searchable' ) || ( !$staff && ( (int)$f->attribute( 'staff_only' ) || $f->attribute( 'field_type' ) === 'user' ) ) )
                continue;
            $out[$f->filterName()] = array( 'label' => (string)$f->attribute( 'name' ), 'type' => 'field', 'field' => $f->asArray() );
        }
        return $out;
    }

    /**
     * The conditions on ticketsystem_ticket of the cf_ keys of a filter. A key the reader has no filter for and a value
     * the field does not accept add nothing. Each field filter becomes the ids of the newest matching tickets (at most
     * [FieldSettings] MaxFilterMatches, default 5000), so no subquery or join is needed.
     *
     * @param bool $truncated set to true when a filter matched more tickets than the limit
     * @return string[]
     */
    public function filterConditions( array $filter, &$truncated = false )
    {
        $max = max( 1, (int)$this->settings->value( 'FieldSettings', 'MaxFilterMatches', 5000 ) );
        $spec = null;
        $out = array();
        foreach ( $filter as $name => $value )
        {
            if ( strncmp( (string)$name, 'cf_', 3 ) !== 0 )
                continue;
            if ( $spec === null )
                $spec = $this->filterSpec();
            if ( !isset( $spec[$name] ) )
                continue;
            $field = $spec[$name]['field'];
            $parsed = ticketsystemFieldType::parseFilter( $field, $value );
            if ( $parsed === null )
                continue;
            $where = ticketsystemFieldType::valueCondition( $field, $parsed, ticketsystemDesk::quoter(), $this->access->userId() );
            $rows = eZDB::instance()->arrayQuery( 'SELECT ticket_id FROM ticketsystem_field_value WHERE ' . $where . ' ORDER BY ticket_id DESC',
                                                  array( 'limit' => $max + 1 ) );
            $ids = array();
            foreach ( is_array( $rows ) ? $rows : array() as $r )
                $ids[] = (int)$r['ticket_id'];
            if ( count( $ids ) > $max )
            {
                $truncated = true;
                $ids = array_slice( $ids, 0, $max );
            }
            $out[] = ticketsystemReport::inList( 'id', $ids );
        }
        return $out;
    }

    /**
     * The ids of the tickets whose text in a searchable text or long text field matches a LIKE pattern. Retired fields
     * and, for a reader who is not staff, staff-only fields are left out. Long text is matched in its first 255 characters.
     *
     * @param string $like a pattern of ticketsystemDesk::likePattern()
     * @param int $max the most ticket ids to return
     * @return array ticket id => true, the newest first, at most $max
     */
    public function textMatches( $like, $max )
    {
        $staff = $this->access->isStaff();
        $ids = array();
        foreach ( ticketsystemField::all() as $f )
        {
            if ( !(int)$f->attribute( 'searchable' ) || ( !$staff && (int)$f->attribute( 'staff_only' ) ) )
                continue;
            if ( $f->attribute( 'field_type' ) === 'text' || $f->attribute( 'field_type' ) === 'textarea' )
                $ids[] = (int)$f->attribute( 'id' );
        }
        if ( !$ids || (string)$like === '' )
            return array();
        $rows = eZDB::instance()->arrayQuery( 'SELECT ticket_id FROM ticketsystem_field_value WHERE ' . ticketsystemReport::inList( 'field_id', $ids )
                                              . ' AND LOWER(value_search) LIKE ' . call_user_func( ticketsystemDesk::quoter(), $like )
                                              . ' ORDER BY ticket_id DESC', array( 'limit' => (int)$max ) );
        $out = array();
        foreach ( is_array( $rows ) ? $rows : array() as $r )
            $out[(int)$r['ticket_id']] = true;
        return $out;
    }

    /**
     * What the search form renders for the custom fields: the rows of filterRows() with the input names the search
     * form posts (SearchField[cf_x]).
     *
     * @param array $filter the validated filter of the search (cf_<identifier> => value)
     * @return array[]
     */
    public function searchRows( array $filter )
    {
        return $this->filterRows( $filter, 'SearchField' );
    }

    /**
     * What the filter bar renders for the custom fields, one row per filter the reader has.
     *
     * @param array $filter the validated filter of the list (cf_<identifier> => value)
     * @param string $input name of the input array
     * @return array[] id (of the input), name (Filter[cf_x]), label, type, choices (key => label), staff (id => name), value
     */
    public function filterRows( array $filter, $input = 'Filter' )
    {
        $rows = array();
        foreach ( $this->filterSpec() as $key => $def )
        {
            $f = $def['field'];
            $choices = array();
            if ( $f['field_type'] === 'choice' || $f['field_type'] === 'multichoice' )
            {
                foreach ( $f['options']['choices'] as $c )
                    if ( is_array( $c ) && isset( $c['key'] ) )
                        $choices[(string)$c['key']] = isset( $c['label'] ) ? (string)$c['label'] : (string)$c['key'];
            }
            $rows[] = array( 'id' => 'ts-f-' . $key, 'name' => $input . '[' . $key . ']', 'label' => $def['label'], 'type' => $f['field_type'], 'choices' => $choices,
                             'staff' => $f['field_type'] === 'user' ? $this->staffMembers() : array(),
                             'value' => isset( $filter[$key] ) ? (string)$filter[$key] : '' );
        }
        return $rows;
    }

    /**
     * What the form template renders, one row per editable field.
     *
     * @param array $posted identifier => posted input (wins over the stored value)
     * @param array $errors cf_<identifier> => message
     * @return array[]
     */
    public function formRows( $category, array $posted = array(), ?ticketsystemTicket $t = null, array $errors = array() )
    {
        $stored = $t !== null ? ticketsystemFieldValue::forTicket( $t->attribute( 'id' ) ) : array();
        $rows = array();
        $opening = $this->settings->statusSet()->role( 'Default' );
        foreach ( $this->editableFields( $category, $t ) as $f )
        {
            $id = $f['identifier'];
            if ( $t === null )
            {
                // a new ticket: the form marks what the rules of the opening status require, as the service will check it
                $right = $this->rules()->fieldRightIn( (string)$category, $opening, 'cf_' . $id, true );
                $f['rule_required'] = $right !== null && $right['required'] ? 1 : 0;
            }
            $multi = $f['field_type'] === 'multichoice';
            if ( array_key_exists( $id, $posted ) )
            {
                $raw = $posted[$id];
                $value = $multi ? array_values( array_filter( (array)$raw, 'is_scalar' ) ) : ( is_scalar( $raw ) ? (string)$raw : '' );
            }
            else
            {
                $text = isset( $stored[(int)$f['id']] ) ? (string)$stored[(int)$f['id']]->attribute( 'value_text' ) : '';
                $value = $multi ? ( $text === '' ? array() : explode( '|', $text ) ) : $text;
            }
            $choices = array();
            foreach ( $f['options']['choices'] as $c )
            {
                if ( is_array( $c ) && isset( $c['key'] ) )
                    $choices[(string)$c['key']] = isset( $c['label'] ) ? (string)$c['label'] : (string)$c['key'];
            }
            $rows[] = array( 'identifier' => $id, 'input' => 'TicketField[' . $id . ']', 'name' => $f['name'], 'description' => $f['description'],
                'type' => $f['field_type'], 'required' => (int)$f['required'] || !empty( $f['rule_required'] ) ? 1 : 0, 'staff_only' => (int)$f['staff_only'], 'choices' => $choices,
                'value' => $value, 'staff' => $f['field_type'] === 'user' ? $this->staffMembers() : array(),
                'error' => isset( $errors['cf_' . $id] ) ? (string)$errors['cf_' . $id] : '',
                'step' => $f['field_type'] === 'number' && $f['options']['decimals'] > 0 ? '0.' . str_repeat( '0', $f['options']['decimals'] - 1 ) . '1' : '1' );
        }
        return $rows;
    }

    /**
     * The fields of a queue the reader may fill in on a new ticket that a form did not show, for instance because it
     * was drawn for another queue.
     *
     * @param string[] $sent identifiers of the fields the form showed
     * @return string[] identifiers
     */
    public function notShown( $category, array $sent )
    {
        $out = array();
        foreach ( $this->editableFields( $category ) as $f )
            if ( !in_array( (string)$f['identifier'], $sent, true ) )
                $out[] = (string)$f['identifier'];
        return $out;
    }

    /**
     * Validates what a form sent. Only fields the reader may fill in and that the form showed ($sent) are read; a
     * value for any other field is ignored. On a new ticket (no $t) a required field the form did not show counts as
     * empty, so a form drawn for another queue cannot skip it.
     *
     * @param array $posted identifier => input
     * @param string[] $sent identifiers of the fields the form showed
     * @return array array( errors (cf_<identifier> => message), clean (field id => normalise() result plus field) )
     */
    public function validate( $category, array $posted, array $sent, ?ticketsystemTicket $t = null )
    {
        $errors = array();
        $clean = array();
        $context = array( 'sent' => true, 'textarea_max' => (int)$this->settings->value( 'FieldSettings', 'TextareaMaxLength', 5000 ) );
        foreach ( $this->editableFields( $category, $t ) as $f )
        {
            $id = $f['identifier'];
            if ( !in_array( $id, $sent, true ) )
            {
                if ( $t === null && (int)$f['required'] )
                    $errors['cf_' . $id] = sprintf( 'Please fill in %s.', $f['name'] );
                continue;
            }
            if ( $f['field_type'] === 'user' )
                $context['staff'] = $this->staffMembers();
            $norm = ticketsystemFieldType::normalise( $f, isset( $posted[$id] ) ? $posted[$id] : '', $context );
            if ( $norm['error'] !== '' )
            {
                $errors['cf_' . $id] = $norm['error'];
                continue;
            }
            // an unchecked required checkbox counts as empty
            $blank = $norm['empty'] || ( $f['field_type'] === 'checkbox' && (int)$norm['value_int'] === 0 );
            if ( $blank && ( (int)$f['required'] || !empty( $f['rule_required'] ) ) )
            {
                $errors['cf_' . $id] = sprintf( 'Please fill in %s.', $f['name'] );
                continue;
            }
            $clean[(int)$f['id']] = $norm + array( 'field' => $f );
        }
        return array( $errors, $clean );
    }

    /**
     * Writes the values of a new ticket without history events.
     *
     * @param array $clean second result of validate()
     * @return int rows written
     */
    public function storeNew( ticketsystemTicket $t, array $clean, $actorId )
    {
        $n = 0;
        foreach ( $clean as $c )
        {
            if ( ticketsystemFieldValue::write( $t, $c['field'], $c, (int)$actorId, false ) )
                $n++;
        }
        return $n;
    }

    /**
     * Gives a ticket the values of another one for the fields it has no value for (a merge); its own values stay. Every
     * copied value writes a history event on $to, as a change from empty. A service copy: the caller has checked the
     * rights. Values of retired fields are copied like any other, since retiring keeps the data.
     *
     * @return int values copied
     */
    public function copyMissing( ticketsystemTicket $from, ticketsystemTicket $to, $actorId )
    {
        $have = ticketsystemFieldValue::forTicket( $to->attribute( 'id' ) );
        $n = 0;
        foreach ( ticketsystemFieldValue::forTicket( $from->attribute( 'id' ) ) as $fieldId => $row )
        {
            $field = ticketsystemField::fetchByID( (int)$fieldId );
            if ( isset( $have[(int)$fieldId] ) || !$field )
                continue;
            self::copyRow( $row, $to, (int)$actorId );
            ticketsystemService::event( $to, (int)$actorId, 'cf_' . $field->attribute( 'identifier' ), '',
                                        mb_substr( (string)$row->attribute( 'value_text' ), 0, 255 ) );
            $n++;
        }
        return $n;
    }

    /**
     * Gives a ticket all values of another one (a split), without history events, like the values a ticket starts with.
     *
     * @return int values copied
     */
    public function copyAll( ticketsystemTicket $from, ticketsystemTicket $to )
    {
        $n = 0;
        foreach ( ticketsystemFieldValue::forTicket( $from->attribute( 'id' ) ) as $row )
        {
            self::copyRow( $row, $to, (int)$row->attribute( 'modified_by' ) );
            $n++;
        }
        return $n;
    }

    /** Stores a copy of a value row on another ticket. */
    protected static function copyRow( ticketsystemFieldValue $row, ticketsystemTicket $to, $actorId )
    {
        ticketsystemFieldValue::make( array( 'ticket_id' => (int)$to->attribute( 'id' ), 'field_id' => (int)$row->attribute( 'field_id' ),
            'value_text' => (string)$row->attribute( 'value_text' ), 'value_search' => (string)$row->attribute( 'value_search' ),
            'value_int' => (int)$row->attribute( 'value_int' ), 'modified' => time(), 'modified_by' => (int)$actorId ) )->store();
    }

    /**
     * The values of a ticket the reader may see: the visible fields of the ticket's current queue, set or not.
     * Nothing when the reader may not read the ticket.
     *
     * @return array[] identifier, name, type, staff_only, value_text, display, empty
     */
    public function ticketValues( ticketsystemTicket $t )
    {
        if ( !$this->access->canRead( $t ) )
            return array();
        return $this->valueRows( $t, ticketsystemFieldValue::forTicket( $t->attribute( 'id' ) ) );
    }

    /**
     * The values of several tickets the reader may see, the stored values read in one go. A ticket the reader may
     * not read is left out.
     *
     * @param ticketsystemTicket[] $tickets
     * @return array[] ticket id => rows as ticketValues() gives them
     */
    public function valuesForTickets( array $tickets )
    {
        $readable = array();
        foreach ( $tickets as $t )
            if ( $this->access->canRead( $t ) )
                $readable[(int)$t->attribute( 'id' )] = $t;
        $stored = ticketsystemFieldValue::forTickets( array_keys( $readable ) );
        $out = array();
        foreach ( $readable as $id => $t )
            $out[$id] = $this->valueRows( $t, isset( $stored[$id] ) ? $stored[$id] : array() );
        return $out;
    }

    /** @param ticketsystemFieldValue[] $stored field id => row */
    protected function valueRows( ticketsystemTicket $t, array $stored )
    {
        $out = array();
        foreach ( $this->visibleFields( (string)$t->attribute( 'category' ) ) as $f )
        {
            // a field hidden for the reader by the rules is left out, with its value; unreadable rules hide it too
            $right = $this->rules()->fieldRight( $t, 'cf_' . $f['identifier'] );
            if ( $right === null || $right['mode'] === 'hidden' )
                continue;
            $text = isset( $stored[(int)$f['id']] ) ? (string)$stored[(int)$f['id']]->attribute( 'value_text' ) : '';
            $out[] = array( 'identifier' => $f['identifier'], 'name' => $f['name'], 'type' => $f['field_type'], 'staff_only' => (int)$f['staff_only'],
                            'value_text' => $text, 'display' => ticketsystemFieldType::display( $f, $text, self::userNames( $f, $text ) ),
                            'empty' => $text === '' );
        }
        return $out;
    }

    /**
     * The definitions the reader may see: the fields of one queue, or of every queue when $category is empty; not
     * retired, and without the staff-only ones unless the reader is staff.
     *
     * @return array[] field arrays (ticketsystemFieldType::withOptions())
     */
    public function definitions( $category = '' )
    {
        if ( (string)$category !== '' )
            return $this->visibleFields( $category );
        $staff = $this->access->isStaff();
        $out = array();
        foreach ( ticketsystemField::all() as $f )
            if ( $staff || !(int)$f->attribute( 'staff_only' ) )
                $out[] = $f->asArray();
        return $out;
    }

    /**
     * The CSV columns of the custom fields: cf_<identifier> of every field not retired, in the order of the
     * definitions; staff-only fields only for staff.
     *
     * @return array[] field arrays (ticketsystemFieldType::withOptions())
     */
    protected function csvFields()
    {
        return $this->definitions( '' );
    }

    /** @return string[] the header cells of the custom field columns */
    public function csvHeaders()
    {
        return array_map( function ( $f ) { return 'cf_' . $f['identifier']; }, $this->csvFields() );
    }

    /**
     * The cells of the custom field columns, the stored values read in one go. A value of a field that does not apply
     * to the queue of its ticket is left empty.
     *
     * @param string[] $tickets ticket id => queue identifier
     * @return array[] ticket id => cells in the order of csvHeaders()
     */
    public function csvCells( array $tickets )
    {
        $fields = $this->csvFields();
        $stored = $fields ? ticketsystemFieldValue::forTickets( array_keys( $tickets ) ) : array();
        $out = array();
        foreach ( $tickets as $id => $category )
        {
            $cells = array();
            foreach ( $fields as $f )
            {
                $row = isset( $stored[(int)$id][(int)$f['id']] ) ? $stored[(int)$id][(int)$f['id']] : null;
                $text = $row && ticketsystemFieldType::appliesTo( $f['categories'], (string)$category ) ? (string)$row->attribute( 'value_text' ) : '';
                $cells[] = $text === '' ? '' : ticketsystemFieldType::csvValue( $f, $text, self::userNames( $f, $text ) );
            }
            $out[(int)$id] = $cells;
        }
        return $out;
    }

    /**
     * Saves what the field form of a ticket sent. Every value is validated before anything is written; a value for a
     * field the reader may not change is ignored. Each change writes a history event.
     *
     * @param array $posted identifier => input
     * @param string[] $sent identifiers of the fields the form showed
     * @return array ok, message, errors (cf_<identifier> => message)
     */
    public function save( ticketsystemTicket $t, array $posted, array $sent )
    {
        $category = (string)$t->attribute( 'category' );
        if ( !$this->editableFields( $category, $t ) )
            return array( 'ok' => false, 'message' => 'You cannot change these fields.', 'errors' => array() );
        list( $errors, $clean ) = $this->validate( $category, $posted, array_map( 'strval', $sent ), $t );
        if ( $errors )
            return array( 'ok' => false, 'message' => 'Please correct the marked fields.', 'errors' => $errors );

        $changed = 0;
        $db = eZDB::instance();
        $db->begin();
        foreach ( $clean as $fieldId => $c )
        {
            // the rule of the single-value path is checked again for every field written
            $row = ticketsystemField::fetchByID( (int)$fieldId );
            if ( !$row || !ticketsystemFieldValue::mayChange( $this->access, $this->settings, $t, $row ) )
                continue;
            if ( ticketsystemFieldValue::write( $t, $c['field'], $c, $this->access->userId(), true ) )
                $changed++;
        }
        $db->commit();
        return array( 'ok' => true, 'message' => $changed ? 'The fields were saved.' : 'Nothing changed.', 'errors' => array() );
    }

    /**
     * The custom field rows of a ticket's mails, whoever acts: the set fields that apply to the ticket's queue, not
     * retired, each with its display value; staff-only fields only with $forStaff.
     *
     * @return array[] label, value
     */
    public static function mailRows( ticketsystemTicket $t, $forStaff, ?ticketsystemSettings $settings = null )
    {
        $stored = ticketsystemFieldValue::forTicket( $t->attribute( 'id' ) );
        if ( !$stored )
            return array();
        $out = array();
        foreach ( ticketsystemField::forQueue( (string)$t->attribute( 'category' ), (bool)$forStaff ) as $row )
        {
            $f = $row->asArray();
            $text = isset( $stored[(int)$f['id']] ) ? (string)$stored[(int)$f['id']]->attribute( 'value_text' ) : '';
            if ( $text === '' )
                continue;
            $out[] = array( 'label' => (string)$f['name'], 'value' => ticketsystemFieldType::display( $f, $text, self::userNames( $f, $text ) ) );
        }
        return $out;
    }

    /**
     * The canned reply placeholders of a ticket's fields, cf_<identifier> => display value. A canned reply goes to the
     * customer, so a staff-only field, an empty one and one that does not apply to the queue give ''.
     *
     * @return string[]
     */
    public static function cannedValues( ticketsystemTicket $t )
    {
        $out = array();
        // retired fields too, so their placeholders become '' instead of reaching the customer as written
        foreach ( ticketsystemField::all( true ) as $row )
            $out['cf_' . $row->attribute( 'identifier' )] = '';
        if ( !$out )
            return $out;
        $stored = ticketsystemFieldValue::forTicket( $t->attribute( 'id' ) );
        foreach ( ticketsystemField::forQueue( (string)$t->attribute( 'category' ), false ) as $row )
        {
            $f = $row->asArray();
            $text = isset( $stored[(int)$f['id']] ) ? (string)$stored[(int)$f['id']]->attribute( 'value_text' ) : '';
            if ( $text !== '' )
                $out['cf_' . $f['identifier']] = ticketsystemFieldType::display( $f, $text, self::userNames( $f, $text ) );
        }
        return $out;
    }

    /** The name of the user a user field holds, for display(); a user that no longer exists shows as #<id>. */
    public static function userNames( array $field, $valueText )
    {
        if ( $field['field_type'] !== 'user' || (int)$valueText <= 0 )
            return array();
        $o = eZContentObject::fetch( (int)$valueText );
        return $o ? array( (int)$valueText => (string)$o->attribute( 'name' ) ) : array();
    }

    protected function staffMembers()
    {
        if ( $this->staff === null )
            $this->staff = ( new ticketsystemService( $this->access, $this->settings ) )->staffMembers();
        return $this->staff;
    }
}
