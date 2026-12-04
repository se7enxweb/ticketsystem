<?php
/**
 * Status changes follow the transition table of the ticket's queue; nothing else changes without a table.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

/** A service whose rules cannot be read. */
class ticketsystemUnreadableRulesService extends ticketsystemService
{
    protected function rules(): ticketsystemRules
    {
        return new class( $this->access ) extends ticketsystemRules
        {
            protected function query( $sql )
            {
                return null;
            }
        };
    }
}

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemTransitionServiceTest extends ticketsystemDatabaseTestCase
{
    /** @var eZRole */
    private $first;
    /** @var eZRole */
    private $lead;

    protected function setUp(): void
    {
        parent::setUp();
        ticketsystemRules::reset();
        $db = eZDB::instance();
        $db->query( 'DELETE FROM ticketsystem_transition' );
        $this->first = $this->role( 'First-level' );
        $this->lead = $this->role( 'Lead' );
    }

    protected function tearDown(): void
    {
        eZDB::instance()->query( 'DELETE FROM ticketsystem_transition' );
        ticketsystemRules::reset();
        parent::tearDown();
    }

    private function role( string $name ): eZRole
    {
        $role = new eZRole( array( 'name' => 'ts-' . $name . '-' . bin2hex( random_bytes( 3 ) ) ) );
        $role->store();
        return $role;
    }

    private function give( eZRole $role, eZUser $user ): void
    {
        $role->assignToUser( (int)$user->attribute( 'contentobject_id' ) );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( (int)$user->attribute( 'contentobject_id' ) );
    }

    private function rule( eZRole $role, string $queue, string $from, string $to ): void
    {
        ticketsystemTransitionRule::make( array( 'role_id' => (int)$role->attribute( 'id' ), 'queue' => $queue,
            'from_status' => $from, 'to_status' => $to, 'modified' => time(), 'modified_by' => self::ADMIN_ID ) )->store();
        ticketsystemRules::reset();
    }

    private function service( eZUser $user ): ticketsystemService
    {
        $this->actAs( $user );
        return new ticketsystemService( new ticketsystemAccess( eZUser::fetch( (int)$user->attribute( 'contentobject_id' ) ) ) );
    }

    /** A staff member holding the first-level role. */
    private function agent(): eZUser
    {
        $user = $this->staffUser( 'agent' );
        $this->give( $this->first, $user );
        return $user;
    }

    private function ticketIn( string $queue, string $status = 'open' ): ticketsystemTicket
    {
        $t = $this->openTicket( $this->customer( 'opener' ), array( 'category' => $queue ) );
        return $this->force( $t, $status );
    }

    private function force( ticketsystemTicket $t, string $status ): ticketsystemTicket
    {
        $t->setAttribute( 'status', $status );
        $t->store();
        return ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) );
    }

    private function statusEvents( ticketsystemTicket $t ): int
    {
        return count( ticketsystemEvent::fetchBy( array( 'ticket_id' => (int)$t->attribute( 'id' ), 'kind' => 'status' ) ) );
    }

    private function statusOf( ticketsystemTicket $t ): string
    {
        return (string)ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) )->attribute( 'status' );
    }

    public function testFreshInstallationKeepsTodaysStatusRules()
    {
        $t = $this->ticketIn( 'technical' );
        $staff = $this->service( $this->staffUser() );
        $r = $staff->changeStatus( $t, 'set', 'on_hold' );
        $this->assertTrue( $r['ok'] );
        $this->assertSame( 'The ticket is now: On hold.', $r['message'] );
        $this->assertSame( 'on_hold', $this->statusOf( $t ) );
        $this->assertSame( 1, $this->statusEvents( $t ) );

        $customer = $this->customer( 'rc' );
        $own = $this->openTicket( $customer, array( 'category' => 'technical' ) );
        $c = $this->service( $customer );
        $r = $c->changeStatus( $own, 'resolve' );
        $this->assertTrue( $r['ok'] );
        $this->assertSame( 'resolved', $this->statusOf( $own ) );
        $r = $c->changeStatus( ticketsystemTicket::fetch( (int)$own->attribute( 'id' ) ), 'reopen' );
        $this->assertTrue( $r['ok'] );
        $this->assertSame( 'waiting_staff', $this->statusOf( $own ) );
        $r = $c->changeStatus( ticketsystemTicket::fetch( (int)$own->attribute( 'id' ) ), 'set', 'closed' );
        $this->assertSame( array( 'ok' => false, 'message' => 'This change is not possible now.', 'errors' => array( 'This change is not possible now.' ) ), $r );
    }

    public function testRoleAllowsTheChange()
    {
        $this->rule( $this->first, 'technical', 'open', 'waiting_customer' );
        $t = $this->ticketIn( 'technical' );
        $r = $this->service( $this->agent() )->changeStatus( $t, 'set', 'waiting_customer' );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 'waiting_customer', $this->statusOf( $t ) );
        $this->assertSame( 1, $this->statusEvents( $t ) );
    }

    public function testRoleDoesNotAllowTheChange()
    {
        $this->rule( $this->first, 'technical', 'open', 'waiting_customer' );
        $t = $this->ticketIn( 'technical' );
        $r = $this->service( $this->agent() )->changeStatus( $t, 'set', 'closed' );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'You cannot change the status from Open to Closed.', $r['message'] );
        $this->assertArrayHasKey( 'status', $r['errors'] );
        $this->assertSame( 'open', $this->statusOf( $t ) );
        $this->assertSame( 0, $this->statusEvents( $t ) );
    }

    public function testCustomerMayNotReopen()
    {
        $this->rule( $this->first, 'billing', 'open', 'waiting_customer' );
        $customer = $this->customer( 'reop' );
        $t = $this->force( $this->openTicket( $customer, array( 'category' => 'billing' ) ), 'resolved' );
        $s = $this->service( $customer );
        $this->assertFalse( $s->mayChangeStatus( $t, 'reopen' ) );
        $this->assertSame( array(), $s->statusChoices( $t ) );
        $r = $s->changeStatus( $t, 'reopen' );
        $this->assertFalse( $r['ok'] );
        $this->assertArrayHasKey( 'status', $r['errors'] );
        $this->assertSame( 'resolved', $this->statusOf( $t ) );
        $this->assertSame( 0, $this->statusEvents( $t ) );
    }

    public function testCustomerRoleWithARowMayReopen()
    {
        $customerRole = eZRole::fetchByName( ticketsystemInstaller::CUSTOMER_ROLE );
        $this->rule( $customerRole, 'billing', 'resolved', 'waiting_staff' );
        $customer = $this->customer( 'reop2' );
        $t = $this->force( $this->openTicket( $customer, array( 'category' => 'billing' ) ), 'resolved' );
        $s = $this->service( $customer );
        $this->assertTrue( $s->mayChangeStatus( $t, 'reopen' ) );
        $this->assertSame( array( array( 'id' => 'waiting_staff', 'label' => 'Waiting on staff', 'action' => 'reopen' ) ), $s->statusChoices( $t ) );
        $this->assertTrue( $s->changeStatus( $t, 'reopen' )['ok'] );
        $this->assertSame( 'waiting_staff', $this->statusOf( $t ) );
    }

    /** A table only narrows: reopening still needs a solved ticket, solving one that is not done yet. */
    public function testTableKeepsTheConditionsOfResolveAndReopen()
    {
        $customerRole = eZRole::fetchByName( ticketsystemInstaller::CUSTOMER_ROLE );
        $this->rule( $customerRole, 'billing', '*', 'waiting_staff' );
        $this->rule( $customerRole, 'billing', '*', 'resolved' );
        $customer = $this->customer( 'cond' );
        $s = $this->service( $customer );
        foreach ( array( array( 'open', 'reopen' ), array( 'closed', 'reopen' ), array( 'resolved', 'resolve' ), array( 'closed', 'resolve' ) ) as $case )
        {
            list( $status, $action ) = $case;
            $t = $this->force( $this->openTicket( $customer, array( 'category' => 'billing' ) ), $status );
            $this->assertFalse( $s->mayChangeStatus( $t, $action ), "$action on $status" );
            $r = $s->changeStatus( $t, $action );
            $this->assertSame( array( 'ok' => false, 'message' => 'This change is not possible now.', 'errors' => array( 'This change is not possible now.' ) ), $r, "$action on $status" );
            $this->assertSame( $status, $this->statusOf( $t ) );
            $this->assertSame( 0, $this->statusEvents( $t ) );
        }
    }

    public function testBoardStyleCallIsRefusedWithAReason()
    {
        $this->rule( $this->first, 'technical', 'open', 'waiting_customer' );
        $t = $this->ticketIn( 'technical' );
        $r = $this->service( $this->agent() )->changeStatus( $t, 'set', 'resolved' );
        $this->assertFalse( $r['ok'] );
        $this->assertNotSame( '', $r['errors']['status'] );
        $this->assertSame( 'open', $this->statusOf( $t ) );
    }

    public function testForgedStatusRefused()
    {
        $this->rule( $this->first, 'technical', 'open', 'waiting_customer' );
        $t = $this->ticketIn( 'technical' );
        $s = $this->service( $this->agent() );
        $r = $s->changeStatus( $t, 'set', 'on_hold' );
        $this->assertFalse( $r['ok'] );
        $this->assertArrayHasKey( 'status', $r['errors'] );
        $this->assertFalse( $s->changeStatus( $t, 'set', 'no_such_status' )['ok'] );
        $this->assertSame( 'open', $this->statusOf( $t ) );
        $this->assertSame( 0, $this->statusEvents( $t ) );
    }

    public function testTicketWithoutQueueUsesStarRows()
    {
        $this->rule( $this->first, '*', '*', 'on_hold' );
        $t = $this->ticketIn( 'technical' );
        $t->setAttribute( 'category', '' );
        $t->store();
        $t = ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) );
        $s = $this->service( $this->agent() );
        $this->assertFalse( $s->changeStatus( $t, 'set', 'closed' )['ok'] );
        $this->assertTrue( $s->changeStatus( $t, 'set', 'on_hold' )['ok'] );
        $this->assertSame( 'on_hold', $this->statusOf( $t ) );
    }

    public function testTableForAnotherQueueDoesNotGovern()
    {
        $this->rule( $this->first, 'billing', 'open', 'waiting_customer' );
        $t = $this->ticketIn( 'technical' );
        $this->assertTrue( $this->service( $this->agent() )->changeStatus( $t, 'set', 'closed' )['ok'] );
    }

    public function testStatusChoicesOfARole()
    {
        $this->rule( $this->first, 'technical', 'open', 'waiting_customer' );
        $this->rule( $this->first, 'technical', 'open', 'waiting_staff' );
        $t = $this->ticketIn( 'technical' );
        $choices = $this->service( $this->agent() )->statusChoices( $t );
        $this->assertSame( array( 'waiting_customer', 'waiting_staff' ), array_column( $choices, 'id' ) );
        $this->assertSame( array( 'Waiting on customer', 'Waiting on staff' ), array_column( $choices, 'label' ) );
        $this->assertSame( array( 'set', 'set' ), array_column( $choices, 'action' ) );
    }

    public function testUngovernedStatusChoicesAreTodays()
    {
        $t = $this->ticketIn( 'technical' );
        $choices = $this->service( $this->staffUser( 'pc' ) )->statusChoices( $t );
        $sets = array_filter( $choices, function ( $c ) { return $c['action'] === 'set'; } );
        $this->assertSame( ticketsystemSettings::instance()->statusSet()->staffChoices, array_column( $sets, 'id' ) );
        // staff who may reply also get today's solve choice
        $this->assertContains( 'resolve', array_column( $choices, 'action' ) );
    }

    public function testReadErrorRefusesChosenChange()
    {
        $t = $this->ticketIn( 'technical' );
        ticketsystemRules::reset();
        $this->actAs( $this->staffUser( 'rd' ) );
        $s = new ticketsystemUnreadableRulesService( new ticketsystemAccess( eZUser::currentUser() ) );
        $r = $s->changeStatus( $t, 'set', 'on_hold' );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( ticketsystemRules::READ_ERROR, $r['message'] );
        $this->assertSame( ticketsystemRules::READ_ERROR, $r['errors']['status'] );
        $this->assertSame( 'open', $this->statusOf( $t ) );
        $this->assertSame( 0, $this->statusEvents( $t ) );
    }

    public function testPersonWithTwoRolesGetsTheUnionOfBoth()
    {
        $this->rule( $this->first, 'technical', 'open', 'waiting_customer' );
        $this->rule( $this->lead, 'technical', 'open', 'on_hold' );
        $user = $this->agent();
        $this->give( $this->lead, $user );
        $t = $this->ticketIn( 'technical' );
        $s = $this->service( $user );
        $this->assertEqualsCanonicalizing( array( 'waiting_customer', 'on_hold' ), array_column( $s->statusChoices( $t ), 'id' ) );
        $this->assertTrue( $s->mayChangeStatus( $t, 'set', 'on_hold' ) );
        $this->assertFalse( $s->mayChangeStatus( $t, 'set', 'closed' ) );
        $this->assertTrue( $s->changeStatus( $t, 'set', 'on_hold' )['ok'] );
        $this->assertSame( 'on_hold', $this->statusOf( $t ) );
    }

    public function testReplyRefusalDoesNotEchoAnUnknownStatus()
    {
        $this->rule( $this->first, 'technical', 'open', 'waiting_customer' );
        $t = $this->ticketIn( 'technical' );
        $r = $this->service( $this->agent() )->reply( $t, 'Hi.', '<b>x</b>' );
        $this->assertFalse( $r['ok'] );
        $this->assertStringNotContainsString( '<b>', $r['message'] );
        $this->assertSame( $r['message'], $r['errors']['status'] );
        $this->assertSame( 'open', $this->statusOf( $t ) );
    }

    public function testNoOpChoiceIsPossibleWithAndWithoutATable()
    {
        $s = $this->service( $this->agent() );
        $t = $this->ticketIn( 'technical' );
        $this->assertTrue( $s->mayChangeStatus( $t, 'set', 'open' ) );
        $this->rule( $this->first, 'technical', 'open', 'waiting_customer' );
        $s = $this->service( $this->agent() );
        $this->assertTrue( $s->mayChangeStatus( $t, 'set', 'open' ) );
        $this->assertNotContains( 'open', array_column( $s->statusChoices( $t ), 'id' ) );
    }
}
