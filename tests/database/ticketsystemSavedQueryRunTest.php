<?php
/**
 * Running a saved view: its filter, sort and page size, always within the scope and the identity of the reader.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemSavedQueryRunTest extends ticketsystemDatabaseTestCase
{
    private function query( eZUser $user ): ticketsystemQuery
    {
        return new ticketsystemQuery( new ticketsystemAccess( $user ) );
    }

    /** Opens a ticket and sets the columns a view filters and sorts by. */
    private function ticketWith( eZUser $as, array $set ): ticketsystemTicket
    {
        $this->actAs( $as );
        $t = $this->openTicket( $as );
        foreach ( $set as $k => $v )
            $t->setAttribute( $k, $v );
        $t->store();
        return $t;
    }

    private function ids( array $tickets ): array
    {
        return array_map( function ( $t ) { return (int)$t->attribute( 'id' ); }, $tickets );
    }

    public function testViewShowsItsFilterSortAndPageSize()
    {
        $user = $this->staffUser( 'run' );
        $hit = array( 'category' => 'billing', 'priority' => 'urgent', 'last_post_staff' => 0 );
        $a = $this->ticketWith( $user, $hit + array( 'last_post' => 3000 ) );
        $b = $this->ticketWith( $user, $hit + array( 'last_post' => 1000 ) );
        $c = $this->ticketWith( $user, $hit + array( 'last_post' => 2000 ) );
        $this->ticketWith( $user, array( 'category' => 'general', 'priority' => 'urgent', 'last_post' => 500 ) );
        $this->ticketWith( $user, array( 'category' => 'billing', 'priority' => 'low', 'last_post' => 600 ) );

        $q = $this->query( $user );
        $view = array( 'filter' => array( 'category' => 'billing', 'priority' => 'urgent', 'reply' => 'staff' ),
                       'sort' => 'last_post', 'order' => 'asc', 'limit' => 25 );
        $r = $q->run( $view, 0, 2 );
        $this->assertSame( 3, $r['total'] );
        $this->assertSame( array( (int)$b->attribute( 'id' ), (int)$c->attribute( 'id' ) ), $this->ids( $r['tickets'] ) );
        $this->assertSame( array(), $r['in_notes'] );
        $this->assertFalse( $r['incomplete'] );
        $this->assertSame( 'last_post', $r['definition']['sort'] );

        $next = $q->run( $view, 2, 2 );
        $this->assertSame( array( (int)$a->attribute( 'id' ) ), $this->ids( $next['tickets'] ) );

        // a sort given for this request wins over the view's
        $desc = $q->run( $view, 0, 1, 'last_post', 'desc' );
        $this->assertSame( array( (int)$a->attribute( 'id' ) ), $this->ids( $desc['tickets'] ) );
        $bad = $q->run( $view, 0, 1, 'body; DROP', 'sideways' );
        $this->assertSame( array( (int)$b->attribute( 'id' ) ), $this->ids( $bad['tickets'] ) );
    }

    public function testSharedViewRunsWithTheViewersScope()
    {
        $one = $this->customer( 'one' );
        $two = $this->customer( 'two' );
        $staff = $this->staffUser( 'all' );
        $mine = $this->ticketWith( $one, array( 'priority' => 'high' ) );
        $other = $this->ticketWith( $two, array( 'priority' => 'high' ) );
        $this->actAs( $this->admin() );

        $view = array( 'filter' => array( 'priority' => 'high' ) );
        $all = $this->query( $staff )->run( $view, 0, 25 );
        $this->assertContains( (int)$mine->attribute( 'id' ), $this->ids( $all['tickets'] ) );
        $this->assertContains( (int)$other->attribute( 'id' ), $this->ids( $all['tickets'] ) );

        $own = $this->query( $one )->run( $view, 0, 25 );
        $this->assertSame( 1, $own['total'] );
        $this->assertSame( array( (int)$mine->attribute( 'id' ) ), $this->ids( $own['tickets'] ) );
        $this->assertNotNull( $this->query( $one )->where( $view, time() ) );
    }

    public function testStaffMemberWithAccountScopeStaysInTheirAccount()
    {
        // a customer role (read scope Account) plus the manage right makes a staff member with a narrower scope
        $narrow = $this->customer( 'narrow' );
        $id = (int)$narrow->attribute( 'contentobject_id' );
        $role = eZRole::create( 'Ticket Manage Only ' . bin2hex( random_bytes( 3 ) ) );
        $role->store();
        $role->appendPolicy( 'ticketsystem', 'manage', array() );
        $role->assignToUser( $id );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( $id );
        $narrow = eZUser::fetch( $id );
        $this->assertTrue( ( new ticketsystemAccess( $narrow ) )->isStaff() );

        $other = $this->customer( 'foreign' );
        $mine = $this->ticketWith( $narrow, array( 'last_post_staff' => 0 ) );
        $foreign = $this->ticketWith( $other, array( 'last_post_staff' => 0 ) );
        $this->actAs( $this->admin() );

        $view = array( 'filter' => array( 'reply' => 'staff' ) );
        $r = $this->query( $narrow )->run( $view, 0, 25 );
        $this->assertContains( (int)$mine->attribute( 'id' ), $this->ids( $r['tickets'] ) );
        $this->assertNotContains( (int)$foreign->attribute( 'id' ), $this->ids( $r['tickets'] ) );
        $this->assertSame( count( $r['tickets'] ), $r['total'] );
    }

    public function testAssignedToMeIsTheViewer()
    {
        $a = $this->staffUser( 'a' );
        $b = $this->staffUser( 'b' );
        $idA = (int)$a->attribute( 'contentobject_id' );
        $idB = (int)$b->attribute( 'contentobject_id' );
        $forA = $this->ticketWith( $a, array( 'assignee_id' => $idA ) );
        $forB = $this->ticketWith( $b, array( 'assignee_id' => $idB ) );

        $view = array( 'filter' => array( 'assignee' => 'me' ) );
        $this->assertSame( array( (int)$forA->attribute( 'id' ) ), $this->ids( $this->query( $a )->run( $view, 0, 25 )['tickets'] ) );
        $this->assertSame( array( (int)$forB->attribute( 'id' ) ), $this->ids( $this->query( $b )->run( $view, 0, 25 )['tickets'] ) );
    }

    public function testReaderWithoutReadRightGetsNothing()
    {
        $nobody = $this->customer( 'none' );
        $role = eZRole::fetchByName( ticketsystemInstaller::CUSTOMER_ROLE );
        $id = (int)$nobody->attribute( 'contentobject_id' );
        $role->removeUserAssignment( $id );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( $id );

        $q = $this->query( eZUser::fetch( $id ) );
        $this->assertNull( $q->where( array(), time() ) );
        $r = $q->run( array(), 0, 25 );
        $this->assertSame( 0, $r['total'] );
        $this->assertSame( array(), $r['tickets'] );
        $this->assertSame( array(), $q->statusCounts( array(), time() ) );
    }

    public function testStatusCountsFollowTheView()
    {
        $user = $this->staffUser( 'cnt' );
        $view = array( 'filter' => array( 'priority' => 'urgent' ) );
        $before = array_sum( $this->query( $user )->statusCounts( $view, time() ) );
        $this->ticketWith( $user, array( 'priority' => 'urgent' ) );
        $this->ticketWith( $user, array( 'priority' => 'low' ) );
        $this->assertSame( $before + 1, array_sum( $this->query( $user )->statusCounts( $view, time() ) ) );
    }
}
