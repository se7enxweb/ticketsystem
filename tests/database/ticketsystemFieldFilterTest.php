<?php
/**
 * Custom field filters of the staff list: the conditions they add, the cut at the configured limit, and the reader's
 * scope around them.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemFieldFilterTest extends ticketsystemDatabaseTestCase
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

    private function desk( eZUser $as ): ticketsystemDesk
    {
        return new ticketsystemDesk( new ticketsystemAccess( $as ) );
    }

    private function versionField( array $more = array() ): ticketsystemField
    {
        return $this->makeField( $more + array( 'identifier' => 'version', 'name' => 'Product version', 'field_type' => 'choice', 'searchable' => 1,
            'options' => array( 'choices' => array( array( 'key' => '6_0', 'label' => '6.0' ), array( 'key' => '6_1', 'label' => '6.1' ) ) ) ) );
    }

    private function dueField(): ticketsystemField
    {
        return $this->makeField( array( 'identifier' => 'due', 'name' => 'Due', 'field_type' => 'date', 'searchable' => 1 ) );
    }

    /** A ticket of $as holding $value for $field. */
    private function ticketWith( eZUser $as, ticketsystemField $field, string $value ): ticketsystemTicket
    {
        $t = $this->openTicket( $as );
        $r = ticketsystemFieldValue::set( (int)$t->attribute( 'id' ), (int)$field->attribute( 'id' ), $value, $this->admin() );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r ) );
        return $t;
    }

    private function ids( array $page ): array
    {
        $ids = array_map( function ( $t ) { return (int)$t->attribute( 'id' ); }, $page['tickets'] );
        sort( $ids );
        return $ids;
    }

    public function testFilterByChoice()
    {
        $field = $this->versionField();
        $customer = $this->customer();
        $this->actAs( $customer );
        $a = $this->ticketWith( $customer, $field, '6_0' );
        $b = $this->ticketWith( $customer, $field, '6_1' );
        $this->openTicket( $customer );
        $this->actAs( $this->admin() );
        $page = $this->desk( $this->admin() )->page( array( 'cf_version' => '6_1', 'status' => 'all' ), 'created', 'desc', 0, 25 );
        $this->assertSame( array( (int)$b->attribute( 'id' ) ), $this->ids( $page ) );
        $this->assertSame( 1, $page['total'] );
        $this->assertNotSame( (int)$a->attribute( 'id' ), $this->ids( $page )[0] );
    }

    public function testFilterByDateRange()
    {
        $field = $this->dueField();
        $customer = $this->customer();
        $this->actAs( $customer );
        $in = $this->ticketWith( $customer, $field, '2026-12-15' );
        $this->ticketWith( $customer, $field, '2027-01-02' );
        $this->ticketWith( $customer, $field, '2026-11-30' );
        $this->actAs( $this->admin() );
        $desk = $this->desk( $this->admin() );
        $page = $desk->page( array( 'cf_due' => '2026-12-01..2026-12-31', 'status' => 'all' ), 'created', 'desc', 0, 25 );
        $this->assertSame( array( (int)$in->attribute( 'id' ) ), $this->ids( $page ) );
        $this->assertSame( 2, $desk->page( array( 'cf_due' => '2026-12-01..', 'status' => 'all' ), 'created', 'desc', 0, 25 )['total'] );
    }

    public function testInvalidFilterValueIgnored()
    {
        $field = $this->dueField();
        $customer = $this->customer();
        $this->actAs( $customer );
        $this->ticketWith( $customer, $field, '2026-12-15' );
        $this->openTicket( $customer );
        $this->actAs( $this->admin() );
        $desk = $this->desk( $this->admin() );
        $spec = $desk->spec();
        $this->assertArrayHasKey( 'cf_due', $spec['filters'] );
        $with = ticketsystemDesk::filter( array( 'cf_due' => 'yesterday', 'status' => 'all' ), $spec );
        $without = ticketsystemDesk::filter( array( 'status' => 'all' ), $spec );
        $this->assertSame( array( 'status' => 'all' ), $with['filter'] );
        $this->assertSame( $desk->page( $without['filter'], 'created', 'desc', 0, 25 )['total'],
                           $desk->page( $with['filter'], 'created', 'desc', 0, 25 )['total'] );
        $this->assertGreaterThanOrEqual( 2, $desk->page( $with['filter'], 'created', 'desc', 0, 25 )['total'] );
        $this->assertFalse( $desk->truncated() );
    }

    public function testBroadFilterIsCut()
    {
        $field = $this->versionField();
        $customer = $this->customer();
        $this->actAs( $customer );
        $ids = array();
        for ( $i = 0; $i < 3; $i++ )
            $ids[] = (int)$this->ticketWith( $customer, $field, '6_1' )->attribute( 'id' );
        $this->actAs( $this->admin() );
        $this->setIni( 'FieldSettings', 'MaxFilterMatches', '2' );
        $desk = $this->desk( $this->admin() );
        $page = $desk->page( array( 'cf_version' => '6_1', 'status' => 'all' ), 'created', 'desc', 0, 25 );
        $this->assertSame( array( $ids[1], $ids[2] ), $this->ids( $page ), 'the newest matches stay' );
        $this->assertTrue( $desk->truncated() );
        $this->setIni( 'FieldSettings', 'MaxFilterMatches', '3' );
        $desk = $this->desk( $this->admin() );
        $this->assertSame( 3, $desk->page( array( 'cf_version' => '6_1', 'status' => 'all' ), 'created', 'desc', 0, 25 )['total'] );
        $this->assertFalse( $desk->truncated() );
    }

    public function testRetiredFieldFilterDropped()
    {
        $field = $this->versionField();
        $customer = $this->customer();
        $this->actAs( $customer );
        $this->ticketWith( $customer, $field, '6_0' );
        $this->ticketWith( $customer, $field, '6_1' );
        $this->actAs( $this->admin() );
        $field->setAttribute( 'retired', 1 );
        $field->store();
        ticketsystemField::forget();
        $desk = $this->desk( $this->admin() );
        $this->assertArrayNotHasKey( 'cf_version', $desk->spec()['filters'] );
        $all = $desk->page( array( 'status' => 'all' ), 'created', 'desc', 0, 25 )['total'];
        $this->assertSame( $all, $desk->page( array( 'cf_version' => '6_1', 'status' => 'all' ), 'created', 'desc', 0, 25 )['total'] );
        $this->assertFalse( $desk->truncated() );
    }

    public function testStaffOnlyFieldIsNotAFilterForCustomers()
    {
        $field = $this->versionField( array( 'staff_only' => 1 ) );
        $customer = $this->customer();
        $this->actAs( $customer );
        $this->ticketWith( $customer, $field, '6_0' );
        $this->ticketWith( $customer, $field, '6_1' );
        $desk = $this->desk( $customer );
        $this->assertArrayNotHasKey( 'cf_version', $desk->spec()['filters'] );
        $this->assertSame( 2, $desk->page( array( 'cf_version' => '6_1', 'status' => 'all' ), 'created', 'desc', 0, 25 )['total'] );
        $this->actAs( $this->admin() );
        $this->assertArrayHasKey( 'cf_version', $this->desk( $this->admin() )->spec()['filters'] );
    }

    public function testNotSearchableFieldIsNoFilter()
    {
        $this->versionField( array( 'searchable' => 0 ) );
        $this->assertArrayNotHasKey( 'cf_version', $this->desk( $this->admin() )->spec()['filters'] );
    }

    public function testFilterStaysInScope()
    {
        $field = $this->versionField();
        $one = $this->customer( 'one' );
        $two = $this->customer( 'two' );
        $this->actAs( $one );
        $this->ticketWith( $one, $field, '6_1' );
        $this->actAs( $two );
        $mine = $this->ticketWith( $two, $field, '6_1' );
        $page = $this->desk( $two )->page( array( 'cf_version' => '6_1', 'status' => 'all' ), 'created', 'desc', 0, 25 );
        $this->assertSame( array( (int)$mine->attribute( 'id' ) ), $this->ids( $page ) );
        $this->assertSame( 1, $page['total'] );
    }

    public function testFilterRowsForTheFilterBar()
    {
        $this->versionField();
        $this->dueField();
        $fields = new ticketsystemFields( new ticketsystemAccess( $this->admin() ) );
        $rows = $fields->filterRows( array( 'cf_version' => '6_1' ) );
        $this->assertSame( array( 'Filter[cf_version]', 'Filter[cf_due]' ), array_column( $rows, 'name' ) );
        $this->assertSame( '6_1', $rows[0]['value'] );
        $this->assertSame( array( '6_0' => '6.0', '6_1' => '6.1' ), $rows[0]['choices'] );
        $this->assertSame( '', $rows[1]['value'] );
    }
}
