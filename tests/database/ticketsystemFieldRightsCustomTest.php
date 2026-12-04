<?php
/**
 * Field rules for custom fields: a hidden field is left out of the read and refused on every user path, a rule never
 * widens a staff-only field, a read-only field cannot be changed, a required field holds up a chosen status change,
 * and a system write is not governed.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemFieldRightsCustomTest extends ticketsystemDatabaseTestCase
{
    /** @var eZRole */
    private $support;

    protected function setUp(): void
    {
        parent::setUp();
        $db = eZDB::instance();
        $db->query( 'DELETE FROM ticketsystem_field_rule' );
        $db->query( 'DELETE FROM ticketsystem_transition' );
        $db->query( 'DELETE FROM ticketsystem_field_value' );
        $db->query( 'DELETE FROM ticketsystem_field' );
        ticketsystemField::forget();
        ticketsystemRules::reset();
        $this->support = new eZRole( array( 'name' => 'ts-support-' . bin2hex( random_bytes( 3 ) ) ) );
        $this->support->store();
    }

    protected function tearDown(): void
    {
        $db = eZDB::instance();
        $db->query( 'DELETE FROM ticketsystem_field_rule' );
        $db->query( 'DELETE FROM ticketsystem_field_value' );
        ticketsystemRules::reset();
        unset( $_SERVER['REQUEST_METHOD'] );
        $_POST = array();
        parent::tearDown();
    }

    private function fieldRule( $role, string $queue, string $status, string $field, string $mode ): void
    {
        $roleId = $role instanceof eZRole ? (int)$role->attribute( 'id' ) : (int)$role;
        ticketsystemFieldRule::make( array( 'role_id' => $roleId, 'queue' => $queue, 'status' => $status, 'field_key' => $field,
            'field_mode' => $mode, 'modified' => time(), 'modified_by' => self::ADMIN_ID ) )->store();
        ticketsystemRules::reset();
    }

    private function agent( string $label = 'agent' ): eZUser
    {
        $user = $this->staffUser( $label );
        $this->support->assignToUser( (int)$user->attribute( 'contentobject_id' ) );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( (int)$user->attribute( 'contentobject_id' ) );
        return $user;
    }

    private function customerRoleId(): int
    {
        return (int)eZRole::fetchByName( ticketsystemInstaller::CUSTOMER_ROLE )->attribute( 'id' );
    }

    private function service( eZUser $user ): ticketsystemService
    {
        $this->actAs( $user );
        return new ticketsystemService( new ticketsystemAccess( eZUser::fetch( (int)$user->attribute( 'contentobject_id' ) ) ) );
    }

    private function fieldsFor( eZUser $user ): ticketsystemFields
    {
        return new ticketsystemFields( new ticketsystemAccess( eZUser::fetch( (int)$user->attribute( 'contentobject_id' ) ) ) );
    }

    private function contract( array $more = array() ): ticketsystemField
    {
        return $this->makeField( $more + array( 'identifier' => 'contract', 'name' => 'Contract', 'categories' => '|technical|' ) );
    }

    private function ticketIn( string $status = 'open', ?eZUser $opener = null ): ticketsystemTicket
    {
        $t = $this->openTicket( $opener ?: $this->customer( 'opener' ), array( 'category' => 'technical' ) );
        $t->setAttribute( 'status', $status );
        $t->store();
        return $this->reload( $t );
    }

    private function reload( ticketsystemTicket $t ): ticketsystemTicket
    {
        return ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) );
    }

    /** A value stored by the system, whatever the rules say. */
    private function seed( ticketsystemTicket $t, ticketsystemField $f, string $text ): void
    {
        $field = $f->asArray();
        $norm = ticketsystemFieldType::normalise( $field, $text, array( 'sent' => true, 'textarea_max' => 5000 ) );
        ticketsystemFieldValue::write( $t, $field, $norm, self::ADMIN_ID, false );
    }

    private function stored( ticketsystemTicket $t, ticketsystemField $f ): string
    {
        $rows = ticketsystemFieldValue::forTicket( $t->attribute( 'id' ) );
        $id = (int)$f->attribute( 'id' );
        return isset( $rows[$id] ) ? (string)$rows[$id]->attribute( 'value_text' ) : '';
    }

    private function shown( eZUser $as, ticketsystemTicket $t ): array
    {
        return array_column( $this->fieldsFor( $as )->ticketValues( $this->reload( $t ) ), 'identifier' );
    }

    private function runView( ticketsystemTicket $t, array $post ): array
    {
        $module = eZModule::exists( 'ticketsystem', array( dirname( __DIR__, 2 ) . '/modules' ) );
        $this->assertInstanceOf( 'eZModule', $module );
        $started = new ReflectionProperty( 'eZSession', 'hasStarted' );
        $wasStarted = $started->getValue();
        $hadSession = isset( $_SESSION );
        $started->setValue( null, true );
        if ( !$hadSession )
            $_SESSION = array();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = $post + array( ticketsystemFormToken::FIELD => ticketsystemFormToken::token() );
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

    public function testCannedReplyDoesNotCarryAHiddenCustomField()
    {
        $f = $this->contract();
        $t = $this->ticketIn();
        $this->seed( $t, $f, 'C-4711' );
        $c = ticketsystemCannedReply::make( array( 'title' => 'Contract', 'body' => 'Your contract {cf_contract} here', 'category' => '', 'owner_id' => 0,
            'set_status' => '', 'set_priority' => '', 'assign_self' => 0, 'created_by' => self::ADMIN_ID, 'created' => time() ) );
        $c->store();
        $agent = $this->agent();
        $s = $this->service( $agent );
        $this->assertSame( 'Your contract C-4711 here', $s->cannedText( $c, $this->reload( $t ) ) );
        $this->fieldRule( $this->support, 'technical', '*', 'cf_contract', 'hidden' );
        $this->assertSame( 'Your contract  here', $s->cannedText( $c, $this->reload( $t ) ) );
        foreach ( $s->cannedChoices( $this->reload( $t ) ) as $choice )
            $this->assertStringNotContainsString( 'C-4711', $choice['text'] );
    }

    public function testHiddenCustomField()
    {
        $f = $this->contract();
        $t = $this->ticketIn();
        $this->seed( $t, $f, 'C-1' );
        $agent = $this->agent();
        $this->assertSame( array( 'contract' ), $this->shown( $agent, $t ) );
        ticketsystemService::event( $t, self::ADMIN_ID, 'cf_contract', '', 'C-1' );
        $this->assertCount( 1, array_filter( $this->service( $agent )->history( $this->reload( $t ) ), function ( $e ) { return $e['kind'] === 'field'; } ) );

        $this->fieldRule( $this->support, '*', '*', 'cf_contract', 'hidden' );
        $this->assertSame( array(), $this->shown( $agent, $t ) );
        $this->assertSame( 'hidden', $this->service( $agent )->fieldRights( $t )['cf_contract'] );
        $r = ticketsystemFieldValue::set( (int)$t->attribute( 'id' ), (int)$f->attribute( 'id' ), 'forged', $agent );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'You cannot change Contract now.', $r['errors']['cf_contract'] );
        $this->assertSame( 'C-1', $this->stored( $t, $f ) );
        $this->assertSame( array(), $this->fieldsFor( $agent )->editableFields( 'technical', $this->reload( $t ) ) );
        $this->assertCount( 0, array_filter( $this->service( $agent )->history( $this->reload( $t ) ), function ( $e ) { return $e['kind'] === 'field'; } ), 'no history of a hidden field' );
        // somebody without a rule still sees it
        $this->assertSame( array( 'contract' ), $this->shown( $this->staffUser( 'plain' ), $t ) );
    }

    public function testStaffOnlyFieldStaysHiddenFromCustomers()
    {
        $f = $this->contract( array( 'identifier' => 'internal', 'name' => 'Internal', 'staff_only' => 1 ) );
        $customer = $this->customer( 'owner' );
        $t = $this->ticketIn( 'open', $customer );
        $this->seed( $t, $f, 'secret' );
        $this->fieldRule( $this->customerRoleId(), '*', '*', 'cf_internal', 'required' );
        $this->fieldRule( $this->customerRoleId(), 'technical', '*', 'cf_internal', 'editable' );

        $this->assertSame( array(), $this->shown( $customer, $t ) );
        $this->assertArrayNotHasKey( 'cf_internal', $this->service( $customer )->fieldRights( $t ) );
        $this->assertSame( array(), $this->fieldsFor( $customer )->editableFields( 'technical', $this->reload( $t ) ) );
        $r = ticketsystemFieldValue::set( (int)$t->attribute( 'id' ), (int)$f->attribute( 'id' ), 'forged', $customer );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'secret', $this->stored( $t, $f ) );
    }

    public function testCustomFieldReadOnlyInOneStatus()
    {
        $f = $this->contract();
        $this->fieldRule( $this->support, '*', 'resolved', 'cf_contract', 'readonly' );
        $agent = $this->agent();
        $s = $this->service( $agent );

        $resolved = $this->ticketIn( 'resolved' );
        $this->seed( $resolved, $f, 'C-1' );
        $this->assertSame( 'readonly', $s->fieldRights( $resolved )['cf_contract'] );
        $this->assertSame( array( 'contract' ), $this->shown( $agent, $resolved ), 'still shown' );
        $r = ticketsystemFieldValue::set( (int)$resolved->attribute( 'id' ), (int)$f->attribute( 'id' ), 'C-2', $agent );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'You cannot change Contract now.', $r['errors']['cf_contract'] );
        $this->assertSame( 'C-1', $this->stored( $resolved, $f ) );

        $open = $this->ticketIn();
        $this->assertSame( 'editable', $s->fieldRights( $open )['cf_contract'] );
        $r = ticketsystemFieldValue::set( (int)$open->attribute( 'id' ), (int)$f->attribute( 'id' ), 'C-3', $agent );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 'C-3', $this->stored( $open, $f ) );
    }

    public function testRequiredCustomFieldBlocksAChosenChange()
    {
        $f = $this->contract();
        $this->fieldRule( $this->support, '*', 'waiting_customer', 'cf_contract', 'required' );
        $agent = $this->agent();
        $s = $this->service( $agent );
        $t = $this->ticketIn();
        $this->assertSame( 'editable', $s->fieldRights( $t )['cf_contract'] );

        $r = $s->changeStatus( $t, 'set', 'waiting_customer' );
        $this->assertFalse( $r['ok'] );
        $this->assertStringContainsString( 'Contract is required in the status', $r['errors']['cf_contract'] );
        $this->assertSame( 'open', (string)$this->reload( $t )->attribute( 'status' ) );

        $this->assertTrue( ticketsystemFieldValue::set( (int)$t->attribute( 'id' ), (int)$f->attribute( 'id' ), 'C-1', $agent )['ok'] );
        $r = $s->changeStatus( $this->reload( $t ), 'set', 'waiting_customer' );
        $this->assertTrue( $r['ok'], $r['message'] );

        // in the status that requires it the value cannot be emptied
        $r = ticketsystemFieldValue::set( (int)$t->attribute( 'id' ), (int)$f->attribute( 'id' ), '', $agent );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'C-1', $this->stored( $t, $f ) );
    }

    public function testSystemWriteUnchanged()
    {
        $f = $this->contract();
        $t = $this->ticketIn();
        $this->fieldRule( $this->support, '*', '*', 'cf_contract', 'hidden' );
        $this->fieldRule( $this->customerRoleId(), '*', '*', 'cf_contract', 'readonly' );
        $this->seed( $t, $f, 'C-9' );
        $this->assertSame( 'C-9', $this->stored( $t, $f ), 'a write without a person is not governed' );
        // a user without any rule keeps today's behaviour
        $r = ticketsystemFieldValue::set( (int)$t->attribute( 'id' ), (int)$f->attribute( 'id' ), 'C-10', $this->admin() );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 'C-10', $this->stored( $t, $f ) );
    }

    public function testForgedFieldPostOnTheTicketViewIsRefused()
    {
        $f = $this->contract();
        $v = $this->contract( array( 'identifier' => 'plan', 'name' => 'Plan' ) );
        $t = $this->ticketIn();
        $this->seed( $t, $f, 'C-1' );
        $this->seed( $t, $v, 'basic' );
        $this->fieldRule( $this->support, '*', '*', 'cf_contract', 'hidden' );
        $this->fieldRule( $this->support, '*', '*', 'cf_plan', 'readonly' );
        $agent = $this->agent();
        $this->actAs( $agent );

        $this->assertSame( array(), $this->fieldsFor( $agent )->formRows( 'technical', array(), $this->reload( $t ) ) );
        $this->runView( $t, array( 'TicketFieldsSave' => '1', 'TicketField' => array( 'contract' => 'forged', 'plan' => 'forged' ),
                                   'TicketFieldSent' => array( 'contract' => '1', 'plan' => '1' ) ) );
        $this->assertSame( 'C-1', $this->stored( $t, $f ) );
        $this->assertSame( 'basic', $this->stored( $t, $v ) );
        $r = $this->fieldsFor( $agent )->save( $this->reload( $t ), array( 'contract' => 'forged' ), array( 'contract' ) );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'C-1', $this->stored( $t, $f ) );
    }

    public function testReplyRefusedForARequiredFieldSaysWhyOnTheTicketView()
    {
        $this->setIni( 'AssignmentSettings', 'ClaimOnReply', 'disabled' );
        $this->contract();
        $this->fieldRule( $this->support, '*', 'on_hold', 'assignee', 'required' );
        $this->fieldRule( $this->support, '*', 'on_hold', 'cf_contract', 'required' );
        $t = $this->ticketIn();
        $posts = (int)$t->attribute( 'post_count' );
        $agent = $this->agent();
        $this->actAs( $agent );
        ticketsystemMailer::$capture = array();
        list( $module, $result ) = $this->runView( $t, array( 'TicketReply' => '1', 'TicketBody' => 'Holding this one.', 'TicketStatus' => 'on_hold' ) );
        $this->assertSame( '', (string)$module->redirectURI(), 'a refused reply stays on the page' );
        $this->assertIsArray( $result );
        $html = (string)$result['content'];
        $this->assertStringContainsString( 'Assignee is required in the status On hold.', $html );
        $this->assertStringContainsString( 'Contract is required in the status On hold.', $html );
        $this->assertStringContainsString( 'Holding this one.', $html, 'the draft stays in the form' );
        $this->assertSame( $posts, (int)$this->reload( $t )->attribute( 'post_count' ) );
        $this->assertSame( 'open', (string)$this->reload( $t )->attribute( 'status' ) );
        $this->assertSame( array(), ticketsystemMailer::$capture );
    }

    public function testARuleRequiredFieldMustStayFilledOnTheTicketView()
    {
        $f = $this->contract();
        $t = $this->ticketIn();
        $this->seed( $t, $f, 'C-1' );
        $this->fieldRule( $this->support, '*', '*', 'cf_contract', 'required' );
        $agent = $this->agent();
        $this->actAs( $agent );
        $r = $this->fieldsFor( $agent )->save( $this->reload( $t ), array( 'contract' => '' ), array( 'contract' ) );
        $this->assertFalse( $r['ok'] );
        $this->assertArrayHasKey( 'cf_contract', $r['errors'] );
        $this->assertSame( 'C-1', $this->stored( $t, $f ) );
    }

    public function testOpeningWithAHiddenCustomValueDropsIt()
    {
        $f = $this->contract();
        $this->fieldRule( $this->customerRoleId(), '*', ticketsystemSettings::instance()->statusSet()->role( 'Default' ), 'cf_contract', 'hidden' );
        $r = $this->service( $this->customer( 'open' ) )->open( array( 'subject' => 'S', 'body' => 'B', 'category' => 'technical',
            'priority' => 'high', 'fields_sent' => array( 'contract' ), 'fields' => array( 'contract' => 'forged' ) ) );
        $this->assertTrue( $r['ok'], json_encode( $r['errors'] ) );
        $this->assertSame( '', $this->stored( $r['ticket'], $f ) );
    }

    public function testOpeningWithAReadOnlyCustomValueDropsIt()
    {
        $f = $this->contract( array( 'required' => 1 ) );
        $this->fieldRule( $this->customerRoleId(), '*', ticketsystemSettings::instance()->statusSet()->role( 'Default' ), 'cf_contract', 'readonly' );
        $r = $this->service( $this->customer( 'open-ro' ) )->open( array( 'subject' => 'S', 'body' => 'B', 'category' => 'technical',
            'priority' => 'high', 'fields_sent' => array( 'contract' ), 'fields' => array( 'contract' => 'forged' ) ) );
        $this->assertTrue( $r['ok'], json_encode( $r['errors'] ) );
        $this->assertSame( '', $this->stored( $r['ticket'], $f ) );
    }
}
