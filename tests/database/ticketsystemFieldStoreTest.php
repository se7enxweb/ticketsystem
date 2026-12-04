<?php
/**
 * Custom field definitions and values: queue scope, reads, and the one write path with its rights and history.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemFieldStoreTest extends ticketsystemDatabaseTestCase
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

    private function idents( array $fields ): array
    {
        return array_map( function ( $f ) { return $f->attribute( 'identifier' ); }, $fields );
    }

    private function versionField( array $more = array() ): ticketsystemField
    {
        return $this->makeField( $more + array( 'identifier' => 'version', 'name' => 'Version', 'field_type' => 'choice',
            'options' => array( 'choices' => array( array( 'key' => '6_0', 'label' => '6.0' ), array( 'key' => '6_1', 'label' => '6.1' ) ) ) ) );
    }

    private function events( ticketsystemTicket $t, string $kind ): array
    {
        return array_values( array_map( function ( $e ) { return array( $e->attribute( 'old_value' ), $e->attribute( 'new_value' ) ); },
            ticketsystemEvent::fetchBy( array( 'ticket_id' => (int)$t->attribute( 'id' ), 'kind' => $kind ) ) ) );
    }

    public function testForQueueAppliesAndOrders()
    {
        $this->makeField( array( 'identifier' => 'every', 'position' => 2 ) );
        $this->makeField( array( 'identifier' => 'tech', 'position' => 1, 'categories' => '|technical|' ) );
        $this->makeField( array( 'identifier' => 'bill', 'position' => 0, 'categories' => '|billing|' ) );
        $this->assertSame( array( 'tech', 'every' ), $this->idents( ticketsystemField::forQueue( 'technical' ) ) );
        $this->assertSame( array( 'bill', 'every' ), $this->idents( ticketsystemField::forQueue( 'billing' ) ) );
        $this->assertSame( array( 'every' ), $this->idents( ticketsystemField::forQueue( 'general' ) ) );
    }

    public function testForQueueSkipsRetiredAndOptionallyStaffOnly()
    {
        $this->makeField( array( 'identifier' => 'open' ) );
        $this->makeField( array( 'identifier' => 'gone', 'retired' => 1 ) );
        $this->makeField( array( 'identifier' => 'inside', 'staff_only' => 1 ) );
        $this->assertSame( array( 'open', 'inside' ), $this->idents( ticketsystemField::forQueue( 'general' ) ) );
        $this->assertSame( array( 'open' ), $this->idents( ticketsystemField::forQueue( 'general', false ) ) );
        $this->assertCount( 3, ticketsystemField::all( true ) );
        $this->assertCount( 2, ticketsystemField::all() );
        $this->assertSame( 'cf_open', ticketsystemField::fetchByIdentifier( 'open' )->filterName() );
        $this->assertNull( ticketsystemField::fetchByIdentifier( 'nope' ) );
        $a = ticketsystemField::fetchByIdentifier( 'open' )->asArray();
        $this->assertIsArray( $a['options'] );
        $this->assertSame( array(), $a['category_list'] );
    }

    public function testForTicketAndForTickets()
    {
        $field = $this->versionField();
        $t1 = $this->openTicket( $this->admin() );
        $t2 = $this->openTicket( $this->admin() );
        $t3 = $this->openTicket( $this->admin() );
        $fid = (int)$field->attribute( 'id' );
        ticketsystemFieldValue::set( $t1->attribute( 'id' ), $fid, '6_0', $this->admin() );
        ticketsystemFieldValue::set( $t2->attribute( 'id' ), $fid, '6_1', $this->admin() );
        $one = ticketsystemFieldValue::forTicket( $t1->attribute( 'id' ) );
        $this->assertSame( array( $fid ), array_keys( $one ) );
        $this->assertSame( '6_0', $one[$fid]->attribute( 'value_text' ) );
        $many = ticketsystemFieldValue::forTickets( array( $t1->attribute( 'id' ), $t2->attribute( 'id' ), $t3->attribute( 'id' ) ) );
        $this->assertEqualsCanonicalizing( array( (int)$t1->attribute( 'id' ), (int)$t2->attribute( 'id' ) ), array_keys( $many ) );
        $this->assertSame( '6_1', $many[(int)$t2->attribute( 'id' )][$fid]->attribute( 'value_text' ) );
        $this->assertSame( array(), ticketsystemFieldValue::forTickets( array() ) );
    }

    public function testSetWritesValueAndHistory()
    {
        $field = $this->versionField();
        $t = $this->openTicket( $this->admin() );
        $r = ticketsystemFieldValue::set( $t->attribute( 'id' ), $field->attribute( 'id' ), '6_0', $this->admin() );
        $this->assertTrue( $r['ok'] );
        $this->assertTrue( $r['changed'] );
        $r = ticketsystemFieldValue::set( $t->attribute( 'id' ), $field->attribute( 'id' ), '6_1', (int)$this->admin()->attribute( 'contentobject_id' ) );
        $this->assertTrue( $r['ok'] );
        $this->assertSame( array( array( '', '6_0' ), array( '6_0', '6_1' ) ), $this->events( $t, 'cf_version' ) );
        $row = ticketsystemFieldValue::forTicket( $t->attribute( 'id' ) )[(int)$field->attribute( 'id' )];
        $this->assertSame( '|6_1|', $row->attribute( 'value_search' ) );
    }

    public function testSetInvalidValueIsAnError()
    {
        $field = $this->versionField();
        $t = $this->openTicket( $this->admin() );
        $r = ticketsystemFieldValue::set( $t->attribute( 'id' ), $field->attribute( 'id' ), 'zzz', $this->admin() );
        $this->assertFalse( $r['ok'] );
        $this->assertArrayHasKey( 'cf_version', $r['errors'] );
        $this->assertSame( array(), ticketsystemFieldValue::forTicket( $t->attribute( 'id' ) ) );
    }

    public function testSetSameValueWritesNothing()
    {
        $field = $this->versionField();
        $t = $this->openTicket( $this->admin() );
        ticketsystemFieldValue::set( $t->attribute( 'id' ), $field->attribute( 'id' ), '6_0', $this->admin() );
        $r = ticketsystemFieldValue::set( $t->attribute( 'id' ), $field->attribute( 'id' ), '6_0', $this->admin() );
        $this->assertTrue( $r['ok'] );
        $this->assertFalse( $r['changed'] );
        $this->assertCount( 1, $this->events( $t, 'cf_version' ) );
    }

    public function testSetRefusesStaffOnlyForCustomer()
    {
        $secret = $this->makeField( array( 'identifier' => 'secret', 'staff_only' => 1 ) );
        $owner = $this->makeField( array( 'identifier' => 'owner', 'field_type' => 'user' ) );
        $plain = $this->makeField( array( 'identifier' => 'plain' ) );
        $customer = $this->customer();
        $t = $this->openTicket( $customer );
        foreach ( array( $secret, $owner ) as $f )
        {
            $r = ticketsystemFieldValue::set( $t->attribute( 'id' ), $f->attribute( 'id' ), (string)self::ADMIN_ID, $customer );
            $this->assertFalse( $r['ok'] );
            $this->assertSame( 'You cannot change this field.', $r['message'] );
            $this->assertFalse( $r['changed'] );
        }
        $this->assertSame( array(), ticketsystemFieldValue::forTicket( $t->attribute( 'id' ) ) );
        $this->assertSame( array(), $this->events( $t, 'cf_secret' ) );
        $r = ticketsystemFieldValue::set( $t->attribute( 'id' ), $plain->attribute( 'id' ), 'hello', $customer );
        $this->assertTrue( $r['ok'] );
        $this->assertTrue( $r['changed'] );
        // staff may change the staff-only field
        $r = ticketsystemFieldValue::set( $t->attribute( 'id' ), $secret->attribute( 'id' ), 'x', $this->admin() );
        $this->assertTrue( $r['ok'] );
    }

    public function testSetRefusesCustomerOnClosedTicketAndForeignTicket()
    {
        $plain = $this->makeField( array( 'identifier' => 'plain' ) );
        $customer = $this->customer();
        $t = $this->openTicket( $customer );
        $closed = ticketsystemSettings::instance()->statusSet()->closed;
        $this->assertNotEmpty( $closed );
        $t->setAttribute( 'status', $closed[0] );
        $t->store();
        $r = ticketsystemFieldValue::set( $t->attribute( 'id' ), $plain->attribute( 'id' ), 'late', $customer );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'You cannot change this field.', $r['message'] );

        $other = $this->openTicket( $this->customer( 'o' ) );
        $r = ticketsystemFieldValue::set( $other->attribute( 'id' ), $plain->attribute( 'id' ), 'mine', $customer );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( array(), ticketsystemFieldValue::forTicket( $other->attribute( 'id' ) ) );
    }

    public function testSetRefusesRetiredAndOtherQueueField()
    {
        $retired = $this->makeField( array( 'identifier' => 'old', 'retired' => 1 ) );
        $billing = $this->makeField( array( 'identifier' => 'bill', 'categories' => '|billing|' ) );
        $t = $this->openTicket( $this->admin(), array( 'category' => 'general' ) );
        foreach ( array( $retired, $billing ) as $f )
        {
            $r = ticketsystemFieldValue::set( $t->attribute( 'id' ), $f->attribute( 'id' ), 'x', $this->admin() );
            $this->assertFalse( $r['ok'] );
        }
        $this->assertSame( array(), ticketsystemFieldValue::forTicket( $t->attribute( 'id' ) ) );
    }

    public function testSetEmptyDeletesRow()
    {
        $field = $this->makeField( array( 'identifier' => 'note' ) );
        $t = $this->openTicket( $this->admin() );
        ticketsystemFieldValue::set( $t->attribute( 'id' ), $field->attribute( 'id' ), 'abc', $this->admin() );
        $r = ticketsystemFieldValue::set( $t->attribute( 'id' ), $field->attribute( 'id' ), '', $this->admin() );
        $this->assertTrue( $r['ok'] );
        $this->assertTrue( $r['changed'] );
        $this->assertSame( array(), ticketsystemFieldValue::forTicket( $t->attribute( 'id' ) ) );
        $this->assertSame( array( array( '', 'abc' ), array( 'abc', '' ) ), $this->events( $t, 'cf_note' ) );
        $r = ticketsystemFieldValue::set( $t->attribute( 'id' ), $field->attribute( 'id' ), '', $this->admin() );
        $this->assertFalse( $r['changed'] );
    }

    public function testSetRefusesUntickingRequiredCheckbox()
    {
        $field = $this->makeField( array( 'identifier' => 'agree', 'name' => 'Agree', 'field_type' => 'checkbox', 'required' => 1 ) );
        // opened by its own customer: the admin is close to the hourly limit of new tickets in this class
        $t = $this->openTicket( $this->customer( 'agree' ) );
        $r = ticketsystemFieldValue::set( $t->attribute( 'id' ), $field->attribute( 'id' ), '1', $this->admin() );
        $this->assertTrue( $r['ok'], json_encode( $r ) );
        $r = ticketsystemFieldValue::set( $t->attribute( 'id' ), $field->attribute( 'id' ), '0', $this->admin() );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'Agree is required.', $r['errors']['cf_agree'] );
        $row = ticketsystemFieldValue::forTicket( $t->attribute( 'id' ) )[(int)$field->attribute( 'id' )];
        $this->assertSame( 1, (int)$row->attribute( 'value_int' ) );
        $this->assertCount( 1, $this->events( $t, 'cf_agree' ) );
    }

    public function testCountForField()
    {
        $field = $this->makeField( array( 'identifier' => 'note' ) );
        $this->assertSame( 0, ticketsystemFieldValue::countForField( $field->attribute( 'id' ) ) );
        foreach ( array( 'a', 'b' ) as $v )
            ticketsystemFieldValue::set( $this->openTicket( $this->admin() )->attribute( 'id' ), $field->attribute( 'id' ), $v, $this->admin() );
        $this->assertSame( 2, ticketsystemFieldValue::countForField( $field->attribute( 'id' ) ) );
    }
}
