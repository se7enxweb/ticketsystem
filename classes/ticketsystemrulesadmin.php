<?php
/**
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/**
 * The rules page (ticketsystem/rules) for those who hold the policy "rules": the transition table and the field rights
 * per role and queue,
 * starting a queue from today's rules, putting it back to today's rules, and removing stale rows. Every write checks
 * the policy itself, validates against the existing roles, queues and the status set, and is written to the audit.
 */
class ticketsystemRulesAdmin
{
    const SECTIONS = array( 'transitions', 'fields' );
    const ANY = '*';
    const AUDIT = 'ticketsystem-rules';
    const EXPIRED = 'The form had expired. Nothing was saved; please send it again.';
    const REFUSED = 'You cannot change the help desk rules.';
    const WRITE_ERROR = 'The rules could not be written; nothing was changed.';
    const UNGOVERNED = ' A queue has no rules left and follows today\'s rules again.';
    const UNREADABLE = 'The roles or the field definitions could not be read; nothing was changed.';

    /** @var ticketsystemAccess */
    protected $access;
    /** @var ticketsystemSettings */
    protected $settings;
    /** @var eZRole[]|null by id */
    protected $roleObjects;
    /** @var bool whether the roles were read as a list */
    protected $rolesRead = true;
    /** @var ticketsystemField[]|false|null every definition, retired ones included; false when they could not be read */
    protected $definitions;

    public function __construct( ticketsystemAccess $access, ?ticketsystemSettings $settings = null )
    {
        $this->access = $access;
        $this->settings = $settings ?: ticketsystemSettings::instance();
    }

    /** How "*" (every queue) travels in the address of the rules page. */
    const ANY_IN_ADDRESS = 'all';
    /** Marks a queue whose own identifier would read as "every queue" (or starts with the mark) in the address. */
    const ADDRESS_ESCAPE = '~';

    /**
     * The value of the view parameter (queue) for a queue: "*" becomes "all", and a queue named "all" (or starting
     * with "~") gets a leading "~", so no queue can be mistaken for every queue.
     */
    public static function queueToAddress( $queue )
    {
        $queue = (string)$queue;
        if ( $queue === self::ANY )
            return self::ANY_IN_ADDRESS;
        if ( $queue === self::ANY_IN_ADDRESS || strncmp( $queue, self::ADDRESS_ESCAPE, 1 ) === 0 )
            return self::ADDRESS_ESCAPE . $queue;
        return $queue;
    }

    /** The queue a value of the view parameter (queue) names; the reverse of queueToAddress(). */
    public static function queueFromAddress( $param )
    {
        $param = (string)$param;
        if ( strncmp( $param, self::ADDRESS_ESCAPE, 1 ) === 0 )
            return (string)substr( $param, 1 );
        return $param === self::ANY_IN_ADDRESS ? self::ANY : $param;
    }

    public function mayEdit()
    {
        return $this->access->may( 'rules' );
    }

    /** @return array role id => name, every role of the installation */
    public function roles()
    {
        $out = array();
        foreach ( $this->roleObjects() as $id => $role )
            $out[$id] = (string)$role->attribute( 'name' );
        return $out;
    }

    /** @return int[] the roles that may manage tickets (ticketsystem/manage, ticketsystem/* or every module) */
    public function staffRoleIds()
    {
        return $this->rolesWith( 'manage' );
    }

    /** @return int[] the roles that may reply to tickets (ticketsystem/reply, ticketsystem/* or every module) */
    public function replyRoleIds()
    {
        return $this->rolesWith( 'reply' );
    }

    /** @return array queue identifier => label, "*" (every queue) first */
    public function queues()
    {
        $out = array( self::ANY => 'Every queue' );
        foreach ( $this->settings->categories() as $id => $label )
            $out[(string)$id] = (string)$label;
        return $out;
    }

    /** @return array queue => whether a transition row names it or every queue */
    public function governed()
    {
        $named = array();
        foreach ( ticketsystemTransitionRule::fetchBy( array() ) as $row )
            $named[(string)$row->attribute( 'queue' )] = true;
        $out = array();
        foreach ( array_keys( $this->queues() ) as $queue )
            $out[(string)$queue] = isset( $named[(string)$queue] ) || isset( $named[self::ANY] );
        return $out;
    }

