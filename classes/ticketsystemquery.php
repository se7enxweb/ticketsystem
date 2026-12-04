<?php
/**
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/**
 * Saved ticket views (doc/permissions.md "Saved views"): who may keep, see, change and share a view.
 *
 * The policy function ticketsystem/query has the limitation QueryShare: 1 Private, 2 Group (shared with one user
 * group), 3 Staff (shared with all staff); without a limitation all three. A view is private, shared with a group or
 * shared with all staff; only staff (ticketsystem/manage) share, customers keep private views only. The static rules
 * are pure and fail closed: an unknown visibility, a missing user or a missing level grants nothing.
 */
class ticketsystemQuery
{
    const LEVELS = array( '1' => 'private', '2' => 'group', '3' => 'staff' );

    /** @var array user id => levels */
    protected static $levels = array();

    /** How many pages of $max + 1 rows matchIds() reads at most without candidates. */
    const MATCH_SCAN_PAGES = 10;

    /** Page sizes offered when [SavedQuerySettings] PageSizes[] is not set. */
    const DEFAULT_PAGE_SIZES = array( 10, 25, 50, 100 );

    /** @var ticketsystemAccess */
    protected $access;
    /** @var ticketsystemSettings */
    protected $settings;
    /** @var array|null the spec of this reader */
    protected $spec;
    /** @var bool whether the last where clause was cut by a limit */
    protected $incomplete = false;
    /** @var array ticket id => true where the words of the last where clause matched a note but no post */
    protected $noteOnly = array();
    /** @var string the LIKE pattern of the words of the last where clause */
    protected $like = '';
    /** @var ticketsystemRules|null */
    protected $rules;
    /** @var array field identifier => condition on ticketsystem_ticket where this reader sees the field */
    protected $fieldScopes = array();

    public function __construct( ticketsystemAccess $access, ?ticketsystemSettings $settings = null )
    {
        $this->access = $access;
        $this->settings = $settings ?: ticketsystemSettings::instance();
    }

    /**
     * The share levels a policy result grants (pure).
     *
     * @param array $result eZUser::hasAccessTo()
     * @return array private => bool, group => bool, staff => bool
     */
    public static function shareLevelsOf( array $result )
    {
        $word = isset( $result['accessWord'] ) ? $result['accessWord'] : 'no';
        $all = $word === 'yes';
        $out = array( 'private' => $all, 'group' => $all, 'staff' => $all );
        if ( $word !== 'limited' )
            return $out;
        foreach ( isset( $result['policies'] ) ? (array)$result['policies'] : array() as $limits )
        {
            if ( !isset( $limits['QueryShare'] ) )
                return array( 'private' => true, 'group' => true, 'staff' => true );
            foreach ( (array)$limits['QueryShare'] as $v )
                if ( is_scalar( $v ) && isset( self::LEVELS[(string)$v] ) )
                    $out[self::LEVELS[(string)$v]] = true;
        }
        return $out;
    }

    /** The share levels of this user: none when not signed in; cached per user id. */
    public static function levels( ticketsystemAccess $access )
    {
        $id = $access->userId();
        if ( !isset( self::$levels[$id] ) )
            self::$levels[$id] = $access->isSignedIn() && $id > 0
                ? self::shareLevelsOf( (array)$access->user()->hasAccessTo( 'ticketsystem', 'query' ) )
                : self::shareLevelsOf( array() );
        return self::$levels[$id];
    }

    /** Drops the cached levels (after a role change). */
    public static function forget()
    {
        self::$levels = array();
    }

    /**
     * Whether a reader sees a view (pure): their own, a group view of one of their groups (staff), a view for all
     * staff (staff). The caller checks that the reader holds ticketsystem/query.
     *
     * @param int[] $groupIds the reader's user group object ids (eZUser::groups(), groups above included)
     * @param array $row owner_id, visibility, group_id
     */
    public static function maySee( $isStaff, $userId, array $groupIds, array $row )
    {
        $userId = (int)$userId;
        if ( $userId <= 0 )
            return false;
        if ( (int)self::value( $row, 'owner_id' ) === $userId )
            return true;
        if ( !$isStaff )
            return false;
        $visibility = (string)self::value( $row, 'visibility' );
        if ( $visibility === 'staff' )
            return true;
        $group = (int)self::value( $row, 'group_id' );
        return $visibility === 'group' && $group > 0 && in_array( $group, self::ids( $groupIds ), true );
    }

    /**
     * Whether a user may store, change or delete a view as it is (pure). The owner may with any level and whatever
     * the visibility, even after losing the staff role; another staff member only a shared view they see, when their levels include its visibility.
     *
     * @param array $levels shareLevelsOf()
     * @param array $row owner_id, visibility, group_id
     */
    public static function mayKeep( array $levels, $isStaff, $userId, array $groupIds, array $row )
    {
        $userId = (int)$userId;
        $visibility = (string)self::value( $row, 'visibility' );
        if ( $userId <= 0 || !self::any( $levels ) || !in_array( $visibility, array_values( self::LEVELS ), true ) )
            return false;
        if ( (int)self::value( $row, 'owner_id' ) === $userId )
            return true;
        return $isStaff && $visibility !== 'private' && !empty( $levels[$visibility] )
            && self::maySee( $isStaff, $userId, $groupIds, $row );
    }

    /**
     * Whether a user may set a view from one visibility to another (pure; a new view comes from 'private'). Sharing
     * needs the level of the old and of the new visibility; private needs any level; customers keep private only.
     * The owner may always take their own view back to private, even after losing the level it was shared at.
     */
    public static function mayChangeVisibility( array $levels, $isStaff, $from, $to, $isOwner = false )
    {
        $valid = array_values( self::LEVELS );
        if ( !in_array( (string)$from, $valid, true ) || !in_array( (string)$to, $valid, true ) || !self::any( $levels ) )
            return false;
        if ( $isOwner === true && $to === 'private' )
            return true;
        if ( !$isStaff )
            return $from === 'private' && $to === 'private';
        foreach ( array( $from, $to ) as $v )
            if ( $v !== 'private' && empty( $levels[$v] ) )
                return false;
        return true;
    }

    /**
     * The SQL condition on ticketsystem_query for the views a reader sees (the same rule as maySee()).
     *
     * @param int[] $groupIds the reader's user group object ids
     */
    public static function visibleCondition( $isStaff, $userId, array $groupIds )
    {
        $userId = (int)$userId;
        if ( $userId <= 0 )
            return '0=1';
        $own = 'owner_id = ' . $userId;
        if ( !$isStaff )
            return $own;
        $parts = array( $own, "visibility = 'staff'" );
        $groups = self::ids( $groupIds );
        if ( $groups )
            $parts[] = "(visibility = 'group' AND " . ticketsystemReport::inList( 'group_id', $groups ) . ')';
        return '(' . implode( ' OR ', $parts ) . ')';
    }

    // ------------------------------------------------------------------------------- definition, spec, validation

    const VERSION = 1;
    const DATE_KEYS = array( 'opened' => 'created', 'updated' => 'modified', 'due' => 'resolve_due' );
    const NAME_MAX = 100;
    const MAX_LEFT_OUT = 50;
    const DEFAULT_PAGE_SIZE = 25;
    const DEFAULT_COLUMNS = array( 'number', 'subject', 'account', 'status', 'priority', 'queue', 'assignee', 'sla', 'posts', 'last_post' );
    const CUSTOMER_COLUMNS = array( 'number', 'subject', 'status', 'queue', 'posts', 'updated' );
    const VISIBILITIES = array( 'private', 'group', 'staff' );

    // ------------------------------------------------------------------------------------------- instance

    /** What this reader may put in a view: spec() with the reader's queues, fields, staff, page sizes and groups. */
    public function specFor()
    {
        if ( $this->spec !== null )
            return $this->spec;
        $isStaff = $this->access->isStaff();
        $set = $this->settings->statusSet();
        $fields = $this->fields();
        $visible = array();
        // a field is offered when the reader sees it in at least one queue and status, as fieldScope() decides
        foreach ( $fields->definitions() as $f )
            if ( $this->fieldScope( $f ) !== '0=1' )
                $visible[] = $f;
        $staff = $isStaff ? ( new ticketsystemService( $this->access, $this->settings ) )->staffMembers() : array();
        return $this->spec = self::spec( array_keys( $set->statuses ), $this->settings->priorities(), $this->settings->categories(), $staff,
                                         $visible, $isStaff, self::usablePageSizes( (array)$this->settings->value( 'SavedQuerySettings', 'PageSizes', array() ) ),
                                         $isStaff ? self::userGroups() : array(), $this->defaultsFromSettings() );
    }

