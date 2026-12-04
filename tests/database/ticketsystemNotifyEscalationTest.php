<?php
/**
 * SLA alerts follow each staff member's notification preference: warnings can be limited to breaches, breaches and
 * manual escalations always arrive, and alert addresses are not users.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemNotifyEscalationTest extends ticketsystemDatabaseTestCase
{
    private const START = 1800000000;

    private function uid( eZUser $u ): int
    {
        return (int)$u->attribute( 'contentobject_id' );
    }

    /** A staff member who chose $sla, leading the queue of a ticket whose first response is due 1000 s after its start. */
    private function setup_( string $sla, array $steps ): array
    {
        $staff = $this->staffUser( 'e' );
        $r = ( new ticketsystemNotify() )->save( $staff, array( 'sla' => $sla ), true );
        $this->assertTrue( $r['ok'], json_encode( $r ) );
        $this->setIni( 'SLASettings', 'Enabled', 'enabled' );
        $this->setIni( 'SLASettings', 'Clock', 'calendar' );
        $this->setIni( 'SLASettings', 'EscalationSteps', $steps );
        $this->setIni( 'SLASettings', 'QueueLeads', array( 'general' => (string)$this->uid( $staff ) ) );
        $t = $this->openTicket( $this->customer() );
        $t->setAttribute( 'created', self::START );
        $t->setAttribute( 'response_due', self::START + 1000 );
        $t->setAttribute( 'resolve_due', 0 );
        $t->setAttribute( 'responded', 0 );
        $t->setAttribute( 'assignee_id', 0 );
        $t->store();
        ticketsystemMailer::$capture = array();
        return array( $staff, ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) ) );
    }

    private function mailsTo( string $address ): int
    {
        $n = 0;
        foreach ( (array)ticketsystemMailer::$capture as $mail )
            if ( $mail['to'] === strtolower( $address ) )
                $n++;
        return $n;
    }

    public function testWarningSkippedForBreachesOnly()
    {
        list( $staff, $t ) = $this->setup_( 'breaches', array( '80:leads' ) );
        $r = ( new ticketsystemEscalation() )->runTicket( $t, self::START + 850 );
        $this->assertCount( 1, $r['steps'], 'the warning step is done though nobody is mailed' );
        $this->assertSame( 0, $this->mailsTo( $staff->attribute( 'email' ) ) );
        $this->assertSame( 1, ticketsystemEscalationLog::countBy( array( 'ticket_id' => (int)$t->attribute( 'id' ) ) ) );
    }

    public function testWarningSentWithAllAlerts()
    {
        list( $staff, $t ) = $this->setup_( 'all', array( '80:leads' ) );
        ( new ticketsystemEscalation() )->runTicket( $t, self::START + 850 );
        $this->assertSame( 1, $this->mailsTo( $staff->attribute( 'email' ) ) );
    }

    public function testBreachSentForBreachesOnly()
    {
        list( $staff, $t ) = $this->setup_( 'breaches', array( '80:leads', '100:leads' ) );
        ( new ticketsystemEscalation() )->runTicket( $t, self::START + 1100 );
        $this->assertSame( 1, $this->mailsTo( $staff->attribute( 'email' ) ), 'the warning is skipped, the breach arrives' );
    }

    public function testManualEscalationAlwaysSent()
    {
        list( $staff, $t ) = $this->setup_( 'breaches', array( '100:leads' ) );
        $r = ( new ticketsystemEscalation() )->manual( $t, $this->uid( $this->admin() ) );
        $this->assertTrue( $r['ok'], json_encode( $r ) );
        $this->assertSame( 1, $this->mailsTo( $staff->attribute( 'email' ) ) );
    }

    public function testAlertRecipientsAddressStillMailed()
    {
        list( $staff, $t ) = $this->setup_( 'breaches', array( '80:leads' ) );
        $this->setIni( 'SLASettings', 'AlertRecipients', array( 'alerts@example.invalid' ) );
        ( new ticketsystemEscalation() )->runTicket( $t, self::START + 850 );
        $this->assertSame( 0, $this->mailsTo( $staff->attribute( 'email' ) ) );
        $this->assertSame( 1, $this->mailsTo( 'alerts@example.invalid' ) );
    }
}
