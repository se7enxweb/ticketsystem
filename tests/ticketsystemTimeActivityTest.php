<?php
/**
 * DB-less tests of the activities of time entries: configuration, switch-off and the default per queue.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

use PHPUnit\Framework\TestCase;

class ticketsystemTimeActivityTest extends TestCase
{
    protected function time( array $over = array() )
    {
        $time = array( 'Activities' => array( 'development' => 'Development', 'support' => 'Support', 'meeting' => 'Meeting', 'Bad Key' => 'x', '123' => 'x', 'Upper' => 'x' ),
                       'InactiveActivities' => array( 'meeting' ), 'DefaultActivity' => 'support',
                       'QueueActivities' => array( 'technical' => 'development' ) );
        return new ticketsystemTime( new ticketsystemSettings( array( 'TimeSettings' => $over + $time ) ) );
    }

    public function testActivitiesInOrderWithoutInvalidKeys()
    {
        $this->assertSame( array( 'development' => 'Development', 'support' => 'Support', 'meeting' => 'Meeting' ), $this->time()->activities() );
    }

    public function testActiveActivitiesLeaveSwitchedOffOut()
    {
        $this->assertSame( array( 'development', 'support' ), array_keys( $this->time()->activeActivities() ) );
    }

    public function testActivityNameFallsBackToIdentifier()
    {
        $t = $this->time();
        $this->assertSame( 'Meeting', $t->activityName( 'meeting' ) );
        $this->assertSame( 'travel', $t->activityName( 'travel' ) );
        $this->assertSame( '', $t->activityName( '' ) );
    }

    public function testQueueDefaultAndGeneralDefault()
    {
        $t = $this->time();
        $this->assertSame( 'development', $t->defaultActivity( 'technical' ) );
        $this->assertSame( 'support', $t->defaultActivity( 'billing' ) );
    }

    public function testDefaultSkipsUnknownAndInactive()
    {
        $this->assertSame( 'support', $this->time( array( 'QueueActivities' => array( 'technical' => 'meeting' ) ) )->defaultActivity( 'technical' ) );
        $this->assertSame( 'development', $this->time( array( 'DefaultActivity' => 'travel', 'QueueActivities' => array() ) )->defaultActivity( 'technical' ) );
    }

    public function testNoActivitiesConfigured()
    {
        $t = new ticketsystemTime( new ticketsystemSettings( array() ) );
        $this->assertSame( array(), $t->activities() );
        $this->assertSame( '', $t->defaultActivity( 'x' ) );
        $this->assertSame( array( '', '' ), $t->checkActivity( null, 'x' ) );
        $this->assertSame( array( 'This activity cannot be chosen.', '' ), $t->checkActivity( 'support', 'x' ) );
    }

    public function testCheckActivity()
    {
        $t = $this->time();
        $this->assertSame( array( '', 'development' ), $t->checkActivity( null, 'technical' ) );
        $this->assertSame( array( '', 'support' ), $t->checkActivity( '', 'billing' ) );
        $this->assertSame( array( '', 'support' ), $t->checkActivity( 'support', 'x' ) );
        foreach ( array( 'meeting', 'travel', "x' OR 1=1" ) as $bad )
            $this->assertSame( array( 'This activity cannot be chosen.', '' ), $t->checkActivity( $bad, 'x' ), $bad );
    }

    protected function billing( array $over )
    {
        return new ticketsystemTime( new ticketsystemSettings( array( 'TimeSettings' => $over ) ) );
    }

    public function testBillableModePerActivity()
    {
        $t = $this->billing( array( 'DefaultBillable' => 'always', 'ActivityBillable' => array( 'meeting' => 'never', 'support' => 'sometimes' ) ) );
        $this->assertSame( 'never', $t->billableMode( 'meeting' ) );
        $this->assertSame( 'always', $t->billableMode( 'development' ) );
        $this->assertSame( 'always', $t->billableMode( '' ) );
        $this->assertSame( 'always', $t->billableMode( 'support' ) );
        $this->assertSame( 'uncovered', $this->billing( array() )->billableMode( 'meeting' ) );
        $this->assertSame( 'uncovered', $this->billing( array( 'DefaultBillable' => 'x' ) )->billableMode( null ) );
    }

    public function testBillableFor()
    {
        $this->assertFalse( ticketsystemTime::billableFor( 'never', '' ) );
        $this->assertTrue( ticketsystemTime::billableFor( 'always', 'sla:gold' ) );
        $this->assertTrue( ticketsystemTime::billableFor( 'uncovered', '' ) );
        $this->assertFalse( ticketsystemTime::billableFor( 'uncovered', 'sla:gold' ) );
    }

    public function testReadFormBillableValues()
    {
        $t = $this->time();
        foreach ( array( array( '1', true ), array( 1, true ), array( true, true ), array( '0', false ), array( 0, false ),
                         array( 'auto', null ), array( '', null ), array( null, null ) ) as $case )
            $this->assertSame( $case[1], $t->readForm( '45', $case[0], null, 'billing' )['billable'], var_export( $case[0], true ) );
    }

    public function testReadFormDefaultsTheActivity()
    {
        $r = $this->time()->readForm( '45', 'auto', null, 'technical' );
        $this->assertSame( 'development', $r['activity'] );
        $this->assertSame( 45, $r['minutes'] );
        $this->assertSame( '', $r['error'] );
        $this->assertSame( '', $r['field'] );
    }

    public function testReadFormRefusesSwitchedOffActivity()
    {
        $r = $this->time()->readForm( '45', '1', 'meeting', 'billing' );
        $this->assertSame( 'This activity cannot be chosen.', $r['error'] );
        $this->assertSame( 'activity', $r['field'] );
        $this->assertSame( 45, $r['minutes'] );
    }

    public function testReadFormReportsTheTimeFirst()
    {
        $r = $this->time()->readForm( 'soon', 'auto', 'meeting', 'billing' );
        $this->assertSame( 'time', $r['field'] );
        $this->assertNotSame( '', $r['error'] );
        $this->assertSame( 0, $r['minutes'] );
    }

    public function testReadFormKeepsAnExplicitActivity()
    {
        $this->assertSame( 'support', $this->time()->readForm( '10', '0', 'support', 'technical' )['activity'] );
    }

    public function testTimeFieldsTemplates()
    {
        $root = __DIR__ . '/../design/';
        $admin = file_get_contents( $root . 'admin4/templates/ticketsystem/parts/time_fields.tpl' );
        $standard = file_get_contents( $root . 'standard/templates/ticketsystem/view.tpl' );
        foreach ( array( 'admin' => $admin, 'standard' => $standard ) as $name => $source )
        {
            $this->assertStringContainsString( 'name="TicketTimeActivity"', $source, $name );
            $this->assertStringContainsString( 'name="TicketTimeBillable"', $source, $name );
            foreach ( array( 'auto', '1', '0' ) as $value )
                $this->assertStringContainsString( '<option value="' . $value . '"', $source, $name . ' ' . $value );
            $this->assertStringNotContainsString( 'TicketTimeBillableSent', $source, $name );
            $this->assertStringNotContainsString( 'type="checkbox" name="TicketTimeBillable"', $source, $name );
            $this->assertStringContainsString( '{$tsName|wash}', $source, $name );
        }
        $this->assertSame( 0, ticketsystemAdminStylingTest::inlineCssCount( $admin ) );
        $this->assertSame( 0, ticketsystemAdminStylingTest::inlineCssCount( $standard ) );
        $view = file_get_contents( $root . 'admin4/templates/ticketsystem/view.tpl' );
        $this->assertStringContainsString( '{$e.activity_name|wash}', $view );
    }

    public function testCsvActivityColumns()
    {
        $row = array( 'work_date' => mktime( 9, 0, 0, 11, 17, 2026 ), 'number' => '7X-2026-00001', 'account_key' => 'a:3', 'user' => 'Ann Staff',
                      'minutes' => 90, 'billable' => true, 'covered' => '', 'billed' => 0, 'billing_ref' => '', 'remark' => 'ok',
                      'activity' => 'development', 'activity_name' => 'Development' );
        $lines = explode( "\n", trim( ticketsystemTime::csv( array( $row ) ) ) );
        $this->assertStringEndsWith( ',ok,development,Development', $lines[1] );
    }

    public function testCsvActivityNameIsNoFormula()
    {
        $row = array( 'work_date' => mktime( 9, 0, 0, 11, 17, 2026 ), 'number' => '7X-2026-00001', 'account_key' => 'a:3', 'user' => 'Ann Staff',
                      'minutes' => 5, 'billable' => false, 'covered' => '', 'billed' => 0, 'billing_ref' => '', 'remark' => '',
                      'activity' => 'odd', 'activity_name' => '=cmd' );
        $lines = explode( "\n", trim( ticketsystemTime::csv( array( $row ) ) ) );
        $this->assertStringEndsWith( ",odd,'=cmd", $lines[1] );
        $row['activity_name'] = "\t=cmd";
        $lines = explode( "\n", trim( ticketsystemTime::csv( array( $row ) ) ) );
        $this->assertStringContainsString( ",odd,\"'\t=cmd\"", $lines[1] );
    }
}
