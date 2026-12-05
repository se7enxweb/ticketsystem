<?php
/**
 * The feature set tickets (classes/api/ticketsystemapioperations.php): complete descriptors with the policy of each
 * operation, internal only, and a ticket and a post answered without the account key, the opener's id, the author's
 * id, custom fields or SLA internals. Without the kernel: the interface of the operation catalogue and expApiProblem
 * are stubbed when they are not there.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

use PHPUnit\Framework\TestCase;

class ticketsystemApiOperationsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if ( !interface_exists( 'expApiOperationProvider' ) )
            eval( 'interface expApiOperationProvider {}' );
        if ( !class_exists( 'expApiProblem' ) )
            eval( 'class expApiProblem extends Exception { public $status; public $problemCode; public $extra;
                   public function __construct( $status, $detail, $code = null, array $extra = array() )
                   { parent::__construct( (string)$detail ); $this->status = (int)$status; $this->problemCode = (string)$code; $this->extra = $extra; } }' );
        require_once dirname( __DIR__ ) . '/classes/api/ticketsystemapioperations.php';
    }

    public function testDescriptorsAreCompleteAndInternal()
    {
        $provider = new ticketsystemApiOperations();
        $operations = $provider->operations();
        $schemas = $provider->schemas();
        $this->assertSame( 'tickets', $provider->set() );
        $ids = array_column( $operations, 'id' );
        $this->assertSame( array( 'tickets.categories', 'tickets.list', 'tickets.get', 'tickets.create', 'tickets.reply', 'tickets.close',
                                  'tickets.reopen', 'tickets.rate', 'tickets.assign', 'tickets.status' ), $ids );
        $policies = array_combine( $ids, array_column( $operations, 'policy' ) );
        $this->assertSame( array( 'ticketsystem', 'read' ), $policies['tickets.list'] );
        $this->assertSame( array( 'ticketsystem', 'create' ), $policies['tickets.create'] );
        $this->assertSame( array( 'ticketsystem', 'reply' ), $policies['tickets.reply'] );
        $this->assertSame( array( 'ticketsystem', 'manage' ), $policies['tickets.assign'], 'staff only' );
        $this->assertSame( array( 'ticketsystem', 'manage' ), $policies['tickets.status'], 'staff only' );
        foreach ( $operations as $operation )
        {
            $this->assertTrue( $operation['internal'], $operation['id'] . ' is never public' );
            $this->assertTrue( is_callable( $operation['handler'] ), $operation['id'] );
            $this->assertSame( strpos( $operation['http'][1], '{number}' ) !== false, isset( $operation['input']['properties']['number'] ), $operation['id'] );
            $this->assertSame( $operation['http'][0] === 'GET' ? 'query' : 'mutation', isset( $operation['kind'] ) ? $operation['kind'] : 'query', $operation['id'] );
        }
        $refs = array();
        array_walk_recursive( $operations, function ( $v, $k ) use ( &$refs ) { if ( $k === '$ref' ) $refs[] = $v; } );
        array_walk_recursive( $schemas, function ( $v, $k ) use ( &$refs ) { if ( $k === '$ref' ) $refs[] = $v; } );
        foreach ( array_unique( $refs ) as $ref )
            $this->assertArrayHasKey( substr( $ref, strlen( '#/components/schemas/' ) ), $schemas );
        foreach ( $schemas as $name => $schema )
        {
            $this->assertStringStartsWith( 'Tickets', $name );
            foreach ( isset( $schema['required'] ) ? $schema['required'] : array() as $required )
                $this->assertArrayHasKey( $required, $schema['properties'], "$name.$required" );
        }
    }

    protected function row()
    {
        return array( 'id' => 7, 'contentobject_id' => 300, 'node_id' => 301, 'number' => 'T-2026-0042', 'account_key' => 'katalyst:SECRETACCOUNT',
                      'opener_id' => 14, 'subject' => 'Mail does not arrive', 'status' => 'waiting_customer', 'category' => 'mail', 'priority' => 'high',
                      'post_count' => 3, 'last_post' => 200, 'last_post_staff' => 1, 'created' => 100, 'modified' => 200, 'assignee_id' => 9,
                      'rating' => 0, 'rating_comment' => 'RATINGCOMMENT', 'attachment_count' => 1, 'sla_level' => 'SLALEVEL', 'response_due' => 999,
                      'external_id' => 'EXTERNALID', 'project_key' => 'PROJECTKEY', 'time_minutes' => 45 );
    }

    protected function labels()
    {
        return array( 'categories' => array( 'mail' => 'E-mail' ), 'priorities' => array( 'high' => 'High' ),
                      'statuses' => array( 'waiting_customer' => 'Waiting for you', 'resolved' => 'Solved' ), 'done' => array( 'resolved' ) );
    }

    public function testATicketHidesInternals()
    {
        $customer = ticketsystemApiOperations::ticketAnswer( $this->row(), $this->labels(), array( 'userId' => 14, 'staff' => false, 'canReply' => true, 'canRate' => false,
                                                              'statusChoices' => array( array( 'id' => 'resolved', 'label' => 'Solved', 'action' => 'resolve', 'extra' => 'x' ) ) ) );
        $json = json_encode( $customer );
        foreach ( array( 'SECRETACCOUNT', 'RATINGCOMMENT', 'SLALEVEL', 'EXTERNALID', 'PROJECTKEY' ) as $hidden )
            $this->assertStringNotContainsString( $hidden, $json );
        $this->assertSame( 'T-2026-0042', $customer['number'] );
        $this->assertSame( 'Waiting for you', $customer['statusLabel'] );
        $this->assertSame( 'E-mail', $customer['categoryLabel'] );
        $this->assertTrue( $customer['mine'] );
        $this->assertTrue( $customer['waitingForCustomer'] );
        $this->assertTrue( $customer['assigned'] );
        $this->assertNull( $customer['assigneeId'], 'a customer does not learn the assignee\'s user id' );
        $this->assertNull( $customer['rating'] );
        $this->assertFalse( $customer['done'] );
        $this->assertSame( array( array( 'id' => 'resolved', 'label' => 'Solved', 'action' => 'resolve' ) ), $customer['statusChoices'] );
        $this->assertSame( gmdate( 'c', 100 ), $customer['created'] );

        $staff = ticketsystemApiOperations::ticketAnswer( array( 'status' => 'resolved', 'rating' => 4 ) + $this->row(), $this->labels(), array( 'userId' => 9, 'staff' => true ) );
        $this->assertSame( 9, $staff['assigneeId'] );
        $this->assertFalse( $staff['mine'] );
        $this->assertTrue( $staff['done'] );
        $this->assertSame( 4, $staff['rating'] );
        $this->assertSame( array(), $staff['statusChoices'] );

        $provider = new ticketsystemApiOperations();
        $this->assertSame( $provider->schemas()['TicketsTicket']['required'], array_keys( $customer ), 'the answer has exactly the fields of the schema' );
    }

    public function testAPostHasNoAuthorId()
    {
        $post = ticketsystemApiOperations::postAnswer( array( 'id' => 301, 'author_id' => 4242, 'author' => 'Support', 'is_staff' => true, 'is_self' => false,
                                                             'created' => 150, 'opening' => false, 'attribute' => null, 'paragraphs' => array( 'Hello', 'Try again.' ) ) );
        $this->assertSame( array( 'id' => 301, 'author' => 'Support', 'staff' => true, 'mine' => false, 'opening' => false,
                                  'created' => gmdate( 'c', 150 ), 'body' => "Hello\n\nTry again." ), $post );
    }

    public function testAFailureNamesTheFields()
    {
        $problem = ticketsystemApiOperations::failure( array( 'ok' => false, 'message' => 'Please check the form.',
                                                             'errors' => array( 'subject' => 'Please give the ticket a short subject.' ) ) );
        $this->assertSame( 422, $problem->status );
        $this->assertSame( 'invalid', $problem->problemCode );
        $this->assertSame( array( 'errors' => array( array( 'field' => 'subject', 'message' => 'Please give the ticket a short subject.' ) ) ), $problem->extra );
        $limit = ticketsystemApiOperations::failure( array( 'ok' => false, 'message' => 'You opened many tickets in the last hour.', 'errors' => array( 'You opened many tickets in the last hour.' ) ) );
        $this->assertSame( array(), $limit->extra );
        $this->assertSame( 'You opened many tickets in the last hour.', $limit->getMessage() );
    }
}