    /** The positive whole numbers of a PageSizes[] list; the built-in sizes when none is left. */
    public static function usablePageSizes( array $sizes )
    {
        $out = array();
        foreach ( $sizes as $s )
            if ( is_numeric( $s ) && (int)$s > 0 )
                $out[(int)$s] = (int)$s;
        return $out ? array_values( $out ) : self::DEFAULT_PAGE_SIZES;
    }

    /** The user groups below the Users root: object id => name. */
    protected static function userGroups()
    {
        $out = array();
        $root = (int)eZINI::instance( 'content.ini' )->variable( 'NodeSettings', 'UserRootNode' );
        foreach ( (array)eZContentObjectTreeNode::subTreeByNodeID( array( 'ClassFilterType' => 'include', 'ClassFilterArray' => array( 'user_group' ),
                                                                          'Limitation' => array(), 'IgnoreVisibility' => true ), $root ) as $n )
            $out[(int)$n->attribute( 'contentobject_id' )] = (string)$n->attribute( 'name' );
        return $out;
    }

    /**
     * One page of a view within the reader's own scope and user id, never the saver's.
     *
     * @param string $sort a sort key for this request; the view's when empty or not offered
     * @param string $order asc or desc
     * @return array total, tickets, in_notes, incomplete, left_out, definition
     */
    public function run( array $definition, $offset, $limit, $sort = '', $order = '', $now = null )
    {
        $now = $now === null ? time() : (int)$now;
        $spec = $this->specFor();
        $n = self::normalize( $definition, $spec );
        $def = $n['definition'];
        $out = array( 'total' => 0, 'tickets' => array(), 'in_notes' => array(), 'incomplete' => false,
                      'left_out' => $n['left_out'], 'definition' => $def );
        $where = $this->whereFor( $def, $now, true );
        if ( $where === null )
            return $out;
        $out['total'] = ticketsystemTicket::countWhere( $where );
        $out['tickets'] = ticketsystemTicket::fetchWhere( $where, max( 0, (int)$offset ), max( 1, (int)$limit ), $this->orderBy( $spec, $def, $sort, $order ) );
        $out['incomplete'] = $this->incomplete;
        // found "in a note" only when neither the subject nor a post matched
        foreach ( $out['tickets'] as $t )
            if ( isset( $this->noteOnly[(int)$t->attribute( 'id' )] ) && !ticketsystemReport::likeMatches( $this->like, (string)$t->attribute( 'subject' ) ) )
                $out['in_notes'][(int)$t->attribute( 'id' )] = true;
        return $out;
    }

    /** The ORDER BY of a request: the requested sort when the spec offers it, else the view's, ties broken by id. */
    protected function orderBy( array $spec, array $def, $sort, $order )
    {
        $sort = isset( $spec['sorts'][(string)$sort] ) ? (string)$sort : $def['sort'];
        $dir = ( in_array( $order, array( 'asc', 'desc' ), true ) ? $order : $def['order'] ) === 'asc' ? 'ASC' : 'DESC';
        $by = array();
        foreach ( $spec['sorts'][$sort] as $column )
            $by[] = $column . ' ' . $dir;
        $by[] = 'id ' . $dir;
        return implode( ', ', $by );
    }

    /** The WHERE clause of a view within the reader's scope; null when the reader may read no ticket. */
    public function where( array $definition, $now, $withStatus = true )
    {
        $n = self::normalize( $definition, $this->specFor() );
        return $this->whereFor( $n['definition'], (int)$now, $withStatus );
    }

    /**
     * status => number of tickets of a view, every status. Words are matched per status, among the same candidates
     * a run of the view filtered by that status uses, so a count and that run's total agree.
     */
    public function statusCounts( array $definition, $now )
    {
        $def = self::normalize( $definition, $this->specFor() )['definition'];
        $out = array();
        $incomplete = false;
        foreach ( array_keys( $this->settings->statusSet()->statuses ) as $s )
        {
            $where = $this->whereFor( $def, (int)$now, false, (string)$s );
            if ( $where === null )
                return array();
            $incomplete = $incomplete || $this->incomplete;
            $out[$s] = ticketsystemTicket::countWhere( $where );
        }
        $this->incomplete = $incomplete;
        return $out;
    }

    // ------------------------------------------------------------------------------------------- keeping views

    /** Whether saved views are switched on ([SavedQuerySettings] Enabled). */
    public function enabled()
    {
        return $this->settings->enabled( 'SavedQuerySettings', 'Enabled', 'enabled' );
    }

    /** The reader's user group object ids (groups above included). */
    public function groupIds()
    {
        return $this->access->isSignedIn() ? self::ids( (array)$this->access->user()->groups() ) : array();
    }

    /**
     * The views this reader sees, by name: their own while holding ticketsystem/query, and as staff the views shared
     * with them. With $menuOnly the views marked for the menu, at most MaxInMenu. Empty when the feature is off.
     *
     * @return ticketsystemSavedQuery[]
     */
    public function visible( $menuOnly = false )
    {
        $condition = $this->visibleSql();
        if ( $condition === null )
            return array();
        if ( $menuOnly )
            $condition .= ' AND in_menu = 1';
        $rows = eZDB::instance()->arrayQuery( 'SELECT * FROM ticketsystem_query WHERE ' . $condition . ' ORDER BY name ASC, id ASC',
                                              $menuOnly ? array( 'limit' => $this->setting( 'MaxInMenu', 10 ) ) : array() );
        $out = array();
        foreach ( is_array( $rows ) ? $rows : array() as $row )
        {
            $q = new ticketsystemSavedQuery( $row );
            if ( $this->maySeeRow( $q ) )
                $out[] = $q;
        }
        return $out;
    }

    /** One view this reader sees, or null (unknown, not visible, feature off). */
    public function fetchVisible( $id )
    {
        if ( (int)$id <= 0 || $this->visibleSql() === null )
            return null;
        $q = ticketsystemSavedQuery::fetchByID( (int)$id );
        return $q instanceof ticketsystemSavedQuery && $this->maySeeRow( $q ) ? $q : null;
    }

    /** One view this reader may change or delete, or null. */
    public function fetchEditable( $id )
    {
        $q = $this->fetchVisible( $id );
        return $q && $this->mayEdit( $q ) ? $q : null;
    }

    /** Whether this reader may change or delete a view as it is stored. */
    public function mayEdit( ticketsystemSavedQuery $q )
    {
        return $this->enabled() && self::mayKeep( self::levels( $this->access ), $this->access->isStaff(), $this->access->userId(),
                                                  $this->groupIds(), $q->values() );
    }

