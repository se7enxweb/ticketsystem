<?php
/**
 * Managing custom field definitions: rights, identifier rules, fields in use, queues.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemFieldAdminTest extends ticketsystemDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $db = eZDB::instance();
        $db->query( 'DELETE FROM ticketsystem_field_value' );
        $db->query( 'DELETE FROM ticketsystem_field' );
        ticketsystemField::forget();
    }

    private function adminService(): ticketsystemFieldAdmin
    {
        return new ticketsystemFieldAdmin( new ticketsystemAccess( $this->admin() ), new ticketsystemSettings( array(
            'CategorySettings' => array( 'Categories' => array( 'general' => 'General question', 'technical' => 'Technical problem', 'billing' => 'Billing' ) ) ) ) );
    }

    private function input( array $more = array() ): array
    {
        return $more + array( 'identifier' => 'product', 'name' => 'Product', 'field_type' => 'text' );
    }

    private function choiceInput( array $more = array() ): array
    {
        return $more + array( 'identifier' => 'version', 'name' => 'Version', 'field_type' => 'choice',
                              'choices_text' => "a=Alpha\nb=Beta" );
    }

    public function testSaveCreatesField()
    {
        $r = $this->adminService()->save( 0, $this->input( array( 'required' => 1, 'position' => 3, 'categories' => array( 'general' ) ) ) );
        $this->assertTrue( $r['ok'], json_encode( $r['errors'] ) );
        $f = ticketsystemField::fetchByIdentifier( 'product' );
        $this->assertNotNull( $f );
        $this->assertSame( (int)$f->attribute( 'id' ), (int)$r['field']->attribute( 'id' ) );
        $this->assertSame( '|general|', $f->attribute( 'categories' ) );
        $this->assertSame( 1, (int)$f->attribute( 'required' ) );
        $this->assertSame( 3, (int)$f->attribute( 'position' ) );
        $this->assertGreaterThan( 0, (int)$f->attribute( 'created' ) );
        $this->assertSame( (int)$this->admin()->attribute( 'contentobject_id' ), (int)$f->attribute( 'modified_by' ) );
        $this->assertCount( 1, ticketsystemField::all() );
    }

    public function testSaveChangesFieldButKeepsIdentifier()
    {
        $id = (int)$this->adminService()->save( 0, $this->input() )['field']->attribute( 'id' );
        $r = $this->adminService()->save( $id, $this->input( array( 'identifier' => 'other', 'name' => 'Renamed' ) ) );
        $this->assertTrue( $r['ok'] );
        $f = ticketsystemField::fetchByID( $id );
        $this->assertSame( 'product', $f->attribute( 'identifier' ) );
        $this->assertSame( 'Renamed', $f->attribute( 'name' ) );
        $this->assertCount( 1, ticketsystemField::all() );
    }

    public function testSaveUnknownIdRefused()
    {
        $r = $this->adminService()->save( 99999, $this->input() );
        $this->assertFalse( $r['ok'] );
        $this->assertNull( $r['field'] );
    }

    public function testInvalidIdentifierRefused()
    {
        $r = $this->adminService()->save( 0, $this->input( array( 'identifier' => '1st-version' ) ) );
        $this->assertFalse( $r['ok'] );
        $this->assertArrayHasKey( 'identifier', $r['errors'] );
        $this->assertCount( 0, ticketsystemField::all( true ) );
    }

    public function testDuplicateIdentifierRefused()
    {
        $this->assertTrue( $this->adminService()->save( 0, $this->input() )['ok'] );
        $r = $this->adminService()->save( 0, $this->input( array( 'name' => 'Second' ) ) );
        $this->assertFalse( $r['ok'] );
        $this->assertArrayHasKey( 'identifier', $r['errors'] );
        $this->assertCount( 1, ticketsystemField::all( true ) );
    }

    public function testTypeChangeOfFieldInUseRefused()
    {
        $field = $this->adminService()->save( 0, $this->choiceInput() )['field'];
        $t = $this->openTicket( $this->admin() );
        ticketsystemFieldValue::set( $t->attribute( 'id' ), $field->attribute( 'id' ), 'a', $this->admin() );
        $r = $this->adminService()->save( (int)$field->attribute( 'id' ), $this->input( array( 'identifier' => 'version', 'field_type' => 'text' ) ) );
        $this->assertFalse( $r['ok'] );
        $this->assertArrayHasKey( 'field_type', $r['errors'] );
        $this->assertSame( 'choice', ticketsystemField::fetchByID( $field->attribute( 'id' ) )->attribute( 'field_type' ) );
        $lost = $this->adminService()->save( (int)$field->attribute( 'id' ), $this->choiceInput( array( 'choices_text' => 'b=Beta' ) ) );
        $this->assertArrayHasKey( 'choices', $lost['errors'] );
    }

    public function testDeleteFieldInUseRetires()
    {
        $field = $this->adminService()->save( 0, $this->choiceInput() )['field'];
        $t = $this->openTicket( $this->admin() );
        ticketsystemFieldValue::set( $t->attribute( 'id' ), $field->attribute( 'id' ), 'a', $this->admin() );
        $r = $this->adminService()->delete( (int)$field->attribute( 'id' ) );
        $this->assertTrue( $r['ok'] );
        $this->assertSame( 'The field has values; it was retired instead.', $r['message'] );
        $this->assertSame( 1, (int)ticketsystemField::fetchByID( $field->attribute( 'id' ) )->attribute( 'retired' ) );
        $this->assertSame( 1, ticketsystemFieldValue::countForField( $field->attribute( 'id' ) ) );
    }

    public function testDeleteUnusedFieldDeletes()
    {
        $field = $this->adminService()->save( 0, $this->input() )['field'];
        $r = $this->adminService()->delete( (int)$field->attribute( 'id' ) );
        $this->assertTrue( $r['ok'] );
        $this->assertSame( 'The field was deleted.', $r['message'] );
        $this->assertNull( ticketsystemField::fetchByID( $field->attribute( 'id' ) ) );
        $this->assertCount( 0, ticketsystemField::all( true ) );
    }

    public function testStaffWithoutPolicyCannotChange()
    {
        $field = $this->makeField( array( 'identifier' => 'keep' ) );
        $id = (int)$field->attribute( 'id' );
        $svc = new ticketsystemFieldAdmin( new ticketsystemAccess( $this->staffUser() ), new ticketsystemSettings( array() ) );
        $this->assertFalse( $svc->mayManage() );
        foreach ( array( $svc->save( 0, $this->input() ), $svc->save( $id, $this->input( array( 'name' => 'X' ) ) ),
                         $svc->delete( $id ), $svc->retire( $id ) ) as $r )
        {
            $this->assertFalse( $r['ok'] );
            $this->assertSame( 'You cannot change custom fields.', $r['message'] );
        }
        $this->assertSame( 'keep', ticketsystemField::fetchByID( $id )->attribute( 'name' ) );
        $this->assertSame( 0, (int)ticketsystemField::fetchByID( $id )->attribute( 'retired' ) );
        $this->assertCount( 1, $svc->rows() );
        $this->assertTrue( $this->adminService()->mayManage() );
    }

    public function testUnknownQueueIsDropped()
    {
        $r = $this->adminService()->save( 0, $this->input( array( 'categories' => array( 'general', 'gone' ) ) ) );
        $this->assertTrue( $r['ok'] );
        $this->assertSame( '|general|', $r['field']->attribute( 'categories' ) );

        $r = $this->adminService()->save( 0, $this->input( array( 'identifier' => 'orphan', 'categories' => array( 'gone' ) ) ) );
        $this->assertTrue( $r['ok'] );
        $this->assertNotContains( 'orphan', array_map( function ( $f ) { return $f->attribute( 'identifier' ); }, ticketsystemField::forQueue( 'general' ) ) );
        $rows = array_column( $this->adminService()->rows(), null, 'identifier' );
        $this->assertSame( 'none', $rows['orphan']['scope'] );
        $this->assertSame( array(), $rows['orphan']['categories'] );
        $this->assertSame( 'queues', $rows['product']['scope'] );
    }

    public function testRetireAndRestore()
    {
        $field = $this->adminService()->save( 0, $this->input() )['field'];
        $id = (int)$field->attribute( 'id' );
        $this->assertTrue( $this->adminService()->retire( $id )['ok'] );
        $this->assertSame( 1, (int)ticketsystemField::fetchByID( $id )->attribute( 'retired' ) );
        $this->assertCount( 0, ticketsystemField::all() );
        $this->assertTrue( $this->adminService()->retire( $id, false )['ok'] );
        $this->assertSame( 0, (int)ticketsystemField::fetchByID( $id )->attribute( 'retired' ) );
        $this->assertFalse( $this->adminService()->retire( 99999 )['ok'] );
    }

    public function testRows()
    {
        $this->makeField( array( 'identifier' => 'every', 'name' => 'Every', 'position' => 2, 'required' => 1 ) );
        $this->makeField( array( 'identifier' => 'tech', 'name' => 'Tech', 'position' => 1, 'categories' => '|technical|', 'retired' => 1 ) );
        $this->makeField( array( 'identifier' => 'bill', 'name' => 'Bill', 'position' => 0, 'categories' => '|billing|', 'staff_only' => 1 ) );
        $svc = $this->adminService();
        $rows = $svc->rows();
        $this->assertSame( array( 'bill', 'tech', 'every' ), array_column( $rows, 'identifier' ) );
        $this->assertSame( array( 'id', 'identifier', 'name', 'type', 'categories', 'scope', 'required', 'staff_only', 'searchable', 'retired', 'position', 'values' ),
            array_keys( $rows[0] ) );
        $this->assertSame( array( 'Billing' ), $rows[0]['categories'] );
        $this->assertSame( 'all', $rows[2]['scope'] );
        $this->assertSame( array( 'bill', 'every' ), array_column( $svc->rows( 'billing' ), 'identifier' ) );
        $this->assertSame( array( 'every' ), array_column( $svc->rows( 'general' ), 'identifier' ) );
    }
}
