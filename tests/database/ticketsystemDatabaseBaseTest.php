<?php
/**
 * Smoke test of the database test base: the installer creates the tables on a throwaway database, a second run
 * changes nothing, and a customer can open a ticket whose mail is captured.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemDatabaseBaseTest extends ticketsystemDatabaseTestCase
{
    public function testInstallerCreatedTheTables()
    {
        $have = ticketsystemSchema::existingTables( eZDB::instance() );
        foreach ( ticketsystemSchema::TABLES as $table )
            $this->assertContains( $table, $have, "table $table was not created" );
    }

    public function testInstallerSecondRunChangesNothing()
    {
        $installer = new ticketsystemInstaller( true );
        $installer->tables();
        foreach ( $installer->lines as $line )
            $this->assertStringStartsNotWith( 'WOULD ', $line, 'a second run would change something' );
        $this->assertTrue( $installer->ok, implode( "\n", $installer->lines ) );
    }

    public function testCustomerOpensATicketAndAMailIsCaptured()
    {
        $customer = $this->customer();
        $ticket = $this->openTicket( $customer );
        $fetched = ticketsystemTicket::fetch( $ticket->attribute( 'id' ) );
        $this->assertNotNull( $fetched );
        $this->assertSame( (int)$customer->attribute( 'contentobject_id' ), (int)$fetched->attribute( 'opener_id' ) );
        $to = array();
        foreach ( (array)ticketsystemMailer::$capture as $mail )
            $to[] = $mail['to'];
        $this->assertContains( $customer->attribute( 'email' ), $to, 'no mail to the customer was captured' );
    }
}
