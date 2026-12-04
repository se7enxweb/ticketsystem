<?php
/**
 * The table of saved ticket views and its row class.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemSavedQueryStorageTest extends ticketsystemDatabaseTestCase
{
    public function testInstallerCreatesTheTable()
    {
        eZDB::instance()->query( 'DROP TABLE ticketsystem_query' );
        $this->assertNotContains( 'ticketsystem_query', ticketsystemSchema::existingTables( eZDB::instance() ) );

        $dry = new ticketsystemInstaller( true );
        $dry->tables();
        $this->assertStringContainsString( 'create table ticketsystem_query', implode( "\n", $dry->lines ) );

        $installer = new ticketsystemInstaller( false );
        $installer->tables();
        $this->assertTrue( $installer->ok, implode( "\n", $installer->lines ) );
        $this->assertContains( 'ticketsystem_query', ticketsystemSchema::existingTables( eZDB::instance() ) );

        $again = new ticketsystemInstaller( false );
        $again->tables();
        $text = implode( "\n", $again->lines );
        $this->assertStringContainsString( 'table ticketsystem_query exists', $text );
        $this->assertStringNotContainsString( 'add column', $text );
    }

    public function testRowRoundTripKeepsUtf8mb4Name()
    {
        $row = ticketsystemSavedQuery::make( array(
            'owner_id' => 7, 'name' => 'Tickets 🎫 Müller', 'visibility' => 'group', 'group_id' => 12, 'in_menu' => 1,
            'definition' => '{"v":1}', 'created' => 100, 'modified' => 100, 'modified_by' => 7 ) );
        $row->store();
        $id = (int)$row->attribute( 'id' );
        $this->assertGreaterThan( 0, $id );

        $found = ticketsystemSavedQuery::fetchBy( array( 'id' => $id ) );
        $this->assertCount( 1, $found );
        $this->assertSame( 'Tickets 🎫 Müller', $found[0]->attribute( 'name' ) );
        $this->assertSame( 'group', $found[0]->attribute( 'visibility' ) );
        $this->assertSame( array( 'v' => 1 ), $found[0]->decoded() );
    }

    public function testDecodedIsEmptyForBrokenJson()
    {
        foreach ( array( '{broken', '', '"text"', '12' ) as $json )
        {
            $row = ticketsystemSavedQuery::make( array( 'definition' => $json ) );
            $this->assertSame( array(), $row->decoded(), $json );
        }
    }
}
