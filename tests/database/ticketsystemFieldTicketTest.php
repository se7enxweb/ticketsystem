<?php
/**
 * Custom field values on an existing ticket: who sees which value, who may change it, saving from the ticket page, the
 * queue of the ticket, and the history of a change.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemFieldTicketTest extends ticketsystemDatabaseTestCase
{
    const SECRET = 'staff-only-value-7731';

    /** The database is shared by the tests of a class: start every test without definitions and values. */
    protected function setUp(): void
    {
        parent::setUp();
        $db = eZDB::instance();
        $db->query( 'DELETE FROM ticketsystem_field_value' );
        $db->query( 'DELETE FROM ticketsystem_field' );
        ticketsystemField::forget();
    }

    protected function tearDown(): void
    {
        unset( $_SERVER['REQUEST_METHOD'] );
        $_POST = array();
        parent::tearDown();
    }

    /** A choice field "Product version" and a staff-only text field, both for the queue `technical`. */
    private function fields(): void
    {
        $this->makeField( array( 'identifier' => 'version', 'name' => 'Product version', 'field_type' => 'choice', 'categories' => '|technical|',
            'options' => array( 'choices' => array( array( 'key' => '6_0', 'label' => '6.0' ), array( 'key' => '6_1', 'label' => '6.1' ) ) ) ) );
        $this->makeField( array( 'identifier' => 'internal', 'name' => 'Internal hint', 'categories' => '|technical|', 'staff_only' => 1 ) );
    }

    private function fieldsFor( eZUser $as ): ticketsystemFields
    {
        return new ticketsystemFields( new ticketsystemAccess( $as ) );
    }

    private function ticket( eZUser $customer ): ticketsystemTicket
    {
        $this->actAs( $customer );
        return $this->openTicket( $customer, array( 'category' => 'technical' ) );
    }

    /** Fresh copy of the ticket row (the services store on their own instances). */
    private function reload( ticketsystemTicket $t ): ticketsystemTicket
    {
        return ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) );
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

    /** identifier => display of ticketValues() */
    private function shown( eZUser $as, ticketsystemTicket $t ): array
    {
        $out = array();
        foreach ( $this->fieldsFor( $as )->ticketValues( $this->reload( $t ) ) as $v )
            $out[$v['identifier']] = $v['display'];
        return $out;
    }

    /** Staff fill in both fields. */
    private function staffFill( ticketsystemTicket $t, eZUser $staff, string $version = '6_0' ): void
    {
        $this->actAs( $staff );
        $r = $this->fieldsFor( $staff )->save( $this->reload( $t ), array( 'version' => $version, 'internal' => self::SECRET ), array( 'version', 'internal' ) );
        $this->assertTrue( $r['ok'], $r['message'] . ' ' . json_encode( $r['errors'] ) );
    }

    /**
     * Runs the view ticketsystem/view/<number> as the current user; with $post as a POST with a valid form token.
     *
     * @return array array( module, result )
     */
    private function runView( ticketsystemTicket $t, ?array $post = null ): array
    {
        $module = eZModule::exists( 'ticketsystem', array( dirname( __DIR__, 2 ) . '/modules' ) );
        $this->assertInstanceOf( 'eZModule', $module );
        // the command line has no session; the form token needs one, so the session counts as started for this call
        $started = new ReflectionProperty( 'eZSession', 'hasStarted' );
        $wasStarted = $started->getValue();
        $hadSession = isset( $_SESSION );
        $started->setValue( null, true );
        if ( !$hadSession )
            $_SESSION = array();
        if ( $post !== null )
        {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_POST = $post + array( ticketsystemFormToken::FIELD => ticketsystemFormToken::token() );
        }
        try
        {
            $result = $module->run( 'view', array( (string)$t->attribute( 'number' ) ) );
        }
        finally
        {
            unset( $_SERVER['REQUEST_METHOD'] );
            $_POST = array();
            $started->setValue( null, $wasStarted );
            if ( !$hadSession )
                unset( $_SESSION );
        }
        return array( $module, $result );
    }

    private function page( ticketsystemTicket $t ): string
    {
        list( , $result ) = $this->runView( $t );
        $this->assertIsArray( $result );
        $this->assertArrayHasKey( 'content', $result );
        return (string)$result['content'];
    }

    public function testCustomerSeesNoStaffOnlyField()
    {
        $this->fields();
        $customer = $this->customer();
        $staff = $this->staffUser();
        $t = $this->ticket( $customer );
        $this->staffFill( $t, $staff );

        $this->assertSame( array( 'version' => '6.0', 'internal' => self::SECRET ), $this->shown( $staff, $t ) );
        $this->assertSame( array( 'version' => '6.0' ), $this->shown( $customer, $t ) );
        $this->assertSame( array( 'version' ), array_column( $this->fieldsFor( $customer )->formRows( 'technical', array(), $this->reload( $t ) ), 'identifier' ) );
        $this->assertSame( array(), $this->fieldsFor( $this->customer( 'other' ) )->ticketValues( $this->reload( $t ) ), 'a reader who may not read the ticket sees nothing' );

        $this->actAs( $staff );
        $html = $this->page( $t );
        $this->assertStringContainsString( self::SECRET, $html, 'the page of staff shows the staff-only value' );
        $this->assertStringContainsString( 'id="ts-fields"', $html );

        $this->actAs( $customer );
        $html = $this->page( $t );
        $this->assertStringContainsString( 'id="ts-fields"', $html );
        $this->assertStringContainsString( 'Product version', $html );
        $this->assertStringNotContainsString( self::SECRET, $html );
        $this->assertStringNotContainsString( 'Internal hint', $html );
        $this->assertStringNotContainsString( 'TicketField[internal]', $html );
    }

    public function testCustomerChangesValue()
    {
        $this->fields();
        $customer = $this->customer();
        $staff = $this->staffUser();
        $t = $this->ticket( $customer );
        $this->staffFill( $t, $staff );

        $this->actAs( $customer );
        $r = $this->fieldsFor( $customer )->save( $this->reload( $t ), array( 'version' => '6_1' ), array( 'version' ) );
        $this->assertTrue( $r['ok'], json_encode( $r['errors'] ) );
        $this->assertSame( 'The fields were saved.', $r['message'] );
        $this->assertSame( array( 'internal' => self::SECRET, 'version' => '6_1' ), $this->stored( $t ) );

        // the same through the ticket page: POST, redirect to the card, then the page shows the value
        list( $module, ) = $this->runView( $t, array( 'TicketFieldsSave' => '1', 'TicketField' => array( 'version' => '6_0' ),
                                                      'TicketFieldSent' => array( 'version' => '1' ) ) );
        $this->assertStringEndsWith( '#ts-fields', (string)$module->redirectURI() );
        $this->assertSame( '6_0', $this->stored( $t )['version'] );
        $html = $this->page( $t );
        $this->assertMatchesRegularExpression( '/Product version.*6\.0/s', $html );
    }

    public function testInvalidValueOnTheTicketPageKeepsTheForm()
    {
        $this->makeField( array( 'identifier' => 'seats', 'name' => 'Seats', 'field_type' => 'number', 'categories' => '|technical|',
                                 'options' => array( 'min' => 1, 'max' => 10 ) ) );
        $customer = $this->customer();
        $t = $this->ticket( $customer );
        list( $module, $result ) = $this->runView( $t, array( 'TicketFieldsSave' => '1', 'TicketField' => array( 'seats' => '11' ),
                                                              'TicketFieldSent' => array( 'seats' => '1' ) ) );
        $this->assertSame( array(), $this->stored( $t ) );
        $this->assertIsArray( $result );
        $this->assertStringContainsString( 'value="11"', (string)$result['content'], 'the posted value stays in the form' );
        $this->assertStringContainsString( 'ts-cf-seats-error', (string)$result['content'] );
    }

    public function testCustomerOnClosedTicketCannotChange()
    {
        $this->fields();
        $customer = $this->customer();
        $staff = $this->staffUser();
        $t = $this->ticket( $customer );
        $this->staffFill( $t, $staff );
        $this->actAs( $this->admin() );
        $r = ( new ticketsystemService( new ticketsystemAccess( $this->admin() ) ) )->changeStatus( $this->reload( $t ), 'set', 'closed' );
        $this->assertTrue( $r['ok'], $r['message'] );

        $this->actAs( $customer );
        $fields = $this->fieldsFor( $customer );
        $this->assertSame( array(), $fields->editableFields( 'technical', $this->reload( $t ) ) );
        $r = $fields->save( $this->reload( $t ), array( 'version' => '6_1' ), array( 'version' ) );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'You cannot change these fields.', $r['message'] );
        $this->assertSame( '6_0', $this->stored( $t )['version'] );
        $this->assertSame( array( 'version' => '6.0' ), $this->shown( $customer, $t ), 'the values are still shown' );

        $html = $this->page( $t );
        $this->assertStringContainsString( 'Product version', $html );
        $this->assertStringNotContainsString( 'TicketFieldsSave', $html, 'no form on a closed ticket' );
    }

    public function testForgedStaffOnlyValueIgnored()
    {
        $this->fields();
        $this->makeField( array( 'identifier' => 'owner', 'name' => 'Owner', 'field_type' => 'user', 'categories' => '|technical|' ) );
        $customer = $this->customer();
        $staff = $this->staffUser();
        $t = $this->ticket( $customer );
        $this->staffFill( $t, $staff );
        $before = $this->events( $t, 'cf_internal' );

        $this->actAs( $customer );
        $r = $this->fieldsFor( $customer )->save( $this->reload( $t ), array( 'internal' => 'forged', 'owner' => (string)self::ADMIN_ID ),
                                                  array( 'internal', 'owner' ) );
        $this->assertTrue( $r['ok'] );
        $this->assertSame( 'Nothing changed.', $r['message'] );

        // and through the ticket page
        $this->runView( $t, array( 'TicketFieldsSave' => '1', 'TicketField' => array( 'version' => '6_1', 'internal' => 'forged' ),
                                   'TicketFieldSent' => array( 'version' => '1', 'internal' => '1' ) ) );
        $this->assertSame( array( 'internal' => self::SECRET, 'version' => '6_1' ), $this->stored( $t ) );
        $this->assertSame( $before, $this->events( $t, 'cf_internal' ) );
        $this->assertSame( 0, $this->events( $t, 'cf_owner' ) );
    }

    public function testQueueMoveHidesAndKeepsValue()
    {
        $this->fields();
        $customer = $this->customer();
        $staff = $this->staffUser();
        $t = $this->ticket( $customer );
        $this->staffFill( $t, $staff );
        $service = new ticketsystemService( new ticketsystemAccess( $this->admin() ) );
        $this->actAs( $this->admin() );

        $this->assertTrue( $service->changeQueue( $this->reload( $t ), 'billing' )['ok'] );
        $this->assertSame( array(), $this->shown( $staff, $t ) );
        $this->assertSame( array(), $this->fieldsFor( $staff )->formRows( 'billing', array(), $this->reload( $t ) ) );
        // a value sent for a field of the other queue is ignored
        $this->actAs( $staff );
        $this->fieldsFor( $staff )->save( $this->reload( $t ), array( 'version' => '6_1' ), array( 'version' ) );
        $this->assertSame( array( 'internal' => self::SECRET, 'version' => '6_0' ), $this->stored( $t ), 'the values are kept' );

        $this->actAs( $this->admin() );
        $this->assertTrue( $service->changeQueue( $this->reload( $t ), 'technical' )['ok'] );
        $this->assertSame( array( 'version' => '6.0', 'internal' => self::SECRET ), $this->shown( $staff, $t ) );
    }

    public function testHistoryShowsFieldChange()
    {
        $this->fields();
        $customer = $this->customer();
        $staff = $this->staffUser();
        $t = $this->ticket( $customer );
        $this->staffFill( $t, $staff, '6_0' );
        $this->staffFill( $t, $staff, '6_1' );

        $rows = array_values( array_filter( ( new ticketsystemService( new ticketsystemAccess( $staff ) ) )->history( $this->reload( $t ) ),
            function ( $h ) { return $h['kind'] === 'field' && $h['field'] === 'Product version'; } ) );
        $this->assertCount( 2, $rows );
        $this->assertSame( array( '', '6.0' ), array( $rows[0]['old'], $rows[0]['new'] ) );
        $this->assertSame( array( '6.0', '6.1' ), array( $rows[1]['old'], $rows[1]['new'] ) );
        $this->assertSame( (string)$staff->contentObject()->attribute( 'name' ), $rows[1]['actor'] );
        $this->assertGreaterThan( 0, $rows[1]['created'] );
        $this->assertSame( array(), ( new ticketsystemService( new ticketsystemAccess( $customer ) ) )->history( $this->reload( $t ) ) );

        // a deleted definition is named by its identifier
        eZDB::instance()->query( "DELETE FROM ticketsystem_field WHERE identifier = 'version'" );
        ticketsystemField::forget();
        $names = array_column( ( new ticketsystemService( new ticketsystemAccess( $staff ) ) )->history( $this->reload( $t ) ), 'field' );
        $this->assertContains( 'version', $names );

        // the admin entry renders the change
        $tpl = eZTemplate::factory();
        $tpl->setVariable( 'event', $rows[1] );
        $html = $tpl->fetch( 'extension/ticketsystem/design/admin4/templates/ticketsystem/parts/event.tpl' );
        $this->assertStringContainsString( 'changed Product version', $html );
        $this->assertStringContainsString( '6.0 &rarr; 6.1', $html );
    }

    public function testSaveWithoutChangeWritesNoEvent()
    {
        $this->fields();
        $customer = $this->customer();
        $staff = $this->staffUser();
        $t = $this->ticket( $customer );
        $this->staffFill( $t, $staff );
        $count = $this->events( $t, 'cf_version' ) + $this->events( $t, 'cf_internal' );
        $r = $this->fieldsFor( $staff )->save( $this->reload( $t ), array( 'version' => '6_0', 'internal' => self::SECRET ), array( 'version', 'internal' ) );
        $this->assertTrue( $r['ok'] );
        $this->assertSame( 'Nothing changed.', $r['message'] );
        $this->assertSame( $count, $this->events( $t, 'cf_version' ) + $this->events( $t, 'cf_internal' ) );
    }
}
