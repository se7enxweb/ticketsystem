<?php
/**
 * The rules page, section transitions: who may change the rules, what a save stores, starting from and going back to
 * today's rules, stale rows, the form token and the audit lines.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';
require_once __DIR__ . '/ticketsystemRulesTestTrait.php';

class ticketsystemRecordingRulesAdmin extends ticketsystemRulesAdmin
{
    public $audits = array();
    public $writes = 0;
    public $failWrites = false;
    public $breakDefinitions = false;
    public $breakRoles = false;

    protected function write( array $removals, array $inserts )
    {
        $this->writes++;
        return $this->failWrites ? false : parent::write( $removals, $inserts );
    }

    protected function definitions()
    {
        return $this->breakDefinitions ? false : parent::definitions();
    }

    protected function fetchRoles()
    {
        return $this->breakRoles ? null : parent::fetchRoles();
    }

    protected function audit( array $attributes )
    {
        $this->audits[] = $attributes;
    }
}

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemRulesAdminTest extends ticketsystemDatabaseTestCase
{
    use ticketsystemRulesTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearRuleTables();
    }

    protected function tearDown(): void
    {
        ticketsystemRules::reset();
        parent::tearDown();
    }

    private function adminFor( eZUser $user ): ticketsystemRecordingRulesAdmin
    {
        $this->actAs( $user );
        return new ticketsystemRecordingRulesAdmin( new ticketsystemAccess( eZUser::fetch( (int)$user->attribute( 'contentobject_id' ) ) ) );
    }

    private function rows( array $conds = array() ): array
    {
        $out = array();
        foreach ( ticketsystemTransitionRule::fetchBy( $conds ) as $r )
            $out[] = $r->attribute( 'role_id' ) . '|' . $r->attribute( 'queue' ) . '|' . $r->attribute( 'from_status' ) . '|' . $r->attribute( 'to_status' );
        sort( $out );
        return $out;
    }

    private function roleId( eZRole $role ): int
    {
        return (int)$role->attribute( 'id' );
    }

    public function testStartFromTodaysRules()
    {
        $admin = $this->adminFor( $this->admin() );
        $r = $admin->handle( array( 'RulesSeed' => '1', 'RulesQueue' => 'billing' ), true );
        $this->assertTrue( $r['ok'], $r['message'] );
        $support = eZRole::fetchByName( ticketsystemInstaller::STAFF_ROLE );
        $customer = eZRole::fetchByName( ticketsystemInstaller::CUSTOMER_ROLE );
        $this->assertContains( $this->roleId( $support ), $admin->staffRoleIds() );
        $this->assertNotContains( $this->roleId( $customer ), $admin->staffRoleIds() );
        $this->assertContains( $this->roleId( $customer ), $admin->replyRoleIds() );
        $set = ticketsystemSettings::instance()->statusSet();
        $expected = array();
        foreach ( ticketsystemTransitionTable::seed( $set, $admin->staffRoleIds(), $admin->replyRoleIds(), 'billing' ) as $row )
            $expected[] = $row['role_id'] . '|billing|' . $row['from_status'] . '|' . $row['to_status'];
        sort( $expected );
        $this->assertSame( $expected, $this->rows() );
        $this->assertSame( array( 'billing' => true ), array_filter( $admin->governed() ) );
        foreach ( ticketsystemTransitionRule::fetchBy( array() ) as $row )
            $this->assertSame( self::ADMIN_ID, (int)$row->attribute( 'modified_by' ) );
        $this->assertCount( 1, $admin->audits );
        $this->assertSame( 'seed', $admin->audits[0]['Action'] );
        $this->assertSame( 'billing', $admin->audits[0]['Queue'] );
        $this->assertSame( 0, $admin->audits[0]['Rows before'] );
        $this->assertSame( count( $expected ), $admin->audits[0]['Rows after'] );
    }

    public function testSeedRefusesAQueueThatHasRows()
    {
        $role = $this->makeRole( 'sd' );
        $this->transitionRow( $role, 'billing', '*', 'closed' );
        $admin = $this->adminFor( $this->admin() );
        $r = $admin->seed( 'billing' );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( array( $this->roleId( $role ) . '|billing|*|closed' ), $this->rows() );
        $this->assertSame( array(), $admin->audits );
    }

    public function testWithoutTheRulesFunction()
    {
        $staff = $this->staffUser( 'nr' );
        $this->assertFalse( ( new ticketsystemAccess( $staff ) )->may( 'rules' ) );
        $this->assertTrue( ( new ticketsystemAccess( $this->admin() ) )->may( 'rules' ) );
        $role = $this->makeRole( 'nr' );
        $this->transitionRow( $role, 'billing', '*', 'closed' );
        $admin = $this->adminFor( $staff );
        $this->assertFalse( $admin->mayEdit() );
        $before = $this->rows();
        $posts = array(
            array( 'RulesSave' => '1', 'RulesRole' => (string)$this->roleId( $role ), 'RulesQueue' => 'billing', 'Transition' => array( '*' => array( 'open' ) ) ),
            array( 'RulesSeed' => '1', 'RulesQueue' => 'technical' ),
            array( 'RulesReset' => '1', 'RulesResetConfirm' => '1', 'RulesQueue' => 'billing' ),
            array( 'RulesRemoveStale' => '1' ),
        );
        foreach ( $posts as $post )
        {
            $r = $admin->handle( $post, true );
            $this->assertFalse( $r['ok'], json_encode( $post ) );
            $this->assertSame( ticketsystemRulesAdmin::REFUSED, $r['message'] );
        }
        $this->assertFalse( $admin->saveTransitions( $this->roleId( $role ), 'billing', array() )['ok'] );
        $this->assertSame( $before, $this->rows() );
        $this->assertSame( array(), $admin->audits );
    }

    public function testBackToTodaysRules()
    {
        $role = $this->makeRole( 'bk' );
        $this->transitionRow( $role, 'billing', '*', 'closed' );
        $this->transitionRow( $role, 'billing', 'open', 'resolved' );
        $this->transitionRow( $role, 'technical', '*', 'closed' );
        $admin = $this->adminFor( $this->admin() );

        // without the confirmation nothing goes
        $r = $admin->handle( array( 'RulesReset' => '1', 'RulesQueue' => 'billing' ), true );
        $this->assertFalse( $r['ok'] );
        $this->assertCount( 3, $this->rows() );

        $r = $admin->handle( array( 'RulesReset' => '1', 'RulesResetConfirm' => '1', 'RulesQueue' => 'billing' ), true );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( array( $this->roleId( $role ) . '|technical|*|closed' ), $this->rows() );
        $this->assertFalse( $admin->governed()['billing'] );
        $this->assertTrue( $admin->governed()['technical'] );
        $this->assertCount( 1, $admin->audits );
        $this->assertSame( 'reset', $admin->audits[0]['Action'] );
        $this->assertSame( 2, $admin->audits[0]['Rows before'] );
        $this->assertSame( 0, $admin->audits[0]['Rows after'] );

        // the queue follows today's rules again: staff set what the status set allows
        $t = $this->openTicket( $this->customer( 'bk' ), array( 'category' => 'billing' ) );
        $this->assertFalse( $this->serviceFor( $this->staffUser( 'bk' ) )->statusGoverned( $t ) );
        $this->assertTrue( $this->serviceFor( $this->staffUser( 'bk2' ) )->changeStatus( $t, 'set', 'on_hold' )['ok'] );
    }

    public function testExpiredFormTokenStoresNothing()
    {
        $role = $this->makeRole( 'tk' );
        $admin = $this->adminFor( $this->admin() );
        $posts = array(
            array( 'RulesSave' => '1', 'RulesRole' => (string)$this->roleId( $role ), 'RulesQueue' => 'billing', 'Transition' => array( '*' => array( 'open' ) ) ),
            array( 'RulesSeed' => '1', 'RulesQueue' => 'billing' ),
            array( 'RulesReset' => '1', 'RulesResetConfirm' => '1', 'RulesQueue' => 'technical' ),
            array( 'RulesRemoveStale' => '1' ),
        );
        $this->transitionRow( $role, 'technical', '*', 'closed' );
        $this->transitionRow( $role, 'technical', '*', 'gone_status' );
        foreach ( $posts as $post )
        {
            $r = $admin->handle( $post, false );
            $this->assertFalse( $r['ok'] );
            $this->assertSame( ticketsystemRulesAdmin::EXPIRED, $r['message'] );
        }
        $this->assertSame( array( $this->roleId( $role ) . '|technical|*|closed', $this->roleId( $role ) . '|technical|*|gone_status' ), $this->rows() );
        $this->assertSame( array(), $admin->audits );
    }

    public function testNoButtonDoesNothing()
    {
        $r = $this->adminFor( $this->admin() )->handle( array( 'RulesQueue' => 'billing' ), false );
        $this->assertNull( $r['ok'] );
    }

    public function testUnknownStatusRoleOrQueueRefused()
    {
        $role = $this->makeRole( 'uk' );
        $id = $this->roleId( $role );
        $admin = $this->adminFor( $this->admin() );
        $this->transitionRow( $role, 'billing', '*', 'closed' );
        $before = $this->rows();
        $cases = array(
            'unknown role' => array( 999999, 'billing', array( '*' => array( 'open' ) ), 'role' ),
            'unknown queue' => array( $id, 'nowhere', array( '*' => array( 'open' ) ), 'queue' ),
            'unknown target' => array( $id, 'billing', array( '*' => array( 'no_such_status' ) ), 'no_such_status' ),
            'unknown source' => array( $id, 'billing', array( 'no_such_status' => array( 'open' ) ), 'no_such_status' ),
            'wildcard target' => array( $id, 'billing', array( 'open' => array( '*' ) ), '*' ),
            'not a list' => array( $id, 'billing', array( 'open' => 'closed' ), 'open' ),
            'nested' => array( $id, 'billing', array( 'open' => array( array( 'closed' ) ) ), 'open' ),
        );
        foreach ( $cases as $label => $case )
        {
            list( $roleId, $queue, $pairs, $named ) = $case;
            $r = $admin->saveTransitions( $roleId, $queue, $pairs );
            $this->assertFalse( $r['ok'], $label );
            $this->assertNotSame( array(), $r['errors'], $label );
            $this->assertStringContainsString( $named, implode( ' ', $r['errors'] ), $label );
            $this->assertSame( $before, $this->rows(), $label );
        }
        // the same through the form: a role id that is not a number, a queue that is not a string
        foreach ( array( array( 'RulesRole' => 'x', 'RulesQueue' => 'billing' ), array( 'RulesRole' => (string)$id, 'RulesQueue' => array( 'billing' ) ),
                         array( 'RulesRole' => (string)$id, 'RulesQueue' => 'billing', 'Transition' => 'open' ) ) as $post )
        {
            $r = $admin->handle( $post + array( 'RulesSave' => '1' ), true );
            $this->assertFalse( $r['ok'], json_encode( $post ) );
        }
        $this->assertFalse( $admin->seed( 'nowhere' )['ok'] );
        $this->assertFalse( $admin->reset( 'nowhere', true )['ok'] );
        $this->assertSame( $before, $this->rows() );
        $this->assertSame( array(), $admin->audits );
    }

    public function testSaveReplacesOnlyThatRoleAndQueue()
    {
        $a = $this->makeRole( 'ra' );
        $b = $this->makeRole( 'rb' );
        $this->transitionRow( $a, 'billing', '*', 'closed' );
        $this->transitionRow( $a, 'technical', '*', 'closed' );
        $this->transitionRow( $b, 'billing', '*', 'closed' );
        $admin = $this->adminFor( $this->admin() );
        $r = $admin->handle( array( 'RulesSave' => '1', 'RulesRole' => (string)$this->roleId( $a ), 'RulesQueue' => 'billing',
                                    'Transition' => array( '*' => array( 'on_hold', 'on_hold' ), 'open' => array( 'resolved' ), 'resolved' => array( 'resolved' ) ) ), true );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( $this->roleId( $a ), $r['role'] );
        $this->assertSame( 'billing', $r['queue'] );
        $expected = array(
            $this->roleId( $a ) . '|billing|*|on_hold', $this->roleId( $a ) . '|billing|open|resolved',
            $this->roleId( $a ) . '|technical|*|closed', $this->roleId( $b ) . '|billing|*|closed' );
        sort( $expected );
        $this->assertSame( $expected, $this->rows() );
        $this->assertSame( array( '*' => array( 'on_hold' ), 'open' => array( 'resolved' ) ), $admin->transitions( $this->roleId( $a ), 'billing' ) );
        $this->assertCount( 1, $admin->audits );
        $this->assertSame( 'save', $admin->audits[0]['Action'] );
        $this->assertSame( 'transitions', $admin->audits[0]['Section'] );
        $this->assertSame( $this->roleId( $a ), $admin->audits[0]['Role'] );
        $this->assertSame( 1, $admin->audits[0]['Rows before'] );
        $this->assertSame( 2, $admin->audits[0]['Rows after'] );

        // an empty matrix leaves the role nothing in the queue, which stays governed
        $this->assertTrue( $admin->saveTransitions( $this->roleId( $a ), 'billing', array() )['ok'] );
        $this->assertSame( array(), $admin->transitions( $this->roleId( $a ), 'billing' ) );
        $this->assertTrue( $admin->governed()['billing'] );
    }

    public function testEveryQueueRowsGovernEveryQueue()
    {
        $role = $this->makeRole( 'ev' );
        $admin = $this->adminFor( $this->admin() );
        $this->assertTrue( $admin->saveTransitions( $this->roleId( $role ), '*', array( '*' => array( 'closed' ) ) )['ok'] );
        $this->assertSame( array( $this->roleId( $role ) . '|*|*|closed' ), $this->rows() );
        foreach ( $admin->governed() as $queue => $governed )
            $this->assertTrue( $governed, $queue );
        $this->assertArrayHasKey( '*', $admin->queues() );
    }

    public function testStatusSetChangedListsStale()
    {
        $role = $this->makeRole( 'st' );
        $gone = $this->makeRole( 'gone' );
        $this->transitionRow( $role, 'billing', '*', 'closed' );
        $this->transitionRow( $role, 'billing', 'open', 'resolved' );
        $this->transitionRow( $role, 'billing', 'on_hold', 'closed' );
        $this->transitionRow( $role, 'billing', '*', 'waiting_staff' );
        $this->transitionRow( $role, 'no_such_queue', '*', 'closed' );
        $this->transitionRow( $gone, 'technical', '*', 'closed' );
        $goneId = $this->roleId( $gone );
        eZRole::removeRole( $goneId );

        $this->setIni( 'StatusSettings', 'StatusSet', 'original' );
        $admin = $this->adminFor( $this->admin() );
        $stale = array();
        foreach ( $admin->stale() as $row )
            $stale[] = $row['role_id'] . '|' . $row['queue'] . '|' . $row['from_status'] . '|' . $row['to_status'];
        sort( $stale );
        $expected = array( $this->roleId( $role ) . '|billing|on_hold|closed', $this->roleId( $role ) . '|billing|*|waiting_staff',
                           $this->roleId( $role ) . '|no_such_queue|*|closed', $goneId . '|technical|*|closed' );
        sort( $expected );
        $this->assertSame( $expected, $stale );
        foreach ( $admin->stale() as $row )
            $this->assertNotSame( '', $row['reason'] );

        // the stale rows allow nothing: in the old set's status "on_hold" the role may not close the ticket
        $set = ticketsystemSettings::instance()->statusSet();
        $table = new ticketsystemTransitionTable( $set, array_map( function ( $r ) { return $r->values(); }, ticketsystemTransitionRule::fetchBy( array() ) ) );
        $this->assertSame( array( 'closed' ), $table->targets( 'billing', 'new', array( $this->roleId( $role ) ) ) );

        $r = $admin->handle( array( 'RulesRemoveStale' => '1' ), true );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( array( $this->roleId( $role ) . '|billing|*|closed', $this->roleId( $role ) . '|billing|open|resolved' ), $this->rows() );
        $this->assertSame( array(), $admin->stale() );
        $this->assertCount( 1, $admin->audits );
        $this->assertSame( 'remove-stale', $admin->audits[0]['Action'] );
        $this->assertSame( 4, $admin->audits[0]['Rows before'] );
        $this->assertSame( 0, $admin->audits[0]['Rows after'] );
    }

    public function testSaveRefusesStatusesOfAnotherSet()
    {
        $role = $this->makeRole( 'os' );
        $this->setIni( 'StatusSettings', 'StatusSet', 'original' );
        $r = $this->adminFor( $this->admin() )->saveTransitions( $this->roleId( $role ), 'billing', array( '*' => array( 'on_hold' ) ) );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( array(), $this->rows() );
    }

    public function testInstallerDoesNotGrantRules()
    {
        foreach ( ticketsystemInstaller::roleDefinitions( 'site', 'admin' ) as $role => $policies )
            foreach ( $policies as $p )
                $this->assertFalse( $p[0] === 'ticketsystem' && in_array( $p[1], array( 'rules', '*' ), true ), $role );
        $this->assertFalse( ( new ticketsystemAccess( $this->staffUser( 'in' ) ) )->may( 'rules' ) );
        $this->assertFalse( ( new ticketsystemAccess( $this->customer( 'in' ) ) )->may( 'rules' ) );
    }

    public function testPageVariables()
    {
        $role = $this->makeRole( 'pv' );
        $this->transitionRow( $role, 'billing', 'open', 'resolved' );
        $admin = $this->adminFor( $this->admin() );
        $vars = $admin->pageVars( 'transitions', $this->roleId( $role ), 'billing' );
        $this->assertSame( 'transitions', $vars['section'] );
        $this->assertSame( $this->roleId( $role ), $vars['role'] );
        $this->assertSame( 'billing', $vars['queue'] );
        $this->assertArrayHasKey( $this->roleId( $role ), $vars['roles'] );
        $this->assertSame( array( 'open' => array( 'resolved' ) ), $vars['matrix'] );
        $this->assertSame( '*', $vars['sources'][0]['id'] );
        $this->assertTrue( $vars['governed']['billing'] );
        $this->assertTrue( $vars['may_edit'] );

        // unknown role or queue in the address: no matrix, no error
        $vars = $admin->pageVars( 'transitions', 999999, 'nowhere' );
        $this->assertSame( 0, $vars['role'] );
        $this->assertSame( '', $vars['queue'] );
        $this->assertSame( array(), $vars['matrix'] );
    }

    private function fieldRows( array $conds = array() ): array
    {
        $out = array();
        foreach ( ticketsystemFieldRule::fetchBy( $conds ) as $r )
            $out[] = $r->attribute( 'role_id' ) . '|' . $r->attribute( 'queue' ) . '|' . $r->attribute( 'status' ) . '|' . $r->attribute( 'field_key' ) . '|' . $r->attribute( 'field_mode' );
        sort( $out );
        return $out;
    }

    public function testFieldRulesRoundTrip()
    {
        $this->makeField( array( 'identifier' => 'version', 'name' => 'Version', 'categories' => '|billing|' ) );
        $this->makeField( array( 'identifier' => 'other', 'name' => 'Other', 'categories' => '|technical|' ) );
        $this->makeField( array( 'identifier' => 'any', 'name' => 'Any' ) );
        $a = $this->makeRole( 'fa' );
        $b = $this->makeRole( 'fb' );
        $this->fieldRuleRow( $a, 'billing', 'open', 'priority', 'hidden' );
        $this->fieldRuleRow( $a, 'technical', '*', 'priority', 'hidden' );
        $this->fieldRuleRow( $b, 'billing', '*', 'priority', 'hidden' );
        $admin = $this->adminFor( $this->admin() );

        $view = $admin->fields( 'billing', $this->roleId( $a ) );
        $this->assertSame( array( 'priority', 'queue', 'assignee', 'cf_version', 'cf_any' ), array_keys( $view['fields'] ) );
        $this->assertSame( '*', $view['statuses'][0]['id'] );
        $this->assertSame( array( 'priority' => array( 'open' => 'hidden' ) ), $view['rules'] );

        $r = $admin->handle( array( 'RulesSaveFields' => '1', 'RulesRole' => (string)$this->roleId( $a ), 'RulesQueue' => 'billing',
            'FieldMode' => array( 'priority' => array( '*' => 'readonly', 'open' => '' ), 'cf_version' => array( 'resolved' => 'required' ),
                                  'assignee' => array( 'on_hold' => 'editable' ) ) ), true );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( $this->roleId( $a ), $r['role'] );
        $this->assertSame( 'billing', $r['queue'] );
        $id = $this->roleId( $a );
        $expected = array( $id . '|billing|*|priority|readonly', $id . '|billing|on_hold|assignee|editable', $id . '|billing|resolved|cf_version|required',
                           $id . '|technical|*|priority|hidden', $this->roleId( $b ) . '|billing|*|priority|hidden' );
        sort( $expected );
        $this->assertSame( $expected, $this->fieldRows() );
        $this->assertSame( array( 'priority' => array( '*' => 'readonly' ), 'assignee' => array( 'on_hold' => 'editable' ), 'cf_version' => array( 'resolved' => 'required' ) ),
                           $admin->fields( 'billing', $id )['rules'] );
        $this->assertCount( 1, $admin->audits );
        $this->assertSame( 'save', $admin->audits[0]['Action'] );
        $this->assertSame( 'fields', $admin->audits[0]['Section'] );
        $this->assertSame( 1, $admin->audits[0]['Rows before'] );
        $this->assertSame( 3, $admin->audits[0]['Rows after'] );
        // the stored rows take effect
        $this->assertSame( array( 'mode' => 'readonly', 'required' => false ),
            ( new ticketsystemFieldRights( array_map( function ( $r ) { return $r->values(); }, ticketsystemFieldRule::fetchBy( array() ) ) ) )->rule( 'billing', 'open', 'priority', array( $id ) ) );

        // an empty form leaves the role nothing in the queue
        $this->assertTrue( $admin->saveFields( $id, 'billing', array() )['ok'] );
        $this->assertSame( array( 'priority' => array( '*' => 'hidden' ) ), $admin->fields( 'technical', $id )['rules'] );
        $this->assertSame( array(), $admin->fields( 'billing', $id )['rules'] );
    }

    public function testUnknownField()
    {
        $this->makeField( array( 'identifier' => 'only_tech', 'name' => 'Tech', 'categories' => '|technical|' ) );
        $this->makeField( array( 'identifier' => 'gone', 'name' => 'Gone', 'retired' => 1 ) );
        $role = $this->makeRole( 'uf' );
        $id = $this->roleId( $role );
        $this->fieldRuleRow( $role, 'billing', '*', 'priority', 'hidden' );
        $admin = $this->adminFor( $this->admin() );
        $before = $this->fieldRows();
        $cases = array(
            'unknown' => array( $id, 'billing', array( 'cf_nothing' => array( '*' => 'hidden' ) ), 'cf_nothing' ),
            'other queue' => array( $id, 'billing', array( 'cf_only_tech' => array( '*' => 'hidden' ), 'priority' => array( '*' => 'hidden' ) ), 'cf_only_tech' ),
            'retired' => array( $id, 'billing', array( 'cf_gone' => array( '*' => 'hidden' ) ), 'cf_gone' ),
            'identifier without prefix' => array( $id, 'billing', array( 'only_tech' => array( '*' => 'hidden' ) ), 'only_tech' ),
            'not a list' => array( $id, 'billing', array( 'priority' => 'hidden' ), 'priority' ),
            'unknown status' => array( $id, 'billing', array( 'priority' => array( 'no_such_status' => 'hidden' ) ), 'no_such_status' ),
            'unknown mode' => array( $id, 'billing', array( 'priority' => array( '*' => 'writable' ) ), 'priority' ),
            'mode not a string' => array( $id, 'billing', array( 'priority' => array( '*' => array( 'hidden' ) ) ), 'priority' ),
            'unknown role' => array( 999999, 'billing', array( 'priority' => array( '*' => 'hidden' ) ), 'role' ),
            'unknown queue' => array( $id, 'nowhere', array( 'priority' => array( '*' => 'hidden' ) ), 'queue' ),
        );
        foreach ( $cases as $label => $case )
        {
            list( $roleId, $queue, $modes, $named ) = $case;
            $r = $admin->saveFields( $roleId, $queue, $modes );
            $this->assertFalse( $r['ok'], $label );
            $this->assertStringContainsString( $named, implode( ' ', $r['errors'] ), $label );
            $this->assertSame( $before, $this->fieldRows(), $label );
        }
        foreach ( array( array( 'RulesRole' => 'x', 'RulesQueue' => 'billing' ), array( 'RulesRole' => (string)$id, 'RulesQueue' => 'billing', 'FieldMode' => 'hidden' ) ) as $post )
            $this->assertFalse( $admin->handle( $post + array( 'RulesSaveFields' => '1' ), true )['ok'], json_encode( $post ) );
        $this->assertSame( $before, $this->fieldRows() );
        $this->assertSame( array(), $admin->audits );
    }

    public function testSaveFieldsReplacesOnlyThatRoleAndQueue()
    {
        $a = $this->makeRole( 'fra' );
        $this->fieldRuleRow( $a, 'technical', '*', 'queue', 'readonly' );
        $this->transitionRow( $a, 'billing', '*', 'closed' );
        $admin = $this->adminFor( $this->admin() );
        $this->assertTrue( $admin->saveFields( $this->roleId( $a ), 'billing', array( 'queue' => array( '*' => 'hidden' ) ) )['ok'] );
        $this->assertSame( array( $this->roleId( $a ) . '|billing|*|queue|hidden', $this->roleId( $a ) . '|technical|*|queue|readonly' ), $this->fieldRows() );
        $this->assertSame( array( $this->roleId( $a ) . '|billing|*|closed' ), $this->rows() );
        // every queue is a queue of its own and offers every custom field
        $this->makeField( array( 'identifier' => 'scoped', 'categories' => '|billing|' ) );
        $admin = $this->adminFor( $this->admin() );
        $this->assertArrayHasKey( 'cf_scoped', $admin->fields( '*' )['fields'] );
        $this->assertTrue( $admin->saveFields( $this->roleId( $a ), '*', array( 'cf_scoped' => array( 'open' => 'readonly' ) ) )['ok'] );
    }

    public function testFieldsWithoutTheRulesFunctionOrWithAnExpiredToken()
    {
        $role = $this->makeRole( 'fn' );
        $this->fieldRuleRow( $role, 'billing', '*', 'priority', 'hidden' );
        $before = $this->fieldRows();
        $post = array( 'RulesSaveFields' => '1', 'RulesRole' => (string)$this->roleId( $role ), 'RulesQueue' => 'billing',
                       'FieldMode' => array( 'priority' => array( '*' => 'readonly' ) ) );
        $staff = $this->adminFor( $this->staffUser( 'fn' ) );
        $r = $staff->handle( $post, true );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( ticketsystemRulesAdmin::REFUSED, $r['message'] );
        $this->assertFalse( $staff->saveFields( $this->roleId( $role ), 'billing', array() )['ok'] );
        $admin = $this->adminFor( $this->admin() );
        $r = $admin->handle( $post, false );
        $this->assertFalse( $r['ok'] );
        $this->assertSame( ticketsystemRulesAdmin::EXPIRED, $r['message'] );
        $this->assertSame( $before, $this->fieldRows() );
        $this->assertSame( array(), $staff->audits );
        $this->assertSame( array(), $admin->audits );
    }

    public function testRemovedCustomFieldIsStale()
    {
        $field = $this->makeField( array( 'identifier' => 'removed', 'categories' => '|billing|' ) );
        $keep = $this->makeField( array( 'identifier' => 'kept' ) );
        $role = $this->makeRole( 'rs' );
        $gone = $this->makeRole( 'rsg' );
        $this->fieldRuleRow( $role, 'billing', '*', 'cf_removed', 'hidden' );
        $this->fieldRuleRow( $role, 'billing', '*', 'cf_kept', 'readonly' );
        $this->fieldRuleRow( $role, 'billing', 'open', 'priority', 'readonly' );
        $this->fieldRuleRow( $role, 'billing', 'no_such_status', 'priority', 'readonly' );
        $this->fieldRuleRow( $role, 'technical', '*', 'cf_removed', 'hidden' );
        $this->fieldRuleRow( $gone, 'billing', '*', 'priority', 'hidden' );
        $this->transitionRow( $role, 'billing', '*', 'closed' );
        eZRole::removeRole( $this->roleId( $gone ) );
        eZDB::instance()->query( 'DELETE FROM ticketsystem_field WHERE id = ' . (int)$field->attribute( 'id' ) );
        ticketsystemField::forget();

        $admin = $this->adminFor( $this->admin() );
        $stale = array();
        foreach ( $admin->stale() as $row )
            if ( $row['kind'] === 'field' )
            {
                $this->assertNotSame( '', $row['reason'] );
                $stale[] = $row['role_id'] . '|' . $row['queue'] . '|' . $row['from_status'] . '|' . $row['field'];
            }
        sort( $stale );
        $id = $this->roleId( $role );
        $expected = array( $id . '|billing|*|cf_removed', $id . '|billing|no_such_status|priority', $id . '|technical|*|cf_removed', $this->roleId( $gone ) . '|billing|*|priority' );
        sort( $expected );
        $this->assertSame( $expected, $stale );
        $this->assertCount( 3, $admin->fields( 'billing', $id )['stale'] );

        $r = $admin->handle( array( 'RulesRemoveStale' => '1' ), true );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( array( $id . '|billing|*|cf_kept|readonly', $id . '|billing|open|priority|readonly' ), $this->fieldRows() );
        $this->assertSame( 1, $admin->writes );
        $this->assertSame( array( $id . '|billing|*|closed' ), $this->rows() );
        $this->assertSame( array(), $admin->stale() );
        $this->assertSame( 'remove-stale', $admin->audits[0]['Action'] );
        $this->assertSame( 4, $admin->audits[0]['Rows before'] );
    }

    public function testRetiredFieldRulesSurvive()
    {
        $field = $this->makeField( array( 'identifier' => 'old', 'categories' => '|billing|' ) );
        $role = $this->makeRole( 'rt' );
        $id = $this->roleId( $role );
        $this->fieldRuleRow( $role, 'billing', '*', 'cf_old', 'hidden' );
        $this->fieldRuleRow( $role, 'billing', '*', 'priority', 'hidden' );
        eZDB::instance()->query( 'UPDATE ticketsystem_field SET retired = 1 WHERE id = ' . (int)$field->attribute( 'id' ) );
        ticketsystemField::forget();

        $admin = $this->adminFor( $this->admin() );
        $this->assertSame( array(), $admin->stale() );
        $this->assertArrayNotHasKey( 'cf_old', $admin->fields( 'billing', $id )['fields'] );
        $r = $admin->saveFields( $id, 'billing', array( 'priority' => array( '*' => 'readonly' ) ) );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( array( $id . '|billing|*|cf_old|hidden', $id . '|billing|*|priority|readonly' ), $this->fieldRows() );
        $this->assertSame( array( 'cf_old' ), array_keys( array_diff_key( array( 'cf_old' => 1 ), $admin->fields( 'billing', $id )['fields'] ) ) );
        $this->assertTrue( $admin->removeStale()['ok'] );
        $this->assertCount( 2, $this->fieldRows() );
        $this->assertCount( 1, $admin->audits );
        $this->assertSame( 2, $admin->audits[0]['Rows before'] );
        $this->assertSame( 2, $admin->audits[0]['Rows after'] );

        // brought back, the rule applies again
        eZDB::instance()->query( 'UPDATE ticketsystem_field SET retired = 0 WHERE id = ' . (int)$field->attribute( 'id' ) );
        ticketsystemField::forget();
        $admin = $this->adminFor( $this->admin() );
        $this->assertSame( array( 'mode' => 'hidden', 'required' => false ),
            ( new ticketsystemFieldRights( array_map( function ( $r ) { return $r->values(); }, ticketsystemFieldRule::fetchBy( array() ) ) ) )->rule( 'billing', 'open', 'cf_old', array( $id ) ) );
        $this->assertArrayHasKey( 'cf_old', $admin->fields( 'billing', $id )['fields'] );
    }

    public function testRemoveStaleIsOneTransactionAndReportsWhatWasRemoved()
    {
        $role = $this->makeRole( 'tx' );
        $this->transitionRow( $role, 'billing', '*', 'gone_status' );
        $this->fieldRuleRow( $role, 'billing', 'gone_status', 'priority', 'hidden' );
        $admin = $this->adminFor( $this->admin() );
        $admin->failWrites = true;
        $r = $admin->removeStale();
        $this->assertFalse( $r['ok'] );
        $this->assertSame( ticketsystemRulesAdmin::WRITE_ERROR, $r['message'] );
        $this->assertSame( 1, $admin->writes );
        $this->assertCount( 1, $this->rows() );
        $this->assertCount( 1, $this->fieldRows() );
        $this->assertSame( array(), $admin->audits );
        $admin->failWrites = false;
        $this->assertTrue( $admin->removeStale()['ok'] );
        $this->assertSame( 2, $admin->writes );
        $this->assertSame( 'transitions+fields', $admin->audits[0]['Section'] );

        $this->fieldRuleRow( $role, 'billing', 'gone_status', 'priority', 'hidden' );
        $this->assertTrue( $admin->removeStale()['ok'] );
        $this->assertSame( 'fields', $admin->audits[1]['Section'] );
        $this->transitionRow( $role, 'billing', '*', 'gone_status' );
        $this->assertTrue( $admin->removeStale()['ok'] );
        $this->assertSame( 'transitions', $admin->audits[2]['Section'] );
    }

    public function testUnreadableDefinitionsOrRolesFailClosed()
    {
        $role = $this->makeRole( 'fc' );
        $id = $this->roleId( $role );
        $this->fieldRuleRow( $role, 'billing', '*', 'cf_whatever', 'hidden' );
        $this->fieldRuleRow( $role, 'billing', 'gone_status', 'priority', 'hidden' );
        foreach ( array( 'breakDefinitions', 'breakRoles' ) as $break )
        {
            $admin = $this->adminFor( $this->admin() );
            $admin->$break = true;
            $this->assertSame( array(), $admin->stale(), $break );
            foreach ( array( $admin->saveFields( $id, 'billing', array( 'priority' => array( '*' => 'readonly' ) ) ), $admin->removeStale() ) as $r )
            {
                $this->assertFalse( $r['ok'], $break );
                $this->assertSame( ticketsystemRulesAdmin::UNREADABLE, $r['message'], $break );
            }
            $this->assertCount( 2, $this->fieldRows(), $break );
            $this->assertSame( array(), $admin->audits, $break );
            $this->assertSame( 0, $admin->writes, $break );
        }
    }

    public function testSavingTheLastRowsOfAQueueSaysItIsUngoverned()
    {
        $role = $this->makeRole( 'ug' );
        $other = $this->makeRole( 'ug2' );
        $this->transitionRow( $role, 'billing', '*', 'closed' );
        $this->transitionRow( $other, 'billing', '*', 'closed' );
        $admin = $this->adminFor( $this->admin() );
        $r = $admin->saveTransitions( $this->roleId( $role ), 'billing', array() );
        $this->assertTrue( $r['ok'] );
        $this->assertSame( 'The changes were saved.', $r['message'], 'another role still has rows' );
        $r = $admin->saveTransitions( $this->roleId( $other ), 'billing', array() );
        $this->assertTrue( $r['ok'] );
        $this->assertSame( 'The changes were saved.' . ticketsystemRulesAdmin::UNGOVERNED, $r['message'] );
        $this->assertFalse( $admin->governed()['billing'] );
    }

    public function testResetNamesTheRowsForEveryQueue()
    {
        $role = $this->makeRole( 'rs' );
        $this->transitionRow( $role, 'billing', '*', 'closed' );
        $this->transitionRow( $role, '*', '*', 'closed' );
        $admin = $this->adminFor( $this->admin() );
        $r = $admin->reset( 'billing', true );
        $this->assertTrue( $r['ok'] );
        $this->assertStringContainsString( '("*") still apply', $r['message'] );
        $this->transitionRow( $role, 'technical', '*', 'closed' );
        $r = $admin->reset( '*', true );
        $this->assertStringContainsString( 'keep them', $r['message'] );
        $this->assertSame( array( $this->roleId( $role ) . '|technical|*|closed' ), $this->rows() );
        $this->assertTrue( $admin->reset( 'technical', true )['ok'] );
        $this->transitionRow( $role, '*', '*', 'closed' );
        $this->assertSame( 'The rows for every queue ("*") were removed.', $admin->reset( '*', true )['message'] );
        $this->assertSame( 'The queue follows today\'s rules again.', $admin->reset( 'billing', true )['message'] );
    }

    public function testRemovingStaleRowsSaysWhenAQueueIsUngoverned()
    {
        $role = $this->makeRole( 'sg' );
        $this->transitionRow( $role, 'billing', '*', 'gone_status' );
        $admin = $this->adminFor( $this->admin() );
        $stale = $admin->stale();
        $this->assertSame( array( 'a status is not in the status set' ), $stale[0]['reasons'] );
        $r = $admin->removeStale();
        $this->assertTrue( $r['ok'] );
        $this->assertSame( 'The stale rules were removed.' . ticketsystemRulesAdmin::UNGOVERNED, $r['message'] );
    }

    public function testThePageRendersInBothDesigns()
    {
        $role = $this->makeRole( 'pg' );
        $this->transitionRow( $role, 'billing', '*', 'closed' );
        $this->transitionRow( $role, 'billing', '*', 'gone_status' );
        $admin = $this->adminFor( $this->admin() );
        $id = $this->roleId( $role );
        $admin->saveFields( $id, 'billing', array( 'priority' => array( '*' => 'readonly' ) ) );
        foreach ( array( 'transitions', 'fields' ) as $section )
            foreach ( array( 'standard', 'admin4' ) as $design )
            {
                $vars = $admin->pageVars( $section, $id, 'billing' );
                $vars['queue_param'] = 'billing';
                $tpl = eZTemplate::factory();
                foreach ( $vars + array( 'ts_token' => 'tok', 'ts_token_field' => 'TsToken', 'ts_messages' => array(), 'ts_errors' => array(),
                                         'ts_view' => 'rules', 'ts_chrome' => 'standard', 'ts_admin' => array( 'may_create' => false, 'is_staff' => true, 'may_report' => false, 'may_rules' => true, 'import' => false ) ) as $k => $v )
                    $tpl->setVariable( $k, $v );
                $html = $tpl->fetch( 'extension/ticketsystem/design/' . $design . '/templates/ticketsystem/rules.tpl' );
                $this->assertStringContainsString( 'name="TsToken"', $html, "$design $section" );
                $this->assertStringNotContainsString( 'Fatal', $html );
                if ( $section === 'fields' )
                {
                    $this->assertStringContainsString( 'name="FieldMode[priority][*]"', $html, $design );
                    $this->assertMatchesRegularExpression( '/<option value="readonly" selected="selected">/', $html, $design );
                    $this->assertStringContainsString( 'name="RulesSaveFields"', $html, $design );
                }
                else
                    $this->assertStringContainsString( 'name="RulesSave"', $html, $design );
                $this->assertStringContainsString( 'gone_status', $html, "$design: the stale row is listed" );
            }
    }

    public function testAQueueNamedAllKeepsItsOwnAddress()
    {
        $this->setIni( 'CategorySettings', 'Categories', array( 'general' => 'General question', 'all' => 'All about it' ) );
        $admin = $this->adminFor( $this->admin() );
        $vars = $admin->pageVars( 'transitions', 0, 'all' );
        $this->assertSame( 'all', $vars['queue'], 'the queue named "all", not every queue' );
        $this->assertSame( '~all', $vars['queue_param'] );
        $this->assertSame( array( '*' => 'all', 'general' => 'general', 'all' => '~all' ), $vars['queue_params'] );
        $this->assertSame( '*', $admin->pageVars( 'transitions', 0, ticketsystemRulesAdmin::queueFromAddress( 'all' ) )['queue'] );
        foreach ( array( 'standard', 'admin4' ) as $design )
        {
            $tpl = eZTemplate::factory();
            foreach ( $admin->pageVars( 'transitions', 0, '' ) + array( 'ts_token' => 'tok', 'ts_token_field' => 'TsToken', 'ts_messages' => array(), 'ts_errors' => array(),
                                     'ts_view' => 'rules', 'ts_chrome' => 'standard', 'ts_admin' => array( 'may_create' => false, 'is_staff' => true, 'may_report' => false, 'may_rules' => true, 'import' => false ) ) as $k => $v )
                $tpl->setVariable( $k, $v );
            $html = $tpl->fetch( 'extension/ticketsystem/design/' . $design . '/templates/ticketsystem/rules.tpl' );
            $this->assertStringContainsString( '/(queue)/~all"', $html, "$design: the queue named all" );
            $this->assertStringContainsString( '/(queue)/all"', $html, "$design: every queue" );
        }
    }

    public function testThePageWithoutAQueueRendersNoSaveForm()
    {
        $role = $this->makeRole( 'nq' );
        $this->transitionRow( $role, 'billing', '*', 'closed' );
        $admin = $this->adminFor( $this->admin() );
        foreach ( array( 'transitions', 'fields' ) as $section )
            foreach ( array( 'standard', 'admin4' ) as $design )
                foreach ( array( 0, $this->roleId( $role ) ) as $roleId )
                {
                    $vars = $admin->pageVars( $section, $roleId, '' );
                    $vars['queue_param'] = '';
                    $tpl = eZTemplate::factory();
                    foreach ( $vars + array( 'ts_token' => 'tok', 'ts_token_field' => 'TsToken', 'ts_messages' => array(), 'ts_errors' => array(),
                                             'ts_view' => 'rules', 'ts_chrome' => 'standard', 'ts_admin' => array( 'may_create' => false, 'is_staff' => true, 'may_report' => false, 'may_rules' => true, 'import' => false ) ) as $k => $v )
                        $tpl->setVariable( $k, $v );
                    $html = $tpl->fetch( 'extension/ticketsystem/design/' . $design . '/templates/ticketsystem/rules.tpl' );
                    $where = "$design $section role $roleId";
                    foreach ( array( 'RulesSave"', 'RulesSaveFields', 'RulesSeed', 'RulesReset"', 'name="RulesQueue" value=""' ) as $needle )
                        $this->assertStringNotContainsString( $needle, $html, "$where: $needle" );
                    $this->assertStringContainsString( 'ts-r-choose', $html, $where );
                    $this->assertStringNotContainsString( 'Undefined', $html, $where );
                }
    }
}
