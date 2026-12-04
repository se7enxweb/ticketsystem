<?php
/**
 * A queue whose transition table was started from today's rules on the rules page behaves as a queue without a
 * table: every status path of ticketsystemTodaysRulesTest runs again on a ticket of that queue.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemTodaysRulesTest.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemRulesSeededTest extends ticketsystemTodaysRulesTest
{
    protected $queue = 'billing';

    protected function prepareRules(): void
    {
        $admin = new ticketsystemRulesAdmin( new ticketsystemAccess( $this->admin() ) );
        $r = $admin->seed( 'billing' );
        $this->assertTrue( $r['ok'], $r['message'] );
        ticketsystemRules::reset();
    }

    public function testTheQueueIsGoverned()
    {
        $t = $this->ticket( $this->customer( 'gv' ) );
        $this->assertTrue( $this->service( $this->staffUser( 'gv' ) )->statusGoverned( $t ) );
        $this->assertGreaterThan( 0, ticketsystemTransitionRule::countBy( array( 'queue' => 'billing' ) ) );
        $this->assertSame( 0, ticketsystemTransitionRule::countBy( array( 'queue' => array( '!=', 'billing' ) ) ) );
    }

    /** A table never offers the current status as a choice; every other staff choice is offered as before. */
    public function testStatusChoicesEqualStaffChoices()
    {
        $set = ticketsystemSettings::instance()->statusSet();
        $t = $this->ticket( $this->customer( 'sc' ) );
        $choices = $this->service( $this->staffUser( 'sc' ) )->statusChoices( $t );
        $sets = array_filter( $choices, function ( $c ) { return $c['action'] === 'set'; } );
        $this->assertSame( array_values( array_diff( $set->staffChoices, array( 'open' ) ) ), array_column( array_values( $sets ), 'id' ) );
    }

    public function testMayChangeStatusAgreesWithChangeStatusWithoutATable()
    {
        $staff = $this->service( $this->staffUser( 'ag' ) );
        $t = $this->ticket( $this->customer( 'ag' ) );
        $this->assertTrue( $staff->mayChangeStatus( $t, 'set', 'on_hold' ) );
        $this->assertFalse( $staff->mayChangeStatus( $t, 'set', 'no_such_status' ) );
        $this->assertTrue( $staff->mayChangeStatus( $t, 'set', 'open' ) );
    }
}