    /** Whether a queue that was governed by transition rows before ($governed, from governed()) is not any more. */
    protected function lostGovernance( array $governed )
    {
        foreach ( $this->governed() as $queue => $now )
            if ( !$now && !empty( $governed[$queue] ) )
                return true;
        return false;
    }

    /** @return array from status ("*" for any) => target statuses, the stored rows of one role and queue */
    public function transitions( $roleId, $queue )
    {
        $out = array();
        foreach ( ticketsystemTransitionRule::fetchBy( array( 'role_id' => (int)$roleId, 'queue' => (string)$queue ) ) as $row )
            $out[(string)$row->attribute( 'from_status' )][] = (string)$row->attribute( 'to_status' );
        return $out;
    }

    /**
     * Replaces the rows of one role and queue with the given changes.
     *
     * @param array $pairs from status ("*" for any) => list of target statuses
     * @return array ok, message, errors
     */
    public function saveTransitions( $roleId, $queue, $pairs )
    {
        if ( !$this->mayEdit() )
            return $this->fail( self::REFUSED );
        $roleId = (int)$roleId;
        $queue = is_string( $queue ) ? $queue : '';
        $errors = array();
        if ( !isset( $this->roles()[$roleId] ) )
            $errors['role'] = 'The role does not exist.';
        if ( !isset( $this->queues()[$queue] ) )
            $errors['queue'] = 'The queue does not exist.';
        $set = $this->settings->statusSet();
        $wanted = array();
        if ( !is_array( $pairs ) )
            $errors['transitions'] = 'The changes are not a list.';
        else
            foreach ( $pairs as $from => $targets )
            {
                $from = (string)$from;
                if ( $from !== self::ANY && !$set->has( $from ) )
                {
                    $errors['status:' . $from] = sprintf( 'The status "%s" is not in the status set.', $from );
                    continue;
                }
                if ( !is_array( $targets ) )
                {
                    $errors['from:' . $from] = sprintf( 'The changes from "%s" are not a list of statuses.', $from );
                    continue;
                }
                foreach ( $targets as $to )
                {
                    if ( !is_string( $to ) )
                    {
                        $errors['from:' . $from] = sprintf( 'The changes from "%s" are not a list of statuses.', $from );
                        continue;
                    }
                    if ( !$set->has( $to ) )
                    {
                        $errors['status:' . $to] = sprintf( 'The status "%s" is not in the status set.', $to );
                        continue;
                    }
                    // a change into the current status is no change
                    if ( $to !== $from )
                        $wanted[$from][$to] = true;
                }
            }
        if ( $errors )
            return $this->fail( 'Nothing was saved. Check the role, the queue and the statuses.', $errors );

        $rows = array();
        foreach ( array_merge( array( self::ANY ), array_keys( $set->statuses ) ) as $from )
            foreach ( array_keys( $set->statuses ) as $to )
                if ( isset( $wanted[(string)$from][(string)$to] ) )
                    $rows[] = array( 'role_id' => $roleId, 'queue' => $queue, 'from_status' => (string)$from, 'to_status' => (string)$to );
        $conds = array( 'role_id' => $roleId, 'queue' => $queue );
        $before = ticketsystemTransitionRule::countBy( $conds );
        $governed = $this->governed();
        if ( !$this->replace( $conds, $rows ) )
            return $this->fail( self::WRITE_ERROR );
        $this->audit( $this->auditLine( 'save', $roleId, $queue, $before, count( $rows ) ) );
        return $this->ok( 'The changes were saved.' . ( $this->lostGovernance( $governed ) ? self::UNGOVERNED : '' ) );
    }

