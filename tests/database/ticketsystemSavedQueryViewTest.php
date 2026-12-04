<?php
/**
 * The page ticketsystem/queries and the keeping of saved views: the form filled from the desk, saving with the form
 * token, the limit per user, deleting, who may change a view and what a hand-made form cannot store.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemSavedQueryViewTest extends ticketsystemDatabaseTestCase
{
    /** The database is shared by the tests of a class: start every test without views and custom fields. */
    protected function setUp(): void
    {
        parent::setUp();
        $db = eZDB::instance();
        $db->query( 'DELETE FROM ticketsystem_query' );
        $db->query( 'DELETE FROM ticketsystem_field_value' );
        $db->query( 'DELETE FROM ticketsystem_field' );
        ticketsystemField::forget();
        ticketsystemQuery::forget();
    }

    protected function tearDown(): void
    {
        unset( $_SERVER['REQUEST_METHOD'] );
        $_POST = array();
        ticketsystemQuery::forget();
        parent::tearDown();
    }

    private function query( eZUser $user ): ticketsystemQuery
    {
        return new ticketsystemQuery( new ticketsystemAccess( $user ) );
    }

    /** A user with the customer role and one more role with the given policies (module ticketsystem). */
    private function userWithPolicies( string $label, array $policies ): eZUser
    {
        $user = $this->customer( $label );
        $id = (int)$user->attribute( 'contentobject_id' );
        $role = eZRole::create( 'Ticket views ' . $label . ' ' . bin2hex( random_bytes( 3 ) ) );
        $role->store();
        foreach ( $policies as $function => $limitation )
            $role->appendPolicy( 'ticketsystem', $function, $limitation );
        $role->assignToUser( $id );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( $id );
        ticketsystemQuery::forget();
        return eZUser::fetch( $id );
    }

    /** The form input of a plain view. */
    private function input( array $over = array() ): array
    {
        return $over + array( 'name' => 'Urgent billing', 'visibility' => 'private', 'filter' => array( 'category' => 'billing', 'priority' => 'urgent' ),
                              'columns' => array( 'number', 'subject' ), 'sort' => 'last_post', 'order' => 'asc', 'limit' => '50' );
    }

    /** Stores a view as $user through save(); fails the test when it is refused. */
    private function saved( eZUser $user, array $over = array() ): int
    {
        $this->actAs( $user );
        $r = $this->query( $user )->save( 0, $this->input( $over ) );
        $this->assertTrue( $r['ok'], $r['message'] . ' ' . json_encode( $r['errors'] ) );
        return (int)$r['id'];
    }

    private function row( int $id ): ?ticketsystemSavedQuery
    {
        return ticketsystemSavedQuery::fetchByID( $id );
    }

    private function rowCount(): int
    {
        return ticketsystemSavedQuery::countBy( array() );
    }

    /**
     * Runs ticketsystem/queries as the current user; with $post as a POST (the form token added unless given).
     *
     * @return array array( module, result )
     */
    private function runView( array $userParameters = array(), ?array $post = null ): array
    {
        $module = eZModule::exists( 'ticketsystem', array( dirname( __DIR__, 2 ) . '/modules' ) );
        $this->assertInstanceOf( 'eZModule', $module );
        // the command line has no session; the form token needs one, so the session counts as started for this call
        $started = new ReflectionProperty( 'eZSession', 'hasStarted' );
        $wasStarted = $started->getValue();
        $hadSession = isset( $_SESSION );
        $started->setValue( null, true );
        if ( !$hadSession )
            $_SESSION = array();
        if ( $post !== null )
        {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_POST = $post + array( ticketsystemFormToken::FIELD => ticketsystemFormToken::token() );
        }
        try
        {
            $result = $module->run( 'queries', array(), false, $userParameters );
        }
        finally
        {
            unset( $_SERVER['REQUEST_METHOD'] );
            $_POST = array();
            $started->setValue( null, $wasStarted );
            if ( !$hadSession )
                unset( $_SESSION );
        }
        return array( $module, $result );
    }

    private function content( $result ): string
    {
        $this->assertIsArray( $result );
        $this->assertArrayHasKey( 'content', $result );
        return (string)$result['content'];
    }

    public function testPrefillFromViewParametersStoresNothing()
    {
        $staff = $this->staffUser( 'pre' );
        $this->actAs( $staff );
        list( $module, $result ) = $this->runView( array( 'edit' => 'new', 'status' => 'all', 'priority' => 'urgent', 'reply' => 'staff',
                                                          'q' => 'invoice%20address', 'sort' => 'created', 'order' => 'asc', 'body' => 'x' ) );
        $html = $this->content( $result );
        $this->assertSame( 0, (int)$module->errorCode() );
        $this->assertStringContainsString( 'id="ts-query-form"', $html );
        $this->assertMatchesRegularExpression( '/<option value="urgent" selected="selected">/', $html );
        $this->assertMatchesRegularExpression( '/<option value="all" selected="selected">/', $html );
        $this->assertMatchesRegularExpression( '/<option value="created" selected="selected">/', $html );
        $this->assertStringContainsString( 'value="invoice address"', $html );
        $this->assertSame( 0, $this->rowCount(), 'a GET stores nothing' );
    }

    public function testSaveWithoutTokenStoresNothing()
    {
        $staff = $this->staffUser( 'tok' );
        $this->actAs( $staff );
        list( $module, $result ) = $this->runView( array(), array( 'QuerySave' => '1', 'QueryID' => '0', 'QueryName' => 'No token',
                                                                   'QueryColumns' => array( 'number' ), ticketsystemFormToken::FIELD => 'forged' ) );
        $html = $this->content( $result );
        $this->assertSame( 0, $this->rowCount() );
        $this->assertStringContainsString( 'The form had expired. Nothing was saved; please send it again.', $html );
        $this->assertStringContainsString( 'value="No token"', $html, 'the form keeps what was sent' );
        $this->assertNull( $module->redirectURI() ?: null );
    }

    public function testSaveStoresPrivateViewOfTheOwner()
    {
        $staff = $this->staffUser( 'own' );
        $other = $this->staffUser( 'oth' );
        $this->actAs( $staff );
        list( $module, ) = $this->runView( array(), array( 'QuerySave' => '1', 'QueryID' => '0', 'QueryName' => '  Urgent billing, unanswered 🎫 ',
            'QueryVisibility' => 'private', 'QueryInMenu' => '1', 'QueryOwner' => (string)$other->attribute( 'contentobject_id' ),
            'owner_id' => (string)$other->attribute( 'contentobject_id' ),
            'QueryFilter' => array( 'category' => 'billing', 'priority' => 'urgent', 'reply' => 'staff' ),
            'QueryColumns' => array( 'subject', 'number', 'assignee', 'due' ), 'QuerySort' => 'last_post', 'QueryOrder' => 'asc', 'QueryLimit' => '50' ) );
        $this->assertStringEndsWith( '/ticketsystem/queries', (string)$module->redirectURI() );
        $rows = ticketsystemSavedQuery::fetchBy( array() );
        $this->assertCount( 1, $rows );
        $row = $rows[0];
        $uid = (int)$staff->attribute( 'contentobject_id' );
        $this->assertSame( $uid, (int)$row->attribute( 'owner_id' ), 'the owner is the session user, never a posted one' );
        $this->assertSame( $uid, (int)$row->attribute( 'modified_by' ) );
        $this->assertSame( 'Urgent billing, unanswered 🎫', $row->attribute( 'name' ) );
        $this->assertSame( 'private', $row->attribute( 'visibility' ) );
        $this->assertSame( 0, (int)$row->attribute( 'group_id' ) );
        $this->assertSame( 1, (int)$row->attribute( 'in_menu' ) );
        $def = $row->decoded();
        $this->assertSame( array( 'category' => 'billing', 'priority' => 'urgent', 'reply' => 'staff' ), $def['filter'] );
        $this->assertSame( array( 'number', 'subject', 'assignee', 'due' ), $def['columns'] );
        $this->assertSame( array( 'last_post', 'asc', 50 ), array( $def['sort'], $def['order'], $def['limit'] ) );

        // the list shows it to the owner, not to another staff member
        $html = $this->content( $this->runView()[1] );
        $this->assertStringContainsString( 'Urgent billing, unanswered', $html );
        $this->assertStringContainsString( 'ticketsystem/list/(query)/' . (int)$row->attribute( 'id' ), $html );
        $this->actAs( $other );
        $this->assertSame( array(), $this->query( $other )->visible() );
    }

    public function testHandMadeFormStoresNothingForbidden()
    {
        $staff = $this->staffUser( 'hand' );
        $this->actAs( $staff );
        foreach ( array( array( 'columns' => array( 'number', 'body' ) ), array( 'filter' => array( 'body' => 'x' ) ), array( 'limit' => '100000' ),
                         array( 'name' => str_repeat( 'x', 101 ) ), array( 'name' => '' ), array( 'visibility' => 'world' ),
                         array( 'fields' => array( 'nosuchfield' => 'x' ) ) ) as $bad )
        {
            $r = $this->query( $staff )->save( 0, $this->input( $bad ) );
            $this->assertFalse( $r['ok'], json_encode( $bad ) );
            $this->assertNotEmpty( $r['errors'], json_encode( $bad ) );
        }
        $this->assertSame( 0, $this->rowCount() );
        // 100 characters of four bytes each are one name
        $id = $this->saved( $staff, array( 'name' => str_repeat( '🎫', 100 ) ) );
        $this->assertSame( str_repeat( '🎫', 100 ), $this->row( $id )->attribute( 'name' ) );
    }

    public function testLimitPerUserIsEnforced()
    {
        $this->setIni( 'SavedQuerySettings', 'MaxPerUser', '1' );
        $staff = $this->staffUser( 'lim' );
        $this->saved( $staff );
        $this->actAs( $staff );
        list( , $result ) = $this->runView( array(), array( 'QuerySave' => '1', 'QueryID' => '0', 'QueryName' => 'Second',
                                                            'QueryColumns' => array( 'number' ) ) );
        $this->assertSame( 1, $this->rowCount() );
        $this->assertStringContainsString( 'You can keep at most 1 views.', $this->content( $result ) );

        // another user's views do not count against the limit, and changing one's own is not a new one
        $other = $this->staffUser( 'lim2' );
        $this->saved( $other );
        $this->assertSame( 2, $this->rowCount() );
        $own = ticketsystemSavedQuery::fetchBy( array( 'owner_id' => (int)$staff->attribute( 'contentobject_id' ) ) )[0];
        $this->actAs( $staff );
        $r = $this->query( $staff )->save( (int)$own->attribute( 'id' ), $this->input( array( 'name' => 'Renamed' ) ) );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 'Renamed', $this->row( (int)$own->attribute( 'id' ) )->attribute( 'name' ) );
    }

    public function testDeleteRemovesItForEveryone()
    {
        $owner = $this->staffUser( 'del' );
        $colleague = $this->staffUser( 'del2' );
        $id = $this->saved( $owner, array( 'visibility' => 'staff', 'in_menu' => '1' ) );
        $this->actAs( $colleague );
        $this->assertSame( array( $id ), array_map( function ( $q ) { return (int)$q->attribute( 'id' ); }, $this->query( $colleague )->visible() ) );

        // without the token nothing is deleted
        $this->actAs( $owner );
        $this->runView( array(), array( 'QueryDelete' => '1', 'QueryID' => (string)$id, ticketsystemFormToken::FIELD => 'forged' ) );
        $this->assertNotNull( $this->row( $id ) );

        list( $module, ) = $this->runView( array(), array( 'QueryDelete' => '1', 'QueryID' => (string)$id ) );
        $this->assertStringEndsWith( '/ticketsystem/queries', (string)$module->redirectURI() );
        $this->assertNull( $this->row( $id ) );
        $this->actAs( $colleague );
        $this->assertSame( array(), $this->query( $colleague )->visible() );
        $this->assertSame( array(), $this->query( $colleague )->visible( true ) );
        $this->assertNull( $this->query( $colleague )->fetchVisible( $id ) );
    }

    public function testOwnerWithoutStaffRoleDeletesOrPrivatizesOwnSharedView()
    {
        // a view still shared at staff level, owned by someone who is now a customer holding only the private level
        $owner = $this->userWithPolicies( 'former', array( 'query' => array( 'QueryShare' => array( '1' ) ) ) );
        $other = $this->userWithPolicies( 'stranger', array( 'query' => array( 'QueryShare' => array( '1' ) ) ) );
        $this->assertFalse( ( new ticketsystemAccess( $owner ) )->isStaff() );
        $make = function () use ( $owner ): int {
            $row = ticketsystemSavedQuery::make( array( 'owner_id' => (int)$owner->attribute( 'contentobject_id' ), 'name' => 'Old team view',
                'visibility' => 'staff', 'group_id' => 0, 'in_menu' => 0, 'definition' => '{}', 'created' => time(), 'modified' => time(), 'modified_by' => 0 ) );
            $row->store();
            return (int)$row->attribute( 'id' );
        };
        $id = $make();

        // a stranger gets nothing
        $this->actAs( $other );
        $this->assertNull( $this->query( $other )->fetchEditable( $id ) );
        $this->assertFalse( $this->query( $other )->delete( $id )['ok'] );
        $this->assertNotNull( $this->row( $id ) );

        // the owner takes it back to private
        $this->actAs( $owner );
        $r = $this->query( $owner )->save( $id, $this->input( array( 'name' => 'Mine now', 'visibility' => 'private' ) ) );
        $this->assertTrue( $r['ok'], $r['message'] . ' ' . json_encode( $r['errors'] ) );
        $this->assertSame( 'private', $this->row( $id )->attribute( 'visibility' ) );
        $this->assertNull( $this->query( $other )->fetchVisible( $id ) );

        // and deletes a second shared view of theirs
        $sid = $make();
        $this->assertTrue( $this->query( $owner )->delete( $sid )['ok'] );
        $this->assertNull( $this->row( $sid ) );
    }

    public function testEditOfAnotherUsersPrivateViewIsNotFound()
    {
        $owner = $this->staffUser( 'priv' );
        $other = $this->staffUser( 'priv2' );
        $id = $this->saved( $owner );
        $this->actAs( $other );
        $this->assertNull( $this->query( $other )->fetchVisible( $id ) );

        list( $module, ) = $this->runView( array( 'edit' => (string)$id ) );
        $this->assertSame( eZError::KERNEL_NOT_FOUND, (int)$module->errorCode() );

        list( $module, ) = $this->runView( array(), array( 'QuerySave' => '1', 'QueryID' => (string)$id, 'QueryName' => 'Taken',
                                                           'QueryColumns' => array( 'number' ) ) );
        $this->assertSame( eZError::KERNEL_NOT_FOUND, (int)$module->errorCode() );
        $this->assertSame( 'Urgent billing', $this->row( $id )->attribute( 'name' ) );

        list( $module, ) = $this->runView( array(), array( 'QueryDelete' => '1', 'QueryID' => (string)$id ) );
        $this->assertSame( eZError::KERNEL_NOT_FOUND, (int)$module->errorCode() );
        $this->assertNotNull( $this->row( $id ) );

        list( $module, ) = $this->runView( array( 'edit' => '999999' ) );
        $this->assertSame( eZError::KERNEL_NOT_FOUND, (int)$module->errorCode(), 'an unknown id' );
    }

    public function testEditRefusedAfterShareLevelWasRemoved()
    {
        $owner = $this->staffUser( 'team' );
        $id = $this->saved( $owner, array( 'visibility' => 'staff' ) );
        $colleague = $this->userWithPolicies( 'col', array( 'manage' => array(), 'query' => array( 'QueryShare' => array( '3' ) ) ) );
        $cid = (int)$colleague->attribute( 'contentobject_id' );

        // with the level of the view the colleague changes it, and the owner stays
        $this->actAs( $colleague );
        $r = $this->query( $colleague )->save( $id, $this->input( array( 'name' => 'Team view', 'visibility' => 'staff' ) ) );
        $this->assertTrue( $r['ok'], $r['message'] . ' ' . json_encode( $r['errors'] ) );
        $row = $this->row( $id );
        $this->assertSame( 'Team view', $row->attribute( 'name' ) );
        $this->assertSame( (int)$owner->attribute( 'contentobject_id' ), (int)$row->attribute( 'owner_id' ) );
        $this->assertSame( $cid, (int)$row->attribute( 'modified_by' ) );

        // the colleague may not turn the team's view into the owner's private one
        $r = $this->query( $colleague )->save( $id, $this->input( array( 'name' => 'Hidden', 'visibility' => 'private' ) ) );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'Team view', $this->row( $id )->attribute( 'name' ) );

        // the level is taken away meanwhile: the next save is refused, the view unchanged
        $role = null;
        foreach ( eZRole::fetchByUser( array( $cid ) ) as $r )
            if ( strpos( (string)$r->attribute( 'name' ), 'Ticket views col' ) === 0 )
                $role = $r;
        $this->assertNotNull( $role );
        $role->removePolicies();
        $role->appendPolicy( 'ticketsystem', 'manage', array() );
        $role->appendPolicy( 'ticketsystem', 'query', array( 'QueryShare' => array( '1' ) ) );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( $cid );
        ticketsystemQuery::forget();
        $colleague = eZUser::fetch( $cid );
        $this->actAs( $colleague );
        $before = $this->row( $id )->values();
        $r = $this->query( $colleague )->save( $id, $this->input( array( 'name' => 'Changed again', 'visibility' => 'staff' ) ) );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( $before, $this->row( $id )->values() );

        // through the page it is not found, for the form and for a POST
        list( $module, ) = $this->runView( array( 'edit' => (string)$id ) );
        $this->assertSame( eZError::KERNEL_NOT_FOUND, (int)$module->errorCode() );
        list( $module, ) = $this->runView( array(), array( 'QuerySave' => '1', 'QueryID' => (string)$id, 'QueryName' => 'Again',
                                                           'QueryVisibility' => 'staff', 'QueryColumns' => array( 'number' ) ) );
        $this->assertSame( eZError::KERNEL_NOT_FOUND, (int)$module->errorCode() );
        $this->assertSame( $before, $this->row( $id )->values() );
        $r = $this->query( $colleague )->delete( $id );
        $this->assertFalse( $r['ok'] );
        $this->assertNotNull( $this->row( $id ) );

        // the colleague gets no way back through "private" either
        $r = $this->query( $colleague )->save( $id, $this->input( array( 'visibility' => 'private' ) ) );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( $before, $this->row( $id )->values() );

        // the owner who lost the level still changes and deletes their own view
        $owner = $this->userWithPolicies( 'own', array( 'manage' => array(), 'query' => array( 'QueryShare' => array( '3' ) ) ) );
        $own = $this->saved( $owner, array( 'name' => 'Mine shared', 'visibility' => 'staff' ) );
        $this->onlyPrivate( $owner, 'Ticket views own' );
        $owner = eZUser::fetch( (int)$owner->attribute( 'contentobject_id' ) );
        $this->actAs( $owner );

        // the form shows the stored sharing, and offers "Only me"
        $html = $this->content( $this->runView( array( 'edit' => (string)$own ) )[1] );
        $this->assertMatchesRegularExpression( '/<option value="staff" selected="selected">/', $html );
        $this->assertMatchesRegularExpression( '/<option value="private">/', $html );
        $this->assertStringContainsString( 'id="ts-q-shared-note"', $html );
        $this->assertStringNotContainsString( 'Only for you.', $html );

        // keeping it shared is refused, the view unchanged
        $kept = $this->row( $own )->values();
        $r = $this->query( $owner )->save( $own, $this->input( array( 'name' => 'Renamed', 'visibility' => 'staff' ) ) );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'You may not share views this way.', $r['message'] );
        $this->assertSame( $kept, $this->row( $own )->values() );
        list( , $result ) = $this->runView( array(), array( 'QuerySave' => '1', 'QueryID' => (string)$own, 'QueryName' => 'Renamed',
                                                            'QueryVisibility' => 'staff', 'QueryColumns' => array( 'number' ) ) );
        $this->assertStringContainsString( 'You may not share views this way.', $this->content( $result ) );
        $this->assertSame( $kept, $this->row( $own )->values() );
        $this->assertFalse( $this->query( $owner )->save( $own, $this->input( array( 'visibility' => 'group', 'group_id' => '12' ) ) )['ok'] );

        // renamed and moved to private: stored, the owner stays
        list( $module, ) = $this->runView( array(), array( 'QuerySave' => '1', 'QueryID' => (string)$own, 'QueryName' => 'Renamed',
                                                           'QueryVisibility' => 'private', 'QueryColumns' => array( 'number' ) ) );
        $this->assertStringEndsWith( '/ticketsystem/queries', (string)$module->redirectURI() );
        $row = $this->row( $own );
        $this->assertSame( array( 'Renamed', 'private', (int)$owner->attribute( 'contentobject_id' ) ),
                           array( $row->attribute( 'name' ), $row->attribute( 'visibility' ), (int)$row->attribute( 'owner_id' ) ) );

        // and a shared view of their own they may delete
        $this->onlyLevels( $owner, 'Ticket views own', array( '3' ) );
        $other = $this->saved( eZUser::fetch( (int)$owner->attribute( 'contentobject_id' ) ), array( 'name' => 'Second', 'visibility' => 'staff' ) );
        $this->onlyPrivate( $owner, 'Ticket views own' );
        $this->actAs( eZUser::fetch( (int)$owner->attribute( 'contentobject_id' ) ) );
        list( $module, ) = $this->runView( array(), array( 'QueryDelete' => '1', 'QueryID' => (string)$other ) );
        $this->assertStringEndsWith( '/ticketsystem/queries', (string)$module->redirectURI() );
        $this->assertNull( $this->row( $other ) );
    }

    /** Leaves the user's extra role with manage and ticketsystem/query limited to private views. */
    private function onlyPrivate( eZUser $user, string $rolePrefix ): void
    {
        $this->onlyLevels( $user, $rolePrefix, array( '1' ) );
    }

    /** Sets the QueryShare levels of the user's extra role (manage stays). */
    private function onlyLevels( eZUser $user, string $rolePrefix, array $levels ): void
    {
        $id = (int)$user->attribute( 'contentobject_id' );
        $role = null;
        foreach ( eZRole::fetchByUser( array( $id ) ) as $r )
            if ( strpos( (string)$r->attribute( 'name' ), $rolePrefix ) === 0 )
                $role = $r;
        $this->assertNotNull( $role );
        $role->removePolicies();
        $role->appendPolicy( 'ticketsystem', 'manage', array() );
        $role->appendPolicy( 'ticketsystem', 'query', array( 'QueryShare' => $levels ) );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( $id );
        ticketsystemQuery::forget();
    }

    public function testStaffWithoutShareLevelCannotShare()
    {
        $private = $this->userWithPolicies( 'pv', array( 'manage' => array(), 'query' => array( 'QueryShare' => array( '1' ) ) ) );
        $this->actAs( $private );
        $r = $this->query( $private )->save( 0, $this->input( array( 'visibility' => 'staff' ) ) );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'You may not share views this way.', $r['message'] );
        $this->assertSame( 0, $this->rowCount() );

        // an own private view may not be shared later either
        $id = $this->saved( $private );
        $r = $this->query( $private )->save( $id, $this->input( array( 'visibility' => 'staff' ) ) );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'private', $this->row( $id )->attribute( 'visibility' ) );
    }

    public function testCustomerKeepsPrivateViewsOnly()
    {
        $customer = $this->userWithPolicies( 'cq', array( 'query' => array() ) );
        $this->actAs( $customer );
        foreach ( array( 'staff', 'group' ) as $visibility )
        {
            $r = $this->query( $customer )->save( 0, $this->input( array( 'visibility' => $visibility, 'group_id' => '12', 'columns' => array( 'number' ),
                                                                         'filter' => array( 'priority' => 'urgent' ) ) ) );
            $this->assertFalse( $r['ok'], $visibility );
        }
        list( , $result ) = $this->runView( array(), array( 'QuerySave' => '1', 'QueryID' => '0', 'QueryName' => 'Mine', 'QueryVisibility' => 'staff',
                                                            'QueryColumns' => array( 'number' ) ) );
        $this->assertSame( 0, $this->rowCount(), 'a posted visibility "staff" of a customer is refused' );
        $this->content( $result );

        // a staff filter or column is refused for a customer
        $r = $this->query( $customer )->save( 0, $this->input( array( 'filter' => array( 'assignee' => 'me' ), 'columns' => array( 'number' ) ) ) );
        $this->assertFalse( $r['ok'] );
        $r = $this->query( $customer )->save( 0, $this->input( array( 'filter' => array(), 'columns' => array( 'number', 'assignee' ) ) ) );
        $this->assertFalse( $r['ok'] );

        $id = $this->saved( $customer, array( 'filter' => array( 'priority' => 'urgent' ), 'columns' => array( 'number' ) ) );
        $this->assertSame( 'private', $this->row( $id )->attribute( 'visibility' ) );
    }

    public function testGroupMustBeOneOfTheViewersGroups()
    {
        $admin = $this->admin();
        $this->actAs( $admin );
        $q = $this->query( $admin );
        $mine = array_map( 'intval', (array)$admin->groups() );
        $this->assertNotEmpty( $mine );
        $other = 0;
        foreach ( array_keys( $q->specFor()['groups'] ) as $g )
            if ( !in_array( (int)$g, $mine, true ) )
                $other = (int)$g;
        $this->assertGreaterThan( 0, $other, 'a user group the administrator is not in' );

        $r = $q->save( 0, $this->input( array( 'visibility' => 'group', 'group_id' => (string)$other ) ) );
        $this->assertFalse( $r['ok'] );
        $this->assertArrayHasKey( 'group_id', $r['errors'] );
        $this->assertSame( 0, $this->rowCount() );

        $group = 0;
        foreach ( $mine as $g )
            if ( isset( $q->specFor()['groups'][$g] ) )
                $group = $g;
        $this->assertGreaterThan( 0, $group );
        $id = $this->saved( $admin, array( 'visibility' => 'group', 'group_id' => (string)$group ) );
        $this->assertSame( array( 'group', $group ), array( $this->row( $id )->attribute( 'visibility' ), (int)$this->row( $id )->attribute( 'group_id' ) ) );
    }

    public function testFeatureOffAndNoRight()
    {
        $staff = $this->staffUser( 'off' );
        $this->actAs( $staff );
        $id = $this->saved( $staff );
        $this->setIni( 'SavedQuerySettings', 'Enabled', 'disabled' );
        list( $module, ) = $this->runView();
        $this->assertSame( eZError::KERNEL_NOT_FOUND, (int)$module->errorCode() );
        $this->assertSame( array(), $this->query( $staff )->visible() );
        $this->assertNull( $this->query( $staff )->fetchVisible( $id ) );
        $this->assertFalse( $this->query( $staff )->save( 0, $this->input() )['ok'] );
        $this->assertSame( 1, $this->rowCount() );
        $this->setIni( 'SavedQuerySettings', 'Enabled', 'enabled' );

        $customer = $this->customer( 'noq' );
        $this->actAs( $customer );
        list( $module, ) = $this->runView();
        $this->assertSame( eZError::KERNEL_ACCESS_DENIED, (int)$module->errorCode() );
        $this->assertFalse( $this->query( $customer )->save( 0, $this->input( array( 'columns' => array( 'number' ), 'filter' => array() ) ) )['ok'] );
    }

    public function testMenuListIsLimitedAndByName()
    {
        $this->setIni( 'SavedQuerySettings', 'MaxInMenu', '2' );
        $staff = $this->staffUser( 'menu' );
        foreach ( array( 'Charlie', 'alpha', 'Bravo' ) as $name )
            $this->saved( $staff, array( 'name' => $name, 'in_menu' => '1' ) );
        $this->saved( $staff, array( 'name' => 'Aardvark' ) );
        $names = function ( array $list ) { return array_map( function ( $q ) { return $q->attribute( 'name' ); }, $list ); };
        $q = $this->query( $staff );
        $this->assertSame( 4, count( $q->visible() ) );
        $this->assertSame( 2, count( $q->visible( true ) ) );
        $this->assertNotContains( 'Aardvark', $names( $q->visible( true ) ) );
    }

    /** Both designs draw the form with every kind of input and the list, every name washed. */
    public function testBothDesignsRenderTheFormAndTheList()
    {
        $this->makeField( array( 'identifier' => 'contract', 'name' => 'Contract <b>', 'field_type' => 'choice', 'searchable' => 1,
                                 'options' => array( 'choices' => array( array( 'key' => 'gold', 'label' => 'Gold <i>' ) ) ) ) );
        $this->makeField( array( 'identifier' => 'seats', 'name' => 'Seats', 'field_type' => 'number', 'searchable' => 1 ) );
        $this->makeField( array( 'identifier' => 'vip', 'name' => 'VIP', 'field_type' => 'checkbox', 'searchable' => 1 ) );
        $this->makeField( array( 'identifier' => 'note', 'name' => 'Note', 'field_type' => 'text', 'searchable' => 1 ) );
        $staff = $this->staffUser( 'tpl' );
        $this->actAs( $staff );
        $spec = $this->query( $staff )->specFor();
        $this->assertSame( array( 'contract', 'seats', 'vip', 'note' ), array_keys( $spec['fields'] ) );
        $fields = array();
        foreach ( $spec['fields'] as $id => $f )
            $fields[] = array( 'identifier' => $id, 'name' => $f['name'], 'type' => $f['field_type'],
                               'choices' => $id === 'contract' ? array( 'gold' => 'Gold <i>' ) : array() );
        $values = array( 'id' => 7, 'name' => '<img src=x>', 'visibility' => 'staff', 'group_id' => 0, 'in_menu' => 1,
                         'filter' => array( 'priority' => 'urgent', 'q' => '"><script>', 'opened_from' => 'today-7' ),
                         'fields' => array( 'contract' => 'gold', 'seats' => array( 'from' => '2', 'to' => '' ), 'vip' => '0', 'note' => 'x' ),
                         'columns' => array( 'number', 'cf_contract' ), 'sort' => 'created', 'order' => 'asc', 'limit' => 50 );
        $common = array( 'ts_token' => 'tok', 'ts_token_field' => 'TsToken', 'ts_messages' => array(), 'ts_errors' => array(), 'ts_view' => 'queries',
                         'ts_chrome' => 'standard', 'ts_admin' => array( 'may_create' => false, 'is_staff' => true, 'may_report' => false, 'may_rules' => false, 'import' => false ),
                         'spec' => array( 'filters' => $spec['filters'], 'columns' => $spec['columns'], 'page_sizes' => $spec['page_sizes'] ),
                         'fields' => $fields, 'sort_labels' => array( 'created' => 'Opened', 'last_post' => 'Last post' ), 'groups' => array( 12 => 'Team <u>' ),
                         'visibilities' => array( 'private' => 'Only me', 'group' => 'A group of mine', 'staff' => 'All staff' ), 'may_levels' => array(), 'is_staff' => true, 'shared_note' => 'Team <u>',
                         'field_errors' => array( 'name' => 'Enter a name of 1 to 100 characters.', 'fields.seats' => 'This value is not allowed.' ) );
        $list = array( array( 'id' => 3, 'name' => '<img src=y>', 'owner' => '<s>Owner</s>', 'own' => false, 'visibility' => 'group', 'group' => '',
                              'group_missing' => true, 'in_menu' => true, 'url' => 'ticketsystem/list/(query)/3', 'may_edit' => true ) );
        foreach ( array( 'standard', 'admin4' ) as $design )
        {
            foreach ( array( true, false ) as $edit )
            {
                $tpl = eZTemplate::factory();
                foreach ( $common + array( 'edit' => $edit, 'values' => $edit ? $values : array(), 'queries' => $edit ? array() : $list ) as $k => $v )
                    $tpl->setVariable( $k, $v );
                $html = $tpl->fetch( 'extension/ticketsystem/design/' . $design . '/templates/ticketsystem/queries.tpl' );
                $where = $design . ( $edit ? ' form' : ' list' );
                $this->assertStringNotContainsString( '<img src', $html, $where );
                $this->assertStringNotContainsString( '<script>', $html, $where );
                $this->assertStringNotContainsString( '<s>', $html, $where );
                $this->assertStringNotContainsString( 'Undefined', $html, $where );
                $this->assertStringContainsString( 'name="TsToken" value="tok"', $html, $where );
                if ( $edit )
                {
                    $this->assertStringContainsString( 'value="&lt;img src=x&gt;"', $html, $where );
                    foreach ( array( 'name="QueryName"', 'name="QueryVisibility"', 'name="QueryGroup"', 'name="QueryInMenu"', 'name="QueryFilter[priority]"',
                                      'name="QueryFilter[opened_from]" value="today-7"', 'name="QueryField[contract]"', 'name="QueryField[seats][from]" value="2"',
                                      'name="QueryField[seats][to]"', 'name="QueryField[vip]"', 'name="QueryField[note]" value="x"', 'name="QueryColumns[]" value="cf_contract" checked="checked"',
                                      'name="QuerySort"', 'name="QueryOrder"', 'name="QueryLimit"', 'name="QuerySave"', 'Contract &lt;b&gt;', 'Gold &lt;i&gt;', 'Team &lt;u&gt;',
                                      'This value is not allowed.', 'id="ts-q-shared-note"', 'shared with Team &lt;u&gt;' ) as $needle )
                        $this->assertStringContainsString( $needle, $html, "$where: $needle" );
                    $this->assertMatchesRegularExpression( '/<option value="gold" selected="selected">/', $html, $where );
                    $this->assertMatchesRegularExpression( '/<option value="0" selected="selected">/', $html, $where );
                    $this->assertMatchesRegularExpression( '/<option value="staff" selected="selected">/', $html, $where );
                    $this->assertMatchesRegularExpression( '/<option value="50" selected="selected">/', $html, $where );
                }
                else
                {
                    $this->assertStringContainsString( '&lt;img src=y&gt;', $html, $where );
                    $this->assertStringContainsString( 'A group that no longer exists', $html, $where );
                    $this->assertStringContainsString( 'name="QueryDelete"', $html, $where );
                    $this->assertStringContainsString( 'ticketsystem/list/(query)/3', $html, $where );
                }
            }
        }
    }

    public function testNameIsWashedOnThePage()
    {
        $staff = $this->staffUser( 'wash' );
        $id = $this->saved( $staff, array( 'name' => '<img src=x onerror=alert(1)>' ) );
        $this->actAs( $staff );
        $html = $this->content( $this->runView()[1] );
        $this->assertStringContainsString( '&lt;img src=x onerror=alert(1)&gt;', $html );
        $this->assertStringNotContainsString( '<img src=x', $html );
        $html = $this->content( $this->runView( array( 'edit' => (string)$id ) )[1] );
        $this->assertStringNotContainsString( '<img src=x', $html );
    }
}
