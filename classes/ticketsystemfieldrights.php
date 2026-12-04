<?php
/**
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/**
 * What a person's roles say about one ticket field in a queue and status. Pure: no database, no kernel; the caller
 * loads the rows.
 *
 * A row sets one field to editable, required, readonly or hidden for a role, in one queue or every queue ("*") and
 * in one status or every status ("*"). Per role the most specific matching row counts; across the person's roles that
 * have a matching row the most permissive visibility counts and the field is required when any of them says so. A
 * rule only narrows: apply() never gives back what the base right (staff, read scope, staff-only) already took away.
 */
class ticketsystemFieldRights
{
    const ANY = '*';
    const MODES = array( 'editable', 'required', 'readonly', 'hidden' );
    const BUILTIN = array( 'priority', 'queue', 'assignee' );

    /** @var array valid rows, each with role_id, queue, status, field_key, field_mode */
    protected $rows = array();

    /**
     * @param array $rows arrays with role_id, queue, status, field_key, field_mode; a row with an unknown mode is dropped
     */
    public function __construct( array $rows )
    {
        foreach ( $rows as $row )
        {
            $mode = (string)$row['field_mode'];
            if ( !in_array( $mode, self::MODES, true ) )
                continue;
            $this->rows[] = array( 'role_id' => (int)$row['role_id'], 'queue' => (string)$row['queue'],
                                   'status' => (string)$row['status'], 'field_key' => (string)$row['field_key'],
                                   'field_mode' => $mode );
        }
    }

    /**
     * The combined rule for a field, or null when no role has a matching row (today's behaviour applies).
     *
     * @param string $queue the ticket's queue
     * @param string $status the ticket's status
     * @param string $field priority, queue, assignee or cf_<identifier>
     * @param int[] $roleIds
     * @return array|null array( 'mode' => editable|readonly|hidden, 'required' => bool )
     */
    public function rule( $queue, $status, $field, array $roleIds )
    {
        $queue = (string)$queue;
        $status = (string)$status;
        $field = (string)$field;
        $best = array();
        foreach ( $this->rows as $row )
        {
            if ( $row['field_key'] !== $field || !in_array( $row['role_id'], $roleIds, true ) )
                continue;
            if ( ( $row['queue'] !== $queue && $row['queue'] !== self::ANY )
              || ( $row['status'] !== $status && $row['status'] !== self::ANY ) )
                continue;
            $specificity = ( $row['queue'] === self::ANY ? 0 : 2 ) + ( $row['status'] === self::ANY ? 0 : 1 );
            $id = $row['role_id'];
            if ( !isset( $best[$id] ) || $specificity > $best[$id][0] )
                $best[$id] = array( $specificity, $row['field_mode'] );
        }
        if ( !$best )
            return null;

        $rank = array( 'hidden' => 0, 'readonly' => 1, 'editable' => 2, 'required' => 2 );
        $mode = 'hidden';
        $required = false;
        foreach ( $best as $entry )
        {
            if ( $rank[$entry[1]] > $rank[$mode] )
                $mode = $entry[1] === 'required' ? 'editable' : $entry[1];
            if ( $entry[1] === 'required' )
                $required = true;
        }
        return array( 'mode' => $mode, 'required' => $required );
    }

    /**
     * The effective right: the base right AND the rule. A rule never widens.
     *
     * @param array|null $rule from rule()
     * @param bool $baseVisible whether the person may see the field without rules
     * @param bool $baseEditable whether the person may change the field without rules
     * @return array array( 'mode' => editable|readonly|hidden, 'required' => bool )
     */
    public static function apply( $rule, $baseVisible, $baseEditable )
    {
        if ( !$baseVisible )
            return array( 'mode' => 'hidden', 'required' => false );
        $mode = $baseEditable ? 'editable' : 'readonly';
        $required = false;
        if ( is_array( $rule ) )
        {
            $ruleMode = isset( $rule['mode'] ) ? $rule['mode'] : 'editable';
            if ( $ruleMode === 'hidden' )
                return array( 'mode' => 'hidden', 'required' => false );
            if ( $ruleMode === 'readonly' )
                $mode = 'readonly';
            $required = $mode === 'editable' && !empty( $rule['required'] );
        }
        return array( 'mode' => $mode, 'required' => $required );
    }

    /** Whether a value counts as empty for a required field: '', null, 0, '0' (no assignee), an empty array. */
    public static function isEmpty( $value )
    {
        if ( is_array( $value ) )
            return !$value;
        if ( $value === null || $value === 0 || $value === '0' )
            return true;
        return trim( (string)$value ) === '';
    }
}