    /**
     * What the fields section shows for a queue.
     *
     * @param string $queue
     * @param int $roleId the chosen role (0: none, no modes)
     * @return array fields (key => label: priority, queue, assignee, then cf_<identifier> of the queue), statuses (id, label;
     *               "*" for every status first), modes (the valid ones), rules (field => status => mode of the role), stale
     *               (the stale field rows of the queue)
     */
    public function fields( $queue, $roleId = 0 )
    {
        $queue = is_string( $queue ) ? $queue : '';
        $fields = $this->fieldLabels( $queue );
        $statuses = array( array( 'id' => self::ANY, 'label' => 'Every status' ) );
        foreach ( $this->settings->statusSet()->rows() as $s )
            $statuses[] = array( 'id' => $s['id'], 'label' => $s['label'] );
        $rules = array();
        if ( $roleId && isset( $this->roles()[(int)$roleId] ) && isset( $this->queues()[$queue] ) )
            foreach ( ticketsystemFieldRule::fetchBy( array( 'role_id' => (int)$roleId, 'queue' => $queue ) ) as $row )
                $rules[(string)$row->attribute( 'field_key' )][(string)$row->attribute( 'status' )] = (string)$row->attribute( 'field_mode' );
        $stale = array();
        foreach ( $this->stale() as $row )
            if ( $row['kind'] === 'field' && $row['queue'] === $queue )
                $stale[] = $row;
        return array( 'fields' => $fields, 'statuses' => $statuses, 'modes' => ticketsystemFieldRights::MODES, 'rules' => $rules, 'stale' => $stale );
    }

    /**
     * Replaces the field rows of one role and queue.
     *
     * @param array $modes field (priority, queue, assignee, cf_<identifier>) => status ("*" for every status) => mode, or ""
     *                     for no rule
     * @return array ok, message, errors
     */
    public function saveFields( $roleId, $queue, $modes )
    {
        if ( !$this->mayEdit() )
            return $this->fail( self::REFUSED );
        if ( !$this->readable() )
            return $this->fail( self::UNREADABLE );
        $roleId = (int)$roleId;
        $queue = is_string( $queue ) ? $queue : '';
        $errors = array();
        if ( !isset( $this->roles()[$roleId] ) )
            $errors['role'] = 'The role does not exist.';
        if ( !isset( $this->queues()[$queue] ) )
            $errors['queue'] = 'The queue does not exist.';
        $set = $this->settings->statusSet();
        $known = isset( $this->queues()[$queue] ) ? $this->fieldLabels( $queue ) : array();
        $wanted = array();
        if ( !is_array( $modes ) )
            $errors['fields'] = 'The changes are not a list.';
        else
            foreach ( $modes as $field => $perStatus )
            {
                $field = (string)$field;
                if ( !isset( $known[$field] ) )
                {
                    $errors['field:' . $field] = sprintf( 'The field "%s" does not exist for this queue.', $field );
                    continue;
                }
                if ( !is_array( $perStatus ) )
                {
                    $errors['field:' . $field] = sprintf( 'The modes of the field "%s" are not a list.', $field );
                    continue;
                }
                foreach ( $perStatus as $status => $mode )
                {
                    $status = (string)$status;
                    if ( $status !== self::ANY && !$set->has( $status ) )
                    {
                        $errors['status:' . $status] = sprintf( 'The status "%s" is not in the status set.', $status );
                        continue;
                    }
                    if ( !is_string( $mode ) || ( $mode !== '' && !in_array( $mode, ticketsystemFieldRights::MODES, true ) ) )
                    {
                        $errors['mode:' . $field . ':' . $status] = sprintf( 'The mode for the field "%s" in status "%s" is not valid.', $field, $status );
                        continue;
                    }
                    if ( $mode !== '' )
                        $wanted[$field][$status] = $mode;
                }
            }
        if ( $errors )
            return $this->fail( 'Nothing was saved. Check the role, the queue, the fields, the statuses and the modes.', $errors );

        $rows = array();
        foreach ( array_keys( $known ) as $field )
            foreach ( array_merge( array( self::ANY ), array_keys( $set->statuses ) ) as $status )
                if ( isset( $wanted[$field][(string)$status] ) )
                    $rows[] = array( 'role_id' => $roleId, 'queue' => $queue, 'status' => (string)$status, 'field_key' => $field,
                                     'field_mode' => $wanted[$field][(string)$status] );
        // rows of a retired field stay: the field may be brought back
        $retired = array_diff_key( $this->fieldLabels( $queue, true ), $known );
        $conds = array( 'role_id' => $roleId, 'queue' => $queue );
        $before = 0;
        $drop = array();
        foreach ( ticketsystemFieldRule::fetchBy( $conds ) as $old )
        {
            $before++;
            if ( !isset( $retired[(string)$old->attribute( 'field_key' )] ) )
                $drop[] = (int)$old->attribute( 'id' );
        }
        $removals = $drop ? array( array( 'ticketsystemFieldRule', array( 'id' => array( $drop ) ) ) ) : array();
        $inserts = array();
        foreach ( $rows as $row )
            $inserts[] = array( 'ticketsystemFieldRule', $row );
        if ( !$this->write( $removals, $inserts ) )
            return $this->fail( self::WRITE_ERROR );
        $this->audit( $this->auditLine( 'save', $roleId, $queue, $before, count( $rows ) + $before - count( $drop ), 'fields' ) );
        return $this->ok( 'The changes were saved.' );
    }

