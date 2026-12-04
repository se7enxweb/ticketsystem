<?php
/**
 * Field rules for priority, queue and assignee: the service refuses what a role may not change, a required field holds
 * up a chosen status change, and nothing changes while no rule is stored.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

/** A service whose field rules cannot be read. */
class ticketsystemUnreadableFieldRulesService extends ticketsystemService
{
    protected function rules(): ticketsystemRules
    {
        return new class( $this->access ) extends ticketsystemRules
        {
            protected function query( $sql )
            {
                return null;
            }
        };
    }
}

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemFieldRightsServiceTest extends ticketsystemDatabaseTestCase
{
    /** @var eZRole */
    private $support;

    protected function setUp(): void
    {
        parent::setUp();
        $db = eZDB::instance();
        $db->query( 'DELETE FROM ticketsystem_field_rule' );
        $db->query( 'DELETE FROM ticketsystem_transition' );
        ticketsystemRules::reset();
        $this->support = $this->role( 'Support' );
    }

    protected function tearDown(): void
    {
        $db = eZDB::instance();
        $db->query( 'DELETE FROM ticketsystem_field_rule' );
        $db->query( 'DELETE FROM ticketsystem_transition' );
        ticketsystemRules::reset();
        parent::tearDown();
    }

    private function role( string $name ): eZRole
    {
        $role = new eZRole( array( 'name' => 'ts-' . $name . '-' . bin2hex( random_bytes( 3 ) ) ) );
        $role->store();
        return $role;
    }

    private function give( eZRole $role, eZUser $user ): void
    {
        $role->assignToUser( (int)$user->attribute( 'contentobject_id' ) );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( (int)$user->attribute( 'contentobject_id' ) );
    }

    private function fieldRule( $role, string $queue, string $status, string $field, string $mode ): void
    {
        $roleId = $role instanceof eZRole ? (int)$role->attribute( 'id' ) : (int)$role;
        ticketsystemFieldRule::make( array( 'role_id' => $roleId, 'queue' => $queue, 'status' => $status, 'field_key' => $field,
            'field_mode' => $mode, 'modified' => time(), 'modified_by' => self::ADMIN_ID ) )->store();
        ticketsystemRules::reset();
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

    /** A staff member holding the support role. */
    private function agent( string $label = 'agent' ): eZUser
    {
        $user = $this->staffUser( $label );
        $this->give( $this->support, $user );
        return $user;
    }

    private function ticketIn( string $queue, string $status = 'open', ?eZUser $opener = null ): ticketsystemTicket
    {
        $t = $this->openTicket( $opener ?: $this->customer( 'opener' ), array( 'category' => $queue ) );
        return $this->force( $t, $status );
    }

    private function force( ticketsystemTicket $t, string $status ): ticketsystemTicket
    {
        $t->setAttribute( 'status', $status );
        $t->store();
        return $this->reload( $t );
    }

    private function reload( ticketsystemTicket $t ): ticketsystemTicket
    {
        return ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) );
    }

    private function canned( array $in ): int
    {
        $c = ticketsystemCannedReply::make( $in + array( 'title' => 'Macro', 'body' => 'Hello', 'category' => '', 'owner_id' => 0,
            'set_status' => '', 'set_priority' => '', 'assign_self' => 0, 'created_by' => self::ADMIN_ID, 'created' => time() ) );
        $c->store();
        return (int)$c->attribute( 'id' );
    }

    public function testFreshInstallationKeepsTodaysFieldRules()
    {
        $t = $this->ticketIn( 'technical' );
        $customer = $this->customer( 'fresh' );
        $c = $this->service( $customer );
        $this->assertSame( 'This change is not possible now.', $c->changePriority( $t, 'high' )['message'] );
        $this->assertSame( 'This change is not possible now.', $c->changeQueue( $t, 'billing' )['message'] );
        $this->assertSame( 'You cannot assign this ticket.', $c->assign( $t, 0 )['message'] );

        $s = $this->service( $this->agent() );
        $this->assertSame( array( 'priority' => 'editable', 'queue' => 'editable', 'assignee' => 'editable' ), $s->fieldRights( $t ) );
        $this->assertSame( array( 'ok' => true, 'message' => 'The priority is now: High.', 'errors' => array() ), $s->changePriority( $t, 'high' ) );
        $this->assertSame( 'You took the ticket.', $s->assign( $this->reload( $t ), 0 )['message'] );
        $this->assertSame( 'The ticket is not assigned to anyone now.', $s->assign( $this->reload( $t ), -1 )['message'] );
        $this->assertSame( 'The ticket is now in the queue Billing.', $s->changeQueue( $this->reload( $t ), 'billing' )['message'] );
        $r = $s->changeStatus( $this->reload( $t ), 'set', 'waiting_customer' );
        $this->assertTrue( $r['ok'], $r['message'] );
    }

    public function testCustomerSeesFieldsWithoutControls()
    {
        $customer = $this->customer( 'own' );
        $t = $this->ticketIn( 'technical', 'open', $customer );
        $this->assertSame( array( 'priority' => 'readonly', 'queue' => 'readonly', 'assignee' => 'readonly' ),
                           $this->service( $customer )->fieldRights( $t ) );
    }

    public function testPriorityReadOnlyOnceResolved()
    {
        $this->fieldRule( $this->support, '*', 'resolved', 'priority', 'readonly' );
        $s = $this->service( $this->agent() );
        $t = $this->ticketIn( 'technical', 'resolved' );
        $r = $s->changePriority( $t, 'high' );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'You cannot change Priority now.', $r['errors']['priority'] );
        $this->assertSame( 'medium', (string)$this->reload( $t )->attribute( 'priority' ) );
        $this->assertSame( 'readonly', $s->fieldRights( $t )['priority'] );

        $open = $this->ticketIn( 'technical' );
        $this->assertSame( 'editable', $s->fieldRights( $open )['priority'] );
        $this->assertTrue( $s->changePriority( $open, 'high' )['ok'] );
        $this->assertSame( 'high', (string)$this->reload( $open )->attribute( 'priority' ) );
    }

    public function testMacroChangesAReadOnlyPriority()
    {
        $this->fieldRule( $this->support, '*', '*', 'priority', 'readonly' );
        $id = $this->canned( array( 'set_priority' => 'urgent' ) );
        $t = $this->ticketIn( 'technical' );
        $posts = (int)$t->attribute( 'post_count' );
        $r = $this->service( $this->agent() )->reply( $t, 'Hello', '', array(), $id );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertStringContainsString( "The macro's priority was not applied.", $r['message'] );
        $after = $this->reload( $t );
        $this->assertSame( $posts + 1, (int)$after->attribute( 'post_count' ) );
        $this->assertSame( 'medium', (string)$after->attribute( 'priority' ) );
    }

    public function testMacroAssignmentSkippedWhenAssigneeReadOnly()
    {
        $this->fieldRule( $this->support, '*', '*', 'assignee', 'readonly' );
        $id = $this->canned( array( 'assign_self' => 1 ) );
        $t = $this->ticketIn( 'technical' );
        $t->setAttribute( 'assignee_id', self::ADMIN_ID );
        $t->store();
        $r = $this->service( $this->agent() )->reply( $this->reload( $t ), 'Hello', '', array(), $id );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertStringContainsString( "The macro's assignment was not applied.", $r['message'] );
        $this->assertSame( self::ADMIN_ID, (int)$this->reload( $t )->attribute( 'assignee_id' ) );
    }

    public function testMacroWithoutRulesAppliesAsToday()
    {
        $id = $this->canned( array( 'set_priority' => 'urgent', 'assign_self' => 1 ) );
        $t = $this->ticketIn( 'technical' );
        $agent = $this->agent();
        $r = $this->service( $agent )->reply( $t, 'Hello', '', array(), $id );
        $this->assertSame( 'Your reply was added. A copy is on its way to your e-mail.', $r['message'] );
        $after = $this->reload( $t );
        $this->assertSame( 'urgent', (string)$after->attribute( 'priority' ) );
        $this->assertSame( (int)$agent->attribute( 'contentobject_id' ), (int)$after->attribute( 'assignee_id' ) );
    }

    public function testWaitingOnCustomerNeedsAnAssignee()
    {
        $this->fieldRule( $this->support, '*', 'waiting_customer', 'assignee', 'required' );
        $agent = $this->agent();
        $s = $this->service( $agent );
        $t = $this->ticketIn( 'technical' );
        $r = $s->changeStatus( $t, 'set', 'waiting_customer' );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'Assignee is required in the status Waiting on customer.', $r['errors']['assignee'] );
        $this->assertSame( 'Assignee is required in the status Waiting on customer.', $r['message'] );
        $this->assertSame( 'open', (string)$this->reload( $t )->attribute( 'status' ) );
        $this->assertCount( 0, ticketsystemEvent::fetchBy( array( 'ticket_id' => (int)$t->attribute( 'id' ), 'kind' => 'status' ) ) );

        $this->assertTrue( $s->assign( $this->reload( $t ), 0 )['ok'] );
        $r = $s->changeStatus( $this->reload( $t ), 'set', 'waiting_customer' );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 'required', $s->fieldRights( $this->force( $t, 'waiting_customer' ) )['assignee'] );
    }

    public function testReplyWithAChosenStatusNeedsTheRequiredField()
    {
        $this->setIni( 'AssignmentSettings', 'ClaimOnReply', 'disabled' );
        $this->fieldRule( $this->support, '*', 'on_hold', 'assignee', 'required' );
        $t = $this->ticketIn( 'technical' );
        $posts = (int)$t->attribute( 'post_count' );
        ticketsystemMailer::$capture = array();
        $r = $this->service( $this->agent() )->reply( $t, 'Holding.', 'on_hold' );
        $this->assertFalse( $r['ok'] );
        $this->assertArrayHasKey( 'assignee', $r['errors'] );
        $this->assertSame( $posts, (int)$this->reload( $t )->attribute( 'post_count' ) );
        $this->assertSame( 'open', (string)$this->reload( $t )->attribute( 'status' ) );
        $this->assertSame( array(), ticketsystemMailer::$capture );
    }

    public function testClaimOnReplyFillsARequiredAssignee()
    {
        $this->fieldRule( $this->support, '*', 'on_hold', 'assignee', 'required' );
        $agent = $this->agent();
        $t = $this->ticketIn( 'technical' );
        $r = $this->service( $agent )->reply( $t, 'Holding.', 'on_hold' );
        $this->assertTrue( $r['ok'], $r['message'] );
        $after = $this->reload( $t );
        $this->assertSame( 'on_hold', (string)$after->attribute( 'status' ) );
        $this->assertSame( (int)$agent->attribute( 'contentobject_id' ), (int)$after->attribute( 'assignee_id' ) );
    }

    public function testUnassigningInAStatusThatRequiresAnAssignee()
    {
        $this->fieldRule( $this->support, '*', 'open', 'assignee', 'required' );
        $agent = $this->agent();
        $s = $this->service( $agent );
        $t = $this->ticketIn( 'technical' );
        $this->assertTrue( $s->assign( $t, 0 )['ok'] );
        $r = $s->assign( $this->reload( $t ), -1 );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'Assignee is required in the status Open.', $r['errors']['assignee'] );
        $this->assertSame( (int)$agent->attribute( 'contentobject_id' ), (int)$this->reload( $t )->attribute( 'assignee_id' ) );
        // Handing it to someone else is still possible.
        $this->assertTrue( $s->assign( $this->reload( $t ), self::ADMIN_ID )['ok'] );
    }

    public function testCustomersPostOnATicketWithAMissingRequiredField()
    {
        $this->fieldRule( $this->customerRoleId(), '*', 'waiting_staff', 'assignee', 'required' );
        $customer = $this->customer( 'post' );
        $t = $this->ticketIn( 'technical', 'waiting_customer', $customer );
        $r = $this->service( $customer )->reply( $t, 'Here is more.' );
        $this->assertTrue( $r['ok'], $r['message'] );
        $after = $this->reload( $t );
        $this->assertSame( 'waiting_staff', (string)$after->attribute( 'status' ) );
        $this->assertSame( 0, (int)$after->attribute( 'assignee_id' ) );
    }

    public function testClaimOnReplySkippedWhenAssigneeReadOnly()
    {
        $this->fieldRule( $this->support, '*', '*', 'assignee', 'readonly' );
        $t = $this->ticketIn( 'technical' );
        $r = $this->service( $this->agent() )->reply( $t, 'Looking.' );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 0, (int)$this->reload( $t )->attribute( 'assignee_id' ) );
        $this->assertCount( 0, ticketsystemEvent::fetchBy( array( 'ticket_id' => (int)$t->attribute( 'id' ), 'kind' => 'claim' ) ) );
    }

    public function testForgedQueueChangeRefused()
    {
        $this->fieldRule( $this->support, 'technical', '*', 'queue', 'readonly' );
        $s = $this->service( $this->agent() );
        $t = $this->ticketIn( 'technical' );
        $r = $s->changeQueue( $t, 'billing' );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'You cannot change Queue now.', $r['errors']['queue'] );
        $this->assertSame( 'technical', (string)$this->reload( $t )->attribute( 'category' ) );
        $this->assertCount( 0, ticketsystemEvent::fetchBy( array( 'ticket_id' => (int)$t->attribute( 'id' ), 'kind' => 'category' ) ) );
        $this->assertTrue( $s->changeQueue( $this->ticketIn( 'billing' ), 'technical' )['ok'] );
    }

    public function testCannedReplyDoesNotCarryAHiddenPriorityOrQueue()
    {
        $id = $this->canned( array( 'body' => 'Priority {priority} in {queue}' ) );
        $c = ticketsystemCannedReply::fetchBy( array( 'id' => $id ) )[0];
        $t = $this->ticketIn( 'technical' );
        $s = $this->service( $this->agent() );
        $this->assertStringNotContainsString( '{', $s->cannedText( $c, $t ) );
        $this->assertStringContainsString( 'Priority Medium in', $s->cannedText( $c, $t ) );
        $this->fieldRule( $this->support, '*', '*', 'priority', 'hidden' );
        $this->assertSame( 'Priority  in ' . $this->queueLabel( 'technical' ), $s->cannedText( $c, $t ) );
        $this->fieldRule( $this->support, '*', '*', 'queue', 'hidden' );
        $this->assertSame( 'Priority  in ', $s->cannedText( $c, $t ) );
        $choices = array_column( $s->cannedChoices( $t ), 'text', 'id' );
        $this->assertSame( 'Priority  in ', $choices[$id] );
    }

    private function queueLabel( string $queue ): string
    {
        $cats = ticketsystemSettings::instance()->categories();
        return (string)$cats[$queue];
    }

    public function testHistoryLeavesOutHiddenBuiltInFields()
    {
        $t = $this->ticketIn( 'technical' );
        $admin = $this->service( eZUser::fetch( self::ADMIN_ID ) );
        $this->assertTrue( $admin->changePriority( $t, 'urgent' )['ok'] );
        $this->assertTrue( $admin->assign( $this->reload( $t ), self::ADMIN_ID )['ok'] );
        $this->assertTrue( $admin->changeQueue( $this->reload( $t ), 'billing' )['ok'] );
        $kinds = function ( ticketsystemService $s, ticketsystemTicket $t ) {
            return array_unique( array_column( $s->history( $this->reload( $t ) ), 'kind' ) );
        };
        $s = $this->service( $this->agent() );
        $before = $kinds( $s, $t );
        $this->assertContains( 'priority', $before );
        $this->assertContains( 'category', $before );
        $this->assertNotEmpty( array_intersect( array( 'assign', 'claim' ), $before ) );
        $this->fieldRule( $this->support, '*', '*', 'priority', 'hidden' );
        $this->fieldRule( $this->support, '*', '*', 'queue', 'hidden' );
        $this->fieldRule( $this->support, '*', '*', 'assignee', 'hidden' );
        $after = $kinds( $s, $t );
        foreach ( array( 'priority', 'category', 'assign', 'claim', 'unassign' ) as $k )
            $this->assertNotContains( $k, $after );
    }

    public function testHiddenAssigneeCannotBeClaimed()
    {
        $this->fieldRule( $this->support, '*', '*', 'assignee', 'hidden' );
        $s = $this->service( $this->agent() );
        $t = $this->ticketIn( 'technical' );
        $this->assertSame( 'hidden', $s->fieldRights( $t )['assignee'] );
        $r = $s->assign( $t, 0 );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( 'You cannot change Assignee now.', $r['errors']['assignee'] );
        $this->assertSame( 0, (int)$this->reload( $t )->attribute( 'assignee_id' ) );
    }

    public function testRoleWithoutARuleDoesNotLiftARestriction()
    {
        $this->fieldRule( $this->support, 'billing', '*', 'queue', 'readonly' );
        $other = $this->role( 'Other' );
        $user = $this->agent( 'two' );
        $this->give( $other, $user );
        $this->assertFalse( $this->service( $user )->changeQueue( $this->ticketIn( 'billing' ), 'technical' )['ok'] );
        $lead = $this->role( 'Lead' );
        $this->fieldRule( $lead, 'billing', '*', 'queue', 'editable' );
        $this->give( $lead, $user );
        $this->assertTrue( $this->service( $user )->changeQueue( $this->ticketIn( 'billing' ), 'technical' )['ok'] );
    }

    public function testEditableRuleDoesNotLetACustomerAssign()
    {
        $this->fieldRule( $this->customerRoleId(), '*', '*', 'assignee', 'editable' );
        $customer = $this->customer( 'assign' );
        $t = $this->ticketIn( 'technical', 'open', $customer );
        $c = $this->service( $customer );
        $this->assertSame( 'readonly', $c->fieldRights( $t )['assignee'] );
        $this->assertFalse( $c->assign( $t, 0 )['ok'] );
        $this->assertSame( 0, (int)$this->reload( $t )->attribute( 'assignee_id' ) );
    }

    public function testQueueChangeStillAssignsAutomatically()
    {
        $this->setIni( 'AssignmentSettings', 'AutoAssign', array( 'billing' => 'enabled' ) );
        $this->fieldRule( $this->support, '*', '*', 'assignee', 'readonly' );
        $t = $this->ticketIn( 'technical' );
        $r = $this->service( $this->agent() )->changeQueue( $t, 'billing' );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertGreaterThan( 0, (int)$this->reload( $t )->attribute( 'assignee_id' ) );
    }

    public function testReadErrorRefusesFieldChanges()
    {
        $t = $this->ticketIn( 'technical' );
        // opening the ticket read the rules; the unreadable service must not find them in the request cache
        ticketsystemRules::reset();
        $this->actAs( $this->staffUser( 'rd' ) );
        $s = new ticketsystemUnreadableFieldRulesService( new ticketsystemAccess( eZUser::currentUser() ) );
        $r = $s->changePriority( $t, 'high' );
        $this->assertSame( ticketsystemRules::READ_ERROR, $r['message'] );
        $this->assertSame( ticketsystemRules::READ_ERROR, $r['errors']['priority'] );
        $this->assertSame( ticketsystemRules::READ_ERROR, $s->changeQueue( $t, 'billing' )['message'] );
        $this->assertSame( ticketsystemRules::READ_ERROR, $s->assign( $t, 0 )['message'] );
        $this->assertSame( ticketsystemRules::READ_ERROR, $s->changeStatus( $t, 'set', 'on_hold' )['message'] );
        $this->assertSame( array( 'priority' => 'readonly', 'queue' => 'readonly', 'assignee' => 'readonly' ), $s->fieldRights( $t ) );
        $this->assertSame( 'medium', (string)$this->reload( $t )->attribute( 'priority' ) );
    }
}
