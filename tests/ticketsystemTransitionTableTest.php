<?php
/**
 * DB-less tests of the transition table decision: which status changes a person's roles allow in a queue, what
 * today's rules offer, and the rows that reproduce today's rules.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ticketsystemTransitionTableTest extends TestCase
{
    private function row( $role, $queue, $from, $to )
    {
        return array( 'role_id' => $role, 'queue' => $queue, 'from_status' => $from, 'to_status' => $to );
    }

    private function table( array $rows, $set = null )
    {
        return new ticketsystemTransitionTable( $set ?: ticketsystemStatusSet::builtIn(), $rows );
    }

    /** The "original" set, built from the values of settings/ticketsystem.ini. */
    private function originalSet()
    {
        $text = file_get_contents( __DIR__ . '/../settings/ticketsystem.ini' );
        $start = strpos( $text, '[StatusSet_original]' );
        $end = strpos( $text, "\n[", $start + 1 );
        $block = substr( $text, $start, $end === false ? null : $end - $start );
        $statuses = $tones = $done = $closed = $choices = array();
        $roles = array();
        $current = null;
        foreach ( preg_split( '/\R/', $block ) as $line )
        {
            if ( preg_match( '/^(\w+)\[(\w*)\]=(.*)$/', $line, $m ) )
            {
                if ( $m[1] === 'Statuses' ) $statuses[$m[2]] = $m[3];
                elseif ( $m[1] === 'Tone' ) $tones[$m[2]] = $m[3];
                elseif ( $m[1] === 'DoneStatuses' ) $done[] = $m[3];
                elseif ( $m[1] === 'ClosedStatuses' ) $closed[] = $m[3];
                elseif ( $m[1] === 'StaffChoices' ) $choices[] = $m[3];
            }
            elseif ( preg_match( '/^(\w+)=(.*)$/', $line, $m ) )
                $roles[$m[1]] = $m[2];
        }
        $this->assertNotEmpty( $statuses );
        return new ticketsystemStatusSet( 'original', $statuses, $tones, $roles, $done, $closed, $choices );
    }

    public function testNoRowsGovernsNothing()
    {
        $this->assertFalse( $this->table( array() )->governs( 'technical' ) );
    }

    public function testRowForAnotherQueueDoesNotGovern()
    {
        $t = $this->table( array( $this->row( 7, 'billing', 'open', 'closed' ) ) );
        $this->assertFalse( $t->governs( 'technical' ) );
        $this->assertTrue( $t->governs( 'billing' ) );
    }

    public function testStarQueueGovernsEveryQueue()
    {
        $t = $this->table( array( $this->row( 7, '*', 'open', 'closed' ) ) );
        $this->assertTrue( $t->governs( 'technical' ) );
        $this->assertTrue( $t->governs( '' ) );
    }

    public function testRoleAllowsTheChange()
    {
        $t = $this->table( array( $this->row( 7, 'technical', 'open', 'waiting_customer' ) ) );
        $this->assertTrue( $t->allows( 'technical', 'open', 'waiting_customer', array( 7 ) ) );
    }

    public function testRoleDoesNotAllowTheChange()
    {
        $t = $this->table( array( $this->row( 7, 'technical', 'open', 'waiting_customer' ) ) );
        $this->assertFalse( $t->allows( 'technical', 'open', 'closed', array( 7 ) ) );
        $this->assertFalse( $t->allows( 'technical', 'open', 'waiting_customer', array( 8 ) ) );
        $this->assertFalse( $t->allows( 'technical', 'open', 'open', array( 7 ) ) );
    }

    public function testTwoRolesAddUp()
    {
        $t = $this->table( array( $this->row( 7, 'technical', 'open', 'on_hold' ), $this->row( 8, 'technical', 'open', 'closed' ) ) );
        $this->assertSame( array( 'on_hold', 'closed' ), $t->targets( 'technical', 'open', array( 7, 8 ) ) );
    }

    public function testRoleWithoutRowsAddsNothing()
    {
        $t = $this->table( array( $this->row( 7, 'technical', 'open', 'on_hold' ) ) );
        $this->assertSame( array( 'on_hold' ), $t->targets( 'technical', 'open', array( 7, 99 ) ) );
        $this->assertSame( array(), $t->targets( 'technical', 'open', array( 99 ) ) );
        $this->assertSame( array(), $t->targets( 'technical', 'open', array() ) );
    }

    public function testRowsOfARemovedRoleKeepTheQueueGovernedAndAllowNothing()
    {
        // role 42 was removed: nobody holds it any more, its rows stay until they are removed as stale
        $t = $this->table( array( $this->row( 42, 'technical', '*', 'on_hold' ) ) );
        $this->assertTrue( $t->governs( 'technical' ), 'removing a role does not open the queue to today\'s rules' );
        $this->assertSame( array(), $t->targets( 'technical', 'open', array( 7, 8 ) ) );
    }

    public function testQueueRowsReplaceStarRowsOfThatRole()
    {
        $t = $this->table( array( $this->row( 7, '*', '*', 'closed' ), $this->row( 7, 'billing', 'open', 'waiting_staff' ) ) );
        $this->assertTrue( $t->allows( 'technical', 'open', 'closed', array( 7 ) ) );
        $this->assertFalse( $t->allows( 'billing', 'open', 'closed', array( 7 ) ) );
        $this->assertTrue( $t->allows( 'billing', 'open', 'waiting_staff', array( 7 ) ) );
        $this->assertFalse( $t->allows( 'technical', 'open', 'waiting_staff', array( 7 ) ) );
    }

    public function testFromStarMatchesEveryStatus()
    {
        $t = $this->table( array( $this->row( 7, 'technical', '*', 'on_hold' ) ) );
        foreach ( array( 'open', 'waiting_customer', 'resolved' ) as $from )
            $this->assertTrue( $t->allows( 'technical', $from, 'on_hold', array( 7 ) ), $from );
        $this->assertFalse( $t->allows( 'technical', 'on_hold', 'on_hold', array( 7 ) ) );
    }

    public function testTargetsInSetOrderWithoutCurrent()
    {
        $t = $this->table( array( $this->row( 7, 'technical', '*', 'closed' ), $this->row( 7, 'technical', '*', 'open' ),
                                  $this->row( 7, 'technical', '*', 'waiting_staff' ) ) );
        $this->assertSame( array( 'waiting_staff', 'closed' ), $t->targets( 'technical', 'open', array( 7 ) ) );
    }

    public function testEmptyQueueOnlyStarRows()
    {
        $t = $this->table( array( $this->row( 7, '*', 'open', 'on_hold' ), $this->row( 7, 'technical', 'open', 'closed' ) ) );
        $this->assertTrue( $t->allows( '', 'open', 'on_hold', array( 7 ) ) );
        $this->assertFalse( $t->allows( '', 'open', 'closed', array( 7 ) ) );
    }

    public function testStaleStatusesAllowNothing()
    {
        $stale = $this->row( 7, '7x', 'open', 'verified' );
        $t = $this->table( array( $stale, $this->row( 7, '7x', 'open', 'on_hold' ) ) );
        $this->assertSame( array( $stale ), $t->stale() );
        $this->assertSame( array( 'on_hold' ), $t->targets( '7x', 'open', array( 7 ) ) );
        $this->assertFalse( $t->allows( '7x', 'open', 'verified', array( 7 ) ) );
        $onlyStale = $this->table( array( $this->row( 7, 'q', 'gone', 'open' ) ) );
        $this->assertTrue( $onlyStale->governs( 'q' ) );
        $this->assertSame( array(), $onlyStale->targets( 'q', 'gone', array( 7 ) ) );
    }

    public function testStaleQueueRowStillReplacesStarRows()
    {
        $t = $this->table( array( $this->row( 7, '*', '*', 'closed' ), $this->row( 7, 'billing', 'open', 'verified' ) ) );
        $this->assertSame( array(), $t->targets( 'billing', 'open', array( 7 ) ) );
        $this->assertSame( array( 'closed' ), $t->targets( 'technical', 'open', array( 7 ) ) );
    }

    public function testTodayTargetsMatchTheStatusSet()
    {
        $set = ticketsystemStatusSet::builtIn();
        $staff = ticketsystemTransitionTable::todayTargets( $set, 'open', true, true );
        $this->assertSame( $set->staffChoices, $staff['set'] );
        $this->assertSame( array( 'resolved' ), $staff['resolve'] );
        $this->assertSame( array(), $staff['reopen'] );

        $customer = ticketsystemTransitionTable::todayTargets( $set, 'open', false, true );
        $this->assertSame( array(), $customer['set'] );
        $this->assertSame( array( 'resolved' ), $customer['resolve'] );

        $resolved = ticketsystemTransitionTable::todayTargets( $set, 'resolved', false, true );
        $this->assertSame( array(), $resolved['resolve'] );
        $this->assertSame( array( 'waiting_staff' ), $resolved['reopen'] );

        $closed = ticketsystemTransitionTable::todayTargets( $set, 'closed', false, true );
        $this->assertSame( array(), $closed['resolve'] );
        $this->assertSame( array(), $closed['reopen'] );

        $noReply = ticketsystemTransitionTable::todayTargets( $set, 'open', false, false );
        $this->assertSame( array( 'set' => array(), 'resolve' => array(), 'reopen' => array() ), $noReply );
    }

    public function testSeedHasNoDuplicates()
    {
        $rows = ticketsystemTransitionTable::seed( ticketsystemStatusSet::builtIn(), array( 1 ), array( 1, 2 ), 'technical' );
        $keys = array();
        foreach ( $rows as $r )
            $keys[] = implode( '|', array( $r['role_id'], $r['queue'], $r['from_status'], $r['to_status'] ) );
        $this->assertSame( count( $keys ), count( array_unique( $keys ) ) );
        $this->assertNotEmpty( $rows );
        foreach ( $rows as $r )
            $this->assertSame( 'technical', $r['queue'] );
    }

    #[DataProvider( 'sets' )]
    public function testSeedReproducesToday( $which )
    {
        $set = $which === 'original' ? $this->originalSet() : ticketsystemStatusSet::builtIn();
        $rows = ticketsystemTransitionTable::seed( $set, array( 1 ), array( 2 ), 'technical' );
        $t = $this->table( $rows, $set );
        $this->assertTrue( $t->governs( 'technical' ) );
        // Role 1 is staff only, role 2 may reply only, role 3 is both.
        $both = ticketsystemTransitionTable::seed( $set, array( 3 ), array( 3 ), 'technical' );
        $tb = $this->table( $both, $set );
        foreach ( array_keys( $set->statuses ) as $current )
        {
            $expect = function ( $isStaff, $mayReply ) use ( $set, $current ) {
                $today = ticketsystemTransitionTable::todayTargets( $set, $current, $isStaff, $mayReply );
                $want = array_unique( array_merge( $today['set'], $today['resolve'], $today['reopen'] ) );
                return array_values( array_filter( array_keys( $set->statuses ), function ( $s ) use ( $want, $current ) {
                    return $s !== $current && in_array( $s, $want, true );
                } ) );
            };
            $this->assertSame( $expect( true, false ), $t->targets( 'technical', $current, array( 1 ) ), "staff, $current" );
            $this->assertSame( $expect( false, true ), $t->targets( 'technical', $current, array( 2 ) ), "reply, $current" );
            $this->assertSame( $expect( true, true ), $tb->targets( 'technical', $current, array( 3 ) ), "both, $current" );
            $this->assertSame( $expect( true, true ), $t->targets( 'technical', $current, array( 1, 2 ) ), "union, $current" );
        }
    }

    public static function sets()
    {
        return array( array( 'builtin' ), array( 'original' ) );
    }
}