    /** @return array field key => label for a queue: the built-in fields, then the custom fields that apply to it */
    protected function fieldLabels( $queue, $withRetired = false )
    {
        $out = array( 'priority' => 'Priority', 'queue' => 'Queue', 'assignee' => 'Assignee' );
        foreach ( (array)$this->definitions() as $field )
        {
            if ( !$withRetired && (int)$field->attribute( 'retired' ) )
                continue;
            if ( $queue === self::ANY || ticketsystemFieldType::appliesTo( (string)$field->attribute( 'categories' ), (string)$queue ) )
                $out[$field->filterName()] = (string)$field->attribute( 'name' );
        }
        return $out;
    }

    /** @return ticketsystemField[]|false every definition by position, retired ones included; false when not readable */
    protected function definitions()
    {
        if ( $this->definitions === null )
        {
            $def = ticketsystemField::definition();
            try
            {
                $rows = eZPersistentObject::fetchObjectList( $def, null, array(), $def['sort'], null );
            }
            catch ( Throwable $e )
            {
                $rows = false;
            }
            $this->definitions = is_array( $rows ) ? $rows : false;
        }
        return $this->definitions;
    }

    /** Whether the roles and the field definitions were read as lists; without them stale rows cannot be told from live ones. */
    protected function readable()
    {
        $this->roleObjects();
        return $this->rolesRead && $this->definitions() !== false;
    }

    /** @return eZRole[]|mixed the roles of the installation; tests override it */
    protected function fetchRoles()
    {
        return eZRole::fetchList();
    }

    /** Fills an empty queue's table with rows that reproduce today's rules. */
    public function seed( $queue )
    {
        if ( !$this->mayEdit() )
            return $this->fail( self::REFUSED );
        $queue = is_string( $queue ) ? $queue : '';
        if ( !isset( $this->queues()[$queue] ) )
            return $this->fail( 'The queue does not exist.', array( 'queue' => 'The queue does not exist.' ) );
        if ( ticketsystemTransitionRule::countBy( array( 'queue' => $queue ) ) > 0 )
            return $this->fail( 'The queue already has rules. Put it back to today\'s rules first.' );
        $rows = ticketsystemTransitionTable::seed( $this->settings->statusSet(), $this->staffRoleIds(), $this->replyRoleIds(), $queue );
        if ( !$rows )
            return $this->fail( 'No role may manage or reply to tickets; nothing was stored.' );
        if ( !$this->replace( array( 'queue' => $queue ), $rows ) )
            return $this->fail( self::WRITE_ERROR );
        $this->audit( $this->auditLine( 'seed', '', $queue, 0, count( $rows ) ) );
        return $this->ok( 'The queue starts from today\'s rules.' );
    }

    /** Removes every transition row of a queue, so it follows today's rules again. */
    public function reset( $queue, $confirmed )
    {
        if ( !$this->mayEdit() )
            return $this->fail( self::REFUSED );
        $queue = is_string( $queue ) ? $queue : '';
        if ( !isset( $this->queues()[$queue] ) )
            return $this->fail( 'The queue does not exist.', array( 'queue' => 'The queue does not exist.' ) );
        if ( !$confirmed )
            return $this->fail( 'Tick the confirmation to put the queue back to today\'s rules.', array( 'confirm' => 'Tick the confirmation.' ) );
        $conds = array( 'queue' => $queue );
        $before = ticketsystemTransitionRule::countBy( $conds );
        if ( !$this->replace( $conds, array() ) )
            return $this->fail( self::WRITE_ERROR );
        $this->audit( $this->auditLine( 'reset', '', $queue, $before, 0 ) );
        if ( $queue === self::ANY )
            return $this->ok( 'The rows for every queue ("*") were removed.' . ( in_array( true, $this->governed(), true ) ? ' Queues with rules of their own keep them.' : '' ) );
        if ( $this->governed()[$queue] )
            return $this->ok( 'The rows of this queue were removed. The rows for every queue ("*") still apply to it.' );
        return $this->ok( 'The queue follows today\'s rules again.' );
    }

