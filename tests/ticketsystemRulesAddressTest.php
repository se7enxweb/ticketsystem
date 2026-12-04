<?php
/**
 * DB-less tests of the address of the rules page: "*" (every queue) travels as "all", and a queue whose own identifier
 * is "all" (or starts with the escape mark) cannot be mistaken for every queue.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../classes/ticketsystemrulesadmin.php';

class ticketsystemRulesAddressTest extends TestCase
{
    public static function queues(): array
    {
        return array(
            'every queue' => array( '*', 'all' ),
            'plain queue' => array( 'billing', 'billing' ),
            'queue named all' => array( 'all', '~all' ),
            'queue starting with the mark' => array( '~vip', '~~vip' ),
            'queue named like the escaped all' => array( '~all', '~~all' ),
        );
    }

    #[DataProvider( 'queues' )]
    public function testQueueTravelsAndComesBack( string $queue, string $param )
    {
        $this->assertSame( $param, ticketsystemRulesAdmin::queueToAddress( $queue ) );
        $this->assertSame( $queue, ticketsystemRulesAdmin::queueFromAddress( $param ) );
    }

    public function testAQueueNamedAllIsNotEveryQueue()
    {
        $this->assertNotSame( ticketsystemRulesAdmin::queueToAddress( '*' ), ticketsystemRulesAdmin::queueToAddress( 'all' ) );
        $this->assertSame( 'all', ticketsystemRulesAdmin::queueFromAddress( ticketsystemRulesAdmin::queueToAddress( 'all' ) ) );
        $this->assertSame( '*', ticketsystemRulesAdmin::queueFromAddress( 'all' ) );
    }
}
