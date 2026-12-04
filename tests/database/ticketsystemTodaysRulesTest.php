<?php
/**
 * With empty transition and field-rule tables every status path behaves as it did before the tables existed: same
 * result, message, final status and history.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemTodaysRulesTest extends ticketsystemDatabaseTestCase
{
    /** The queue of the tickets these tests open. */
    protected $queue = 'technical';

    protected function setUp(): void
    {
        parent::setUp();
        $db = eZDB::instance();
        $db->query( 'DELETE FROM ticketsystem_transition' );
        $db->query( 'DELETE FROM ticketsystem_field_rule' );
        ticketsystemRules::reset();
        $this->prepareRules();
    }

    /** Rows a subclass stores before every test; none here. */
    protected function prepareRules(): void
    {
    }

    protected function service( eZUser $user ): ticketsystemService
    {
        $this->actAs( $user );
        return new ticketsystemService( new ticketsystemAccess( eZUser::fetch( (int)$user->attribute( 'contentobject_id' ) ) ) );
    }

    protected function ticket( eZUser $opener, string $status = 'open' ): ticketsystemTicket
    {
        $t = $this->openTicket( $opener, array( 'category' => $this->queue ) );
        if ( $status !== (string)$t->attribute( 'status' ) )
        {
            $t->setAttribute( 'status', $status );
            $t->store();
        }
        return ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) );
    }

    private function statusOf( ticketsystemTicket $t ): string
    {
        return (string)ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) )->attribute( 'status' );
    }

    /** @return ticketsystemEvent|null the newest history event of the ticket, whatever its kind */
    private function lastEvent( ticketsystemTicket $t )
    {
        $rows = ticketsystemEvent::fetchBy( array( 'ticket_id' => (int)$t->attribute( 'id' ) ), array( 'id' => 'desc' ), 0, 1 );
        return $rows ? $rows[0] : null;
    }

    private function assertLastStatusEvent( ticketsystemTicket $t, string $old, string $new ): void
    {
        $rows = ticketsystemEvent::fetchBy( array( 'ticket_id' => (int)$t->attribute( 'id' ), 'kind' => 'status' ), array( 'id' => 'desc' ), 0, 1 );
        $this->assertNotEmpty( $rows );
        $e = $rows[0];
        $this->assertSame( 'status', (string)$e->attribute( 'kind' ) );
        $this->assertSame( $old, (string)$e->attribute( 'old_value' ) );
        $this->assertSame( $new, (string)$e->attribute( 'new_value' ) );
    }

    private function canned( string $status ): int
    {
        $c = ticketsystemCannedReply::make( array( 'title' => 'Macro', 'body' => 'Hello', 'category' => '', 'owner_id' => 0,
            'set_status' => $status, 'created_by' => self::ADMIN_ID, 'created' => time() ) );
        $c->store();
        return (int)$c->attribute( 'id' );
    }

    public function testStaffSetEveryStaffChoice()
    {
        $set = ticketsystemSettings::instance()->statusSet();
        $staff = $this->staffUser( 'set' );
        $customer = $this->customer( 'set' );
        foreach ( $set->staffChoices as $choice )
        {
            $t = $this->ticket( $customer, 'on_hold' );
            $before = $this->lastEvent( $t );
            $r = $this->service( $staff )->changeStatus( $t, 'set', $choice );
            $this->assertTrue( $r['ok'], $choice );
            $this->assertSame( array(), $r['errors'] );
            $this->assertSame( $choice, $this->statusOf( $t ) );
            if ( $choice === 'on_hold' )
            {
                $this->assertSame( 'Nothing changed.', $r['message'] );
                $this->assertEquals( $before ? $before->attribute( 'id' ) : null, $this->lastEvent( $t ) ? $this->lastEvent( $t )->attribute( 'id' ) : null );
                continue;
            }
            $this->assertSame( sprintf( 'The ticket is now: %s.', $set->label( $choice ) ), $r['message'] );
            $this->assertLastStatusEvent( $t, 'on_hold', $choice );
        }
    }

    public function testStaffCannotSetAStatusOutsideTheSet()
    {
        $t = $this->ticket( $this->customer( 'bogus' ) );
        $events = ticketsystemEvent::countBy( array( 'ticket_id' => (int)$t->attribute( 'id' ) ) );
        $r = $this->service( $this->staffUser( 'bogus' ) )->changeStatus( $t, 'set', 'no_such_status' );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'This change is not possible now.', $r['message'] );
        $this->assertSame( array( 'This change is not possible now.' ), $r['errors'] );
        $this->assertSame( 'open', $this->statusOf( $t ) );
        $this->assertSame( $events, ticketsystemEvent::countBy( array( 'ticket_id' => (int)$t->attribute( 'id' ) ) ) );
    }

    public function testResolveAndReopenAsCustomer()
    {
        $customer = $this->customer( 'rr' );
        $t = $this->ticket( $customer );
        $s = $this->service( $customer );
        $r = $s->changeStatus( $t, 'resolve' );
        $this->assertTrue( $r['ok'] );
        $this->assertSame( 'The ticket is now: Resolved.', $r['message'] );
        $this->assertSame( 'resolved', $this->statusOf( $t ) );
        $this->assertLastStatusEvent( $t, 'open', 'resolved' );

        $r = $s->changeStatus( $t, 'reopen' );
        $this->assertTrue( $r['ok'] );
        $this->assertSame( 'The ticket is now: Waiting on staff.', $r['message'] );
        $this->assertSame( 'waiting_staff', $this->statusOf( $t ) );
        $this->assertLastStatusEvent( $t, 'resolved', 'waiting_staff' );
    }

    public function testCustomerCannotResolveWhatIsDoneOrReopenWhatIsOpen()
    {
        $customer = $this->customer( 'no' );
        $s = $this->service( $customer );
        $t = $this->ticket( $customer, 'resolved' );
        $r = $s->changeStatus( $t, 'resolve' );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'This change is not possible now.', $r['message'] );
        $r = $s->changeStatus( $this->ticket( $customer ), 'reopen' );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'This change is not possible now.', $r['message'] );
        $closed = $this->ticket( $customer, 'closed' );
        $this->assertFalse( $s->changeStatus( $closed, 'reopen' )['ok'] );
        $this->assertSame( 'closed', $this->statusOf( $closed ) );
    }

    public function testReplyWithoutChoice()
    {
        $t = $this->ticket( $this->customer( 'rw' ) );
        $r = $this->service( $this->staffUser( 'rw' ) )->reply( $t, 'Looking into it.' );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 'Your reply was added. A copy is on its way to your e-mail.', $r['message'] );
        $this->assertSame( array(), $r['errors'] );
        $this->assertSame( 'waiting_customer', $this->statusOf( $t ) );
        $this->assertLastStatusEvent( $t, 'open', 'waiting_customer' );
    }

    public function testReplyWithAChosenStatus()
    {
        $t = $this->ticket( $this->customer( 'rc' ) );
        $r = $this->service( $this->staffUser( 'rc' ) )->reply( $t, 'Parked.', 'on_hold' );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 'on_hold', $this->statusOf( $t ) );
        $this->assertLastStatusEvent( $t, 'open', 'on_hold' );
    }

    public function testReplyWithChoiceOutsideStaffChoicesFallsBackSilently()
    {
        $this->setIni( 'StatusSet_7x', 'StaffChoices', array( 'open', 'waiting_customer', 'resolved' ) );
        $t = $this->ticket( $this->customer( 'fb' ) );
        $r = $this->service( $this->staffUser( 'fb' ) )->reply( $t, 'Parked.', 'on_hold' );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 'Your reply was added. A copy is on its way to your e-mail.', $r['message'] );
        $this->assertSame( array(), $r['errors'] );
        $this->assertSame( 'waiting_customer', $this->statusOf( $t ) );
        $this->assertLastStatusEvent( $t, 'open', 'waiting_customer' );
    }

    public function testCannedSetStatus()
    {
        $id = $this->canned( 'on_hold' );
        $t = $this->ticket( $this->customer( 'cs' ) );
        $r = $this->service( $this->staffUser( 'cs' ) )->reply( $t, 'Hello', '', array(), $id );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 'on_hold', $this->statusOf( $t ) );
        $this->assertLastStatusEvent( $t, 'open', 'on_hold' );
    }

    public function testStatusChoicesEqualStaffChoices()
    {
        $set = ticketsystemSettings::instance()->statusSet();
        $t = $this->ticket( $this->customer( 'sc' ) );
        $choices = $this->service( $this->staffUser( 'sc' ) )->statusChoices( $t );
        $sets = array_filter( $choices, function ( $c ) { return $c['action'] === 'set'; } );
        $this->assertSame( $set->staffChoices, array_column( array_values( $sets ), 'id' ) );
        foreach ( $sets as $c )
            $this->assertSame( $set->label( $c['id'] ), $c['label'] );
    }

    public function testCustomerGetsNoSetChoice()
    {
        $customer = $this->customer( 'ns' );
        $t = $this->ticket( $customer );
        $s = $this->service( $customer );
        $choices = $s->statusChoices( $t );
        $this->assertNotContains( 'set', array_column( $choices, 'action' ) );
        $this->assertSame( array( array( 'id' => 'resolved', 'label' => 'Resolved', 'action' => 'resolve' ) ), $choices );
        $this->assertFalse( $s->mayChangeStatus( $t, 'set', 'on_hold' ) );
        $r = $s->changeStatus( $t, 'set', 'on_hold' );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'open', $this->statusOf( $t ) );
    }

    public function testMayChangeStatusAgreesWithChangeStatusWithoutATable()
    {
        $staff = $this->service( $this->staffUser( 'ag' ) );
        $t = $this->ticket( $this->customer( 'ag' ) );
        $this->assertTrue( $staff->mayChangeStatus( $t, 'set', 'on_hold' ) );
        $this->assertFalse( $staff->mayChangeStatus( $t, 'set', 'no_such_status' ) );
        // The current status is a no-op that counts as possible; the choices list it as well.
        $this->assertTrue( $staff->mayChangeStatus( $t, 'set', 'open' ) );
        $this->assertContains( 'open', array_column( $staff->statusChoices( $t ), 'id' ) );
    }
}
