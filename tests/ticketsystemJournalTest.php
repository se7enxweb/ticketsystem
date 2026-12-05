<?php
/**
 * The ticket events of the event journal (classes/ticketsystemjournal.php): five kinds bound to the ticket's object with
 * ids and identifiers only, the history entries that become them, and nothing noted without the kernel. Without the
 * kernel; on a kernel with event kinds of packages the declarations are also checked by the kernel's own rules.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

use PHPUnit\Framework\TestCase;

class ticketsystemJournalTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname( __DIR__ ) . '/classes/ticketsystemjournal.php';
    }

    public function testTheKinds()
    {
        $kinds = ticketsystemJournal::kinds();
        $this->assertSame( array( 'ticket.created', 'ticket.replied', 'ticket.status', 'ticket.assigned', 'ticket.rated' ), array_keys( $kinds ) );
        foreach ( $kinds as $kind => $definition )
        {
            $this->assertTrue( $definition['object'], $kind . ': who may read the ticket hears it' );
            $this->assertNull( $definition['policy'], $kind );
            $this->assertSame( array( 'ticketId', 'number', 'status' ), array_slice( array_keys( $definition['fields'] ), 0, 3 ), $kind );
            foreach ( $definition['fields'] as $name => $type )
            {
                $this->assertContains( $type, array( 'int', 'string', 'bool', 'int[]', 'string[]' ), "$kind $name" );
                $this->assertNotRegExpCompat( '/subject|body|text|name|mail|address/i', $name, "$kind $name: no person data or free text" );
            }
            if ( class_exists( 'expGraphQLEventKinds' ) )
                $this->assertSame( '', (string)expGraphQLEventKinds::problem( $kind, $definition ), $kind );
        }
    }

    protected function assertNotRegExpCompat( $pattern, $value, $message )
    {
        $this->assertSame( 0, preg_match( $pattern, $value ), $message );
    }

    public function testTheHistoryEntriesThatAreEvents()
    {
        $this->assertSame( array( 'ticket.created', array( 'source' => 'mail' ) ), ticketsystemJournal::fromHistory( 'open', '', 'mail' ) );
        $this->assertSame( array( 'ticket.status', array( 'oldStatus' => 'new' ) ), ticketsystemJournal::fromHistory( 'status', 'new', 'open' ) );
        $this->assertSame( array( 'ticket.assigned', array( 'assigneeId' => 14, 'previousAssigneeId' => 0 ) ), ticketsystemJournal::fromHistory( 'claim', '0', '14' ) );
        $this->assertSame( array( 'ticket.assigned', array( 'assigneeId' => 0, 'previousAssigneeId' => 14 ) ), ticketsystemJournal::fromHistory( 'unassign', '14', '0' ) );
        $this->assertSame( array( 'ticket.rated', array( 'score' => 5 ) ), ticketsystemJournal::fromHistory( 'rate', '', '5:web' ) );
        foreach ( array( 'note', 'watch', 'cc', 'priority', 'merge', 'mailin', 'csat_ask', 'time' ) as $kind )
            $this->assertNull( ticketsystemJournal::fromHistory( $kind, 'a', 'b' ), $kind . ' stays in the history only' );
    }

    public function testNothingIsNotedWithoutTheKernel()
    {
        if ( class_exists( 'expGraphQLEventListener' ) )
            $this->markTestSkipped( 'runs only without the kernel' );
        $ticket = new class {
            public function attribute( $name ) { return array( 'id' => 1, 'number' => 'T-2026-0001', 'status' => 'new', 'contentobject_id' => 9 )[$name] ?? ''; }
        };
        $this->assertFalse( ticketsystemJournal::note( $ticket, ticketsystemJournal::REPLIED, array( 'staff' => false, 'postCount' => 2 ) ) );
        $this->assertSame( array( 'ticketId' => 1, 'number' => 'T-2026-0001', 'status' => 'new' ), ticketsystemJournal::base( $ticket ) );
    }
}
