<?php
/**
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/**
 * Creating, changing, retiring and deleting custom field definitions, for those who hold the policy "fields".
 * The form rules are ticketsystemFieldType::checkDefinition().
 */
class ticketsystemFieldAdmin
{
    /** Stored queue list of a field whose queues all disappeared: it applies to no queue ('' means every queue). */
    const NO_QUEUE = '|';

    /** @var ticketsystemAccess */
    protected $access;
    /** @var ticketsystemSettings */
    protected $settings;

    public function __construct( ticketsystemAccess $access, ?ticketsystemSettings $settings = null )
    {
        $this->access = $access;
        $this->settings = $settings ? $settings : ticketsystemSettings::instance();
    }

    public function mayManage()
    {
        return $this->access->may( 'fields' );
    }

    /**
     * Creates the field (id 0) or changes it. $in holds the columns of the form plus choices_text and categories.
     *
     * @return array ok, message, errors (key => message), field (ticketsystemField|null)
     */
    public function save( $id, array $in )
    {
        if ( !$this->mayManage() )
            return $this->refused();
        $id = (int)$id;
        $existing = null;
        if ( $id )
        {
            $existing = ticketsystemField::fetchByID( $id );
            if ( !$existing )
                return $this->result( false, ezpI18n::tr( 'extension/ticketsystem', 'The field does not exist.' ) );
        }
        $in['choices'] = isset( $in['choices_text'] ) ? $in['choices_text'] : ( isset( $in['choices'] ) ? $in['choices'] : '' );

        $queues = array_map( 'strval', array_keys( $this->settings->categories() ) );
        $hasValues = $existing ? ticketsystemFieldValue::countForField( $id ) > 0 : false;
        list( $errors, $clean ) = ticketsystemFieldType::checkDefinition( $in, $queues, $existing ? $existing->values() : null,
            $hasValues, (int)$this->settings->value( 'FieldSettings', 'MaxChoices', 200 ) );

        if ( !$existing && !isset( $errors['identifier'] ) && ticketsystemField::fetchByIdentifier( $clean['identifier'] ) )
            $errors['identifier'] = ezpI18n::tr( 'extension/ticketsystem', 'Another field has this identifier.' );
        if ( $errors )
            return $this->result( false, ezpI18n::tr( 'extension/ticketsystem', 'The field was not saved. Check the marked entries.' ), $errors );

        // Queues were chosen but none exists any more: apply to no queue, not to every queue.
        if ( $clean['categories'] === '' && !empty( $in['categories'] ) )
            $clean['categories'] = self::NO_QUEUE;

        $now = time();
        $field = $existing ? $existing : ticketsystemField::make( array( 'created' => $now, 'retired' => 0 ) );
        foreach ( $clean as $name => $value )
            $field->setAttribute( $name, $value );
        $field->setAttribute( 'modified', $now );
        $field->setAttribute( 'modified_by', $this->access->userId() );
        $field->store();
        ticketsystemField::forget();
        return $this->result( true, ezpI18n::tr( 'extension/ticketsystem', 'The field was saved.' ), array(), $field );
    }

    /** Deletes a field without values; a field with values is retired instead. */
    public function delete( $id )
    {
        if ( !$this->mayManage() )
            return $this->refused();
        $field = ticketsystemField::fetchByID( (int)$id );
        if ( !$field )
            return $this->result( false, ezpI18n::tr( 'extension/ticketsystem', 'The field does not exist.' ) );
        if ( ticketsystemFieldValue::countForField( $field->attribute( 'id' ) ) > 0 )
        {
            $this->setRetired( $field, true );
            return $this->result( true, ezpI18n::tr( 'extension/ticketsystem', 'The field has values; it was retired instead.' ), array(), $field );
        }
        $field->remove();
        ticketsystemField::forget();
        return $this->result( true, ezpI18n::tr( 'extension/ticketsystem', 'The field was deleted.' ) );
    }

    /** Hides a field everywhere (its values are kept) or brings it back. */
    public function retire( $id, $retired = true )
    {
        if ( !$this->mayManage() )
            return $this->refused();
        $field = ticketsystemField::fetchByID( (int)$id );
        if ( !$field )
            return $this->result( false, ezpI18n::tr( 'extension/ticketsystem', 'The field does not exist.' ) );
        $this->setRetired( $field, (bool)$retired );
        return $this->result( true, $retired ? ezpI18n::tr( 'extension/ticketsystem', 'The field was retired.' )
                                             : ezpI18n::tr( 'extension/ticketsystem', 'The field was restored.' ), array(), $field );
    }

    /**
     * The definitions for the list, retired ones included, optionally only those that apply to a queue. scope: all
     * (every queue), queues (the labels in categories) or none (no queue left).
     *
     * @return array[] id, identifier, name, type, categories (labels), scope, required, staff_only, searchable, retired,
     *                 position, values (number of tickets with a value)
     */
    public function rows( $queue = '' )
    {
        $labels = $this->settings->categories();
        $out = array();
        foreach ( ticketsystemField::all( true ) as $f )
        {
            $stored = (string)$f->attribute( 'categories' );
            if ( (string)$queue !== '' && !ticketsystemFieldType::appliesTo( $stored, (string)$queue ) )
                continue;
            $names = array();
            foreach ( ticketsystemFieldType::withOptions( $f->values() )['category_list'] as $c )
                $names[] = isset( $labels[$c] ) ? (string)$labels[$c] : $c;
            $out[] = array(
                'id' => (int)$f->attribute( 'id' ), 'identifier' => (string)$f->attribute( 'identifier' ),
                'name' => (string)$f->attribute( 'name' ), 'type' => (string)$f->attribute( 'field_type' ),
                'categories' => $names, 'scope' => $stored === '' ? 'all' : ( $names ? 'queues' : 'none' ),
                'required' => (int)$f->attribute( 'required' ), 'staff_only' => (int)$f->attribute( 'staff_only' ),
                'searchable' => (int)$f->attribute( 'searchable' ), 'retired' => (int)$f->attribute( 'retired' ),
                'position' => (int)$f->attribute( 'position' ),
                'values' => ticketsystemFieldValue::countForField( $f->attribute( 'id' ) ) );
        }
        return $out;
    }

    protected function setRetired( ticketsystemField $field, $retired )
    {
        $field->setAttribute( 'retired', $retired ? 1 : 0 );
        $field->setAttribute( 'modified', time() );
        $field->setAttribute( 'modified_by', $this->access->userId() );
        $field->store();
        ticketsystemField::forget();
    }

    protected function refused()
    {
        return $this->result( false, ezpI18n::tr( 'extension/ticketsystem', 'You cannot change custom fields.' ) );
    }

    protected function result( $ok, $message, array $errors = array(), $field = null )
    {
        return array( 'ok' => (bool)$ok, 'message' => $message, 'errors' => $errors, 'field' => $field );
    }
}