    /**
     * The rows that have no effect: a status the status set does not have, a queue that does not exist, a role that
     * was removed.
     *
     * @return array[] id, role_id, role (name, "" when removed), queue, from_status, to_status, reason
     */
    public function stale()
    {
        $set = $this->settings->statusSet();
        if ( !$this->readable() )
            return array();
        $roles = $this->roles();
        $queues = $this->queues();
        $knownByQueue = array();
        $out = array();
        foreach ( ticketsystemTransitionRule::fetchBy( array() ) as $row )
        {
            $r = $row->values();
            $reasons = array();
            if ( !isset( $roles[$r['role_id']] ) )
                $reasons[] = 'the role was removed';
            if ( !isset( $queues[$r['queue']] ) )
                $reasons[] = 'the queue does not exist';
            if ( ( $r['from_status'] !== self::ANY && !$set->has( $r['from_status'] ) ) || !$set->has( $r['to_status'] ) )
                $reasons[] = 'a status is not in the status set';
            if ( $reasons )
                $out[] = array( 'kind' => 'transition', 'id' => $r['id'], 'role_id' => $r['role_id'], 'role' => isset( $roles[$r['role_id']] ) ? $roles[$r['role_id']] : '',
                                'queue' => $r['queue'], 'from_status' => $r['from_status'], 'to_status' => $r['to_status'],
                                'reason' => implode( '; ', $reasons ), 'reasons' => $reasons );
        }
        foreach ( ticketsystemFieldRule::fetchBy( array() ) as $row )
        {
            $r = $row->values();
            $reasons = array();
            if ( !isset( $roles[$r['role_id']] ) )
                $reasons[] = 'the role was removed';
            if ( !isset( $queues[$r['queue']] ) )
                $reasons[] = 'the queue does not exist';
            else
            {
                if ( !isset( $knownByQueue[$r['queue']] ) )
                    $knownByQueue[$r['queue']] = $this->fieldLabels( $r['queue'], true );
                if ( !isset( $knownByQueue[$r['queue']][$r['field_key']] ) )
                    $reasons[] = 'the field does not exist for the queue';
            }
            if ( $r['status'] !== self::ANY && !$set->has( $r['status'] ) )
                $reasons[] = 'a status is not in the status set';
            if ( !in_array( $r['field_mode'], ticketsystemFieldRights::MODES, true ) )
                $reasons[] = 'the mode is not known';
            if ( $reasons )
                $out[] = array( 'kind' => 'field', 'id' => $r['id'], 'role_id' => $r['role_id'], 'role' => isset( $roles[$r['role_id']] ) ? $roles[$r['role_id']] : '',
                                'queue' => $r['queue'], 'from_status' => $r['status'], 'to_status' => '', 'field' => $r['field_key'],
                                'mode' => $r['field_mode'], 'reason' => implode( '; ', $reasons ), 'reasons' => $reasons );
        }
        return $out;
    }

    /** Removes the rows stale() lists, those of the transition table and of the field rights in one transaction. */
    public function removeStale()
    {
        if ( !$this->mayEdit() )
            return $this->fail( self::REFUSED );
        if ( !$this->readable() )
            return $this->fail( self::UNREADABLE );
        $stale = $this->stale();
        if ( !$stale )
            return $this->ok( 'There were no stale rules.' );
        $governed = $this->governed();
        $ids = array( 'transition' => array(), 'field' => array() );
        foreach ( $stale as $row )
            $ids[$row['kind']][] = $row['id'];
        $removals = array();
        if ( $ids['transition'] )
            $removals[] = array( 'ticketsystemTransitionRule', array( 'id' => array( $ids['transition'] ) ) );
        if ( $ids['field'] )
            $removals[] = array( 'ticketsystemFieldRule', array( 'id' => array( $ids['field'] ) ) );
        if ( !$this->write( $removals, array() ) )
            return $this->fail( self::WRITE_ERROR );
        $section = $ids['transition'] && $ids['field'] ? 'transitions+fields' : ( $ids['field'] ? 'fields' : 'transitions' );
        $this->audit( $this->auditLine( 'remove-stale', '', '', count( $stale ), count( $this->stale() ), $section ) );
        return $this->ok( 'The stale rules were removed.' . ( $this->lostGovernance( $governed ) ? self::UNGOVERNED : '' ) );
    }

