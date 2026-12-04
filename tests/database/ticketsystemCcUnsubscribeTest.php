<?php
/**
 * CC copies carry the unsubscribe link and the one-click headers.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemCcUnsubscribeTest extends ticketsystemDatabaseTestCase
{
    private function ccCopy( string $address ): array
    {
        $customer = $this->customer();
        $this->actAs( $customer );
        $t = $this->openTicket( $customer );
        $this->actAs( $this->admin() );
        $r = ( new ticketsystemWatch( new ticketsystemAccess( $this->admin() ) ) )->addCc( $t, $address );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r ) );
        ticketsystemMailer::$capture = array();
        $r = ( new ticketsystemService( new ticketsystemAccess( $this->admin() ) ) )->reply( $t, 'A reply.' );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r ) );
        foreach ( (array)ticketsystemMailer::$capture as $mail )
            if ( $mail['to'] === $address )
                return array( $mail, $t );
        $this->fail( 'no copy captured for the CC address' );
    }

    public function testCapturedCcCopyHasUnsubscribeHeaders()
    {
        list( $mail, $t ) = $this->ccCopy( 'copy-reader@example.invalid' );
        $rows = ticketsystemWatch::ccRows( $t );
        $this->assertCount( 1, $rows );
        $secret = ( new ticketsystemMailer() )->secret();
        $this->assertNotSame( '', $secret );
        $token = ticketsystemCcUnsubscribe::token( (int)$rows[0]->attribute( 'id' ), 'copy-reader@example.invalid', $secret );
        $this->assertMatchesRegularExpression( '#/ticketsystem/unsubscribe/' . preg_quote( $token, '#' ) . '$#', trim( $mail['headers']['List-Unsubscribe'], '<>' ) );
        $this->assertSame( '<' . trim( $mail['headers']['List-Unsubscribe'], '<>' ) . '>', $mail['headers']['List-Unsubscribe'] );
        $this->assertSame( 'List-Unsubscribe=One-Click', $mail['headers']['List-Unsubscribe-Post'] );
        $this->assertStringContainsString( 'To stop the copies of this ticket: ', $mail['text'] );
        $this->assertStringContainsString( '/ticketsystem/unsubscribe/' . $token, $mail['text'] );
    }

    public function testUserMailCarriesNoUnsubscribeHeaders()
    {
        $customer = $this->customer();
        $this->actAs( $customer );
        $t = $this->openTicket( $customer );
        $this->actAs( $this->admin() );
        $this->assertTrue( !empty( ( new ticketsystemWatch( new ticketsystemAccess( $this->admin() ) ) )->addCc( $t, 'copy-reader@example.invalid' )['ok'] ) );
        ticketsystemMailer::$capture = array();
        ( new ticketsystemService( new ticketsystemAccess( $this->admin() ) ) )->reply( $t, 'A reply.' );
        $this->assertNotEmpty( ticketsystemMailer::$capture );
        $others = 0;
        foreach ( ticketsystemMailer::$capture as $mail )
        {
            if ( $mail['to'] === 'copy-reader@example.invalid' )
                continue;
            $others++;
            $this->assertSame( array(), $mail['headers'] );
        }
        $this->assertGreaterThan( 0, $others );
    }

    private function addressOf( string $address, ?eZUser $customer = null ): array
    {
        $customer = $customer ?: $this->customer();
        $this->actAs( $customer );
        $t = $this->openTicket( $customer );
        $this->actAs( $this->admin() );
        $r = ( new ticketsystemWatch( new ticketsystemAccess( $this->admin() ) ) )->addCc( $t, $address );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r ) );
        $rows = ticketsystemWatch::ccRows( $t );
        $token = ticketsystemCcUnsubscribe::token( (int)$rows[0]->attribute( 'id' ), $address, ( new ticketsystemMailer() )->secret() );
        ticketsystemMailer::$capture = array();
        return array( $t, $token, (int)$rows[0]->attribute( 'id' ), $customer );
    }

    private function hasEvent( ticketsystemTicket $t, string $kind, string $new ): bool
    {
        foreach ( ticketsystemEvent::fetchBy( array( 'ticket_id' => (int)$t->attribute( 'id' ), 'kind' => $kind ) ) as $e )
            if ( (string)$e->attribute( 'new_value' ) === $new )
                return true;
        return false;
    }

    public function testGetShowsConfirmAndChangesNothing()
    {
        list( $t, $token ) = $this->addressOf( 'gone-soon@example.invalid' );
        $r = ticketsystemCcUnsubscribe::handle( 'GET', $token, array(), '', false );
        $this->assertSame( 'confirm', $r['state'] );
        $this->assertSame( (string)$t->attribute( 'number' ), $r['number'] );
        $this->assertCount( 1, ticketsystemWatch::ccRows( $t ) );
        $this->assertCount( 0, ticketsystemCcRefusal::fetchBy( array( 'ticket_id' => (int)$t->attribute( 'id' ) ) ) );
    }

    public function testPageConfirmRemovesAndRecords()
    {
        list( $t, $token, $id ) = $this->addressOf( 'gone-soon@example.invalid' );
        $r = ticketsystemCcUnsubscribe::handle( 'POST', $token, array( 'TicketUnsubscribe' => '1' ), 'TicketUnsubscribe=1', true );
        $this->assertSame( 'done', $r['state'] );
        $this->assertCount( 0, ticketsystemWatch::ccRows( $t ) );
        $refusals = ticketsystemCcRefusal::fetchBy( array( 'ticket_id' => (int)$t->attribute( 'id' ) ) );
        $this->assertCount( 1, $refusals );
        $this->assertSame( hash( 'sha256', 'gone-soon@example.invalid' ), $refusals[0]->attribute( 'email_hash' ) );
        $this->assertTrue( $this->hasEvent( $t, 'uncc', 'self' ) );
        $this->assertEmpty( ticketsystemMailer::$capture );
        $again = ticketsystemCcUnsubscribe::handle( 'GET', $token, array(), '', false );
        $this->assertSame( 'gone', $again['state'] );
    }

    public function testPagePostWithoutFormTokenChangesNothing()
    {
        list( $t, $token ) = $this->addressOf( 'gone-soon@example.invalid' );
        $r = ticketsystemCcUnsubscribe::handle( 'POST', $token, array( 'TicketUnsubscribe' => '1' ), 'TicketUnsubscribe=1', false );
        $this->assertSame( 'expired_form', $r['state'] );
        $this->assertCount( 1, ticketsystemWatch::ccRows( $t ) );
    }

    public function testOneClickRemoves()
    {
        list( $t, $token ) = $this->addressOf( 'gone-soon@example.invalid' );
        $r = ticketsystemCcUnsubscribe::handle( 'POST', $token, array( 'List-Unsubscribe' => 'One-Click' ), "List-Unsubscribe=One-Click\r\n", false );
        $this->assertSame( 'done', $r['state'] );
        $this->assertCount( 0, ticketsystemWatch::ccRows( $t ) );
        $this->assertEmpty( ticketsystemMailer::$capture );
    }

    public function testOneClickWithOtherBodyNeedsFormToken()
    {
        list( $t, $token ) = $this->addressOf( 'gone-soon@example.invalid' );
        $r = ticketsystemCcUnsubscribe::handle( 'POST', $token, array(), 'List-Unsubscribe=One-Click&x=1', false );
        $this->assertSame( 'confirm', $r['state'] );
        $r = ticketsystemCcUnsubscribe::handle( 'POST', $token, array( 'TicketUnsubscribe' => '1' ), 'List-Unsubscribe=One-Click&TicketUnsubscribe=1', false );
        $this->assertSame( 'expired_form', $r['state'] );
        $r = ticketsystemCcUnsubscribe::handle( 'POST', $token, array( 'List-Unsubscribe' => 'One-Click', 'x' => '1' ), '', false );
        $this->assertSame( 'confirm', $r['state'] );
        $r = ticketsystemCcUnsubscribe::handle( 'GET', $token, array(), 'List-Unsubscribe=One-Click', false );
        $this->assertSame( 'confirm', $r['state'] );
        $this->assertCount( 1, ticketsystemWatch::ccRows( $t ) );
    }

    public function testMergedTicketLinkStillWorks()
    {
        list( $source, $token, , $customer ) = $this->addressOf( 'gone-soon@example.invalid' );
        $this->actAs( $customer );
        $target = $this->openTicket( $customer );
        $this->actAs( $this->admin() );
        $r = ( new ticketsystemMerge( new ticketsystemAccess( $this->admin() ) ) )->merge( ticketsystemTicket::fetch( (int)$source->attribute( 'id' ) ), ticketsystemTicket::fetch( (int)$target->attribute( 'id' ) ) );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r ) );
        $this->assertCount( 1, ticketsystemWatch::ccRows( $target ) );
        $r = ticketsystemCcUnsubscribe::handle( 'POST', $token, array(), 'List-Unsubscribe=One-Click', false );
        $this->assertSame( 'done', $r['state'] );
        $this->assertSame( (string)$target->attribute( 'number' ), $r['number'] );
        $this->assertCount( 0, ticketsystemWatch::ccRows( $target ) );
        $this->assertCount( 1, ticketsystemCcRefusal::fetchBy( array( 'ticket_id' => (int)$target->attribute( 'id' ) ) ) );
    }

    public function testReAddingRefused()
    {
        list( $t, $token ) = $this->addressOf( 'gone-soon@example.invalid' );
        ticketsystemCcUnsubscribe::handle( 'POST', $token, array(), 'List-Unsubscribe=One-Click', false );
        $r = ( new ticketsystemWatch( new ticketsystemAccess( $this->admin() ) ) )->addCc( $t, 'Gone-Soon@Example.invalid' );
        $this->assertEmpty( $r['ok'] );
        $this->assertSame( 'This address asked not to get copies of this ticket.', $r['message'] );
        $this->assertCount( 0, ticketsystemWatch::ccRows( $t ) );
    }

    public function testOtherTicketAccepts()
    {
        list( $t, $token ) = $this->addressOf( 'gone-soon@example.invalid' );
        ticketsystemCcUnsubscribe::handle( 'POST', $token, array(), 'List-Unsubscribe=One-Click', false );
        $customer = $this->customer( 'c3' );
        $this->actAs( $customer );
        $other = $this->openTicket( $customer );
        $this->actAs( $this->admin() );
        $r = ( new ticketsystemWatch( new ticketsystemAccess( $this->admin() ) ) )->addCc( $other, 'gone-soon@example.invalid' );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r ) );
    }

    public function testOldLinkDoesNotRemoveANewRow()
    {
        list( $t, $token, $id ) = $this->addressOf( 'gone-soon@example.invalid' );
        ticketsystemCC::fetchByID( $id )->remove();
        $new = ticketsystemCC::make( array( 'ticket_id' => (int)$t->attribute( 'id' ), 'email' => 'gone-soon@example.invalid', 'added_by' => 0, 'created' => time() ) );
        $new->store();
        $this->assertNotSame( $id, (int)$new->attribute( 'id' ) );
        $r = ticketsystemCcUnsubscribe::handle( 'POST', $token, array(), 'List-Unsubscribe=One-Click', false );
        $this->assertSame( 'gone', $r['state'] );
        $this->assertCount( 1, ticketsystemWatch::ccRows( $t ) );
    }

    public function testInvalidTokenPage()
    {
        list( $t, $token ) = $this->addressOf( 'gone-soon@example.invalid' );
        $bad = substr( $token, 0, -1 ) . ( substr( $token, -1 ) === 'a' ? 'b' : 'a' );
        $gone = ticketsystemCcUnsubscribe::handle( 'POST', ( ticketsystemCcUnsubscribe::parse( $token )['id'] + 100000 ) . '.' . ticketsystemCcUnsubscribe::parse( $token )['signature'], array(), 'List-Unsubscribe=One-Click', false );
        // a wrong signature on a live row answers like an id that does not exist: no hint which rows exist
        $this->assertSame( $gone, ticketsystemCcUnsubscribe::handle( 'POST', $bad, array(), 'List-Unsubscribe=One-Click', false ) );
        $this->assertSame( 'gone', $gone['state'] );
        foreach ( array( 'junk', '' ) as $tok )
        {
            $r = ticketsystemCcUnsubscribe::handle( 'POST', $tok, array(), 'List-Unsubscribe=One-Click', false );
            $this->assertSame( 'invalid', $r['state'] );
            $this->assertSame( '', $r['number'] );
        }
        $parsed = ticketsystemCcUnsubscribe::parse( $token );
        $r = ticketsystemCcUnsubscribe::handle( 'POST', ( $parsed['id'] + 100000 ) . '.' . $parsed['signature'], array(), 'List-Unsubscribe=One-Click', false );
        $this->assertSame( 'gone', $r['state'] );
        $this->assertSame( '', $r['number'] );
        $this->assertCount( 1, ticketsystemWatch::ccRows( $t ) );
        $this->assertCount( 0, ticketsystemCcRefusal::fetchBy( array( 'ticket_id' => (int)$t->attribute( 'id' ) ) ) );
    }

    public function testOneClickAsMultipartPost()
    {
        list( $t, $token ) = $this->addressOf( 'gone-soon@example.invalid' );
        $r = ticketsystemCcUnsubscribe::handle( 'POST', $token, array( 'List-Unsubscribe' => 'One-Click' ), '', false );
        $this->assertSame( 'done', $r['state'] );
        $this->assertCount( 0, ticketsystemWatch::ccRows( $t ) );
        $this->assertTrue( ticketsystemCcUnsubscribe::isOneClick( 'POST', array( 'List-Unsubscribe' => 'One-Click' ), '' ) );
        $this->assertFalse( ticketsystemCcUnsubscribe::isOneClick( 'GET', array( 'List-Unsubscribe' => 'One-Click' ), '' ) );
        $this->assertFalse( ticketsystemCcUnsubscribe::isOneClick( 'POST', array( 'List-Unsubscribe' => 'Other' ), '' ) );
    }

    public function testUnsubscribeTwiceIsHarmless()
    {
        list( $t, $token ) = $this->addressOf( 'gone-soon@example.invalid' );
        $this->assertSame( 'done', ticketsystemCcUnsubscribe::unsubscribe( $token )['state'] );
        $this->assertSame( 'gone', ticketsystemCcUnsubscribe::unsubscribe( $token )['state'] );
        $this->assertCount( 1, ticketsystemCcRefusal::fetchBy( array( 'ticket_id' => (int)$t->attribute( 'id' ) ) ) );
        $this->assertCount( 1, ticketsystemEvent::fetchBy( array( 'ticket_id' => (int)$t->attribute( 'id' ), 'kind' => 'uncc' ) ) );
    }

    private function mergeInto( ticketsystemTicket $source, ticketsystemTicket $target ): void
    {
        $this->actAs( $this->admin() );
        $r = ( new ticketsystemMerge( new ticketsystemAccess( $this->admin() ) ) )->merge( ticketsystemTicket::fetch( (int)$source->attribute( 'id' ) ), ticketsystemTicket::fetch( (int)$target->attribute( 'id' ) ) );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r ) );
    }

    private function refusalHashes( ticketsystemTicket $t ): array
    {
        $out = array();
        foreach ( ticketsystemCcRefusal::fetchBy( array( 'ticket_id' => (int)$t->attribute( 'id' ) ) ) as $r )
            $out[] = $r->attribute( 'email_hash' );
        return $out;
    }

    public function testMergeMovesDigestRows()
    {
        list( $source, , , $customer ) = $this->addressOf( 'gone-soon@example.invalid' );
        $this->actAs( $customer );
        $target = $this->openTicket( $customer );
        $uid = (int)$this->staffUser()->attribute( 'contentobject_id' );
        $make = function ( $ticket, $kind, $post ) use ( $uid ) {
            ticketsystemDigest::make( array( 'user_id' => $uid, 'kind' => $kind, 'ticket_id' => (int)$ticket->attribute( 'id' ), 'post_id' => $post,
                                             'created' => time(), 'claimed' => 0, 'run_key' => '', 'attempts' => 0, 'sent' => 0, 'result' => '' ) )->store();
        };
        $make( $source, 'assignment', 0 );
        $make( $target, 'assignment', 0 );
        $make( $source, 'post', 77 );
        $this->mergeInto( $source, $target );
        $this->assertCount( 0, ticketsystemDigest::fetchBy( array( 'ticket_id' => (int)$source->attribute( 'id' ) ) ) );
        $this->assertCount( 2, ticketsystemDigest::fetchBy( array( 'ticket_id' => (int)$target->attribute( 'id' ) ) ) );
    }

    public function testMergeKeepsOneRefusalPerAddress()
    {
        list( $source, , , $customer ) = $this->addressOf( 'gone-soon@example.invalid' );
        $this->actAs( $customer );
        $target = $this->openTicket( $customer );
        $h = hash( 'sha256', 'both@example.invalid' );
        foreach ( array( $source, $target ) as $t )
            ticketsystemCcRefusal::make( array( 'ticket_id' => (int)$t->attribute( 'id' ), 'email_hash' => $h, 'created' => time() ) )->store();
        ticketsystemCcRefusal::make( array( 'ticket_id' => (int)$source->attribute( 'id' ), 'email_hash' => hash( 'sha256', 'only-source@example.invalid' ), 'created' => time() ) )->store();
        $this->mergeInto( $source, $target );
        $got = $this->refusalHashes( $target );
        sort( $got );
        $want = array( $h, hash( 'sha256', 'only-source@example.invalid' ) );
        sort( $want );
        $this->assertSame( $want, $got );
        $this->assertSame( array(), $this->refusalHashes( $source ) );
    }

    public function testMergeDoesNotReAddAnAddressRefusedOnTheTarget()
    {
        list( $source, , , $customer ) = $this->addressOf( 'gone-soon@example.invalid' );
        $this->actAs( $customer );
        $target = $this->openTicket( $customer );
        ticketsystemCcRefusal::make( array( 'ticket_id' => (int)$target->attribute( 'id' ), 'email_hash' => hash( 'sha256', 'gone-soon@example.invalid' ), 'created' => time() ) )->store();
        $this->mergeInto( $source, $target );
        $this->assertCount( 0, ticketsystemWatch::ccRows( $target ) );
        $this->assertCount( 0, ticketsystemWatch::ccRows( $source ) );
    }

    public function testMergeKeepsTheSourceLinkValidWhenBothHaveTheAddress()
    {
        list( $source, $token, , $customer ) = $this->addressOf( 'gone-soon@example.invalid' );
        list( $target ) = $this->addressOf( 'gone-soon@example.invalid', $customer );
        $this->mergeInto( $source, $target );
        $rows = ticketsystemWatch::ccRows( $target );
        $this->assertCount( 1, $rows );
        $this->assertSame( ticketsystemCcUnsubscribe::parse( $token )['id'], (int)$rows[0]->attribute( 'id' ) );
        $r = ticketsystemCcUnsubscribe::handle( 'POST', $token, array(), 'List-Unsubscribe=One-Click', false );
        $this->assertSame( 'done', $r['state'] );
        $this->assertCount( 0, ticketsystemWatch::ccRows( $target ) );
    }

    public function testMergedTargetCopyLinkIsGoneSourceLinkStaysValid()
    {
        list( $source, $sourceToken, , $customer ) = $this->addressOf( 'gone-soon@example.invalid' );
        $this->actAs( $customer );
        $target = $this->openTicket( $customer );
        $this->actAs( $this->admin() );
        $this->assertTrue( !empty( ( new ticketsystemWatch( new ticketsystemAccess( $this->admin() ) ) )->addCc( $target, 'gone-soon@example.invalid' )['ok'] ) );
        $targetRow = ticketsystemWatch::ccRows( $target )[0];
        $targetToken = ticketsystemCcUnsubscribe::token( (int)$targetRow->attribute( 'id' ), 'gone-soon@example.invalid', ( new ticketsystemMailer() )->secret() );
        $this->mergeInto( $source, $target );
        $this->assertCount( 1, ticketsystemWatch::ccRows( $target ) );
        $this->assertSame( 'gone', ticketsystemCcUnsubscribe::handle( 'GET', $targetToken, array(), '', false )['state'], 'documented: the target row was replaced' );
        $this->assertSame( 'confirm', ticketsystemCcUnsubscribe::handle( 'GET', $sourceToken, array(), '', true )['state'] );
    }
}
