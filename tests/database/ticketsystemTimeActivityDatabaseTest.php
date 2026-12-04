<?php
/**
 * Activities of time entries against a throwaway database.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemTimeActivityDatabaseTest extends ticketsystemDatabaseTestCase
{
    public function testInstallerAddsTheActivityColumnOnce()
    {
        $db = eZDB::instance();
        // an installation of an older release: no activity column, no index on it
        $db->query( 'ALTER TABLE ticketsystem_time DROP INDEX ticketsystem_time_activity' );
        $db->query( 'ALTER TABLE ticketsystem_time DROP COLUMN activity' );
        $this->assertFalse( ticketsystemSchema::hasColumn( $db, 'ticketsystem_time', 'activity' ) );

        // the dry run lists the addition and changes nothing
        $dry = new ticketsystemInstaller( true );
        $dry->tables();
        $wouldAdd = preg_grep( '/^WOULD .*table ticketsystem_time: add column activity/', $dry->lines );
        $this->assertNotEmpty( $wouldAdd, implode( "\n", $dry->lines ) );
        $this->assertFalse( ticketsystemSchema::hasColumn( $db, 'ticketsystem_time', 'activity' ) );

        // the real run adds the column and its index
        $real = new ticketsystemInstaller( false );
        $real->tables();
        $this->assertTrue( $real->ok, implode( "\n", $real->lines ) );
        $done = preg_grep( '/^DONE .*table ticketsystem_time: add column activity/', $real->lines );
        $this->assertNotEmpty( $done, implode( "\n", $real->lines ) );
        $this->assertTrue( ticketsystemSchema::hasColumn( $db, 'ticketsystem_time', 'activity' ) );
        $index = $db->arrayQuery( "SHOW INDEX FROM ticketsystem_time WHERE Key_name = 'ticketsystem_time_activity'" );
        $this->assertNotEmpty( $index );

        // a second run adds nothing
        $again = new ticketsystemInstaller( false );
        $again->tables();
        $this->assertTrue( $again->ok, implode( "\n", $again->lines ) );
        $this->assertStringNotContainsString( 'add column', implode( "\n", $again->lines ) );
    }

    /** A time service with activities configured (open tickets first: the fixed settings carry no queues); $over replaces keys of [TimeSettings]. */
    private function timeService( array $over = array() ): ticketsystemTime
    {
        $time = array( 'Enabled' => 'enabled',
            'Activities' => array( 'development' => 'Development', 'support' => 'Support', 'meeting' => 'Meeting' ),
            'InactiveActivities' => array(), 'DefaultActivity' => 'support', 'QueueActivities' => array( 'technical' => 'development' ),
            'ActivityBillable' => array( 'meeting' => 'never' ), 'DefaultBillable' => 'uncovered', 'CoveredLevels' => array() );
        $settings = new ticketsystemSettings( array( 'TimeSettings' => $over + $time ) );
        ticketsystemSettings::setInstance( $settings );
        return new ticketsystemTime( $settings );
    }

    private function ticketIn( string $category ): ticketsystemTicket
    {
        $this->setIni( 'LimitSettings', 'MaxOpenPerHour', '1000' );
        return $this->openTicket( $this->admin(), array( 'category' => $category ) );
    }

    public function testPositionalCallTakesTheQueueDefault()
    {
        $t = $this->ticketIn( 'technical' );
        $time = $this->timeService();
        $e = $time->record( $t, 14, 30, null, 0, 0, 'call' );
        $this->assertSame( 'development', $e->attribute( 'activity' ) );
        $this->assertSame( 1, (int)$e->attribute( 'billable' ) );
    }

    public function testExplicitActivityIsStored()
    {
        $t = $this->ticketIn( 'billing' );
        $time = $this->timeService();
        $e = $time->record( $t, 14, 15, null, 0, 0, '', null, 'development' );
        $this->assertSame( 'development', $e->attribute( 'activity' ) );
        $this->assertSame( 'development', $time->entries( $t )[0]['activity'] );
        $this->assertSame( 'Development', $time->entries( $t )[0]['activity_name'] );
    }

    public function testSwitchedOffActivityIsRefused()
    {
        $t = $this->ticketIn( 'billing' );
        $time = $this->timeService( array( 'InactiveActivities' => array( 'meeting' ) ) );
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'This activity cannot be chosen.' );
        $time->record( $t, 14, 15, null, 0, 0, '', null, 'meeting' );
    }

    public function testRefusedActivityRecordsNothing()
    {
        $t = $this->ticketIn( 'billing' );
        $time = $this->timeService( array( 'InactiveActivities' => array( 'meeting' ) ) );
        $time->record( $t, 14, 20, null );
        try
        {
            $time->record( $t, 14, 15, null, 0, 0, '', null, 'meeting' );
            $this->fail( 'the switched-off activity was accepted' );
        }
        catch ( InvalidArgumentException $e )
        {
        }
        $this->assertSame( 1, ticketsystemTimeEntry::countBy( array( 'ticket_id' => (int)$t->attribute( 'id' ) ) ) );
        $this->assertSame( 20, (int)$t->attribute( 'time_minutes' ) );
    }

    public function testMeetingIsNotBillableByDefault()
    {
        $t = $this->ticketIn( 'billing' );
        $time = $this->timeService();
        $e = $time->record( $t, 14, 60, null, 0, 0, '', null, 'meeting' );
        $this->assertSame( 0, (int)$e->attribute( 'billable' ) );
        $e = $time->record( $t, 14, 60, true, 0, 0, '', null, 'meeting' );
        $this->assertSame( 1, (int)$e->attribute( 'billable' ) );
    }

    public function testSwitchedOffActivityKeepsItsNameInTheList()
    {
        $t = $this->ticketIn( 'billing' );
        $this->timeService()->record( $t, 14, 30, null, 0, 0, '', null, 'meeting' );
        $off = $this->timeService( array( 'InactiveActivities' => array( 'meeting' ) ) );
        $row = $off->entries( $t )[0];
        $this->assertSame( 'meeting', $row['activity'] );
        $this->assertSame( 'Meeting', $row['activity_name'] );
    }

    public function testRemovedActivityShowsItsIdentifier()
    {
        $t = $this->ticketIn( 'billing' );
        $this->timeService()->record( $t, 14, 30, null, 0, 0, '', null, 'meeting' );
        $gone = $this->timeService( array( 'Activities' => array( 'development' => 'Development' ) ) );
        $this->assertSame( 'meeting', $gone->entries( $t )[0]['activity_name'] );
    }

    public function testNoActivitiesConfiguredRecordsNone()
    {
        $t = $this->ticketIn( 'billing' );
        $time = $this->timeService( array( 'Activities' => array(), 'QueueActivities' => array(), 'DefaultActivity' => '' ) );
        $e = $time->record( $t, 14, 10, null );
        $this->assertSame( '', $e->attribute( 'activity' ) );
        $this->expectException( InvalidArgumentException::class );
        $time->record( $t, 14, 10, null, 0, 0, '', null, 'support' );
    }

    public function testAutoTextNamesWhatAutomaticMeans()
    {
        $t = $this->ticketIn( 'billing' );
        $time = $this->timeService();
        $this->assertSame( 'billable', $time->autoText( $t, 'development' ) );
        $this->assertSame( 'not billable for Meeting', $time->autoText( $t, 'meeting' ) );
        // a stale or unknown activity falls back to the queue's default
        $this->assertSame( 'billable', $time->autoText( $t, 'travel' ) );
        $covered = $this->timeService( array( 'CoveredLevels' => array( 'gold' ) ) );
        $t->setAttribute( 'sla_level', 'gold' );
        $this->assertSame( 'not billable: covered by gold', $covered->autoText( $t, 'development' ) );
    }

    public function testTimeListShowsTheActivity()
    {
        $t = $this->ticketIn( 'billing' );
        $time = $this->timeService();
        $time->record( $t, 14, 30, null, 0, 0, '', null, 'development' );
        $old = ticketsystemTimeEntry::make( array( 'ticket_id' => (int)$t->attribute( 'id' ), 'user_id' => 14, 'minutes' => 5, 'billable' => 0,
            'covered' => '', 'work_date' => time(), 'remark' => '', 'account_key' => '', 'created' => time(), 'billed' => 0, 'billing_ref' => '', 'activity' => '' ) );
        $old->store();
        $names = array_column( $time->entries( $t ), 'activity_name' );
        sort( $names );
        $this->assertSame( array( '', 'Development' ), $names );
    }

    private function reportRows( int $onlyTicket, array $filter ): array
    {
        return $this->report( $onlyTicket, $filter )['rows'];
    }

    private function report( int $onlyTicket, array $filter ): array
    {
        $access = new class( $this->admin(), $onlyTicket ) extends ticketsystemAccess
        {
            private $only;
            public function __construct( $u, $only ) { parent::__construct( $u ); $this->only = $only; }
            public function listConditions( array $statuses = array() ) { return 'id = ' . $this->only; }
        };
        $f = ticketsystemTime::filter( $filter + array( 'from' => '2000-01-01', 'to' => '2099-12-31' ) );
        return $this->timeService()->report( $access, $f );
    }

    public function testFilterByDevelopmentWithinScope()
    {
        $a = $this->ticketIn( 'billing' );
        $b = $this->ticketIn( 'billing' );
        $time = $this->timeService();
        $time->record( $a, 14, 10, null, 0, 0, '', null, 'development' );
        $time->record( $b, 14, 20, null, 0, 0, '', null, 'development' );
        $time->record( $a, 14, 30, null, 0, 0, '', null, 'support' );
        $rows = $this->reportRows( (int)$a->attribute( 'id' ), array( 'activity' => 'development' ) );
        $this->assertCount( 1, $rows );
        $this->assertSame( 'development', $rows[0]['activity'] );
        $this->assertSame( 10, (int)$rows[0]['minutes'] );
    }

    public function testFilterByNone()
    {
        $a = $this->ticketIn( 'billing' );
        $time = $this->timeService();
        $time->record( $a, 14, 30, null, 0, 0, '', null, 'development' );
        ticketsystemTimeEntry::make( array( 'ticket_id' => (int)$a->attribute( 'id' ), 'user_id' => 14, 'minutes' => 5, 'billable' => 0,
            'covered' => '', 'work_date' => time(), 'remark' => '', 'account_key' => '', 'created' => time(), 'billed' => 0, 'billing_ref' => '', 'activity' => '' ) )->store();
        $rows = $this->reportRows( (int)$a->attribute( 'id' ), array( 'activity' => 'none' ) );
        $this->assertCount( 1, $rows );
        $this->assertSame( '', $rows[0]['activity'] );
    }

    public function testSumsPerActivity()
    {
        $a = $this->ticketIn( 'billing' );
        $id = (int)$a->attribute( 'id' );
        $time = $this->timeService();
        $time->record( $a, 14, 60, true, 0, 0, '', null, 'development' );
        $time->record( $a, 14, 30, false, 0, 0, '', null, 'development' );
        $time->record( $a, 14, 30, null, 0, 0, '', null, 'meeting' );
        foreach ( array( '' => 15, 'travel' => 10 ) as $activity => $minutes )
            ticketsystemTimeEntry::make( array( 'ticket_id' => $id, 'user_id' => 14, 'minutes' => $minutes, 'billable' => 0,
                'covered' => '', 'work_date' => time(), 'remark' => '', 'account_key' => '', 'created' => time(), 'billed' => 0, 'billing_ref' => '', 'activity' => (string)$activity ) )->store();
        $sums = $this->report( $id, array() )['sums']['activities'];
        $this->assertSame( array( 'Development', 'Meeting', 'travel', 'No activity' ), array_column( $sums, 'label' ) );
        $this->assertSame( 90, $sums[0]['minutes'] );
        $this->assertSame( 60, $sums[0]['billable'] );
        $this->assertSame( '1 h 30 min', $sums[0]['label_time'] );
    }
}