    /**
     * Handles a POST of the page: RulesSave (RulesRole, RulesQueue, Transition[<from>][]), RulesSaveFields (RulesRole, RulesQueue,
     * FieldMode[<field>][<status>]), RulesSeed (RulesQueue),
     * RulesReset (RulesQueue, RulesResetConfirm), RulesRemoveStale.
     *
     * @param bool $tokenValid whether the form token of the request is valid
     * @return array ok (null when no button was sent), message, errors, role and queue to show next (0 and "" when
     *               not valid)
     */
    public function handle( array $post, $tokenValid )
    {
        $roleId = isset( $post['RulesRole'] ) && is_string( $post['RulesRole'] ) && ctype_digit( $post['RulesRole'] ) ? (int)$post['RulesRole'] : 0;
        $queue = isset( $post['RulesQueue'] ) && is_string( $post['RulesQueue'] ) ? $post['RulesQueue'] : '';
        $next = array( 'role' => isset( $this->roles()[$roleId] ) ? $roleId : 0, 'queue' => isset( $this->queues()[$queue] ) ? $queue : '' );
        $buttons = array_filter( array( 'RulesSave', 'RulesSaveFields', 'RulesSeed', 'RulesReset', 'RulesRemoveStale' ), function ( $b ) use ( $post ) {
            return isset( $post[$b] );
        } );
        if ( !$buttons )
            return array( 'ok' => null, 'message' => '', 'errors' => array() ) + $next;
        if ( !$tokenValid )
            return $this->fail( self::EXPIRED ) + $next;
        if ( !$this->mayEdit() )
            return $this->fail( self::REFUSED ) + $next;
        switch ( reset( $buttons ) )
        {
            case 'RulesSave':
                if ( !$roleId )
                    return $this->fail( 'The role does not exist.', array( 'role' => 'The role does not exist.' ) ) + $next;
                $r = $this->saveTransitions( $roleId, $queue, isset( $post['Transition'] ) ? $post['Transition'] : array() );
                break;
            case 'RulesSaveFields':
                if ( !$roleId )
                    return $this->fail( 'The role does not exist.', array( 'role' => 'The role does not exist.' ) ) + $next;
                $r = $this->saveFields( $roleId, $queue, isset( $post['FieldMode'] ) ? $post['FieldMode'] : array() );
                break;
            case 'RulesSeed':
                $r = $this->seed( $queue );
                break;
            case 'RulesReset':
                $r = $this->reset( $queue, !empty( $post['RulesResetConfirm'] ) );
                break;
            default:
                $r = $this->removeStale();
        }
        return $r + $next;
    }

    /**
     * What the page shows.
     *
     * @param string $section
     * @param int $roleId the chosen role (0: none)
     * @param string $queue the chosen queue ("*" for every queue, "" for none)
     */
    public function pageVars( $section, $roleId, $queue )
    {
        $roles = $this->roles();
        $queues = $this->queues();
        $roleId = isset( $roles[(int)$roleId] ) ? (int)$roleId : 0;
        $queue = is_string( $queue ) && isset( $queues[$queue] ) ? $queue : '';
        $set = $this->settings->statusSet();
        $statuses = array();
        foreach ( $set->rows() as $s )
            $statuses[] = array( 'id' => $s['id'], 'label' => $s['label'] );
        return array(
            'section' => in_array( $section, self::SECTIONS, true ) ? $section : 'transitions',
            'roles' => $roles, 'role' => $roleId, 'queues' => $queues, 'queue' => $queue, 'governed' => $this->governed(),
            // queue => the value of the view parameter (queue) that names it
            'queue_params' => array_combine( array_map( 'strval', array_keys( $queues ) ),
                                             array_map( array( __CLASS__, 'queueToAddress' ), array_keys( $queues ) ) ),
            'queue_param' => $queue === '' ? '' : self::queueToAddress( $queue ),
            'sources' => array_merge( array( array( 'id' => self::ANY, 'label' => 'Any status' ) ), $statuses ),
            'targets' => $statuses,
            'matrix' => $roleId && $queue !== '' ? $this->transitions( $roleId, $queue ) : array(),
            'queue_has_rows' => $queue !== '' && ticketsystemTransitionRule::countBy( array( 'queue' => $queue ) ) > 0,
            'fields' => $queue !== '' && $section === 'fields' ? $this->fields( $queue, $roleId ) : array(),
            'stale' => $this->stale(),
            'may_edit' => $this->mayEdit(),
        );
    }

