<?php
/**
 * The variables the ticket view hands to its templates: today's values while no rule applies, only the allowed status
 * choices of a governed queue, and the mode of every field.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';
require_once __DIR__ . '/ticketsystemRulesTestTrait.php';

/** A service whose rules cannot be read. */
class ticketsystemViewVariablesUnreadableService extends ticketsystemService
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
class ticketsystemRulesViewVariablesTest extends ticketsystemDatabaseTestCase
{
    use ticketsystemRulesTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearRuleTables();
    }

    protected function tearDown(): void
    {
        $this->clearRuleTables();
        parent::tearDown();
    }

    private function ids( array $choices ): array
    {
        return array_column( $choices, 'id' );
    }

    public function testEmptyTablesGiveTodaysVariables()
    {
        $set = ticketsystemSettings::instance()->statusSet();
        $customer = $this->customer( 'ev' );
        $ticket = $this->openTicket( $customer, array( 'category' => 'technical' ) );

        $staffService = $this->serviceFor( $this->staffUser( 'ev' ) );
        $v = ticketsystemView::ruleVariables( $staffService, $ticket, '' );
        $today = array();
        foreach ( $set->staffChoices as $s )
            $today[] = array( 'id' => $s, 'label' => $set->label( $s ) );
        $this->assertSame( $today, $v['staff_choices'] );
        $this->assertSame( $today, $v['reply_choices'] );
        $this->assertSame( $set->role( 'StaffReply' ), $v['staff_default'] );
        $this->assertTrue( $v['may_set_status'] );
        $this->assertSame( $set->customerMayResolve( $ticket->attribute( 'status' ) ), $v['may_resolve'] );
        $this->assertSame( $set->customerMayReopen( $ticket->attribute( 'status' ) ), $v['may_reopen'] );
        $this->assertSame( array( 'priority' => 'editable', 'queue' => 'editable', 'assignee' => 'editable' ), $v['field_rights'] );

        $chosen = $set->staffChoices[0];
        $this->assertSame( $chosen, ticketsystemView::ruleVariables( $staffService, $ticket, $chosen )['staff_default'] );

        $own = $this->serviceFor( $customer );
        $c = ticketsystemView::ruleVariables( $own, $ticket, '' );
        $this->assertSame( array(), $c['staff_choices'] );
        $this->assertFalse( $c['may_set_status'] );
        $this->assertSame( $set->customerMayResolve( $ticket->attribute( 'status' ) ), $c['may_resolve'] );
        $this->assertSame( $set->customerMayReopen( $ticket->attribute( 'status' ) ), $c['may_reopen'] );
    }

    public function testStatusChoicesOfARole()
    {
        $first = $this->makeRole( 'first' );
        $this->transitionRow( $first, 'technical', 'open', 'waiting_customer' );
        $this->transitionRow( $first, 'technical', 'open', 'waiting_staff' );
        $ticket = $this->openTicket( $this->customer( 'sc' ), array( 'category' => 'technical' ) );
        $ticket->setAttribute( 'status', 'open' );
        $ticket->store();
        $ticket = ticketsystemTicket::fetch( (int)$ticket->attribute( 'id' ) );
        $agent = $this->staffUser( 'sc' );
        $this->giveRole( $first, $agent );

        $v = ticketsystemView::ruleVariables( $this->serviceFor( $agent ), $ticket, '' );
        $this->assertSame( array( 'open', 'waiting_customer', 'waiting_staff' ), $this->ids( $v['staff_choices'] ) );
        $this->assertTrue( $v['may_set_status'] );
        $this->assertFalse( $v['may_resolve'] );
        $this->assertFalse( $v['may_reopen'] );
        $reply = $this->ids( $v['reply_choices'] );
        $this->assertContains( 'waiting_customer', $reply );
        $this->assertContains( ticketsystemSettings::instance()->statusSet()->role( 'StaffReply' ), $reply );
        $this->assertNotContains( 'closed', $reply );
        // a status the role may not choose is not the default either
        $this->assertNotSame( 'closed', ticketsystemView::ruleVariables( $this->serviceFor( $agent ), $ticket, 'closed' )['staff_default'] );
    }

    public function testReplyChoicesOnlyOfferWhatAReplySets()
    {
        $ticket = $this->openTicket( $this->customer( 'oc' ), array( 'category' => 'technical' ) );
        $current = (string)$ticket->attribute( 'status' );
        $set = ticketsystemSettings::instance()->statusSet();
        $staffReply = $set->role( 'StaffReply' );
        // leave one status of the set out of the staff choices
        $others = array_values( array_diff( array_map( 'strval', array_keys( $set->statuses ) ), array( $staffReply, $current ) ) );
        $this->assertGreaterThanOrEqual( 2, count( $others ) );
        $outside = array( $others[count( $others ) - 1] );
        $inside = array( $others[0] );
        $this->setIni( 'StatusSet_' . $set->name, 'StaffChoices', array_values( array_diff( array_map( 'strval', array_keys( $set->statuses ) ), $outside ) ) );
        $set = ticketsystemSettings::instance()->statusSet();
        $this->assertNotContains( $outside[0], $set->staffChoices );
        $role = $this->makeRole( 'outside' );
        $this->transitionRow( $role, 'technical', '*', $inside[0] );
        $this->transitionRow( $role, 'technical', '*', $outside[0] );
        $agent = $this->staffUser( 'oc' );
        $this->giveRole( $role, $agent );
        $service = $this->serviceFor( $agent );

        $v = ticketsystemView::ruleVariables( $service, $ticket, '' );
        // the status action may set it, a reply would not: the reply form leaves it out
        $this->assertContains( $outside[0], $this->ids( $v['staff_choices'] ) );
        $reply = $this->ids( $v['reply_choices'] );
        $this->assertContains( $inside[0], $reply );
        $this->assertContains( $staffReply, $reply );
        $this->assertNotContains( $outside[0], $reply );
        foreach ( $reply as $status )
            $this->assertSame( $status, $set->afterPost( $current, true, $status ), "a reply sets $status" );
        $this->assertNotSame( $outside[0], ticketsystemView::ruleVariables( $service, $ticket, $outside[0] )['staff_default'] );
    }

    public function testHiddenFieldIsMarkedHidden()
    {
        $role = $this->makeRole( 'fields' );
        $this->fieldRuleRow( $role, 'technical', '*', 'priority', 'hidden' );
        $this->fieldRuleRow( $role, 'technical', '*', 'queue', 'readonly' );
        $this->fieldRuleRow( $role, 'technical', '*', 'assignee', 'required' );
        $ticket = $this->openTicket( $this->customer( 'hf' ), array( 'category' => 'technical' ) );
        $agent = $this->staffUser( 'hf' );
        $this->giveRole( $role, $agent );

        $v = ticketsystemView::ruleVariables( $this->serviceFor( $agent ), $ticket, '' );
        $this->assertSame( 'hidden', $v['field_rights']['priority'] );
        $this->assertSame( 'readonly', $v['field_rights']['queue'] );
        $this->assertSame( 'required', $v['field_rights']['assignee'] );
        // field rules alone do not govern the statuses
        $this->assertTrue( $v['may_set_status'] );
    }

    public function testCustomerVariablesKeepTheReplyBasedButtons()
    {
        $set = ticketsystemSettings::instance()->statusSet();
        $customer = $this->customer( 'cb' );
        $ticket = $this->openTicket( $customer, array( 'category' => 'technical' ) );
        foreach ( array( 'open', 'resolved' ) as $status )
        {
            $ticket->setAttribute( 'status', $status );
            $ticket->store();
            $t = ticketsystemTicket::fetch( (int)$ticket->attribute( 'id' ) );
            $service = $this->serviceFor( $customer );
            $access = new ticketsystemAccess( eZUser::fetch( (int)$customer->attribute( 'contentobject_id' ) ) );
            $v = ticketsystemView::ruleVariables( $service, $t, '' );
            $this->assertSame( $access->canReply( $t ) && $set->customerMayResolve( $status ), $v['may_resolve'], $status );
            $this->assertSame( $access->canReply( $t ) && $set->customerMayReopen( $status ), $v['may_reopen'], $status );
            $this->assertFalse( $v['may_set_status'] );
        }
    }

    public function testUnreadableRulesOfferTheCurrentStatusOnly()
    {
        $ticket = $this->openTicket( $this->customer( 're' ), array( 'category' => 'technical' ) );
        // opening the ticket read the rules; the unreadable service must not find them in the request cache
        ticketsystemRules::reset();
        $this->actAs( $this->staffUser( 're' ) );
        $user = eZUser::currentUser();
        $service = new ticketsystemViewVariablesUnreadableService( new ticketsystemAccess( $user ) );
        $v = ticketsystemView::ruleVariables( $service, $ticket, '' );
        $this->assertSame( array( (string)$ticket->attribute( 'status' ) ), $this->ids( $v['staff_choices'] ) );
        $this->assertFalse( $v['may_set_status'] );
        $this->assertFalse( $v['may_resolve'] );
        $this->assertFalse( $v['may_reopen'] );
        $this->assertSame( array(), $v['reply_choices'] );
        foreach ( $v['field_rights'] as $mode )
            $this->assertSame( 'readonly', $mode );
    }

    public function testGovernedQueueWithoutAnAllowedTarget()
    {
        $other = $this->makeRole( 'other' );
        $this->transitionRow( $other, 'technical', 'open', 'waiting_customer' );
        $ticket = $this->openTicket( $this->customer( 'nt' ), array( 'category' => 'technical' ) );
        $ticket->setAttribute( 'status', 'open' );
        $ticket->store();
        $ticket = ticketsystemTicket::fetch( (int)$ticket->attribute( 'id' ) );
        // the staff member holds no role with a row, so the queue is governed and nothing is allowed
        $v = ticketsystemView::ruleVariables( $this->serviceFor( $this->staffUser( 'nt' ) ), $ticket, '' );
        $this->assertSame( array( 'open' ), $this->ids( $v['staff_choices'] ) );
        $this->assertFalse( $v['may_set_status'] );
    }

    public function testNewFormVariablesEmptyTables()
    {
        $settings = ticketsystemSettings::instance();
        foreach ( array( $this->staffUser( 'nf' ), $this->customer( 'nf' ) ) as $user )
        {
            $v = ticketsystemView::newFormVariables( $this->serviceFor( $user ), 'technical', 'high' );
            $this->assertSame( array( 'priority' => 'editable', 'queue' => 'editable' ), $v['field_rights'] );
            $this->assertSame( 'technical', $v['category'] );
            $this->assertSame( 'high', $v['priority'] );
        }
        // an unknown queue or priority is the default, as the service takes it
        $v = ticketsystemView::newFormVariables( $this->serviceFor( $this->customer( 'nf2' ) ), 'nowhere', 'nothing' );
        $this->assertSame( $settings->defaultCategory(), $v['category'] );
        $this->assertSame( $settings->defaultPriority(), $v['priority'] );
    }

    public function testNewFormHidesPriority()
    {
        $settings = ticketsystemSettings::instance();
        $opening = $settings->statusSet()->role( 'Default' );
        $role = $this->makeRole( 'nfh' );
        $this->fieldRuleRow( $role, 'technical', $opening, 'priority', 'hidden' );
        $agent = $this->staffUser( 'nfh' );
        $this->giveRole( $role, $agent );
        $v = ticketsystemView::newFormVariables( $this->serviceFor( $agent ), 'technical', 'high' );
        $this->assertSame( array( 'priority' => 'hidden', 'queue' => 'editable' ), $v['field_rights'] );
        $this->assertSame( 'technical', $v['category'] );
        $this->assertSame( $settings->defaultPriority(), $v['priority'] );
        // another queue is not touched by the rule
        $v = ticketsystemView::newFormVariables( $this->serviceFor( $agent ), 'general', 'high' );
        $this->assertSame( 'editable', $v['field_rights']['priority'] );
        $this->assertSame( 'high', $v['priority'] );
    }

    public function testNewFormShowsAReadOnlyQueueAsTheDefault()
    {
        $settings = ticketsystemSettings::instance();
        $opening = $settings->statusSet()->role( 'Default' );
        $role = $this->makeRole( 'nfq' );
        $this->fieldRuleRow( $role, 'technical', $opening, 'queue', 'readonly' );
        $agent = $this->staffUser( 'nfq' );
        $this->giveRole( $role, $agent );
        $v = ticketsystemView::newFormVariables( $this->serviceFor( $agent ), 'technical', 'high' );
        $this->assertSame( 'readonly', $v['field_rights']['queue'] );
        $this->assertSame( $settings->defaultCategory(), $v['category'] );
    }

    public function testNewFormMarksARuleRequiredCustomField()
    {
        $opening = ticketsystemSettings::instance()->statusSet()->role( 'Default' );
        $this->makeField( array( 'identifier' => 'nfcontract', 'name' => 'Contract' ) );
        $role = $this->makeRole( 'nfr' );
        $this->fieldRuleRow( $role, 'technical', $opening, 'cf_nfcontract', 'required' );
        $agent = $this->staffUser( 'nfr' );
        $this->giveRole( $role, $agent );
        $this->actAs( $agent );
        $rows = ( new ticketsystemFields( new ticketsystemAccess( eZUser::currentUser() ) ) )->formRows( 'technical' );
        $found = array_values( array_filter( $rows, function ( $r ) { return $r['identifier'] === 'nfcontract'; } ) );
        $this->assertCount( 1, $found );
        $this->assertSame( 1, $found[0]['required'] );
    }

    public function testNewFormWithUnreadableRulesShowsReadOnly()
    {
        ticketsystemRules::reset();
        $this->actAs( $this->staffUser( 'nfu' ) );
        $service = new ticketsystemViewVariablesUnreadableService( new ticketsystemAccess( eZUser::currentUser() ) );
        $v = ticketsystemView::newFormVariables( $service, 'technical', 'high' );
        $this->assertSame( array( 'priority' => 'readonly', 'queue' => 'readonly' ), $v['field_rights'] );
    }

    /** Opens a ticket as the person with the form's posted values and returns queue and priority it ended with. */
    private function openedWith( eZUser $user, string $category, string $priority ): array
    {
        $r = $this->serviceFor( $user )->open( array( 'subject' => 'Parity', 'body' => 'Body', 'category' => $category, 'priority' => $priority ) );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r['errors'] ?? array() ) );
        return array( (string)$r['ticket']->attribute( 'category' ), (string)$r['ticket']->attribute( 'priority' ) );
    }

    public function testNewFormRightsMatchWhatOpeningDoes()
    {
        $settings = ticketsystemSettings::instance();
        $opening = $settings->statusSet()->role( 'Default' );
        $default = $settings->defaultCategory();
        $other = 'technical' === $default ? 'general' : 'technical';
        foreach ( array( 'hidden', 'readonly' ) as $mode )
        {
            $this->clearRuleTables();
            $role = $this->makeRole( 'par' . $mode );
            $this->fieldRuleRow( $role, $other, $opening, 'queue', $mode );
            // the rule of the queue the person tried does not count for the priority, the one of the default queue does
            $this->fieldRuleRow( $role, $other, $opening, 'priority', 'editable' );
            $this->fieldRuleRow( $role, $default, $opening, 'priority', 'readonly' );
            $agent = $this->staffUser( 'par' . $mode );
            $this->giveRole( $role, $agent );
            $form = $this->serviceFor( $agent )->newFormRights( $other, 'high' );
            $this->assertSame( $default, $form['category'], $mode );
            $this->assertSame( $mode, $form['queue'], $mode );
            $this->assertSame( 'readonly', $form['priority_mode'], $mode );
            $this->assertSame( $settings->defaultPriority(), $form['priority'], $mode );
            $this->assertSame( array( $form['category'], $form['priority'] ), $this->openedWith( $agent, $other, 'high' ), $mode );
        }
    }

    public function testNewFormRequiredModes()
    {
        $settings = ticketsystemSettings::instance();
        $opening = $settings->statusSet()->role( 'Default' );
        $role = $this->makeRole( 'parreq' );
        $this->fieldRuleRow( $role, 'technical', $opening, 'queue', 'required' );
        $this->fieldRuleRow( $role, 'technical', $opening, 'priority', 'required' );
        $agent = $this->staffUser( 'parreq' );
        $this->giveRole( $role, $agent );
        $form = $this->serviceFor( $agent )->newFormRights( 'technical', 'high' );
        $this->assertSame( 'required', $form['queue'] );
        $this->assertSame( 'required', $form['priority_mode'] );
        $this->assertSame( array( 'technical', 'high' ), array( $form['category'], $form['priority'] ) );
        $this->assertSame( array( 'technical', 'high' ), $this->openedWith( $agent, 'technical', 'high' ) );
        $v = ticketsystemView::newFormVariables( $this->serviceFor( $agent ), 'technical', 'high' );
        $this->assertSame( array( 'priority' => 'required', 'queue' => 'required' ), $v['field_rights'] );
    }

    public function testAForgedHiddenQueueAndPriorityEndAsTheDefault()
    {
        $settings = ticketsystemSettings::instance();
        $opening = $settings->statusSet()->role( 'Default' );
        $default = $settings->defaultCategory();
        $other = 'technical' === $default ? 'general' : 'technical';
        $role = $this->makeRole( 'parforge' );
        $this->fieldRuleRow( $role, $other, $opening, 'queue', 'hidden' );
        $this->fieldRuleRow( $role, $default, $opening, 'priority', 'hidden' );
        $agent = $this->staffUser( 'parforge' );
        $this->giveRole( $role, $agent );
        // the form leaves both controls out; a hand-made post that names them anyway changes nothing
        $this->assertSame( array( $default, $settings->defaultPriority() ), $this->openedWith( $agent, $other, 'high' ) );
        // and a post without them is the same
        $this->assertSame( array( $default, $settings->defaultPriority() ), $this->openedWith( $agent, '', '' ) );
    }
}
