<?php
/**
 * Custom fields in the mails of a post and in canned replies: staff-only values reach staff alone, never a customer's
 * or a CC address's copy, and never a canned reply.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemFieldMailTest extends ticketsystemDatabaseTestCase
{
    /** The database is shared by the tests of a class: start every test without definitions and values. */
    protected function setUp(): void
    {
        parent::setUp();
        $db = eZDB::instance();
        $db->query( 'DELETE FROM ticketsystem_field_value' );
        $db->query( 'DELETE FROM ticketsystem_field' );
        ticketsystemField::forget();
    }

    private function setValue( ticketsystemTicket $t, ticketsystemField $f, string $value ): void
    {
        $r = ticketsystemFieldValue::set( (int)$t->attribute( 'id' ), (int)$f->attribute( 'id' ), $value, $this->admin() );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r ) );
    }

    /** A ticket of a new customer with a customer field (A-1) and a staff-only field (hidden-77) set. */
    private function ticketWithValues( eZUser $customer ): ticketsystemTicket
    {
        $order = $this->makeField( array( 'identifier' => 'order', 'name' => 'Order number' ) );
        $secret = $this->makeField( array( 'identifier' => 'internal', 'name' => 'Internal', 'staff_only' => 1 ) );
        $this->actAs( $customer );
        $t = $this->openTicket( $customer );
        $this->actAs( $this->admin() );
        $this->setValue( $t, $order, 'A-1' );
        $this->setValue( $t, $secret, 'hidden-77' );
        return ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) );
    }

    private function adminReplies( ticketsystemTicket $t ): void
    {
        ticketsystemMailer::$capture = array();
        $this->actAs( $this->admin() );
        $r = ( new ticketsystemService( new ticketsystemAccess( $this->admin() ) ) )->reply( $t, 'We are on it.' );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r ) );
    }

    /** @return array the captured mail to $address */
    private function mailTo( string $address ): array
    {
        foreach ( (array)ticketsystemMailer::$capture as $mail )
            if ( $mail['to'] === strtolower( $address ) )
                return $mail;
        $this->fail( 'no mail to ' . $address . ' was captured' );
    }

    public function testCustomerCopyWithoutStaffOnlyValues()
    {
        $customer = $this->customer();
        $t = $this->ticketWithValues( $customer );
        $watcher = $this->staffUser();
        $r = ( new ticketsystemWatch( new ticketsystemAccess( $this->admin() ) ) )->addWatcher( $t, (int)$watcher->attribute( 'contentobject_id' ) );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r ) );
        $this->adminReplies( $t );

        $toCustomer = $this->mailTo( $customer->attribute( 'email' ) );
        $this->assertStringContainsString( 'A-1', $toCustomer['text'] );
        $this->assertStringNotContainsString( 'hidden-77', $toCustomer['text'] );
        $this->assertStringNotContainsString( 'hidden-77', $toCustomer['html'] );
        $this->assertStringNotContainsString( 'Internal', $toCustomer['text'] );

        $toWatcher = $this->mailTo( $watcher->attribute( 'email' ) );
        $this->assertStringContainsString( 'A-1', $toWatcher['text'] );
        $this->assertStringContainsString( 'Internal:', $toWatcher['text'] );
        $this->assertStringContainsString( 'hidden-77', $toWatcher['text'] );
        $this->assertStringContainsString( 'hidden-77', $toWatcher['html'] );
    }

    public function testCustomerFieldValueInTextAndHtml()
    {
        $customer = $this->customer();
        $t = $this->ticketWithValues( $customer );
        $this->adminReplies( $t );
        $mail = $this->mailTo( $customer->attribute( 'email' ) );
        $this->assertStringContainsString( 'Order number: A-1', $mail['text'] );
        $this->assertStringContainsString( 'Order number', $mail['html'] );
        $this->assertStringContainsString( 'A-1', $mail['html'] );
    }

    public function testEmptyAndForeignQueueFieldsAreLeftOut()
    {
        $customer = $this->customer();
        $billing = $this->makeField( array( 'identifier' => 'billing_ref', 'name' => 'Billing ref', 'categories' => '|billing|' ) );
        $this->makeField( array( 'identifier' => 'empty_one', 'name' => 'Nothing here' ) );
        $this->actAs( $customer );
        $t = $this->openTicket( $customer, array( 'category' => 'general' ) );
        // a value kept from an earlier queue: stored directly, as the service only writes fields of the current queue
        ticketsystemFieldValue::make( array( 'ticket_id' => (int)$t->attribute( 'id' ), 'field_id' => (int)$billing->attribute( 'id' ),
            'value_text' => 'B-1', 'value_search' => 'b-1', 'value_int' => 0, 'modified' => time(), 'modified_by' => self::ADMIN_ID ) )->store();
        $this->adminReplies( $t );
        $mail = $this->mailTo( $customer->attribute( 'email' ) );
        $this->assertStringNotContainsString( 'B-1', $mail['text'] );
        $this->assertStringNotContainsString( 'Nothing here', $mail['text'] );
    }

    public function testCcCopyWithoutStaffOnlyValues()
    {
        $customer = $this->customer();
        $t = $this->ticketWithValues( $customer );
        $r = ( new ticketsystemWatch( new ticketsystemAccess( $this->admin() ) ) )->addCc( $t, 'copy-reader@example.invalid' );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r ) );
        $this->adminReplies( $t );
        $cc = $this->mailTo( 'copy-reader@example.invalid' );
        $this->assertStringContainsString( 'A-1', $cc['text'] );
        $this->assertStringNotContainsString( 'hidden-77', $cc['text'] );
        $this->assertStringNotContainsString( 'hidden-77', $cc['html'] );
    }

    public function testCannedPlaceholderOfStaffOnlyFieldStaysEmpty()
    {
        $customer = $this->customer();
        $t = $this->ticketWithValues( $customer );
        $this->makeField( array( 'identifier' => 'unset_2', 'name' => 'Unset' ) );
        $canned = ticketsystemCannedReply::make( array( 'title' => 'Fields', 'body' => 'Order [{cf_order}] internal [{cf_internal}] unset [{cf_unset_2}]',
                                                        'category' => '', 'owner_id' => 0, 'created_by' => self::ADMIN_ID, 'created' => time() ) );
        $this->actAs( $this->admin() );
        $text = ( new ticketsystemService( new ticketsystemAccess( $this->admin() ) ) )->cannedText( $canned, $t );
        $this->assertSame( 'Order [A-1] internal [] unset []', $text );
    }

    public function testCannedPlaceholderOfRetiredFieldStaysEmpty()
    {
        $customer = $this->customer();
        $t = $this->ticketWithValues( $customer );
        foreach ( array( 'order', 'internal' ) as $identifier )
        {
            $f = ticketsystemField::fetchByIdentifier( $identifier );
            $f->setAttribute( 'retired', 1 );
            $f->store();
        }
        ticketsystemField::forget();
        $canned = ticketsystemCannedReply::make( array( 'title' => 'Retired', 'body' => 'Order [{cf_order}] internal [{cf_internal}]',
                                                        'category' => '', 'owner_id' => 0, 'created_by' => self::ADMIN_ID, 'created' => time() ) );
        $this->actAs( $this->admin() );
        $text = ( new ticketsystemService( new ticketsystemAccess( $this->admin() ) ) )->cannedText( $canned, $t );
        $this->assertSame( 'Order [] internal []', $text );
    }
}