    /** Writes a line to the audit "ticketsystem-rules" (when the site audits). Tests override it. */
    protected function audit( array $attributes )
    {
        if ( class_exists( 'eZAudit' ) )
            eZAudit::writeAudit( self::AUDIT, $attributes );
    }

    protected function auditLine( $action, $roleId, $queue, $before, $after, $section = 'transitions' )
    {
        return array( 'Actor' => $this->access->userId(), 'Action' => $action, 'Section' => $section, 'Role' => $roleId,
                      'Queue' => $queue, 'Rows before' => (int)$before, 'Rows after' => (int)$after );
    }

    /** Removes the rows matching $conds and stores $rows in one transaction. */
    protected function replace( array $conds, array $rows, $class = 'ticketsystemTransitionRule' )
    {
        $inserts = array();
        foreach ( $rows as $row )
            $inserts[] = array( $class, $row );
        return $this->write( array( array( $class, $conds ) ), $inserts );
    }

    /**
     * Removes and stores rows in one transaction: nothing changes when a step fails.
     *
     * @param array[] $removals class name and conditions
     * @param array[] $inserts class name and row values
     */
    protected function write( array $removals, array $inserts )
    {
        $db = eZDB::instance();
        $db->begin();
        try
        {
            foreach ( $removals as $removal )
            {
                $class = $removal[0];
                eZPersistentObject::removeObject( $class::definition(), $removal[1] );
            }
            $now = time();
            foreach ( $inserts as $insert )
            {
                $class = $insert[0];
                $class::make( $insert[1] + array( 'modified' => $now, 'modified_by' => $this->access->userId() ) )->store();
            }
            if ( $db->commit() === false )
            {
                eZDebug::writeError( 'Could not commit the rules', 'ticketsystem' );
                return false;
            }
        }
        catch ( Throwable $e )
        {
            $db->rollback();
            eZDebug::writeError( 'Could not write the rules: ' . $e->getMessage(), 'ticketsystem' );
            return false;
        }
        ticketsystemRules::reset();
        return true;
    }

    /** @return int[] roles with a policy for ticketsystem/<function>, ticketsystem/* or every module */
    protected function rolesWith( $function )
    {
        $out = array();
        foreach ( $this->roleObjects() as $id => $role )
            foreach ( (array)$role->policyList() as $policy )
            {
                $module = (string)$policy->attribute( 'module_name' );
                $fn = (string)$policy->attribute( 'function_name' );
                if ( $module === '*' || ( $module === 'ticketsystem' && ( $fn === '*' || $fn === $function ) ) )
                {
                    $out[] = (int)$id;
                    break;
                }
            }
        return $out;
    }

    /** @return eZRole[] by id */
    protected function roleObjects()
    {
        if ( $this->roleObjects === null )
        {
            $this->roleObjects = array();
            $list = $this->fetchRoles();
            $this->rolesRead = is_array( $list );
            foreach ( (array)$list as $role )
                $this->roleObjects[(int)$role->attribute( 'id' )] = $role;
        }
        return $this->roleObjects;
    }

    protected function ok( $message )
    {
        return array( 'ok' => true, 'message' => $message, 'errors' => array() );
    }

    protected function fail( $message, array $errors = array() )
    {
        return array( 'ok' => false, 'message' => $message, 'errors' => $errors ? $errors : array( $message ) );
    }
}
