<?php
/**
 * DB-less tests of the sharing rules of saved ticket views: policy levels, who sees, who keeps, visibility changes.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

use PHPUnit\Framework\TestCase;

class ticketsystemSavedQueryTest extends TestCase
{
    const ALL = array( 'private' => true, 'group' => true, 'staff' => true );
    const NONE = array( 'private' => false, 'group' => false, 'staff' => false );
    const PRIVATE_ONLY = array( 'private' => true, 'group' => false, 'staff' => false );

    private function row( $owner, $visibility, $group = 0 )
    {
        return array( 'owner_id' => $owner, 'visibility' => $visibility, 'group_id' => $group );
    }

    private function limited( array ...$policies )
    {
        return array( 'accessWord' => 'limited', 'policies' => $policies );
    }

    public function testShareLevelsFromPolicies()
    {
        $this->assertSame( self::ALL, ticketsystemQuery::shareLevelsOf( array( 'accessWord' => 'yes' ) ) );
        $this->assertSame( self::NONE, ticketsystemQuery::shareLevelsOf( array( 'accessWord' => 'no' ) ) );
        $this->assertSame( self::NONE, ticketsystemQuery::shareLevelsOf( array() ) );
        $this->assertSame( self::PRIVATE_ONLY, ticketsystemQuery::shareLevelsOf( $this->limited( array( 'QueryShare' => array( '1' ) ) ) ) );
        $this->assertSame( array( 'private' => true, 'group' => false, 'staff' => true ),
                           ticketsystemQuery::shareLevelsOf( $this->limited( array( 'QueryShare' => array( '1', '3' ) ) ) ) );
        $this->assertSame( array( 'private' => false, 'group' => true, 'staff' => false ),
                           ticketsystemQuery::shareLevelsOf( $this->limited( array( 'QueryShare' => array( 2 ) ) ) ) );
        // two policies add up
        $this->assertSame( array( 'private' => true, 'group' => true, 'staff' => false ),
                           ticketsystemQuery::shareLevelsOf( $this->limited( array( 'QueryShare' => array( '1' ) ), array( 'QueryShare' => array( '2' ) ) ) ) );
        // a policy of the function without the limitation grants every level
        $this->assertSame( self::ALL, ticketsystemQuery::shareLevelsOf( $this->limited( array( 'QueryShare' => array( '1' ) ), array() ) ) );
        // unknown values and an unknown access word grant nothing
        $this->assertSame( self::NONE, ticketsystemQuery::shareLevelsOf( $this->limited( array( 'QueryShare' => array( '4', 'x', '' ) ) ) ) );
        $this->assertSame( self::NONE, ticketsystemQuery::shareLevelsOf( array( 'accessWord' => 'maybe' ) ) );
    }

    public function testGroupViewIsSeenByStaffOfTheGroupOnly()
    {
        $view = $this->row( 5, 'group', 12 );
        $this->assertTrue( ticketsystemQuery::maySee( true, 7, array( 4, 12 ), $view ) );
        $this->assertTrue( ticketsystemQuery::maySee( true, 7, array( '12' ), $view ) );
        $this->assertFalse( ticketsystemQuery::maySee( true, 8, array( 13 ), $view ) );
        $this->assertFalse( ticketsystemQuery::maySee( false, 9, array( 12 ), $view ) );
        // a view for all staff: staff only
        $this->assertTrue( ticketsystemQuery::maySee( true, 8, array(), $this->row( 5, 'staff' ) ) );
        $this->assertFalse( ticketsystemQuery::maySee( false, 9, array( 12 ), $this->row( 5, 'staff' ) ) );
        // a group view without a group is seen by nobody but its owner
        $this->assertFalse( ticketsystemQuery::maySee( true, 7, array( 0 ), $this->row( 5, 'group', 0 ) ) );
        $this->assertTrue( ticketsystemQuery::maySee( true, 5, array(), $this->row( 5, 'group', 0 ) ) );
    }

    public function testPrivateViewOfAnotherUserIsNeitherSeenNorKept()
    {
        $view = $this->row( 5, 'private' );
        $this->assertTrue( ticketsystemQuery::maySee( true, 5, array(), $view ) );
        $this->assertFalse( ticketsystemQuery::maySee( true, 7, array( 12 ), $view ) );
        $this->assertFalse( ticketsystemQuery::mayKeep( self::ALL, true, 7, array( 12 ), $view ) );
        // an unknown visibility is private to its owner
        $this->assertFalse( ticketsystemQuery::maySee( true, 7, array( 12 ), $this->row( 5, 'public', 12 ) ) );
        $this->assertFalse( ticketsystemQuery::mayKeep( self::ALL, true, 7, array( 12 ), $this->row( 5, 'public', 12 ) ) );
        // no signed-in user, no owner
        $this->assertFalse( ticketsystemQuery::maySee( true, 0, array(), $this->row( 0, 'private' ) ) );
        $this->assertFalse( ticketsystemQuery::mayKeep( self::ALL, true, 0, array(), $this->row( 0, 'private' ) ) );
    }

    public function testColleagueWithStaffLevelKeepsATeamView()
    {
        $team = $this->row( 5, 'staff' );
        $this->assertTrue( ticketsystemQuery::mayKeep( self::ALL, true, 7, array(), $team ) );
        $this->assertTrue( ticketsystemQuery::mayKeep( array( 'private' => false, 'group' => false, 'staff' => true ), true, 7, array(), $team ) );
        $this->assertFalse( ticketsystemQuery::mayKeep( self::PRIVATE_ONLY, true, 7, array(), $team ) );
        $this->assertFalse( ticketsystemQuery::mayKeep( self::ALL, false, 7, array(), $team ) );

        $group = $this->row( 5, 'group', 12 );
        $this->assertTrue( ticketsystemQuery::mayKeep( array( 'private' => true, 'group' => true, 'staff' => false ), true, 7, array( 12 ), $group ) );
        $this->assertFalse( ticketsystemQuery::mayKeep( self::ALL, true, 7, array( 13 ), $group ), 'a group view the colleague does not see' );
        $this->assertFalse( ticketsystemQuery::mayKeep( array( 'private' => true, 'group' => false, 'staff' => true ), true, 7, array( 12 ), $group ) );
    }

    public function testOwnerKeepsOwnViewsWithAnyLevel()
    {
        foreach ( array( 'private', 'group', 'staff' ) as $v )
        {
            $this->assertTrue( ticketsystemQuery::mayKeep( self::PRIVATE_ONLY, true, 5, array(), $this->row( 5, $v, 12 ) ), $v );
            $this->assertFalse( ticketsystemQuery::mayKeep( self::NONE, true, 5, array(), $this->row( 5, $v, 12 ) ), $v );
        }
        $this->assertTrue( ticketsystemQuery::mayKeep( array( 'private' => false, 'group' => false, 'staff' => true ), true, 5, array(), $this->row( 5, 'private' ) ) );
    }

    public function testOwnerWithoutStaffRoleKeepsOwnSharedView()
    {
        // a former staff member still owns a shared view: delete and take-back-to-private are theirs, whatever the level
        foreach ( array( 'staff', 'group' ) as $v )
        {
            $this->assertTrue( ticketsystemQuery::mayKeep( self::PRIVATE_ONLY, false, 5, array(), $this->row( 5, $v, 12 ) ), $v );
            // another customer gets nothing, not even for a view they could see
            $this->assertFalse( ticketsystemQuery::mayKeep( self::PRIVATE_ONLY, false, 7, array( 12 ), $this->row( 5, $v, 12 ) ), $v );
        }
        $this->assertFalse( ticketsystemQuery::mayKeep( self::NONE, false, 5, array(), $this->row( 5, 'staff' ) ) );
    }

    public function testStaffWithoutTheRightToShareCannotShare()
    {
        $this->assertTrue( ticketsystemQuery::mayChangeVisibility( self::PRIVATE_ONLY, true, 'private', 'private' ) );
        $this->assertFalse( ticketsystemQuery::mayChangeVisibility( self::PRIVATE_ONLY, true, 'private', 'staff' ) );
        $this->assertFalse( ticketsystemQuery::mayChangeVisibility( self::PRIVATE_ONLY, true, 'private', 'group' ) );
        $this->assertFalse( ticketsystemQuery::mayChangeVisibility( self::PRIVATE_ONLY, true, 'staff', 'staff' ) );
        $this->assertFalse( ticketsystemQuery::mayChangeVisibility( self::PRIVATE_ONLY, true, 'staff', 'private' ), 'needs the level of the old visibility' );

        $groupOnly = array( 'private' => false, 'group' => true, 'staff' => false );
        $this->assertTrue( ticketsystemQuery::mayChangeVisibility( $groupOnly, true, 'private', 'group' ) );
        $this->assertTrue( ticketsystemQuery::mayChangeVisibility( $groupOnly, true, 'group', 'private' ) );
        $this->assertFalse( ticketsystemQuery::mayChangeVisibility( $groupOnly, true, 'group', 'staff' ) );

        $this->assertTrue( ticketsystemQuery::mayChangeVisibility( self::ALL, true, 'group', 'staff' ) );
        $this->assertFalse( ticketsystemQuery::mayChangeVisibility( self::NONE, true, 'private', 'private' ) );
        $this->assertFalse( ticketsystemQuery::mayChangeVisibility( self::ALL, true, 'private', 'public' ) );
        $this->assertFalse( ticketsystemQuery::mayChangeVisibility( self::ALL, true, '', 'private' ) );
    }

    public function testOwnerMayTakeBackASharedViewWithoutItsLevel()
    {
        // the owner moves a view to private whatever level it had; nothing else is eased
        $this->assertTrue( ticketsystemQuery::mayChangeVisibility( self::PRIVATE_ONLY, true, 'staff', 'private', true ) );
        $this->assertTrue( ticketsystemQuery::mayChangeVisibility( self::PRIVATE_ONLY, true, 'group', 'private', true ) );
        $this->assertFalse( ticketsystemQuery::mayChangeVisibility( self::PRIVATE_ONLY, true, 'staff', 'staff', true ) );
        $this->assertFalse( ticketsystemQuery::mayChangeVisibility( self::PRIVATE_ONLY, true, 'staff', 'group', true ) );
        $groupOnly = array( 'private' => false, 'group' => true, 'staff' => false );
        $this->assertFalse( ticketsystemQuery::mayChangeVisibility( $groupOnly, true, 'staff', 'group', true ) );
        $this->assertFalse( ticketsystemQuery::mayChangeVisibility( self::NONE, true, 'staff', 'private', true ), 'still needs the right to keep views' );
        $this->assertFalse( ticketsystemQuery::mayChangeVisibility( self::PRIVATE_ONLY, true, 'world', 'private', true ) );
        // not the owner: no shortcut
        $this->assertFalse( ticketsystemQuery::mayChangeVisibility( self::PRIVATE_ONLY, true, 'staff', 'private', false ) );
        $this->assertFalse( ticketsystemQuery::mayChangeVisibility( self::PRIVATE_ONLY, true, 'staff', 'private' ) );
    }

    public function testCustomerKeepsPrivateOnly()
    {
        $this->assertTrue( ticketsystemQuery::mayKeep( self::ALL, false, 9, array(), $this->row( 9, 'private' ) ) );
        // a shared view of a former staff member stays theirs to delete; sharing is refused by mayChangeVisibility() below
        $this->assertTrue( ticketsystemQuery::mayKeep( self::ALL, false, 9, array(), $this->row( 9, 'staff' ) ) );
        $this->assertTrue( ticketsystemQuery::mayKeep( self::ALL, false, 9, array( 12 ), $this->row( 9, 'group', 12 ) ) );
        $this->assertFalse( ticketsystemQuery::mayKeep( self::NONE, false, 9, array(), $this->row( 9, 'private' ) ) );
        $this->assertTrue( ticketsystemQuery::mayChangeVisibility( self::ALL, false, 'private', 'private' ) );
        $this->assertFalse( ticketsystemQuery::mayChangeVisibility( self::ALL, false, 'private', 'staff' ) );
        $this->assertFalse( ticketsystemQuery::mayChangeVisibility( self::ALL, false, 'private', 'group' ) );
        $this->assertFalse( ticketsystemQuery::mayChangeVisibility( self::ALL, false, 'staff', 'private' ) );
    }

    public function testViewOfDeletedGroupIsSeenByItsOwnerOnly()
    {
        $view = $this->row( 5, 'group', 99 );
        $this->assertTrue( ticketsystemQuery::maySee( true, 5, array( 12 ), $view ) );
        $this->assertTrue( ticketsystemQuery::mayKeep( self::ALL, true, 5, array( 12 ), $view ) );
        $this->assertFalse( ticketsystemQuery::maySee( true, 7, array( 12, 13 ), $view ) );
        $this->assertFalse( ticketsystemQuery::mayKeep( self::ALL, true, 7, array( 12, 13 ), $view ) );
    }

    public function testVisibleConditionCastsGroupIds()
    {
        $sql = ticketsystemQuery::visibleCondition( true, 5, array( '3', 'x', '-4', 0, '3' ) );
        $this->assertStringContainsString( 'group_id IN (3)', $sql );
        $this->assertStringNotContainsString( 'x', str_replace( array( 'visibility' ), '', $sql ) );
        $this->assertStringContainsString( 'owner_id = 5', $sql );
        $this->assertStringContainsString( "visibility = 'staff'", $sql );

        // staff without a group: no group view of others
        $none = ticketsystemQuery::visibleCondition( true, 5, array() );
        $this->assertStringNotContainsString( 'group_id IN', $none );
        $this->assertStringContainsString( "visibility = 'staff'", $none );

        // non-staff: their own views only
        $this->assertSame( 'owner_id = 9', ticketsystemQuery::visibleCondition( false, '9abc', array( 3 ) ) );
        // nobody signed in: nothing
        $this->assertSame( '0=1', ticketsystemQuery::visibleCondition( true, 0, array( 3 ) ) );
    }

    // ----------------------------------------------------------------------- spec, validation, dates, conditions

    private function field( $id, $identifier, $type, $extra = array() )
    {
        return $extra + array( 'id' => $id, 'identifier' => $identifier, 'name' => ucfirst( $identifier ), 'field_type' => $type,
                               'options' => array( 'choices' => array( array( 'key' => 'gold', 'label' => 'Gold' ) ) ), 'staff_only' => 0, 'searchable' => 1 );
    }

    private function spec( $isStaff = true, array $pageSizes = array( 10, 25, 50, 100 ) )
    {
        return ticketsystemQuery::spec(
            array( 'open' => 'Open', 'closed' => 'Closed' ),
            array( 'normal' => 'Normal', 'urgent' => 'Urgent' ),
            array( 'support' => 'Support' ),
            array( 7 => 'Anna' ),
            array( $this->field( 1, 'contract', 'choice' ), $this->field( 2, 'secret', 'text', array( 'staff_only' => 1 ) ),
                   $this->field( 3, 'notes', 'text', array( 'searchable' => 0 ) ) ),
            $isStaff, $pageSizes, array( 5 => 'Second level' ) );
    }

    private function now()
    {
        return mktime( 12, 0, 0, 12, 2, 2026 );
    }

    public function testRelativeDatesResolveAgainstNow()
    {
        $now = $this->now();
        $this->assertSame( mktime( 0, 0, 0, 11, 25, 2026 ), ticketsystemQuery::resolveDate( 'today-7', $now ) );
        $this->assertSame( mktime( 0, 0, 0, 12, 4, 2026 ), ticketsystemQuery::resolveDate( 'today+2', $now ) );
        $this->assertSame( mktime( 0, 0, 0, 12, 2, 2026 ), ticketsystemQuery::resolveDate( 'today', $now ) );
        $this->assertSame( mktime( 0, 0, 0, 3, 1, 2026 ), ticketsystemQuery::resolveDate( '2026-03-01', $now ) );
        $this->assertSame( 0, ticketsystemQuery::resolveDate( 'today-3661', $now ) );
        $this->assertSame( 0, ticketsystemQuery::resolveDate( '2026-02-30', $now ) );
        $this->assertSame( 0, ticketsystemQuery::resolveDate( 'tomorrow', $now ) );
        // the same view opened a day later resolves a day later
        $this->assertSame( mktime( 0, 0, 0, 11, 26, 2026 ), ticketsystemQuery::resolveDate( 'today-7', $now + 86400 ) );
    }

    public function testDueRangeExcludesTicketsWithoutTarget()
    {
        $c = ticketsystemQuery::conditions( array( 'due_from' => 'today', 'due_to' => 'today+2' ), function ( $v ) { return "'" . $v . "'"; }, 0, $this->now() );
        $this->assertContains( 'resolve_due > 0', $c );
        $this->assertContains( 'resolve_due >= ' . mktime( 0, 0, 0, 12, 2, 2026 ), $c );
        $this->assertContains( 'resolve_due < ' . mktime( 0, 0, 0, 12, 5, 2026 ), $c );
    }

    public function testOpenedRangeUsesCreated()
    {
        $c = ticketsystemQuery::conditions( array( 'opened_from' => 'today-7' ), function ( $v ) { return "'" . $v . "'"; }, 0, $this->now() );
        $this->assertSame( array( 'created >= ' . mktime( 0, 0, 0, 11, 25, 2026 ) ), $c );
    }

    public function testCustomerSpecHasNoStaffFiltersColumnsOrFields()
    {
        $spec = $this->spec( false );
        foreach ( array( 'assignee', 'reply', 'sla', 'due_from', 'due_to' ) as $k )
            $this->assertArrayNotHasKey( $k, $spec['filters'] );
        foreach ( array( 'status', 'category', 'priority', 'project', 'q', 'opened_from', 'updated_to' ) as $k )
            $this->assertArrayHasKey( $k, $spec['filters'] );
        foreach ( array( 'account', 'assignee', 'sla', 'due', 'source', 'cf_secret' ) as $k )
            $this->assertArrayNotHasKey( $k, $spec['columns'] );
        $this->assertArrayHasKey( 'cf_contract', $spec['columns'] );
        $this->assertArrayHasKey( 'contract', $spec['fields'] );
        $this->assertArrayNotHasKey( 'secret', $spec['fields'] );
        $this->assertArrayNotHasKey( 'notes', $spec['fields'] );
        $staff = $this->spec( true );
        $this->assertArrayHasKey( 'assignee', $staff['filters'] );
        $this->assertArrayHasKey( 'cf_secret', $staff['columns'] );
        $this->assertArrayHasKey( 'cf_notes', $staff['columns'] );
        $this->assertArrayNotHasKey( 'notes', $staff['fields'] );
    }

    public function testValidateNamesEveryWrongField()
    {
        $r = ticketsystemQuery::validate( array( 'name' => 'Mine', 'visibility' => 'private',
            'filter' => array( 'priority' => 'nope', 'opened_from' => 'tomorrow', 'category' => 'support' ),
            'fields' => array( 'ghost' => 'x', 'contract' => 'gold' ), 'columns' => array( 'number' ), 'sort' => 'last_post', 'order' => 'asc', 'limit' => 7 ),
            $this->spec(), $this->now() );
        $this->assertSame( array( 'filter.priority', 'filter.opened_from', 'fields.ghost', 'limit' ), array_keys( $r['errors'] ) );
        $this->assertSame( 'This value is not allowed.', $r['errors']['filter.priority'] );
        $this->assertSame( 'Enter a date as YYYY-MM-DD, today, today-7 or today+2.', $r['errors']['filter.opened_from'] );
        $this->assertSame( 'This field does not exist.', $r['errors']['fields.ghost'] );
        $this->assertSame( 'Choose a page size of the list.', $r['errors']['limit'] );
    }

    public function testValidateKeepsAGoodDefinition()
    {
        $r = ticketsystemQuery::validate( array( 'name' => ' Urgent ', 'visibility' => 'private', 'in_menu' => '1',
            'filter' => array( 'priority' => 'urgent', 'reply' => 'customer', 'opened_from' => 'today-7', 'q' => '  invoice address ', 'status' => '' ),
            'fields' => array( 'contract' => 'gold' ), 'columns' => array( 'subject', 'number', 'cf_contract' ), 'sort' => 'updated', 'order' => 'asc', 'limit' => '50' ),
            $this->spec(), $this->now() );
        $this->assertSame( array(), $r['errors'] );
        $this->assertSame( 'Urgent', $r['name'] );
        $this->assertSame( array( 'v' => 1, 'filter' => array( 'priority' => 'urgent', 'reply' => 'customer', 'q' => 'invoice address', 'opened_from' => 'today-7' ),
                                  'fields' => array( 'contract' => 'gold' ), 'sort' => 'updated', 'order' => 'asc',
                                  'columns' => array( 'number', 'subject', 'cf_contract' ), 'limit' => 50 ), $r['definition'] );
    }

    public function testValidateRefusesEmptyAndLongNames()
    {
        $base = array( 'visibility' => 'private', 'columns' => array( 'number' ), 'limit' => 25 );
        foreach ( array( '', '   ', str_repeat( 'x', 101 ) ) as $name )
        {
            $r = ticketsystemQuery::validate( array( 'name' => $name ) + $base, $this->spec(), $this->now() );
            $this->assertSame( 'Enter a name of 1 to 100 characters.', $r['errors']['name'] );
        }
        $r = ticketsystemQuery::validate( array( 'name' => str_repeat( 'x', 100 ) ) + $base, $this->spec(), $this->now() );
        $this->assertArrayNotHasKey( 'name', $r['errors'] );
        $r = ticketsystemQuery::validate( array( 'name' => 'a', 'columns' => array() ) + $base, $this->spec(), $this->now() );
        $this->assertSame( 'Choose at least one column.', $r['errors']['columns'] );
    }

    public function testValidateRefusesFieldsAndColumnsACustomerMayNotUse()
    {
        $r = ticketsystemQuery::validate( array( 'name' => 'a', 'visibility' => 'private', 'fields' => array( 'secret' => 'x' ),
            'filter' => array( 'assignee' => 'me' ), 'columns' => array( 'cf_secret', 'body' ), 'limit' => 25 ), $this->spec( false ), $this->now() );
        $this->assertArrayHasKey( 'fields.secret', $r['errors'] );
        $this->assertArrayHasKey( 'filter.assignee', $r['errors'] );
        $this->assertArrayHasKey( 'columns', $r['errors'] );
    }

    public function testNormalizeDropsUnknownAndForbiddenParts()
    {
        $def = array( 'v' => 1, 'filter' => array( 'category' => 'billing', 'priority' => 'urgent', 'assignee' => 'me' ),
                      'fields' => array( 'secret' => 'x', 'contract' => 'gold' ), 'sort' => 'last_post', 'order' => 'desc',
                      'columns' => array( 'number', 'body', 'cf_secret' ), 'limit' => 100000, 'extra' => 'x' );
        $r = ticketsystemQuery::normalize( $def, $this->spec( false ) );
        $this->assertSame( array( 'priority' => 'urgent' ), $r['definition']['filter'] );
        $this->assertSame( array( 'contract' => 'gold' ), $r['definition']['fields'] );
        $this->assertSame( array( 'number' ), $r['definition']['columns'] );
        $this->assertSame( 25, $r['definition']['limit'] );
        $this->assertArrayNotHasKey( 'extra', $r['definition'] );
        $this->assertCount( 6, $r['left_out'] );
        foreach ( $r['left_out'] as $sentence )
            $this->assertStringEndsWith( 'left out.', $sentence );
    }

    public function testNormalizeFallsBackToDefaultColumns()
    {
        $r = ticketsystemQuery::normalize( array( 'columns' => array( 'body' ) ), $this->spec( false ) );
        $this->assertNotEmpty( $r['definition']['columns'] );
        $this->assertSame( array_values( array_intersect( array_keys( $this->spec( false )['columns'] ), $r['definition']['columns'] ) ), $r['definition']['columns'] );
        $this->assertNotContains( 'assignee', $r['definition']['columns'] );
    }

    /** The keys of [SavedQuerySettings] in the INI file, as the section lists them. */
    private function iniKeys()
    {
        $in = false;
        $keys = array();
        foreach ( file( __DIR__ . '/../settings/ticketsystem.ini' ) as $line )
        {
            $line = trim( $line );
            if ( preg_match( '/^\[(.+)\]$/', $line, $m ) )
                $in = $m[1] === 'SavedQuerySettings';
            elseif ( $in && preg_match( '/^([A-Za-z]+)(\[\])?=?/', $line, $m ) )
                $keys[$m[1]] = true;
        }
        return array_keys( $keys );
    }

    public function testEverySettingIsInTheIniAndDocumented()
    {
        $expected = array( 'Enabled', 'MaxPerUser', 'MaxInMenu', 'PageSizes', 'DefaultPageSize', 'DefaultColumns', 'CustomerColumns', 'MaxCandidates', 'MaxMatches' );
        $read = array();
        foreach ( array_merge( glob( __DIR__ . '/../classes/*.php' ), glob( __DIR__ . '/../modules/ticketsystem/*.php' ) ) as $file )
        {
            preg_match_all( "/(?:'SavedQuerySettings',|setting\\()\\s*'([A-Za-z]+)'/", file_get_contents( $file ), $m );
            $read = array_merge( $read, $m[1] );
        }
        $read = array_unique( $read );
        $this->assertNotEmpty( $read );
        $doc = file_get_contents( __DIR__ . '/../doc/settings.md' );
        $ini = $this->iniKeys();
        foreach ( array_unique( array_merge( $expected, $read ) ) as $key )
        {
            $this->assertContains( $key, $ini, "$key is missing in [SavedQuerySettings] of the INI" );
            $this->assertStringContainsString( '`' . $key, $doc, "$key is not documented in doc/settings.md" );
        }
        foreach ( $read as $key )
            $this->assertContains( $key, $expected, "$key is read by the code but not in the expected list" );
    }

    public function testDefaultsCarryTheSettings()
    {
        $s = array();
        $in = false;
        foreach ( file( __DIR__ . '/../settings/ticketsystem.ini' ) as $line )
        {
            $line = trim( $line );
            if ( preg_match( '/^\\[(.+)\\]$/', $line, $m ) )
                $in = $m[1] === 'SavedQuerySettings';
            elseif ( $in && preg_match( '/^([A-Za-z]+)(\\[\\])?=(.+)$/', $line, $m ) )
            {
                if ( $m[2] === '' )
                    $s[$m[1]] = $m[3];
                else
                    $s[$m[1]][] = $m[3];
            }
        }
        $this->assertSame( ticketsystemQuery::DEFAULT_COLUMNS, array_values( $s['DefaultColumns'] ) );
        $this->assertSame( ticketsystemQuery::CUSTOMER_COLUMNS, array_values( $s['CustomerColumns'] ) );
        $this->assertSame( ticketsystemQuery::DEFAULT_PAGE_SIZE, (int)$s['DefaultPageSize'] );
        $this->assertSame( ticketsystemQuery::DEFAULT_PAGE_SIZES, array_map( 'intval', $s['PageSizes'] ) );
        $custom = ticketsystemQuery::spec( array(), array(), array(), array(), array(), true, array( 10, 50 ), array(),
                                           array( 'staff_columns' => array( 'number', 'posts' ), 'page_size' => 50 ) );
        $this->assertSame( array( 'number', 'posts' ), $custom['default_columns'] );
        $this->assertSame( 50, $custom['default_page_size'] );
        $custom = ticketsystemQuery::spec( array(), array(), array(), array(), array(), false, array( 10, 50 ), array(),
                                           array( 'customer_columns' => array( 'subject', 'updated' ) ) );
        $this->assertSame( array( 'subject', 'updated' ), $custom['default_columns'] );
        $this->assertSame( 10, $custom['default_page_size'] );
    }

    public function testUnknownDefaultColumnsFallBackToTheBuiltInOnes()
    {
        $staff = ticketsystemQuery::spec( array(), array(), array(), array(), array(), true, array( 10 ), array(), array( 'staff_columns' => array( 'bogus' ) ) );
        $this->assertSame( array_values( array_intersect( ticketsystemQuery::DEFAULT_COLUMNS, array_keys( $staff['columns'] ) ) ), $staff['default_columns'] );
        $customer = ticketsystemQuery::spec( array(), array(), array(), array(), array(), false, array( 10 ), array(), array( 'customer_columns' => array( 'bogus', 'assignee' ) ) );
        $this->assertNotEmpty( $customer['default_columns'] );
        $this->assertNotContains( 'assignee', $customer['default_columns'] );
        $this->assertSame( array_values( array_intersect( ticketsystemQuery::CUSTOMER_COLUMNS, array_keys( $customer['columns'] ) ) ), $customer['default_columns'] );
    }

    public function testPageSizesWithoutAPositiveNumberFallBackToTheDefaults()
    {
        $this->assertSame( ticketsystemQuery::DEFAULT_PAGE_SIZES, ticketsystemQuery::usablePageSizes( array( '0', '-5', 'x', '' ) ) );
        $this->assertSame( array( 10, 50 ), ticketsystemQuery::usablePageSizes( array( '10', '0', '50' ) ) );
    }

    public function testQueueRemovedSentence()
    {
        $r = ticketsystemQuery::normalize( array( 'filter' => array( 'category' => 'billing' ), 'columns' => array( 'number' ), 'limit' => 25 ), $this->spec() );
        $this->assertSame( array( 'The queue billing no longer exists; this filter was left out.' ), $r['left_out'] );
        $this->assertArrayNotHasKey( 'category', $r['definition']['filter'] );
    }

    public function testConditionsQuoteAndCast()
    {
        $quote = function ( $v ) { return "'" . str_replace( "'", "''", $v ) . "'"; };
        $now = $this->now();
        $this->assertSame( array( 'assignee_id = 9' ), ticketsystemQuery::conditions( array( 'assignee' => 'me' ), $quote, 9, $now ) );
        $this->assertSame( array(), ticketsystemQuery::conditions( array( 'project' => "x'; DROP" ), $quote, 9, $now ) );
        $this->assertSame( array( "project_key = 'exp'" ), ticketsystemQuery::conditions( array( 'project' => 'EXP' ), $quote, 9, $now ) );
        $this->assertSame( array( "project_key = ''" ), ticketsystemQuery::conditions( array( 'project' => 'none' ), $quote, 9, $now ) );
        $this->assertSame( array( 'escalation = 0 AND (response_due > 0 OR resolve_due > 0)' ), ticketsystemQuery::conditions( array( 'sla' => 'on_track' ), $quote, 9, $now ) );
        $this->assertSame( array( 'response_due = 0 AND resolve_due = 0' ), ticketsystemQuery::conditions( array( 'sla' => 'none' ), $quote, 9, $now ) );
        $this->assertSame( array( 'escalation >= 2' ), ticketsystemQuery::conditions( array( 'sla' => 'breached' ), $quote, 9, $now ) );
        // words are matched by the run, not here
        $this->assertSame( array(), ticketsystemQuery::conditions( array( 'q' => 'invoice', 'status' => 'all' ), $quote, 9, $now ) );
    }

    public function testSortsIncludeUpdated()
    {
        $sorts = ticketsystemQuery::sorts();
        $this->assertSame( array( 'modified' ), $sorts['updated'] );
        $this->assertArrayHasKey( 'last_post', $sorts );
        $this->assertSame( $sorts, $this->spec()['sorts'] );
    }

    public function testColumnCatalogMarksSortsAndStaffColumns()
    {
        $cat = ticketsystemQuery::columnCatalog();
        $this->assertSame( 'category', $cat['queue']['sort'] );
        $this->assertSame( '', $cat['project']['sort'] );
        $this->assertTrue( $cat['account']['staff'] );
        $this->assertFalse( $cat['subject']['staff'] );
        $this->assertSame( 'updated', $cat['updated']['sort'] );
    }

    public function testPageSizeNotOfferedIsRefused()
    {
        $r = ticketsystemQuery::validate( array( 'name' => 'a', 'visibility' => 'private', 'columns' => array( 'number' ), 'limit' => 30 ), $this->spec(), $this->now() );
        $this->assertSame( array( 'limit' => 'Choose a page size of the list.' ), $r['errors'] );
    }

    public function testNestedAndArrayInputsRaiseNoWarning()
    {
        $spec = ticketsystemQuery::spec( array(), array(), array(), array(), array( $this->field( 4, 'seats', 'number' ) ), true, array( 25 ), array() );
        set_error_handler( function ( $no, $msg ) { throw new ErrorException( $msg ); } );
        try
        {
            $r = ticketsystemQuery::validate( array( 'name' => 'a', 'visibility' => 'private', 'in_menu' => array( '1' ), 'columns' => array( 'number', array( 'x' ) ),
                'fields' => array( 'seats' => array( 'from' => array( 1 ), 'to' => 'x' ) ), 'filter' => array( 'q' => array( 'x' ) ) ), $spec, $this->now() );
            $n = ticketsystemQuery::normalize( array( 'fields' => array( 'seats' => array( 'from' => array( 1 ), 'to' => 'x' ) ), 'filter' => array( array( 'x' ) ) ), $spec );
        }
        finally
        {
            restore_error_handler();
        }
        $this->assertFalse( $r['in_menu'] );
        $this->assertArrayHasKey( 'fields.seats', $r['errors'] );
        $this->assertArrayNotHasKey( 'seats', $n['definition']['fields'] );
    }

    public function testLeftOutIsCappedAndWashed()
    {
        $filter = array();
        for ( $i = 0; $i < 80; $i++ )
            $filter["k$i\n"] = 'x';
        $r = ticketsystemQuery::normalize( array( 'filter' => $filter ), $this->spec() );
        $this->assertCount( 50, $r['left_out'] );
        $this->assertStringNotContainsString( "\n", $r['left_out'][0] );
    }

    public function testRelativeDatesAcrossDaylightSavingChange()
    {
        $old = date_default_timezone_get();
        date_default_timezone_set( 'Europe/Berlin' );
        try
        {
            $now = mktime( 12, 0, 0, 10, 27, 2026 );
            $this->assertSame( mktime( 0, 0, 0, 10, 20, 2026 ), ticketsystemQuery::resolveDate( 'today-7', $now ) );
            $now = mktime( 12, 0, 0, 10, 24, 2026 );
            $this->assertSame( mktime( 0, 0, 0, 10, 26, 2026 ), ticketsystemQuery::resolveDate( 'today+2', $now ) );
            $this->assertSame( '2026-10-26 00:00', date( 'Y-m-d H:i', ticketsystemQuery::resolveDate( 'today+2', $now ) ) );
        }
        finally
        {
            date_default_timezone_set( $old );
        }
    }

    public function testFieldConditionPerType()
    {
        $quote = function ( $v ) { return "'" . str_replace( "'", "''", $v ) . "'"; };
        $this->assertSame( "field_id = 4 AND LOWER(value_search) LIKE '%o''brien%'",
                           ticketsystemQuery::fieldCondition( $this->field( 4, 'contact', 'text' ), "O'Brien", $quote, 9 ) );
        $this->assertSame( 'field_id = 5 AND value_int >= 1 AND value_int <= 10',
                           ticketsystemQuery::fieldCondition( $this->field( 5, 'seats', 'number' ), array( 'from' => '1', 'to' => '10' ), $quote, 9 ) );
        $this->assertSame( 'field_id = 5 AND value_int >= 3',
                           ticketsystemQuery::fieldCondition( $this->field( 5, 'seats', 'number' ), array( 'from' => '3', 'to' => '' ), $quote, 9 ) );
        $this->assertSame( "field_id = 1 AND value_text = 'gold'",
                           ticketsystemQuery::fieldCondition( $this->field( 1, 'contract', 'choice' ), 'gold', $quote, 9 ) );
        $this->assertSame( 'field_id = 6 AND value_int = 9',
                           ticketsystemQuery::fieldCondition( $this->field( 6, 'owner', 'user' ), 'me', $quote, 9 ) );
        $this->assertSame( 'field_id = 7 AND value_int = 1',
                           ticketsystemQuery::fieldCondition( $this->field( 7, 'onsite', 'checkbox' ), '1', $quote, 9 ) );
        // checkbox 0: the rows with 1 are matched, the run takes the tickets that are not among them
        $this->assertSame( 'field_id = 7 AND value_int = 1',
                           ticketsystemQuery::fieldCondition( $this->field( 7, 'onsite', 'checkbox' ), '0', $quote, 9 ) );
        $this->assertTrue( ticketsystemQuery::fieldNegated( $this->field( 7, 'onsite', 'checkbox' ), '0' ) );
        $this->assertFalse( ticketsystemQuery::fieldNegated( $this->field( 7, 'onsite', 'checkbox' ), '1' ) );
        $this->assertFalse( ticketsystemQuery::fieldNegated( $this->field( 1, 'contract', 'choice' ), '0' ) );
        // unusable values and unknown types give nothing
        $this->assertSame( '', ticketsystemQuery::fieldCondition( $this->field( 8, 'odd', 'colour' ), 'red', $quote, 9 ) );
        $this->assertSame( '', ticketsystemQuery::fieldCondition( $this->field( 1, 'contract', 'choice' ), 'platinum', $quote, 9 ) );
        $this->assertSame( '', ticketsystemQuery::fieldCondition( $this->field( 5, 'seats', 'number' ), array( 'from' => 'x' ), $quote, 9 ) );
        $this->assertSame( '', ticketsystemQuery::fieldCondition( $this->field( 1, 'contract', 'choice' ), array( 'gold' ), $quote, 9 ) );
    }

    public function testCustomFieldColumnsAreNotSortable()
    {
        $spec = $this->spec();
        $this->assertSame( '', $spec['columns']['cf_contract']['sort'] );
        $this->assertSame( '', $spec['columns']['cf_notes']['sort'] );
        $this->assertSame( 'gold', $spec['fields']['contract']['options']['choices'][0]['key'] );
        $this->assertArrayHasKey( 'categories', $spec['fields']['contract'] );
    }

    public function testCustomerCannotShare()
    {
        $r = ticketsystemQuery::validate( array( 'name' => 'a', 'visibility' => 'staff', 'columns' => array( 'number' ) ), $this->spec( false ), $this->now() );
        $this->assertArrayHasKey( 'visibility', $r['errors'] );
        $r = ticketsystemQuery::validate( array( 'name' => 'a', 'visibility' => 'group', 'group_id' => 5, 'columns' => array( 'number' ) ), $this->spec( false ), $this->now() );
        $this->assertArrayHasKey( 'visibility', $r['errors'] );
        $r = ticketsystemQuery::validate( array( 'name' => 'a', 'visibility' => 'staff', 'columns' => array( 'number' ) ), $this->spec( true ), $this->now() );
        $this->assertArrayNotHasKey( 'visibility', $r['errors'] );
    }

    public function testDocumentationNamesEveryFilter()
    {
        $file = dirname( __DIR__ ) . '/doc/saved-queries.md';
        $this->assertFileExists( $file );
        $text = (string)file_get_contents( $file );
        $sections = preg_split( '/^## /m', $text );
        $byTitle = array();
        foreach ( $sections as $section )
            $byTitle[strtok( $section, "\n" )] = $section;
        $filters = isset( $byTitle['Filters'] ) ? $byTitle['Filters'] : '';
        $columns = isset( $byTitle['Columns, sort and page size'] ) ? $byTitle['Columns, sort and page size'] : '';
        $this->assertNotSame( '', $filters );
        $this->assertNotSame( '', $columns );
        foreach ( array_keys( $this->spec( true )['filters'] ) as $key )
            $this->assertMatchesRegularExpression( '/^\|[^|\n]*`' . preg_quote( $key, '/' ) . '`/m', $filters, 'filter table lacks `' . $key . '`' );
        foreach ( array_keys( ticketsystemQuery::columnCatalog() ) as $key )
            $this->assertMatchesRegularExpression( '/^\| `' . preg_quote( $key, '/' ) . '` \|/m', $columns, 'column table lacks `' . $key . '`' );
    }

    public function testViewsDocumentationNamesNewParametersAndButtons()
    {
        $file = dirname( __DIR__ ) . '/doc/views.md';
        $this->assertFileExists( $file );
        $text = (string)file_get_contents( $file );
        foreach ( array( 'ticketsystem/queries', '(query)/<id>', '(format)/csv', '(offset)/<n>', 'QuerySave', 'QueryDelete', 'saved_queries', 'Export CSV' ) as $needle )
            $this->assertStringContainsString( $needle, $text, "doc/views.md does not name $needle" );
        // every view parameter and POST button the form and the list module read
        $source = (string)file_get_contents( dirname( __DIR__ ) . '/modules/ticketsystem/queries.php' ) . (string)file_get_contents( dirname( __DIR__ ) . '/modules/ticketsystem/list.php' );
        $this->assertSame( 1, preg_match_all( '/hasPostVariable\( \'(Query[A-Za-z]+)\' \)/', $source, $m ) > 0 ? 1 : 0 );
        foreach ( array_unique( $m[1] ) as $button )
            if ( $button !== 'QueryInMenu' )
                $this->assertStringContainsString( $button, $text, "doc/views.md does not name the button $button" );
        foreach ( array( 'QueryID', 'QueryName', 'QueryVisibility', 'QueryGroup', 'QueryInMenu', 'QueryFilter', 'QueryField', 'QueryColumns', 'QuerySort', 'QueryOrder', 'QueryLimit' ) as $field )
            $this->assertStringContainsString( $field, $text, "doc/views.md does not name the form field $field" );

        $reports = (string)file_get_contents( dirname( __DIR__ ) . '/doc/reports.md' );
        foreach ( array( '(format)/csv', 'MaxRows', 'Incomplete' ) as $needle )
            $this->assertStringContainsString( $needle, $reports, "doc/reports.md does not name $needle" );
        // the documented fetch row keys are the keys the function returns
        $code = (string)file_get_contents( dirname( __DIR__ ) . '/classes/ticketsystemfunctioncollection.php' );
        $this->assertSame( 1, preg_match( '/function savedQueries.*?\$out\[\] = array\((.*?)\);/s', $code, $c ) );
        preg_match_all( "/'([a-z_]+)' =>/", $c[1], $keys );
        $this->assertNotEmpty( $keys[1] );
        foreach ( $keys[1] as $key )
            $this->assertStringContainsString( '`' . $key . '`', $text, "doc/views.md does not name the fetch row key $key" );
    }
}
