<?php
/**
 * Custom fields in the search: the text of searchable text fields, the field filters, and what a customer never
 * reaches through either.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemFieldSearchTest extends ticketsystemDatabaseTestCase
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

    private function report( eZUser $as ): ticketsystemReport
    {
        return new ticketsystemReport( new ticketsystemAccess( $as ), ticketsystemSettings::instance() );
    }

    private function spec( eZUser $as ): array
    {
        return ( new ticketsystemDesk( new ticketsystemAccess( $as ), ticketsystemSettings::instance() ) )->spec();
    }

    private function ticketWith( eZUser $as, ticketsystemField $field, string $value ): ticketsystemTicket
    {
        $t = $this->openTicket( $as );
        $r = ticketsystemFieldValue::set( (int)$t->attribute( 'id' ), (int)$field->attribute( 'id' ), $value, $this->admin() );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r ) );
        return $t;
    }

    private function ids( array $found ): array
    {
        $ids = array_map( function ( $t ) { return (int)$t->attribute( 'id' ); }, $found['tickets'] );
        sort( $ids );
        return $ids;
    }

    public function testStaffSearchFindsFieldText()
    {
        $field = $this->makeField( array( 'identifier' => 'order', 'name' => 'Order number', 'searchable' => 1 ) );
        $customer = $this->customer();
        $this->actAs( $customer );
        $hit = $this->ticketWith( $customer, $field, 'ZX-90417-B' );
        $this->ticketWith( $customer, $field, 'QQ-1' );
        $this->actAs( $this->admin() );
        $found = $this->report( $this->admin() )->search( array( 'q' => 'zx-90417' ) );
        $this->assertSame( array( (int)$hit->attribute( 'id' ) ), $this->ids( $found ) );
    }

    public function testNotSearchableFieldIsNotSearched()
    {
        $field = $this->makeField( array( 'identifier' => 'order', 'name' => 'Order number', 'searchable' => 0 ) );
        $customer = $this->customer();
        $this->actAs( $customer );
        $this->ticketWith( $customer, $field, 'ZX-90417-B' );
        $this->actAs( $this->admin() );
        $this->assertSame( 0, $this->report( $this->admin() )->search( array( 'q' => 'zx-90417' ) )['total'] );
    }

    public function testRetiredFieldIsNotSearched()
    {
        $field = $this->makeField( array( 'identifier' => 'order', 'name' => 'Order number', 'searchable' => 1 ) );
        $customer = $this->customer();
        $this->actAs( $customer );
        $this->ticketWith( $customer, $field, 'ZX-90417-B' );
        $this->makeField( array( 'identifier' => 'other', 'searchable' => 1 ) );
        $field->setAttribute( 'retired', 1 );
        $field->store();
        ticketsystemField::forget();
        $this->actAs( $this->admin() );
        $this->assertSame( 0, $this->report( $this->admin() )->search( array( 'q' => 'zx-90417' ) )['total'] );
    }

    public function testCustomerSearchIgnoresStaffOnlyField()
    {
        $this->setIni( 'SearchSettings', 'Customers', 'enabled' );
        $open = $this->makeField( array( 'identifier' => 'ref', 'name' => 'Reference', 'searchable' => 1 ) );
        $secret = $this->makeField( array( 'identifier' => 'internal', 'name' => 'Internal', 'searchable' => 1, 'staff_only' => 1 ) );
        $customer = $this->customer();
        $this->actAs( $customer );
        $t = $this->openTicket( $customer );
        $this->assertTrue( !empty( ticketsystemFieldValue::set( (int)$t->attribute( 'id' ), (int)$secret->attribute( 'id' ), 'hidden-marker-77', $this->admin() )['ok'] ) );
        $this->assertTrue( !empty( ticketsystemFieldValue::set( (int)$t->attribute( 'id' ), (int)$open->attribute( 'id' ), 'shown-marker-88', $this->admin() )['ok'] ) );
        $this->assertSame( 0, $this->report( $customer )->search( array( 'q' => 'hidden-marker-77' ) )['total'] );
        $this->assertSame( 1, $this->report( $customer )->search( array( 'q' => 'shown-marker-88' ) )['total'] );
        $this->actAs( $this->admin() );
        $this->assertSame( 1, $this->report( $this->admin() )->search( array( 'q' => 'hidden-marker-77' ) )['total'] );
    }

    public function testSearchAcceptsFieldFilter()
    {
        $field = $this->makeField( array( 'identifier' => 'version', 'name' => 'Product version', 'field_type' => 'choice', 'searchable' => 1,
            'options' => array( 'choices' => array( array( 'key' => '6_0', 'label' => '6.0' ), array( 'key' => '6_1', 'label' => '6.1' ) ) ) ) );
        $customer = $this->customer();
        $this->actAs( $customer );
        $this->ticketWith( $customer, $field, '6_0' );
        $b = $this->ticketWith( $customer, $field, '6_1' );
        $this->actAs( $this->admin() );
        $spec = $this->spec( $this->admin() );
        $filter = ticketsystemReport::searchFilter( array( 'cf_version' => '6_1', 'cf_nope' => 'x', 'queue' => 'general' ), $spec );
        $this->assertSame( '6_1', $filter['cf_version'] );
        $this->assertArrayNotHasKey( 'cf_nope', $filter );
        $this->assertSame( '/s/(queue)/general/(cf_version)/6_1', ticketsystemReport::searchUrl( '/s', $filter ) );
        $found = $this->report( $this->admin() )->search( $filter );
        $this->assertSame( array( (int)$b->attribute( 'id' ) ), $this->ids( $found ) );
    }

    public function testCustomerFilterOnStaffOnlyFieldDropped()
    {
        $this->setIni( 'SearchSettings', 'Customers', 'enabled' );
        $secret = $this->makeField( array( 'identifier' => 'tier', 'name' => 'Tier', 'field_type' => 'choice', 'searchable' => 1, 'staff_only' => 1,
            'options' => array( 'choices' => array( array( 'key' => 'gold', 'label' => 'Gold' ), array( 'key' => 'tin', 'label' => 'Tin' ) ) ) ) );
        $customer = $this->customer();
        $this->actAs( $customer );
        $gold = $this->ticketWith( $customer, $secret, 'gold' );
        $tin = $this->ticketWith( $customer, $secret, 'tin' );
        $filter = ticketsystemReport::searchFilter( array( 'cf_tier' => 'gold', 'queue' => 'general' ), $this->spec( $customer ) );
        $this->assertArrayNotHasKey( 'cf_tier', $filter );
        $this->assertStringNotContainsString( 'cf_tier', ticketsystemReport::searchUrl( '/s', $filter ) );
        // a filter that reaches search() directly is dropped as well, not applied and not an error
        $found = $this->report( $customer )->search( array( 'cf_tier' => 'gold', 'queue' => 'general' ) );
        $this->assertSame( array( (int)$gold->attribute( 'id' ), (int)$tin->attribute( 'id' ) ), $this->ids( $found ) );
        $rows = ( new ticketsystemFields( new ticketsystemAccess( $customer ) ) )->searchRows( $filter );
        $this->assertSame( array(), $rows );
    }

    public function testSearchRowsNameTheInputs()
    {
        $this->makeField( array( 'identifier' => 'order', 'name' => 'Order number', 'searchable' => 1 ) );
        $rows = ( new ticketsystemFields( new ticketsystemAccess( $this->admin() ) ) )->searchRows( array( 'cf_order' => 'A-1' ) );
        $this->assertSame( array( 'SearchField[cf_order]' ), array_column( $rows, 'name' ) );
        $this->assertSame( 'A-1', $rows[0]['value'] );
    }

    public function testCustomerGetsNoUserFieldInTheSearch()
    {
        $this->setIni( 'SearchSettings', 'Customers', 'enabled' );
        $this->makeField( array( 'identifier' => 'owner', 'name' => 'Owner', 'field_type' => 'user', 'searchable' => 1 ) );
        $customer = $this->customer();
        $this->actAs( $customer );
        $this->assertArrayNotHasKey( 'cf_owner', $this->spec( $customer )['filters'] );
        $this->assertSame( array(), ( new ticketsystemFields( new ticketsystemAccess( $customer ) ) )->searchRows( array( 'cf_owner' => 'me' ) ) );
        $this->assertArrayNotHasKey( 'cf_owner', ticketsystemReport::searchFilter( array( 'cf_owner' => 'me' ), $this->spec( $customer ) ) );
        $this->actAs( $this->admin() );
        $this->assertArrayHasKey( 'cf_owner', ticketsystemReport::searchFilter( array( 'cf_owner' => 'me' ), $this->spec( $this->admin() ) ) );
        $this->assertSame( array( 'SearchField[cf_owner]' ), array_column( ( new ticketsystemFields( new ticketsystemAccess( $this->admin() ) ) )->searchRows( array() ), 'name' ) );
    }
}
