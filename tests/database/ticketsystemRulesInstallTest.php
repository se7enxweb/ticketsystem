<?php
/**
 * The installer creates the rule tables (status transitions, field rights) on a database that lacks them.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemRulesInstallTest extends ticketsystemDatabaseTestCase
{
    private function dropRuleTables()
    {
        $db = eZDB::instance();
        $db->query( 'DROP TABLE ticketsystem_transition' );
        $db->query( 'DROP TABLE ticketsystem_field_rule' );
    }

    public function testInstallerCreatesTheRuleTables()
    {
        $this->dropRuleTables();
        $have = ticketsystemSchema::existingTables( eZDB::instance() );
        $this->assertNotContains( 'ticketsystem_transition', $have );
        $this->assertNotContains( 'ticketsystem_field_rule', $have );

        $installer = new ticketsystemInstaller( false );
        $installer->tables();
        $this->assertTrue( $installer->ok, implode( "\n", $installer->lines ) );
        $text = implode( "\n", $installer->lines );
        $this->assertStringContainsString( 'create table ticketsystem_transition', $text );
        $this->assertStringContainsString( 'create table ticketsystem_field_rule', $text );
        $have = ticketsystemSchema::existingTables( eZDB::instance() );
        $this->assertContains( 'ticketsystem_transition', $have );
        $this->assertContains( 'ticketsystem_field_rule', $have );
    }

    public function testSecondRunChangesNothing()
    {
        $this->dropRuleTables();
        $first = new ticketsystemInstaller( false );
        $first->tables();
        $this->assertTrue( $first->ok, implode( "\n", $first->lines ) );

        $second = new ticketsystemInstaller( false );
        $second->tables();
        $this->assertTrue( $second->ok, implode( "\n", $second->lines ) );
        foreach ( $second->lines as $line )
            $this->assertStringStartsNotWith( 'DONE', $line, $line );
        $this->assertStringContainsString( 'table ticketsystem_transition exists', implode( "\n", $second->lines ) );
    }

    public function testDryRunCreatesNothing()
    {
        $this->dropRuleTables();
        $installer = new ticketsystemInstaller( true );
        $installer->tables();
        $this->assertStringContainsString( 'WOULD create table ticketsystem_transition', implode( "\n", $installer->lines ) );
        $have = ticketsystemSchema::existingTables( eZDB::instance() );
        $this->assertNotContains( 'ticketsystem_transition', $have );
        $this->assertNotContains( 'ticketsystem_field_rule', $have );

        $real = new ticketsystemInstaller( false );
        $real->tables();
        $this->assertTrue( $real->ok, implode( "\n", $real->lines ) );
    }

    public function testRowsRoundTrip()
    {
        $t = ticketsystemTransitionRule::make( array( 'role_id' => 7, 'queue' => ticketsystemTransitionRule::ANY,
            'from_status' => ticketsystemTransitionRule::ANY, 'to_status' => 'Closed', 'modified' => 5, 'modified_by' => 14 ) );
        $t->store();
        $got = ticketsystemTransitionRule::fetchBy( array( 'role_id' => 7 ) );
        $this->assertCount( 1, $got );
        $this->assertSame( '*', $got[0]->attribute( 'queue' ) );
        $this->assertSame( '*', $got[0]->attribute( 'from_status' ) );
        $this->assertSame( 'Closed', $got[0]->attribute( 'to_status' ) );
        $this->assertCount( 1, ticketsystemTransitionRule::forQueues( array( '*', 'x' ) ) );
        $this->assertCount( 0, ticketsystemTransitionRule::forQueues( array( 'x' ) ) );

        $f = ticketsystemFieldRule::make( array( 'role_id' => 7, 'queue' => 'support', 'status' => ticketsystemFieldRule::ANY,
            'field_key' => 'priority', 'field_mode' => 'readonly', 'modified' => 5, 'modified_by' => 14 ) );
        $f->store();
        $got = ticketsystemFieldRule::fetchBy( array( 'role_id' => 7 ) );
        $this->assertCount( 1, $got );
        $this->assertSame( '*', $got[0]->attribute( 'status' ) );
        $this->assertSame( 'readonly', $got[0]->attribute( 'field_mode' ) );
        $this->assertCount( 1, ticketsystemFieldRule::forQueues( array( 'support' ) ) );
        $this->assertCount( 0, ticketsystemFieldRule::forQueues( array( '*' ) ) );
    }
}