    /**
     * Stores a new view ($id 0) or changes one. The owner of a new view is the reader; the owner of a changed one
     * stays. The stored view and the view after the change must both be the reader's to keep, and the visibility
     * may only move between levels the reader holds; the owner may always make their view private.
     *
     * @param array $input name, visibility, group_id, in_menu, filter, fields, columns, sort, order, limit
     * @return array ok, message, errors, id, found (false when $id is not a view this reader may change)
     */
    public function save( $id, array $input )
    {
        $id = (int)$id;
        $levels = self::levels( $this->access );
        $isStaff = $this->access->isStaff();
        $uid = $this->access->userId();
        $groups = $this->groupIds();
        $existing = null;
        if ( $id > 0 )
        {
            $existing = $this->fetchEditable( $id );
            if ( !$existing )
                return self::refused( 'This view cannot be found.', array(), false );
        }
        else if ( !$this->enabled() || !self::any( $levels ) )
            return self::refused( 'You may not keep views.' );

        if ( isset( $input['name'] ) && is_scalar( $input['name'] ) )
            $input['name'] = trim( preg_replace( '/\s+/u', ' ', ticketsystemText::clean( (string)$input['name'] ) ) );
        $spec = $this->specFor();
        $v = self::validate( $input, $spec, time() );
        $errors = $v['errors'];
        $to = isset( $input['visibility'] ) && is_scalar( $input['visibility'] ) && in_array( (string)$input['visibility'], self::VISIBILITIES, true )
            ? (string)$input['visibility'] : $v['visibility'];
        $from = $existing ? (string)$existing->attribute( 'visibility' ) : 'private';
        $after = array( 'owner_id' => $existing ? (int)$existing->attribute( 'owner_id' ) : $uid, 'visibility' => $to,
                        'group_id' => $to === 'group' ? $v['group_id'] : 0 );
        if ( $to === 'group' && $v['group_id'] > 0 && !in_array( $v['group_id'], $groups, true ) )
            $errors['group_id'] = 'Share the view with one of your own groups.';
        $isOwner = !$existing || (int)$existing->attribute( 'owner_id' ) === $uid;
        if ( !self::mayChangeVisibility( $levels, $isStaff, $from, $to, $isOwner )
             || ( !isset( $errors['group_id'] ) && !self::mayKeep( $levels, $isStaff, $uid, $groups, $after ) ) )
        {
            $errors['visibility'] = 'You may not share views this way.';
            return self::refused( 'You may not share views this way.', $errors );
        }
        if ( $errors )
            return self::refused( 'Please check the form.', $errors );
        if ( !$existing )
        {
            $max = $this->setting( 'MaxPerUser', 50 );
            if ( ticketsystemSavedQuery::countBy( array( 'owner_id' => $uid ) ) >= $max )
                return self::refused( ezpI18n::tr( 'extension/ticketsystem', 'You can keep at most %1 views.', null, array( '%1' => (string)$max ) ) );
        }
        $now = time();
        $q = $existing ?: ticketsystemSavedQuery::make( array( 'owner_id' => $uid, 'created' => $now ) );
        $q->setAttribute( 'name', $v['name'] );
        $q->setAttribute( 'visibility', $to );
        $q->setAttribute( 'group_id', $after['group_id'] );
        $q->setAttribute( 'in_menu', $v['in_menu'] ? 1 : 0 );
        $q->setAttribute( 'definition', json_encode( self::normalize( $v['definition'], $spec )['definition'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
        $q->setAttribute( 'modified', $now );
        $q->setAttribute( 'modified_by', $uid );
        $q->store();
        return array( 'ok' => true, 'message' => 'The view was saved.', 'errors' => array(), 'id' => (int)$q->attribute( 'id' ), 'found' => true );
    }

    /**
     * Deletes a view this reader may change.
     *
     * @return array ok, message, found (false when $id is not a view this reader may change)
     */
    public function delete( $id )
    {
        $q = $this->fetchEditable( (int)$id );
        if ( !$q )
            return array( 'ok' => false, 'message' => 'This view cannot be found.', 'found' => false );
        $q->remove();
        return array( 'ok' => true, 'message' => 'The view was deleted.', 'found' => true );
    }

    /**
     * The form values of a view: a stored one, or a new one filled from the desk's view parameters (status, q,
     * priority, category, reply, assignee, sla, sort, order); what the reader may not use is left out.
     *
     * @return array id, name, visibility, group_id, in_menu, filter, fields, columns, sort, order, limit
     */
    public function formValues( ?ticketsystemSavedQuery $q = null, array $params = array() )
    {
        $spec = $this->specFor();
        if ( $q )
        {
            $def = self::normalize( $q->decoded(), $spec )['definition'];
            return array( 'id' => (int)$q->attribute( 'id' ), 'name' => (string)$q->attribute( 'name' ), 'visibility' => (string)$q->attribute( 'visibility' ),
                          'group_id' => (int)$q->attribute( 'group_id' ), 'in_menu' => (int)$q->attribute( 'in_menu' ) ) + $def;
        }
        $def = self::normalize( self::prefill( $params ), $spec )['definition'];
        return array( 'id' => 0, 'name' => '', 'visibility' => 'private', 'group_id' => 0, 'in_menu' => 0 ) + $def;
    }

    /**
     * A definition from the desk's view parameters (pure): the filter keys of the desk, the sort and the order;
     * nothing else. Values are checked later by normalize().
     */
    public static function prefill( array $params )
    {
        $filter = array();
        foreach ( array( 'status', 'q', 'priority', 'category', 'reply', 'assignee', 'sla' ) as $k )
            if ( isset( $params[$k] ) && is_scalar( $params[$k] ) && trim( rawurldecode( (string)$params[$k] ) ) !== '' )
                $filter[$k] = trim( rawurldecode( (string)$params[$k] ) );
        $def = array( 'filter' => $filter );
        foreach ( array( 'sort', 'order' ) as $k )
            if ( isset( $params[$k] ) && is_scalar( $params[$k] ) && (string)$params[$k] !== '' )
                $def[$k] = (string)$params[$k];
        return $def;
    }

    /** The SQL condition of the views this reader sees; null when none (feature off, not signed in, no right). */
    protected function visibleSql()
    {
        if ( !$this->enabled() || !$this->access->isSignedIn() )
            return null;
        $isStaff = $this->access->isStaff();
        if ( self::any( self::levels( $this->access ) ) )
            return self::visibleCondition( $isStaff, $this->access->userId(), $this->groupIds() );
        if ( !$isStaff )
            return null;
        // staff without ticketsystem/query still see the views shared with them
        $parts = array( "visibility = 'staff'" );
        if ( $groups = $this->groupIds() )
            $parts[] = "(visibility = 'group' AND " . ticketsystemReport::inList( 'group_id', $groups ) . ')';
        return '(' . implode( ' OR ', $parts ) . ')';
    }

    /** The same rule as visibleSql(), on one row. */
    protected function maySeeRow( ticketsystemSavedQuery $q )
    {
        $row = $q->values();
        $isStaff = $this->access->isStaff();
        if ( !self::maySee( $isStaff, $this->access->userId(), $this->groupIds(), $row ) )
            return false;
        return self::any( self::levels( $this->access ) ) || ( $isStaff && $row['visibility'] !== 'private' );
    }

    protected static function refused( $message, array $errors = array(), $found = true )
    {
        return array( 'ok' => false, 'message' => $message, 'errors' => $errors, 'id' => 0, 'found' => $found );
    }

    /** Whether the last where() or run() was cut by MaxCandidates or MaxMatches. */
    public function incomplete()
    {
        return $this->incomplete;
    }

    /**
     * @param array $def a normalized definition
     * @param string|null $onlyStatus one status instead of the view's status filter
     */
    protected function whereFor( array $def, $now, $withStatus, $onlyStatus = null )
    {
        $this->incomplete = false;
        $this->noteOnly = array();
        $this->like = '';
        $base = $this->access->listConditions();
        if ( $base === null )
            return null;
        $quote = ticketsystemDesk::quoter();
        $filter = $def['filter'];
        $parts = $base === '1=1' ? array() : array( '(' . $base . ')' );
        foreach ( self::conditions( $filter, $quote, $this->access->userId(), $now ) as $c )
            $parts[] = $c;
        if ( $onlyStatus !== null )
            $parts[] = 'status = ' . $quote( $onlyStatus );
        else if ( $withStatus )
        {
            $set = $this->settings->statusSet();
            $sc = ticketsystemDesk::statusCondition( ticketsystemDesk::statusesFor( isset( $filter['status'] ) ? $filter['status'] : '',
                                                                                   array_keys( $set->statuses ), $set->done ), $quote );
            if ( $sc !== '' )
                $parts[] = $sc;
        }
        $where = $parts ? implode( ' AND ', $parts ) : '1=1';
        // words and side-table conditions are matched among the tickets $where already allows
        foreach ( $this->extraConditions( $def, $where ) as $c )
            $where .= ' AND ' . $c;
        return $where;
    }

    /**
     * Conditions beyond the plain filter, matched in other tables among the candidates of $where: the words and the
     * custom field filters. A field counts only where the reader sees it (fieldScope()).
     *
     * @param string $where the reader's scope, the status and the ticket-column conditions
     * @return string[]
     */
    protected function extraConditions( array $def, $where )
    {
        $q = isset( $def['filter']['q'] ) ? trim( (string)$def['filter']['q'] ) : '';
        $fields = isset( $def['fields'] ) && is_array( $def['fields'] ) ? $def['fields'] : array();
        if ( $q === '' && !$fields )
            return array();
        $quote = ticketsystemDesk::quoter();
        $max = $this->setting( 'MaxMatches', 2000 );
        $incomplete = false;
        $candidates = false;
        // whether the candidates are only the newest MaxCandidates of $where
        $truncated = false;
        $out = array();
        if ( $q !== '' && preg_match( ticketsystemDesk::NUMBER_PATTERN, $q ) )
            $out[] = 'number = ' . $quote( strtoupper( $q ) );
        else if ( $q !== '' && ( $like = ticketsystemDesk::likePattern( $q ) ) !== '' )
        {
            // a project ticket number ("EXP-12") may also be words of a text ("php-8"): either matches
            $or = preg_match( ticketsystemDesk::PROJECT_NUMBER_PATTERN, $q ) ? array( 'number = ' . $quote( strtoupper( $q ) ) ) : array();
            $or[] = 'LOWER(subject) LIKE ' . $quote( $like );
            $candidates = $this->candidates( $where, $truncated );
            $condition = 'LOWER(body) LIKE ' . $quote( $like );
            $postIds = array_flip( self::matchIds( 'ticketsystem_post', $condition, $candidates, $max, $incomplete ) );
            // internal notes are matched for staff only, never for a customer
            $noteIds = $this->access->isStaff()
                     ? array_flip( self::matchIds( 'ticketsystem_note', $condition, $candidates, $max, $incomplete ) ) : array();
            $ids = array_keys( $postIds + $noteIds );
            if ( $ids )
                $or[] = ticketsystemReport::inList( 'id', $ids );
            // searchable text fields the reader has, each only where the reader sees it
            foreach ( $this->specFor()['fields'] as $field )
            {
                if ( !in_array( $field['field_type'], array( 'text', 'textarea' ), true ) || ( $scope = $this->fieldScope( $field ) ) === '0=1' )
                    continue;
                $fieldIds = self::matchIds( 'ticketsystem_field_value', 'field_id = ' . (int)$field['id'] . ' AND LOWER(value_search) LIKE ' . $quote( $like ),
                                            $candidates, $max, $incomplete );
                if ( $fieldIds )
                    $or[] = '(' . $scope . ' AND ' . ticketsystemReport::inList( 'id', $fieldIds ) . ')';
            }
            $this->like = $like;
            $this->noteOnly = array_diff_key( $noteIds, $postIds );
            $out[] = '(' . implode( ' OR ', $or ) . ')';
        }
        $spec = $this->specFor();
        foreach ( $fields as $identifier => $value )
        {
            $field = isset( $spec['fields'][(string)$identifier] ) ? $spec['fields'][(string)$identifier] : null;
            $condition = $field ? self::fieldCondition( $field, $value, $quote, $this->access->userId() ) : '';
            $scope = $field ? $this->fieldScope( $field ) : '0=1';
            if ( $condition === '' || $scope === '0=1' )
            {
                $out[] = '0=1';
                continue;
            }
            if ( $candidates === false )
                $candidates = $this->candidates( $where, $truncated );
            $cut = false;
            $ids = self::matchIds( 'ticketsystem_field_value', $condition, $candidates, $max, $cut );
            if ( !self::fieldNegated( $field, $value ) )
                $out[] = '(' . $scope . ' AND ' . ticketsystemReport::inList( 'id', $ids ) . ')';
            else if ( !$cut )
            {
                // with cut candidates the tickets holding 1 are known only among them: the negation stays there
                $parts = array( $scope );
                if ( $truncated )
                    $parts[] = ticketsystemReport::inList( 'id', $candidates );
                if ( $ids )
                    $parts[] = 'NOT (' . ticketsystemReport::inList( 'id', $ids ) . ')';
                $out[] = '(' . implode( ' AND ', $parts ) . ')';
            }
            else
            {
                // the tickets holding 1 were cut by the limit: only stored 0s, so no ticket holding 1 is shown
                $zeros = self::matchIds( 'ticketsystem_field_value', ticketsystemFieldType::valueCondition( $field, '0', $quote ), $candidates, $max, $cut );
                $out[] = '(' . $scope . ' AND ' . ticketsystemReport::inList( 'id', $zeros ) . ')';
            }
            $incomplete = $incomplete || $cut;
        }
        $this->incomplete = $this->incomplete || $incomplete || $truncated;
        return $out;
    }

    /**
     * The condition on ticketsystem_ticket for the tickets where this reader sees a custom field: the queues the field
     * applies to, each in the statuses the reader's field rules do not hide it in. Never for a customer when the
     * field is staff-only or a user field; unreadable rules hide it.
     */
    protected function fieldScope( array $field )
    {
        $identifier = (string)$field['identifier'];
        if ( isset( $this->fieldScopes[$identifier] ) )
            return $this->fieldScopes[$identifier];
        if ( !$this->access->isStaff() && ( !empty( $field['staff_only'] ) || $field['field_type'] === 'user' ) )
            return $this->fieldScopes[$identifier] = '0=1';
        $quote = ticketsystemDesk::quoter();
        $statuses = array_map( 'strval', array_keys( $this->settings->statusSet()->statuses ) );
        $parts = array();
        foreach ( array_keys( $this->settings->categories() ) as $queue )
        {
            if ( !ticketsystemFieldType::appliesTo( isset( $field['categories'] ) ? $field['categories'] : '', (string)$queue ) )
                continue;
            $shown = array();
            foreach ( $statuses as $status )
            {
                $right = $this->rules()->fieldRightIn( (string)$queue, $status, 'cf_' . $identifier, true );
                if ( $right !== null && $right['mode'] !== 'hidden' )
                    $shown[] = $status;
            }
            if ( $shown )
                $parts[] = '(category = ' . $quote( (string)$queue )
                         . ( count( $shown ) < count( $statuses ) ? ' AND ' . ticketsystemDesk::statusCondition( $shown, $quote ) : '' ) . ')';
        }
        return $this->fieldScopes[$identifier] = $parts ? '(' . implode( ' OR ', $parts ) . ')' : '0=1';
    }

    /** The custom fields of the reader. */
    protected function fields()
    {
        return new ticketsystemFields( $this->access, $this->settings );
    }

    /** The field rules of the reader (one instance per object). */
    protected function rules()
    {
        if ( $this->rules === null )
            $this->rules = new ticketsystemRules( $this->access, $this->settings );
        return $this->rules;
    }

    /**
     * The rows of a page of a view: the desk's row plus project key, last update, resolution target and the shown
     * values of the custom field columns (cf: identifier => text, empty where the ticket has no value or the reader
     * may not see it). Only columns of the reader's spec are read.
     *
     * @param ticketsystemTicket[] $tickets
     * @param string[] $columns
     * @return array[]
     */
    public function rows( array $tickets, array $columns )
    {
        $spec = $this->specFor();
        $identifiers = array();
        foreach ( $columns as $c )
            if ( is_string( $c ) && strncmp( $c, 'cf_', 3 ) === 0 && isset( $spec['columns'][$c] ) )
                $identifiers[] = substr( $c, 3 );
        $values = $identifiers ? $this->fieldValues( $tickets, $identifiers ) : array();
        $names = array();
        $out = array();
        foreach ( $tickets as $t )
        {
            $id = (int)$t->attribute( 'id' );
            $row = ticketsystemView::deskRow( $t, $names, $this->settings ) + array( 'project_key' => (string)$t->attribute( 'project_key' ),
                       'modified' => (int)$t->attribute( 'modified' ), 'resolve_due' => (int)$t->attribute( 'resolve_due' ) );
            $row['cf'] = array();
            foreach ( $identifiers as $identifier )
                $row['cf'][$identifier] = isset( $values[$id][$identifier] ) ? $values[$id][$identifier] : '';
            $out[] = $row;
        }
        return $out;
    }

    /**
     * The shown values of custom fields for a page, the stored values read in one go; a value the reader may not see
     * (ticket, staff-only field, a field hidden by the rules in the ticket's queue and status) is left out.
     *
     * @param ticketsystemTicket[] $tickets
     * @param string[] $identifiers
     * @return array ticket id => identifier => text
     */
    public function fieldValues( array $tickets, array $identifiers )
    {
        $want = array_flip( array_map( 'strval', $identifiers ) );
        $out = array();
        if ( !$want || !$tickets )
            return $out;
        foreach ( $this->fields()->valuesForTickets( $tickets ) as $id => $rows )
            foreach ( $rows as $r )
                if ( isset( $want[(string)$r['identifier']] ) )
                    $out[(int)$id][(string)$r['identifier']] = (string)$r['display'];
        return $out;
    }

    /**
     * The ids of the tickets a side condition is matched among: every ticket of $where up to MaxCandidates; null
     * when the reader may read every ticket and there are more (the side table is then queried first); else the
     * newest MaxCandidates by last post, and $incomplete is set.
     *
     * @return int[]|null
     */
    public function candidates( $where, &$incomplete )
    {
        $max = $this->setting( 'MaxCandidates', 20000 );
        if ( ticketsystemTicket::countWhere( $where ) > $max )
        {
            if ( $this->access->listConditions() === '1=1' )
                return null;
            $incomplete = true;
        }
        $rows = eZDB::instance()->arrayQuery( 'SELECT id FROM ticketsystem_ticket WHERE ' . $where . ' ORDER BY last_post DESC, id DESC',
                                              array( 'limit' => $max ) );
        $out = array();
        foreach ( is_array( $rows ) ? $rows : array() as $r )
            $out[] = (int)$r['id'];
        return $out;
    }

    /**
     * The ticket ids of the rows of a side table that meet a condition. Without candidates the tickets of the newest
     * rows are read, at most $max tickets, and $incomplete is set when more match (or the scan cap ends the read);
     * with candidates only their rows are read, in chunks, without a limit.
     *
     * @param string $table a table with a ticket_id column
     * @param string $condition SQL on that table, every value already quoted or cast by the caller
     * @param int[]|null $candidateIds
     * @return int[]
     */
    public static function matchIds( $table, $condition, ?array $candidateIds, $max, &$incomplete )
    {
        if ( !preg_match( '/^ticketsystem_[a-z_]{1,40}$/D', (string)$table ) || ( $candidateIds !== null && !$candidateIds ) )
            return array();
        $db = eZDB::instance();
        $out = array();
        if ( $candidateIds === null )
        {
            // newest rows first, page by page, until one ticket more than $max is seen or the scan cap is reached
            $max = max( 1, (int)$max );
            $batch = $max + 1;
            $cap = $batch * self::MATCH_SCAN_PAGES;
            for ( $offset = 0; count( $out ) <= $max; $offset += $batch )
            {
                if ( $offset >= $cap )
                {
                    $incomplete = true;
                    break;
                }
                $rows = $db->arrayQuery( 'SELECT ticket_id FROM ' . $table . ' WHERE ' . $condition . ' ORDER BY id DESC',
                                         array( 'offset' => $offset, 'limit' => $batch ) );
                $rows = is_array( $rows ) ? $rows : array();
                foreach ( $rows as $r )
                    $out[(int)$r['ticket_id']] = (int)$r['ticket_id'];
                if ( count( $rows ) < $batch )
                    break;
            }
            if ( count( $out ) > $max )
            {
                $incomplete = true;
                $out = array_slice( $out, 0, $max, true );
            }
            return array_values( $out );
        }
        foreach ( array_chunk( array_values( array_unique( array_map( 'intval', $candidateIds ) ) ), ticketsystemReport::IN_CHUNK ) as $chunk )
        {
            $rows = $db->arrayQuery( 'SELECT ticket_id FROM ' . $table . ' WHERE ' . $condition . ' AND ticket_id IN (' . implode( ',', $chunk ) . ')' );
            foreach ( is_array( $rows ) ? $rows : array() as $r )
                $out[(int)$r['ticket_id']] = (int)$r['ticket_id'];
        }
        return array_values( $out );
    }

    /** The default columns and page size of [SavedQuerySettings], for spec(). */
    protected function defaultsFromSettings()
    {
        return array(
            'staff_columns' => array_values( (array)$this->settings->value( 'SavedQuerySettings', 'DefaultColumns', array() ) ),
            'customer_columns' => array_values( (array)$this->settings->value( 'SavedQuerySettings', 'CustomerColumns', array() ) ),
            'page_size' => $this->setting( 'DefaultPageSize', self::DEFAULT_PAGE_SIZE ),
        );
    }

    /** Whether a user may export a view: staff with the report right (pure). */
    public static function mayExport( $isStaff, $mayReport )
    {
        return (bool)$isStaff && (bool)$mayReport;
    }

    /** The tickets read and written per round of an export. */
    protected function csvPageSize()
    {
        return 500;
    }

    /** The most rows of an export: [ReportSettings] MaxRows, as in the reports. */
    protected function maxRows()
    {
        return max( 100, (int)$this->settings->value( 'ReportSettings', 'MaxRows', 20000 ) );
    }

    /**
     * A view as CSV within the reader's scope: a byte order mark, one header line of the column labels and one line per
     * ticket in the view's sort, at most MaxRows. Only catalog columns are written, never a post or a note. The right
     * to export is checked by the caller.
     *
     * @return string|null null when the view matches more than it can list (an incomplete result is not exported)
     */
    public function csv( array $definition, $now = null )
    {
        $now = $now === null ? time() : (int)$now;
        $spec = $this->specFor();
        $max = $this->maxRows();
        $page = $this->csvPageSize();
        $def = self::normalize( $definition, $spec )['definition'];
        // the words and fields are evaluated once; every page reads the same condition
        $where = $this->whereFor( $def, $now, true );
        if ( $this->incomplete )
            return null;
        $columns = $def['columns'];
        $labels = array();
        foreach ( $columns as $c )
            $labels[] = strncmp( $c, 'cf_', 3 ) === 0 ? (string)$spec['columns'][$c]['label']
                      : ezpI18n::tr( 'extension/ticketsystem', (string)$spec['columns'][$c]['label'] );
        $out = "\xEF\xBB\xBF" . ticketsystemReport::csvLine( $labels );
        if ( $where === null )
            return $out;
        $by = $this->orderBy( $spec, $def, '', '' );
        for ( $offset = 0; $offset < $max; $offset += $page )
        {
            $tickets = ticketsystemTicket::fetchWhere( $where, $offset, min( $page, $max - $offset ), $by );
            foreach ( $this->rows( $tickets, $columns ) as $row )
                $out .= ticketsystemReport::csvLine( self::csvCells( $row, $columns ) );
            if ( count( $tickets ) < $page )
                break;
        }
        return $out;
    }

    /**
     * The cells of one row of rows() for the columns of a view (pure): texts, dates as ISO 8601.
     *
     * @return string[]
     */
    public static function csvCells( array $row, array $columns )
    {
        $date = static function ( $t ) {
            return (int)$t > 0 ? date( 'c', (int)$t ) : '';
        };
        $cells = array();
        foreach ( $columns as $c )
        {
            switch ( $c )
            {
                case 'number': $v = $row['number']; break;
                case 'subject': $v = $row['subject']; break;
                case 'account': $v = $row['account_label']; break;
                case 'status': $v = $row['status_label']; break;
                case 'priority': $v = $row['priority_label']; break;
                case 'queue': $v = $row['category_label']; break;
                case 'assignee': $v = $row['assignee_id'] ? $row['assignee'] : ''; break;
                case 'project': $v = $row['project_key']; break;
                case 'sla':
                    $words = array();
                    if ( $row['escalation'] >= 2 )
                        $words[] = ezpI18n::tr( 'extension/ticketsystem', 'breached' );
                    else if ( $row['escalation'] >= 1 )
                        $words[] = ezpI18n::tr( 'extension/ticketsystem', 'escalated' );
                    if ( !empty( $row['sla_due']['text'] ) )
                        $words[] = ezpI18n::tr( 'extension/ticketsystem', $row['sla_due']['text'] );
                    $v = implode( ' ', $words );
                    break;
                case 'due': $v = $date( $row['resolve_due'] ); break;
                case 'posts': $v = (string)(int)$row['post_count']; break;
                case 'created': $v = $date( $row['created'] ); break;
                case 'updated': $v = $date( $row['modified'] ); break;
                case 'last_post': $v = $date( $row['last_post'] ); break;
                case 'source': $v = $row['source']; break;
                default:
                    $v = strncmp( $c, 'cf_', 3 ) === 0 && isset( $row['cf'][substr( $c, 3 )] ) ? $row['cf'][substr( $c, 3 )] : '';
            }
            $cells[] = (string)$v;
        }
        return $cells;
    }

    /** A positive whole number of [SavedQuerySettings]. */
    protected function setting( $name, $default )
    {
        $v = $this->settings->value( 'SavedQuerySettings', $name, $default );
        return is_numeric( $v ) && (int)$v > 0 ? (int)$v : (int)$default;
    }

    // ------------------------------------------------------------------------------------------------- pure

    /** The columns of a view: key => label, staff only, and the sort key a click on the header uses ('' for none). */
    public static function columnCatalog()
    {
        return array(
            'number' => array( 'label' => 'Number', 'staff' => false, 'sort' => 'number' ),
            'subject' => array( 'label' => 'Subject', 'staff' => false, 'sort' => 'subject' ),
            'account' => array( 'label' => 'Account', 'staff' => true, 'sort' => '' ),
            'status' => array( 'label' => 'Status', 'staff' => false, 'sort' => 'status' ),
            'priority' => array( 'label' => 'Priority', 'staff' => false, 'sort' => 'priority' ),
            'queue' => array( 'label' => 'Queue', 'staff' => false, 'sort' => 'category' ),
            'assignee' => array( 'label' => 'Assigned to', 'staff' => true, 'sort' => 'assignee' ),
            'project' => array( 'label' => 'Project', 'staff' => false, 'sort' => '' ),
            'sla' => array( 'label' => 'SLA', 'staff' => true, 'sort' => 'due' ),
            'due' => array( 'label' => 'Due', 'staff' => true, 'sort' => 'due' ),
            'posts' => array( 'label' => 'Posts', 'staff' => false, 'sort' => 'posts' ),
            'created' => array( 'label' => 'Opened', 'staff' => false, 'sort' => 'created' ),
            'updated' => array( 'label' => 'Last update', 'staff' => false, 'sort' => 'updated' ),
            'last_post' => array( 'label' => 'Last post', 'staff' => false, 'sort' => 'last_post' ),
            'source' => array( 'label' => 'Source', 'staff' => true, 'sort' => '' ),
        );
    }

    /** The sort keys of a view: the desk's and the last update; each key lists the columns it sorts by. */
    public static function sorts()
    {
        $spec = ticketsystemDesk::listSpec( array(), array(), array() );
        return $spec['sorts'] + array( 'updated' => array( 'modified' ) );
    }

    /**
     * What a reader may put in a view (pure): every filter with its allowed values, the custom fields, the columns,
     * the sorts, the page sizes and groups. A customer has no assignee, last post, SLA or due filter, no staff
     * column and no staff-only field; custom fields are filters only when searchable, columns whatever the reader sees.
     *
     * @param array $staff user id => name
     * @param array $fields custom field rows (id, identifier, name, field_type, options, staff_only, searchable)
     * @param int[] $pageSizes
     * @param array $groups user group id => name
     * @param array $defaults staff_columns, customer_columns, page_size from the settings; empty keys mean the built-in ones
     */
    public static function spec( array $statuses, array $priorities, array $categories, array $staff, array $fields, $isStaff, array $pageSizes, array $groups, array $defaults = array() )
    {
        $isStaff = (bool)$isStaff;
        $desk = ticketsystemDesk::listSpec( $statuses, $priorities, $categories );
        $filters = array();
        foreach ( array( 'status', 'category', 'priority', 'reply', 'assignee', 'sla', 'q' ) as $k )
            $filters[$k] = $desk['filters'][$k];
        $filters['sla']['values'] += array( 'on_track' => 'On track', 'none' => 'No target' );
        $filters['assignee']['values'] = array();
        foreach ( $staff as $id => $name )
            if ( (int)$id > 0 )
                $filters['assignee']['values'][(string)(int)$id] = (string)$name;
        $filters['project'] = array( 'label' => 'Project', 'type' => 'project' );
        foreach ( self::DATE_KEYS as $name => $column )
            foreach ( array( 'from', 'to' ) as $end )
                $filters[$name . '_' . $end] = array( 'label' => ucfirst( $name ) . ' ' . $end, 'type' => 'date' );
        if ( !$isStaff )
            foreach ( array( 'assignee', 'reply', 'sla', 'due_from', 'due_to' ) as $k )
                unset( $filters[$k] );

        $usable = array();
        $columns = array();
        foreach ( self::columnCatalog() as $key => $def )
            if ( $isStaff || !$def['staff'] )
                $columns[$key] = $def;
        foreach ( $fields as $f )
        {
            if ( !is_array( $f ) || !ticketsystemDesk::isIdentifier( isset( $f['identifier'] ) ? $f['identifier'] : '' )
                 || ( !$isStaff && ( !empty( $f['staff_only'] ) || ( isset( $f['field_type'] ) && $f['field_type'] === 'user' ) ) ) )
                continue;
            $id = (string)$f['identifier'];
            $columns['cf_' . $id] = array( 'label' => isset( $f['name'] ) ? (string)$f['name'] : $id, 'staff' => !empty( $f['staff_only'] ), 'sort' => '' );
            if ( !empty( $f['searchable'] ) )
                $usable[$id] = array( 'id' => (int)$f['id'], 'identifier' => $id, 'name' => $columns['cf_' . $id]['label'], 'field_type' => (string)$f['field_type'],
                                      'type' => (string)$f['field_type'], 'options' => isset( $f['options'] ) ? $f['options'] : array(),
                                      'categories' => isset( $f['categories'] ) ? (string)$f['categories'] : '',
                                      'staff_only' => !empty( $f['staff_only'] ), 'searchable' => true );
        }

        $sorts = self::sorts();
        if ( !$isStaff )
            foreach ( array( 'assignee', 'due' ) as $k )
                unset( $sorts[$k] );
        $sizes = array();
        foreach ( $pageSizes as $s )
            if ( is_numeric( $s ) && (int)$s > 0 )
                $sizes[(int)$s] = (int)$s;
        $sizes = array_values( $sizes );
        $own = $isStaff ? self::DEFAULT_COLUMNS : self::CUSTOMER_COLUMNS;
        $defaultColumns = array_values( array_intersect( $defaults[$isStaff ? 'staff_columns' : 'customer_columns'] ?? array(), array_keys( $columns ) ) );
        if ( !$defaultColumns )
            $defaultColumns = array_values( array_intersect( $own, array_keys( $columns ) ) );
        $size = isset( $defaults['page_size'] ) ? (int)$defaults['page_size'] : self::DEFAULT_PAGE_SIZE;
        return array( 'filters' => $filters, 'fields' => $usable, 'columns' => $columns, 'sorts' => $sorts, 'page_sizes' => $sizes,
                      'groups' => $isStaff ? $groups : array(), 'is_staff' => $isStaff,
                      'default_columns' => $defaultColumns,
                      'default_page_size' => in_array( $size, $sizes, true ) ? $size : ( $sizes ? $sizes[0] : $size ),
                      'default_sort' => $desk['default_sort'], 'default_order' => $desk['default_order'] );
    }

    /**
     * The start of a day (pure): YYYY-MM-DD, "today", "today-<n>" or "today+<n>" with n up to 3660, against $now.
     *
     * @return int a timestamp, 0 when the text is not a date
     */
    public static function resolveDate( $text, $now )
    {
        $text = strtolower( trim( (string)$text ) );
        if ( preg_match( '/^today(?:([+-])([0-9]{1,4}))?$/D', $text, $m ) )
        {
            $days = isset( $m[2] ) ? (int)$m[2] : 0;
            if ( $days > 3660 )
                return 0;
            if ( isset( $m[1] ) && $m[1] === '-' )
                $days = -$days;
            return self::addDays( ticketsystemReport::parseDate( date( 'Y-m-d', (int)$now ) ), $days );
        }
        return ticketsystemReport::parseDate( $text );
    }

    /** The start of the day $days after (before for a negative number) the start of the day $dayStart. */
    protected static function addDays( $dayStart, $days )
    {
        return (int)mktime( 0, 0, 0, (int)date( 'n', $dayStart ), (int)date( 'j', $dayStart ) + (int)$days, (int)date( 'Y', $dayStart ) );
    }

    /**
     * Checks what a user sent for saving a view (pure, strict): any error refuses the save.
     *
     * @param array $input name, visibility, group_id, in_menu, filter, fields, columns, sort, order, limit
     * @return array definition (the stored JSON as an array), name, visibility, group_id, in_menu, errors (key => message)
     */
    public static function validate( array $input, array $spec, $now )
    {
        $errors = array();
        $notAllowed = 'This value is not allowed.';
        $name = isset( $input['name'] ) && is_scalar( $input['name'] ) ? trim( (string)$input['name'] ) : '';
        if ( $name === '' || mb_strlen( $name ) > self::NAME_MAX )
            $errors['name'] = 'Enter a name of 1 to 100 characters.';

        $visibility = isset( $input['visibility'] ) && is_scalar( $input['visibility'] ) ? (string)$input['visibility'] : 'private';
        if ( !in_array( $visibility, self::VISIBILITIES, true ) || ( $visibility !== 'private' && empty( $spec['is_staff'] ) ) )
        {
            $errors['visibility'] = $notAllowed;
            $visibility = 'private';
        }
        $groupId = 0;
        if ( $visibility === 'group' )
        {
            $g = isset( $input['group_id'] ) && is_scalar( $input['group_id'] ) ? (string)$input['group_id'] : '';
            if ( ctype_digit( $g ) && isset( $spec['groups'][(int)$g] ) )
                $groupId = (int)$g;
            else
                $errors['group_id'] = $notAllowed;
        }

        $filter = array();
        $raw = isset( $input['filter'] ) && is_array( $input['filter'] ) ? $input['filter'] : array();
        foreach ( $raw as $key => $value )
        {
            $key = (string)$key;
            if ( is_scalar( $value ) && trim( (string)$value ) === '' )
                continue;
            if ( !isset( $spec['filters'][$key] ) )
            {
                $errors['filter.' . $key] = $notAllowed;
                continue;
            }
            $clean = self::cleanFilterValue( $spec['filters'][$key], $value );
            if ( $clean !== null )
                $filter[$key] = $clean;
            else
                $errors['filter.' . $key] = $spec['filters'][$key]['type'] === 'date' ? 'Enter a date as YYYY-MM-DD, today, today-7 or today+2.' : $notAllowed;
        }
        $filter = self::inSpecOrder( $filter, array_keys( $spec['filters'] ) );

        $fields = array();
        $rawFields = isset( $input['fields'] ) && is_array( $input['fields'] ) ? $input['fields'] : array();
        foreach ( $rawFields as $identifier => $value )
        {
            $identifier = (string)$identifier;
            if ( self::emptyFieldValue( $value ) )
                continue;
            if ( !isset( $spec['fields'][$identifier] ) )
                $errors['fields.' . $identifier] = 'This field does not exist.';
            else if ( ( $clean = self::cleanFieldValue( $spec['fields'][$identifier], $value ) ) === null )
                $errors['fields.' . $identifier] = $notAllowed;
            else
                $fields[$identifier] = $clean;
        }

        $columns = array();
        $rawColumns = isset( $input['columns'] ) && is_array( $input['columns'] ) ? $input['columns'] : array();
        foreach ( $rawColumns as $c )
        {
            if ( is_scalar( $c ) && isset( $spec['columns'][(string)$c] ) )
                $columns[(string)$c] = true;
            else
                $errors['columns'] = $notAllowed;
        }
        $columns = array_values( array_intersect( array_keys( $spec['columns'] ), array_keys( $columns ) ) );
        if ( !$columns && !isset( $errors['columns'] ) )
            $errors['columns'] = 'Choose at least one column.';

        $sort = isset( $input['sort'] ) && is_scalar( $input['sort'] ) && (string)$input['sort'] !== '' ? (string)$input['sort'] : $spec['default_sort'];
        if ( !isset( $spec['sorts'][$sort] ) )
        {
            $errors['sort'] = $notAllowed;
            $sort = $spec['default_sort'];
        }
        $order = isset( $input['order'] ) && is_scalar( $input['order'] ) && (string)$input['order'] !== '' ? (string)$input['order'] : $spec['default_order'];
        if ( !in_array( $order, array( 'asc', 'desc' ), true ) )
        {
            $errors['order'] = $notAllowed;
            $order = $spec['default_order'];
        }

        $limit = $spec['default_page_size'];
        if ( isset( $input['limit'] ) && is_scalar( $input['limit'] ) && trim( (string)$input['limit'] ) !== '' )
        {
            $l = trim( (string)$input['limit'] );
            if ( ctype_digit( $l ) && in_array( (int)$l, $spec['page_sizes'], true ) )
                $limit = (int)$l;
            else
                $errors['limit'] = 'Choose a page size of the list.';
        }

        return array( 'definition' => array( 'v' => self::VERSION, 'filter' => $filter, 'fields' => $fields, 'sort' => $sort, 'order' => $order,
                                             'columns' => $columns, 'limit' => $limit ),
                      'name' => $name, 'visibility' => $visibility, 'group_id' => $groupId,
                      'in_menu' => isset( $input['in_menu'] ) && is_scalar( $input['in_menu'] ) && !in_array( (string)$input['in_menu'], array( '', '0' ), true ), 'errors' => $errors );
    }

    /**
     * The definition a view still has under today's spec (pure, lenient): what is no longer allowed is dropped, each
     * with a sentence for the page; no columns left means the default columns, a page size not offered the default one.
     *
     * @param array $definition the stored JSON as an array
     * @return array definition, left_out (sentences)
     */
    public static function normalize( array $definition, array $spec )
    {
        $left = array();
        $filter = array();
        $raw = isset( $definition['filter'] ) && is_array( $definition['filter'] ) ? $definition['filter'] : array();
        foreach ( $raw as $key => $value )
        {
            $key = (string)$key;
            if ( is_scalar( $value ) && trim( (string)$value ) === '' )
                continue;
            if ( !isset( $spec['filters'][$key] ) )
            {
                $left[] = self::leftOut( 'filter', self::show( $key ) );
                continue;
            }
            $clean = self::cleanFilterValue( $spec['filters'][$key], $value );
            if ( $clean !== null )
                $filter[$key] = $clean;
            else if ( $key === 'category' )
                $left[] = ezpI18n::tr( 'extension/ticketsystem', 'The queue %1 no longer exists; this filter was left out.', null, array( '%1' => self::show( $value ) ) );
            else
                $left[] = self::leftOut( strtolower( (string)$spec['filters'][$key]['label'] ), self::show( $value ) );
        }
        $filter = self::inSpecOrder( $filter, array_keys( $spec['filters'] ) );

        $fields = array();
        $rawFields = isset( $definition['fields'] ) && is_array( $definition['fields'] ) ? $definition['fields'] : array();
        foreach ( $rawFields as $identifier => $value )
        {
            $identifier = (string)$identifier;
            if ( self::emptyFieldValue( $value ) )
                continue;
            if ( isset( $spec['fields'][$identifier] ) && ( $clean = self::cleanFieldValue( $spec['fields'][$identifier], $value ) ) !== null )
                $fields[$identifier] = $clean;
            else
                $left[] = self::leftOut( 'field', self::show( $identifier ) );
        }

        $columns = array();
        $rawColumns = isset( $definition['columns'] ) && is_array( $definition['columns'] ) ? $definition['columns'] : array();
        foreach ( $rawColumns as $c )
        {
            if ( is_scalar( $c ) && isset( $spec['columns'][(string)$c] ) )
                $columns[(string)$c] = true;
            else
                $left[] = self::leftOut( 'column', self::show( $c ) );
        }
        $columns = array_values( array_intersect( array_keys( $spec['columns'] ), array_keys( $columns ) ) );
        if ( !$columns )
            $columns = $spec['default_columns'];

        $sort = isset( $definition['sort'] ) && is_scalar( $definition['sort'] ) ? (string)$definition['sort'] : $spec['default_sort'];
        if ( !isset( $spec['sorts'][$sort] ) )
        {
            $left[] = self::leftOut( 'sort', self::show( $sort ) );
            $sort = $spec['default_sort'];
        }
        $order = isset( $definition['order'] ) && in_array( $definition['order'], array( 'asc', 'desc' ), true ) ? $definition['order'] : $spec['default_order'];

        $limit = $spec['default_page_size'];
        if ( isset( $definition['limit'] ) && is_scalar( $definition['limit'] ) )
        {
            if ( ctype_digit( (string)$definition['limit'] ) && in_array( (int)$definition['limit'], $spec['page_sizes'], true ) )
                $limit = (int)$definition['limit'];
            else
                $left[] = self::leftOut( 'page size', self::show( $definition['limit'] ) );
        }
        return array( 'definition' => array( 'v' => self::VERSION, 'filter' => $filter, 'fields' => $fields, 'sort' => $sort, 'order' => $order,
                                             'columns' => $columns, 'limit' => $limit ),
                      'left_out' => array_slice( $left, 0, self::MAX_LEFT_OUT ) );
    }

    /**
     * The conditions on ticketsystem_ticket of a view's filter (pure; without the reader's scope, the status and the
     * words, which the run adds). Dates are resolved against $now; every text goes through $quote, every number is cast.
     *
     * @param int $me the reader's user id
     * @return string[]
     */
    public static function conditions( array $filter, $quote, $me, $now )
    {
        $desk = array();
        foreach ( array( 'priority', 'category', 'reply', 'assignee' ) as $k )
            if ( isset( $filter[$k] ) )
                $desk[$k] = $filter[$k];
        $sla = isset( $filter['sla'] ) ? (string)$filter['sla'] : '';
        if ( $sla === 'escalated' || $sla === 'breached' )
            $desk['sla'] = $sla;
        $parts = ticketsystemDesk::conditions( $desk, $quote, (int)$me );
        if ( $sla === 'on_track' )
            $parts[] = 'escalation = 0 AND (response_due > 0 OR resolve_due > 0)';
        else if ( $sla === 'none' )
            $parts[] = 'response_due = 0 AND resolve_due = 0';
        if ( isset( $filter['project'] ) )
        {
            $key = (string)$filter['project'] === 'none' ? '' : ticketsystemProject::cleanKey( $filter['project'] );
            if ( $key !== '' || (string)$filter['project'] === 'none' )
                $parts[] = 'project_key = ' . call_user_func( $quote, $key );
        }
        foreach ( self::DATE_KEYS as $name => $column )
        {
            $from = isset( $filter[$name . '_from'] ) ? self::resolveDate( $filter[$name . '_from'], $now ) : 0;
            $to = isset( $filter[$name . '_to'] ) ? self::resolveDate( $filter[$name . '_to'], $now ) : 0;
            if ( $name === 'due' && ( $from || $to ) )
                $parts[] = 'resolve_due > 0';
            if ( $from )
                $parts[] = $column . ' >= ' . $from;
            if ( $to )
                $parts[] = $column . ' < ' . self::addDays( $to, 1 );
        }
        return $parts;
    }

    /** The clean form of one filter value by its spec, or null when it is not allowed (pure). */
    protected static function cleanFilterValue( array $def, $value )
    {
        if ( !is_scalar( $value ) )
            return null;
        $v = trim( (string)$value );
        switch ( $def['type'] )
        {
            case 'text':
                $v = mb_substr( $v, 0, (int)$def['max'] );
                return $v === '' ? null : $v;
            case 'enum':
            case 'assignee':
                if ( $def['type'] === 'assignee' && ( $v === 'me' || $v === 'none' ) )
                    return $v;
                return isset( $def['values'][$v] ) ? $v : null;
            case 'project':
                return $v === 'none' ? 'none' : ( ticketsystemProject::cleanKey( $v ) !== '' ? ticketsystemProject::cleanKey( $v ) : null );
            case 'date':
                // any fixed day does for the check: only the form of the text matters here
                return self::resolveDate( $v, 1800000000 ) > 0 ? strtolower( $v ) : null;
        }
        return null;
    }

    /** The clean form of one custom field filter by the field, or null (pure): text, a choice key, or a range as "from..to". */
    protected static function cleanFieldValue( array $field, $value )
    {
        $raw = self::fieldFilterText( $field, $value );
        if ( $raw === null || ticketsystemFieldType::parseFilter( $field, $raw ) === null )
            return null;
        if ( !is_array( $value ) )
            return $raw;
        list( $from, $to ) = explode( '..', $raw, 2 );
        return array( 'from' => $from, 'to' => $to );
    }

    /** A custom field filter of a view in the form of the address filter ("a..b" for a range), or null (pure). */
    protected static function fieldFilterText( array $field, $value )
    {
        if ( is_array( $value ) )
        {
            if ( !isset( $field['field_type'] ) || !in_array( $field['field_type'], array( 'number', 'date' ), true ) )
                return null;
            $from = isset( $value['from'] ) && is_scalar( $value['from'] ) ? trim( (string)$value['from'] ) : '';
            $to = isset( $value['to'] ) && is_scalar( $value['to'] ) ? trim( (string)$value['to'] ) : '';
            return $from . '..' . $to;
        }
        return is_scalar( $value ) ? trim( (string)$value ) : null;
    }

    /**
     * The condition on ticketsystem_field_value of a custom field filter of a view (pure), through the field types'
     * own filter grammar; '' for a value the field does not accept. For a negated filter (fieldNegated()) it is the
     * condition of the rows the run leaves out.
     *
     * @param array $field a field of spec()['fields']
     * @param string|array $value a scalar or array( from, to )
     * @param int $me the reader's user id
     */
    public static function fieldCondition( array $field, $value, $quote, $me )
    {
        $raw = self::fieldFilterText( $field, $value );
        $parsed = $raw === null ? null : ticketsystemFieldType::parseFilter( $field, $raw );
        if ( $parsed === null )
            return '';
        // checkbox 0 also stands for "no value": the rows holding 1 are matched, the run takes the other tickets
        return ticketsystemFieldType::valueCondition( $field, self::fieldNegated( $field, $value ) ? '1' : $parsed, $quote, (int)$me );
    }

    /** Whether a custom field filter matches the tickets outside its rows: a checkbox filtered by 0 (pure). */
    public static function fieldNegated( array $field, $value )
    {
        return isset( $field['field_type'] ) && $field['field_type'] === 'checkbox' && is_scalar( $value ) && trim( (string)$value ) === '0';
    }

    protected static function emptyFieldValue( $value )
    {
        if ( is_array( $value ) )
            return ( !isset( $value['from'] ) || ( is_scalar( $value['from'] ) && trim( (string)$value['from'] ) === '' ) )
                && ( !isset( $value['to'] ) || ( is_scalar( $value['to'] ) && trim( (string)$value['to'] ) === '' ) );
        return is_scalar( $value ) && trim( (string)$value ) === '';
    }

    protected static function inSpecOrder( array $filter, array $order )
    {
        $out = array();
        foreach ( $order as $k )
            if ( isset( $filter[$k] ) )
                $out[$k] = $filter[$k];
        return $out;
    }

    protected static function leftOut( $what, $value )
    {
        return ezpI18n::tr( 'extension/ticketsystem', 'The %1 %2 is no longer available; it was left out.', null, array( '%1' => (string)$what, '%2' => (string)$value ) );
    }

    /** A stored value as a short printable text for a sentence (control characters and long text cut). */
    protected static function show( $value )
    {
        return is_scalar( $value ) ? mb_substr( preg_replace( '/[\x00-\x1f\x7f]+/u', ' ', (string)$value ), 0, 60 ) : '?';
    }

    protected static function any( array $levels )
    {
        return !empty( $levels['private'] ) || !empty( $levels['group'] ) || !empty( $levels['staff'] );
    }

    /** Positive integer ids only; anything else is dropped. */
    protected static function ids( array $ids )
    {
        $out = array();
        foreach ( $ids as $id )
            if ( ( is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) ) ) && (int)$id > 0 )
                $out[(int)$id] = (int)$id;
        return array_values( $out );
    }

    protected static function value( array $row, $key )
    {
        return isset( $row[$key] ) ? $row[$key] : null;
    }
}
