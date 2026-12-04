<?php
/**
 * Custom fields in the CSV export: one column per field the reader may see, cells defused like every other cell.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemFieldExportTest extends ticketsystemDatabaseTestCase
{
    /** The database is shared by the tests of a class: start every test without definitions and values. */
    protected function setUp(): void
    {
        parent::setUp();
        $db = eZDB::instance();
        $db->query( 'DELETE FROM ticketsystem_field_value' );
        $db->query( 'DELETE FROM ticketsystem_field' );
        ticketsystemField::forget();
    }

    private function csv( eZUser $as ): array
    {
        $report = new ticketsystemReport( new ticketsystemAccess( $as ), ticketsystemSettings::instance() );
        $text = $report->csv( time() - 3600, time() + 3600 );
        $lines = array_values( array_filter( explode( "\r\n", substr( $text, 3 ) ), 'strlen' ) );
        return array_map( function ( $l ) { return str_getcsv( $l, ',', '"', '' ); }, $lines );
    }

    private function setValue( ticketsystemTicket $t, ticketsystemField $f, string $value ): void
    {
        $r = ticketsystemFieldValue::set( (int)$t->attribute( 'id' ), (int)$f->attribute( 'id' ), $value, $this->admin() );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r ) );
    }

    public function testExportHasFieldColumns()
    {
        $version = $this->makeField( array( 'identifier' => 'version', 'name' => 'Version', 'field_type' => 'choice',
                                            'options' => array( 'choices' => array( array( 'key' => 'v6', 'label' => 'Release 6' ) ) ) ) );
        $this->makeField( array( 'identifier' => 'order', 'name' => 'Order' ) );
        $this->makeField( array( 'identifier' => 'old', 'name' => 'Old', 'retired' => 1 ) );
        $customer = $this->customer();
        $this->actAs( $customer );
        $with = $this->openTicket( $customer );
        $without = $this->openTicket( $customer );
        $this->setValue( $with, $version, 'v6' );
        $rows = $this->csv( $customer );
        $header = array_shift( $rows );
        $this->assertSame( array( 'cf_version', 'cf_order' ), array_slice( $header, -2 ) );
        $this->assertNotContains( 'cf_old', $header );
        $byNumber = array();
        foreach ( $rows as $r )
            $byNumber[$r[0]] = array_slice( $r, -2 );
        $this->assertSame( array( 'Release 6', '' ), $byNumber[$with->attribute( 'number' )] );
        $this->assertSame( array( '', '' ), $byNumber[$without->attribute( 'number' )] );
    }

    public function testFormulaLikeValueDefused()
    {
        $field = $this->makeField( array( 'identifier' => 'order', 'name' => 'Order' ) );
        $customer = $this->customer();
        $this->actAs( $customer );
        $t = $this->openTicket( $customer );
        $this->setValue( $t, $field, '=SUM(A1)' );
        $rows = $this->csv( $customer );
        $this->assertSame( "'=SUM(A1)", $rows[1][count( $rows[1] ) - 1] );
    }

    public function testStaffOnlyColumnOnlyForStaff()
    {
        $this->makeField( array( 'identifier' => 'order', 'name' => 'Order' ) );
        $secret = $this->makeField( array( 'identifier' => 'internal', 'name' => 'Internal', 'staff_only' => 1 ) );
        $customer = $this->customer();
        $this->actAs( $customer );
        $t = $this->openTicket( $customer );
        $this->setValue( $t, $secret, 'hidden-77' );
        $rows = $this->csv( $customer );
        $this->assertNotContains( 'cf_internal', $rows[0] );
        $this->assertStringNotContainsString( 'hidden-77', json_encode( $rows ) );
        $this->actAs( $this->admin() );
        $rows = $this->csv( $this->admin() );
        $this->assertSame( array( 'cf_order', 'cf_internal' ), array_slice( $rows[0], -2 ) );
        $this->assertContains( 'hidden-77', end( $rows ) );
    }

    public function testValueOfFieldOfAnotherQueueIsEmpty()
    {
        $field = $this->makeField( array( 'identifier' => 'billing_ref', 'name' => 'Billing ref', 'categories' => '|billing|' ) );
        $customer = $this->customer();
        $this->actAs( $customer );
        $t = $this->openTicket( $customer, array( 'category' => 'billing' ) );
        $this->setValue( $t, $field, 'B-1' );
        $other = $this->openTicket( $customer, array( 'category' => 'general' ) );
        $rows = $this->csv( $customer );
        $cells = array();
        foreach ( array_slice( $rows, 1 ) as $r )
            $cells[$r[0]] = end( $r );
        $this->assertSame( 'B-1', $cells[$t->attribute( 'number' )] );
        $this->assertSame( '', $cells[$other->attribute( 'number' )] );
    }
}
