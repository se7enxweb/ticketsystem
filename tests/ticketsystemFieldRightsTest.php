<?php
/**
 * DB-less tests of the field rights decision: modes, specificity, combination over roles, and narrowing only.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

use PHPUnit\Framework\TestCase;

class ticketsystemFieldRightsTest extends TestCase
{
    private function row( $role, $queue, $status, $field, $mode )
    {
        return array( 'role_id' => $role, 'queue' => $queue, 'status' => $status, 'field_key' => $field, 'field_mode' => $mode );
    }

    public function testNoRowGivesNull()
    {
        $r = new ticketsystemFieldRights( array( $this->row( 7, '*', '*', 'priority', 'readonly' ) ) );
        $this->assertNull( $r->rule( 'billing', 'open', 'queue', array( 7 ) ) );
        $this->assertNull( $r->rule( 'billing', 'open', 'priority', array( 8 ) ) );
        $this->assertNull( ( new ticketsystemFieldRights( array() ) )->rule( 'a', 'open', 'priority', array( 7 ) ) );
    }

    public function testMostSpecificRowOfARoleWins()
    {
        $r = new ticketsystemFieldRights( array(
            $this->row( 7, '*', '*', 'priority', 'readonly' ),
            $this->row( 7, 'billing', 'resolved', 'priority', 'editable' ),
        ) );
        $this->assertSame( 'editable', $r->rule( 'billing', 'resolved', 'priority', array( 7 ) )['mode'] );
        $this->assertSame( 'readonly', $r->rule( 'billing', 'open', 'priority', array( 7 ) )['mode'] );
        $this->assertSame( 'readonly', $r->rule( 'tech', 'resolved', 'priority', array( 7 ) )['mode'] );
    }

    public function testQueueBeatsStatusWhenBothMatchOnce()
    {
        $r = new ticketsystemFieldRights( array(
            $this->row( 7, '*', 'resolved', 'priority', 'hidden' ),
            $this->row( 7, 'billing', '*', 'priority', 'readonly' ),
        ) );
        $this->assertSame( 'readonly', $r->rule( 'billing', 'resolved', 'priority', array( 7 ) )['mode'] );
    }

    public function testPriorityReadOnlyOnceResolved()
    {
        $r = new ticketsystemFieldRights( array( $this->row( 7, '*', 'resolved', 'priority', 'readonly' ) ) );
        $this->assertSame( 'readonly', $r->rule( 'any', 'resolved', 'priority', array( 7 ) )['mode'] );
        $this->assertNull( $r->rule( 'any', 'open', 'priority', array( 7 ) ) );
    }

    public function testMostPermissiveRoleWins()
    {
        $r = new ticketsystemFieldRights( array(
            $this->row( 7, 'billing', '*', 'queue', 'hidden' ),
            $this->row( 8, 'billing', '*', 'queue', 'editable' ),
            $this->row( 9, 'billing', '*', 'queue', 'readonly' ),
        ) );
        $this->assertSame( 'editable', $r->rule( 'billing', 'open', 'queue', array( 7, 8 ) )['mode'] );
        $this->assertSame( 'readonly', $r->rule( 'billing', 'open', 'queue', array( 7, 9 ) )['mode'] );
        $this->assertSame( 'hidden', $r->rule( 'billing', 'open', 'queue', array( 7 ) )['mode'] );
    }

    public function testRoleWithoutMatchingRowDoesNotCount()
    {
        $r = new ticketsystemFieldRights( array( $this->row( 7, 'billing', '*', 'queue', 'readonly' ) ) );
        $rule = $r->rule( 'billing', 'open', 'queue', array( 7, 99 ) );
        $this->assertSame( 'readonly', $rule['mode'] );
        $this->assertFalse( $rule['required'] );
    }

    public function testRequiredFromAnyRole()
    {
        $r = new ticketsystemFieldRights( array(
            $this->row( 7, '*', 'waiting_customer', 'assignee', 'required' ),
            $this->row( 8, '*', 'waiting_customer', 'assignee', 'editable' ),
        ) );
        $this->assertSame( array( 'mode' => 'editable', 'required' => true ), $r->rule( 'q', 'waiting_customer', 'assignee', array( 7, 8 ) ) );
        $this->assertSame( array( 'mode' => 'editable', 'required' => false ), $r->rule( 'q', 'waiting_customer', 'assignee', array( 8 ) ) );
        $this->assertSame( array( 'mode' => 'editable', 'required' => true ), $r->rule( 'q', 'waiting_customer', 'assignee', array( 7 ) ) );
    }

    public function testRequiredIsPerRolesMostSpecificRow()
    {
        $r = new ticketsystemFieldRights( array(
            $this->row( 7, '*', '*', 'assignee', 'required' ),
            $this->row( 7, 'billing', 'open', 'assignee', 'editable' ),
        ) );
        $this->assertFalse( $r->rule( 'billing', 'open', 'assignee', array( 7 ) )['required'] );
        $this->assertTrue( $r->rule( 'billing', 'resolved', 'assignee', array( 7 ) )['required'] );
    }

    public function testApplyNeverWidens()
    {
        $editable = array( 'mode' => 'editable', 'required' => true );
        $this->assertSame( array( 'mode' => 'readonly', 'required' => false ), ticketsystemFieldRights::apply( $editable, true, false ) );
        $this->assertSame( array( 'mode' => 'hidden', 'required' => false ), ticketsystemFieldRights::apply( $editable, false, false ) );
        $this->assertSame( array( 'mode' => 'hidden', 'required' => false ), ticketsystemFieldRights::apply( $editable, false, true ) );
        $this->assertSame( array( 'mode' => 'editable', 'required' => true ), ticketsystemFieldRights::apply( $editable, true, true ) );
    }

    public function testApplyNarrows()
    {
        $this->assertSame( array( 'mode' => 'readonly', 'required' => false ), ticketsystemFieldRights::apply( array( 'mode' => 'readonly', 'required' => false ), true, true ) );
        $this->assertSame( array( 'mode' => 'hidden', 'required' => false ), ticketsystemFieldRights::apply( array( 'mode' => 'hidden', 'required' => false ), true, true ) );
        $this->assertSame( array( 'mode' => 'editable', 'required' => false ), ticketsystemFieldRights::apply( null, true, true ) );
        $this->assertSame( array( 'mode' => 'readonly', 'required' => false ), ticketsystemFieldRights::apply( null, true, false ) );
        $this->assertSame( array( 'mode' => 'hidden', 'required' => false ), ticketsystemFieldRights::apply( null, false, false ) );
    }

    public function testUnknownModeIgnored()
    {
        $r = new ticketsystemFieldRights( array( $this->row( 7, '*', '*', 'priority', 'bogus' ), $this->row( 7, '*', '*', 'queue', '' ) ) );
        $this->assertNull( $r->rule( 'q', 'open', 'priority', array( 7 ) ) );
        $this->assertNull( $r->rule( 'q', 'open', 'queue', array( 7 ) ) );
    }

    public function testIsEmpty()
    {
        foreach ( array( '', '  ', null, 0, '0', array() ) as $v )
            $this->assertTrue( ticketsystemFieldRights::isEmpty( $v ) );
        foreach ( array( 'x', 5, '5', array( 1 ) ) as $v )
            $this->assertFalse( ticketsystemFieldRights::isEmpty( $v ) );
    }
}
