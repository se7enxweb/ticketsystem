<?php
/**
 * The installer creates the tables of custom fields on a database that lacks them.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemFieldSchemaTest extends ticketsystemDatabaseTestCase
{
    public function testInstallerCreatesMissingFieldTables()
    {
        $db = eZDB::instance();
        $db->query( 'DROP TABLE ticketsystem_field_value' );
        $db->query( 'DROP TABLE ticketsystem_field' );
        $have = ticketsystemSchema::existingTables( $db );
        $this->assertNotContains( 'ticketsystem_field', $have );
        $this->assertNotContains( 'ticketsystem_field_value', $have );

        $installer = new ticketsystemInstaller( false );
        $installer->tables();
        $this->assertTrue( $installer->ok, implode( "\n", $installer->lines ) );
        $text = implode( "\n", $installer->lines );
        $this->assertStringContainsString( 'create table ticketsystem_field', $text );
        $have = ticketsystemSchema::existingTables( $db );
        $this->assertContains( 'ticketsystem_field', $have );
        $this->assertContains( 'ticketsystem_field_value', $have );
    }
}
