<?php
/**
 * Custom field values when tickets are merged or split: the ticket that stays takes the values it lacks, a split
 * ticket starts with the values of the original.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemFieldMergeTest extends ticketsystemDatabaseTestCase
{
    /** The database is shared by the tests of a class: start every test without definitions and values. */
    protected function setUp(): void
    {
        parent::setUp();
        $db = eZDB::instance();
        $db->query( 'DELETE FROM ticketsystem_field_value' );
        $db->query( 'DELETE FROM ticketsystem_field' );
        ticketsystemField::forget();
        $this->makeField( array( 'identifier' => 'order', 'name' => 'Order number', 'categories' => '|technical|' ) );
        $this->makeField( array( 'identifier' => 'hint', 'name' => 'Hint', 'categories' => '|technical|' ) );
    }

    private function ticket( eZUser $customer ): ticketsystemTicket
    {
        $this->actAs( $customer );
        return $this->openTicket( $customer, array( 'category' => 'technical' ) );
    }

    private function reload( ticketsystemTicket $t ): ticketsystemTicket
    {
        return ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) );
    }

    private function setValues( ticketsystemTicket $t, eZUser $staff, array $values ): void
    {
        $this->actAs( $staff );
        $fields = new ticketsystemFields( new ticketsystemAccess( $staff ) );
        $r = $fields->save( $this->reload( $t ), $values, array_keys( $values ) );
        $this->assertTrue( $r['ok'], json_encode( $r['errors'] ) );
    }

    /** field identifier => value_text */
    private function stored( ticketsystemTicket $t ): array
    {
        $out = array();
        foreach ( ticketsystemFieldValue::forTicket( $t->attribute( 'id' ) ) as $fieldId => $row )
            $out[ticketsystemField::fetchByID( $fieldId )->attribute( 'identifier' )] = $row->attribute( 'value_text' );
        ksort( $out );
        return $out;
    }

    private function events( ticketsystemTicket $t, string $kind ): int
    {
        return count( ticketsystemEvent::fetchBy( array( 'ticket_id' => (int)$t->attribute( 'id' ), 'kind' => $kind ) ) );
    }

    private function merge( ticketsystemTicket $source, ticketsystemTicket $target ): void
    {
        $admin = $this->admin();
        $this->actAs( $admin );
        $r = ( new ticketsystemMerge( new ticketsystemAccess( $admin ) ) )->merge( $this->reload( $source ), $this->reload( $target ) );
        $this->assertTrue( $r['ok'], $r['message'] );
    }

    public function testMergeFillsEmptyField()
    {
        $customer = $this->customer();
        $staff = $this->staffUser();
        $source = $this->ticket( $customer );
        $target = $this->ticket( $customer );
        $this->setValues( $source, $staff, array( 'order' => 'A-100' ) );

        $this->merge( $source, $target );
        $this->assertSame( array( 'order' => 'A-100' ), $this->stored( $target ) );
        $this->assertSame( 1, $this->events( $target, 'cf_order' ) );
    }

    public function testMergeKeepsTargetValue()
    {
        $customer = $this->customer();
        $staff = $this->staffUser();
        $source = $this->ticket( $customer );
        $target = $this->ticket( $customer );
        $this->setValues( $source, $staff, array( 'order' => 'A-100', 'hint' => 'from source' ) );
        $this->setValues( $target, $staff, array( 'order' => 'B-200' ) );
        $before = $this->events( $target, 'cf_order' );

        $this->merge( $source, $target );
        $this->assertSame( array( 'hint' => 'from source', 'order' => 'B-200' ), $this->stored( $target ) );
        $this->assertSame( $before, $this->events( $target, 'cf_order' ), 'the kept value writes no event' );
        $this->assertSame( 1, $this->events( $target, 'cf_hint' ) );
    }

    public function testSplitCopiesValues()
    {
        $customer = $this->customer();
        $staff = $this->staffUser();
        $t = $this->ticket( $customer );
        $this->setValues( $t, $staff, array( 'order' => 'A-100', 'hint' => 'h' ) );
        $this->actAs( $customer );
        $r = ( new ticketsystemService( new ticketsystemAccess( $customer ) ) )->reply( $this->reload( $t ), 'Another matter' );
        $this->assertTrue( $r['ok'], $r['message'] );

        $admin = $this->admin();
        $this->actAs( $admin );
        $service = new ticketsystemMerge( new ticketsystemAccess( $admin ) );
        $ids = array_column( $service->splittable( $this->reload( $t ) ), 'id' );
        $this->assertCount( 1, $ids );
        $s = $service->split( $this->reload( $t ), $ids, 'Split off' );
        $this->assertTrue( $s['ok'], $s['message'] );

        $new = $s['ticket'];
        $this->assertSame( array( 'hint' => 'h', 'order' => 'A-100' ), $this->stored( $new ) );
        $this->assertSame( 0, $this->events( $new, 'cf_order' ) + $this->events( $new, 'cf_hint' ) );
        $this->assertSame( array( 'hint' => 'h', 'order' => 'A-100' ), $this->stored( $t ), 'the original keeps its values' );
    }
}
