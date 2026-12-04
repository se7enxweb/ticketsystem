<?php
/**
 * DB-less tests of the two rule tables in ticketsystemSchema (status transitions and field rights per role).
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

use PHPUnit\Framework\TestCase;

class ticketsystemRulesSchemaTest extends TestCase
{
    private const RULE_TABLES = array( 'ticketsystem_transition', 'ticketsystem_field_rule' );

    public function testBothTablesAreListed()
    {
        foreach ( self::RULE_TABLES as $table )
        {
            $this->assertContains( $table, ticketsystemSchema::TABLES );
            $this->assertArrayHasKey( $table, ticketsystemSchema::definition() );
        }
    }

    public function testUniqueKeys()
    {
        $def = ticketsystemSchema::definition();
        $t = $def['ticketsystem_transition']['indexes'];
        $this->assertSame( array( 'type' => 'unique', 'fields' => array( 'role_id', 'queue', 'from_status', 'to_status' ) ), $t['ticketsystem_trans_rule'] );
        $this->assertSame( array( 'type' => 'non-unique', 'fields' => array( 'queue' ) ), $t['ticketsystem_trans_queue'] );
        $f = $def['ticketsystem_field_rule']['indexes'];
        $this->assertSame( array( 'type' => 'unique', 'fields' => array( 'role_id', 'queue', 'status', 'field_key' ) ), $f['ticketsystem_frule_rule'] );
        $this->assertSame( array( 'type' => 'non-unique', 'fields' => array( 'queue' ) ), $f['ticketsystem_frule_queue'] );
    }

    public function testColumns()
    {
        $def = ticketsystemSchema::definition();
        $this->assertSame( array( 'id', 'role_id', 'queue', 'from_status', 'to_status', 'modified', 'modified_by' ),
                           array_keys( $def['ticketsystem_transition']['fields'] ) );
        $this->assertSame( array( 'id', 'role_id', 'queue', 'status', 'field_key', 'field_mode', 'modified', 'modified_by' ),
                           array_keys( $def['ticketsystem_field_rule']['fields'] ) );
        $this->assertSame( 64, $def['ticketsystem_field_rule']['fields']['field_key']['length'] );
        $this->assertSame( 16, $def['ticketsystem_field_rule']['fields']['field_mode']['length'] );
    }

    public function testNoReservedColumnNames()
    {
        $def = ticketsystemSchema::definition();
        foreach ( self::RULE_TABLES as $table )
            foreach ( array( 'field', 'mode', 'comment', 'number' ) as $reserved )
                $this->assertArrayNotHasKey( $reserved, $def[$table]['fields'], "$table.$reserved" );
    }
}
