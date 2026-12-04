<?php
/**
 * The fetch functions for custom fields: the definitions a user may see, the values of a readable ticket, and the
 * values carried by the rows of the search fetch.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemFieldFetchTest extends ticketsystemDatabaseTestCase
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

    private function setValue( ticketsystemTicket $t, ticketsystemField $f, string $value ): void
    {
        $r = ticketsystemFieldValue::set( (int)$t->attribute( 'id' ), (int)$f->attribute( 'id' ), $value, $this->admin() );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r ) );
    }

    private function twoFields(): array
    {
        return array( $this->makeField( array( 'identifier' => 'order', 'name' => 'Order number', 'searchable' => 1 ) ),
                      $this->makeField( array( 'identifier' => 'internal', 'name' => 'Internal', 'staff_only' => 1, 'searchable' => 1 ) ) );
    }

    public function testTicketFieldsOfUnreadableTicketIsFalse()
    {
        list( $open ) = $this->twoFields();
        $owner = $this->customer( 'a' );
        $other = $this->customer( 'b' );
        $this->actAs( $owner );
        $t = $this->openTicket( $owner );
        $this->setValue( $t, $open, 'A-1' );
        $this->actAs( $other );
        $this->assertFalse( ticketsystemFunctionCollection::ticketFields( (int)$t->attribute( 'id' ) )['result'] );
        $this->assertFalse( ticketsystemFunctionCollection::ticketFields( 999999 )['result'] );
    }

    public function testCustomerFetchesOnlyVisibleValues()
    {
        list( $open, $secret ) = $this->twoFields();
        $customer = $this->customer();
        $this->actAs( $customer );
        $t = $this->openTicket( $customer );
        $this->setValue( $t, $open, 'A-1' );
        $this->setValue( $t, $secret, 'hidden-77' );
        $rows = ticketsystemFunctionCollection::ticketFields( (int)$t->attribute( 'id' ) )['result'];
        $this->assertSame( array( 'order' ), array_column( $rows, 'identifier' ) );
        $this->assertStringNotContainsString( 'hidden-77', json_encode( $rows ) );
        $this->actAs( $this->admin() );
        $rows = ticketsystemFunctionCollection::ticketFields( (int)$t->attribute( 'id' ) )['result'];
        $this->assertSame( array( 'order', 'internal' ), array_column( $rows, 'identifier' ) );
        $this->assertSame( 'hidden-77', $rows[1]['value_text'] );
    }

    public function testFieldsFetchListsVisibleDefinitions()
    {
        $this->makeField( array( 'identifier' => 'order', 'name' => 'Order number' ) );
        $this->makeField( array( 'identifier' => 'internal', 'name' => 'Internal', 'staff_only' => 1 ) );
        $this->makeField( array( 'identifier' => 'billing_only', 'categories' => 'billing' ) );
        $this->makeField( array( 'identifier' => 'old', 'retired' => 1 ) );
        $customer = $this->customer();
        $this->actAs( $customer );
        $this->assertSame( array( 'order', 'billing_only' ), array_column( ticketsystemFunctionCollection::fields()['result'], 'identifier' ) );
        $this->assertSame( array( 'order' ), array_column( ticketsystemFunctionCollection::fields( 'general' )['result'], 'identifier' ) );
        $this->actAs( $this->admin() );
        $this->assertSame( array( 'order', 'internal', 'billing_only' ), array_column( ticketsystemFunctionCollection::fields()['result'], 'identifier' ) );
        $this->assertSame( array( 'order', 'internal' ), array_column( ticketsystemFunctionCollection::fields( 'general' )['result'], 'identifier' ) );
        $this->actAs( eZUser::fetch( eZUser::anonymousId() ) );
        $this->assertFalse( ticketsystemFunctionCollection::fields()['result'] );
    }

    public function testSearchFetchRowsCarryFields()
    {
        $this->setIni( 'SearchSettings', 'Customers', 'enabled' );
        list( $open, $secret ) = $this->twoFields();
        $customer = $this->customer();
        $this->actAs( $customer );
        $a = $this->openTicket( $customer, array( 'subject' => 'Zebra one' ) );
        $b = $this->openTicket( $customer, array( 'subject' => 'Zebra two' ) );
        $this->setValue( $a, $open, 'A-1' );
        $this->setValue( $a, $secret, 'hidden-77' );
        $this->setValue( $b, $open, 'B-2' );
        $result = ticketsystemFunctionCollection::fetchSearch( array( 'q' => 'zebra', 'status' => 'all', 'cf_order' => 'A-1' ) )['result'];
        $this->assertSame( 1, $result['total'] );
        $fields = $result['tickets'][0]['fields'];
        $this->assertSame( array( 'order' ), array_column( $fields, 'identifier' ) );
        $this->assertSame( 'A-1', $fields[0]['value_text'] );
        $this->assertStringNotContainsString( 'hidden-77', json_encode( $result ) );

        $both = ticketsystemFunctionCollection::fetchSearch( array( 'q' => 'zebra', 'status' => 'all' ) )['result'];
        $this->assertSame( 2, $both['total'] );
        foreach ( $both['tickets'] as $row )
            $this->assertSame( array( 'order' ), array_column( $row['fields'], 'identifier' ) );

        $this->actAs( $this->admin() );
        $staff = ticketsystemFunctionCollection::fetchSearch( array( 'q' => 'zebra', 'status' => 'all', 'cf_order' => 'A-1' ) )['result'];
        $this->assertSame( array( 'order', 'internal' ), array_column( $staff['tickets'][0]['fields'], 'identifier' ) );
        $this->assertSame( 'hidden-77', $staff['tickets'][0]['fields'][1]['value_text'] );
    }
}
