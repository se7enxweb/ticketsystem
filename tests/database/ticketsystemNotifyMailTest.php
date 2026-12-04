<?php
/**
 * Post mails follow each follower's notification preference: skipped, queued for a digest or sent at once.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemNotifyMailTest extends ticketsystemDatabaseTestCase
{
    private function prefer( eZUser $user, array $pref ): void
    {
        $r = ( new ticketsystemNotify() )->save( $user, $pref, true );
        $this->assertTrue( $r['ok'], json_encode( $r ) );
    }

    private function uid( eZUser $u ): int
    {
        return (int)$u->attribute( 'contentobject_id' );
    }

    /** A ticket of a new customer, followed by $follower. */
    private function followedTicket( eZUser $customer, eZUser $follower ): ticketsystemTicket
    {
        $this->actAs( $customer );
        $t = $this->openTicket( $customer );
        $this->actAs( $this->admin() );
        $r = ( new ticketsystemWatch( new ticketsystemAccess( $this->admin() ) ) )->addWatcher( $t, $this->uid( $follower ) );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r ) );
        return ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) );
    }

    private function reply( ticketsystemTicket $t, eZUser $by ): array
    {
        $this->actAs( $by );
        $r = ( new ticketsystemService( new ticketsystemAccess( $by ) ) )->reply( $t, 'A reply.' );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r ) );
        return $r;
    }

    private function mailsTo( eZUser $u ): int
    {
        $n = 0;
        foreach ( (array)ticketsystemMailer::$capture as $mail )
            if ( $mail['to'] === strtolower( $u->attribute( 'email' ) ) )
                $n++;
        return $n;
    }

    private function items( eZUser $u, ?ticketsystemTicket $t = null ): int
    {
        $c = array( 'user_id' => $this->uid( $u ) );
        if ( $t )
            $c['ticket_id'] = (int)$t->attribute( 'id' );
        return ticketsystemDigest::countBy( $c );
    }

    public function testOnlyInvolvedSkipsUninvolvedFollower()
    {
        $customer = $this->customer();
        $follower = $this->staffUser( 'f' );
        $this->prefer( $follower, array( 'scope' => 'involved' ) );
        $t = $this->followedTicket( $customer, $follower );
        ticketsystemMailer::$capture = array();
        $this->reply( $t, $this->admin() );
        $this->assertSame( 0, $this->mailsTo( $follower ) );
        $this->assertSame( 1, $this->mailsTo( $customer ) );
    }

    public function testInvolvedByPostingGetsReply()
    {
        $customer = $this->customer();
        $follower = $this->staffUser( 'f' );
        $this->setIni( 'AssignmentSettings', 'ClaimOnReply', 'disabled' );
        $this->prefer( $follower, array( 'scope' => 'involved' ) );
        $t = $this->followedTicket( $customer, $follower );
        $this->reply( $t, $follower );
        $this->assertNotSame( $this->uid( $follower ), (int)ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) )->attribute( 'assignee_id' ) );
        ticketsystemMailer::$capture = array();
        $this->reply( $t, $this->admin() );
        $this->assertSame( 1, $this->mailsTo( $follower ) );
    }

    public function testNoneGetsNothingNotEvenOwnCopy()
    {
        $customer = $this->customer();
        $follower = $this->staffUser( 'f' );
        $this->prefer( $follower, array( 'scope' => 'none' ) );
        $t = $this->followedTicket( $customer, $follower );
        ticketsystemMailer::$capture = array();
        $this->reply( $t, $this->admin() );
        $this->assertSame( 0, $this->mailsTo( $follower ) );
        ticketsystemMailer::$capture = array();
        $this->reply( $t, $follower );
        $this->assertSame( 0, $this->mailsTo( $follower ), 'no own copy' );
        $this->assertSame( 1, $this->mailsTo( $customer ) );
    }

    public function testHourlyQueuesInsteadOfMail()
    {
        $customer = $this->customer();
        $follower = $this->staffUser( 'f' );
        $this->prefer( $follower, array( 'delivery' => 'hourly' ) );
        $t = $this->followedTicket( $customer, $follower );
        ticketsystemMailer::$capture = array();
        $r = $this->reply( $t, $this->admin() );
        $this->assertSame( 0, $this->mailsTo( $follower ) );
        $this->assertSame( 1, $r['mail']['queued'] );
        $rows = ticketsystemDigest::fetchBy( array( 'user_id' => $this->uid( $follower ) ) );
        $this->assertCount( 1, $rows );
        $this->assertSame( 'post', $rows[0]->attribute( 'kind' ) );
        $this->assertSame( (int)$t->attribute( 'id' ), (int)$rows[0]->attribute( 'ticket_id' ) );
        $this->assertSame( (int)$r['post']->attribute( 'id' ), (int)$rows[0]->attribute( 'post_id' ) );
    }

    public function testCustomerNoneStillGetsStaffReply()
    {
        $customer = $this->customer();
        $this->prefer( $customer, array( 'scope' => 'none' ) );
        $this->actAs( $customer );
        $t = $this->openTicket( $customer );
        ticketsystemMailer::$capture = array();
        $this->reply( $t, $this->admin() );
        $this->assertSame( 1, $this->mailsTo( $customer ) );
        $this->assertSame( 0, $this->items( $customer ) );
    }

    public function testCustomerDailyGetsReplyAtOnceAndNoItem()
    {
        $customer = $this->customer();
        $this->prefer( $customer, array( 'delivery' => 'daily' ) );
        $this->actAs( $customer );
        $t = $this->openTicket( $customer );
        ticketsystemMailer::$capture = array();
        $this->reply( $t, $this->admin() );
        $this->assertSame( 1, $this->mailsTo( $customer ) );
        $this->assertSame( 0, $this->items( $customer ) );
    }

    public function testUnfollowedCustomerGetsNothing()
    {
        $customer = $this->customer();
        $this->actAs( $customer );
        $t = $this->openTicket( $customer );
        $r = ( new ticketsystemWatch( new ticketsystemAccess( $customer ) ) )->unfollow( $t );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r ) );
        ticketsystemMailer::$capture = array();
        $this->reply( $t, $this->admin() );
        $this->assertSame( 0, $this->mailsTo( $customer ) );
        $this->assertSame( 0, $this->items( $customer ) );
    }

    public function testColleagueOfAccountNotRequired()
    {
        $opener = $this->customer( 'o' );
        $colleague = $this->customer( 'k' );
        $this->actAs( $opener );
        $t = $this->openTicket( $opener );
        // the ticket belongs to an account the colleague holds, so the colleague may read it
        $t->setAttribute( 'account_key', ticketsystemAccount::userKey( $this->uid( $colleague ) ) );
        $t->store();
        $t = ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) );
        $this->assertTrue( ( new ticketsystemAccess( $colleague ) )->canRead( $t ), 'the colleague can read the ticket' );
        ticketsystemService::subscribe( (int)$t->attribute( 'node_id' ), $this->uid( $colleague ) );

        ticketsystemMailer::$capture = array();
        $this->reply( $t, $this->admin() );
        $this->assertSame( 1, $this->mailsTo( $colleague ), 'control: the default preference gets the mail' );

        $this->prefer( $colleague, array( 'scope' => 'none' ) );
        ticketsystemMailer::$capture = array();
        $this->reply( $t, $this->admin() );
        $this->assertSame( 0, $this->mailsTo( $colleague ) );
        $this->assertSame( 1, $this->mailsTo( $opener ) );
    }

    public function testSamePostQueuedOnce()
    {
        $customer = $this->customer();
        $follower = $this->staffUser( 'f' );
        $this->prefer( $follower, array( 'delivery' => 'daily' ) );
        $t = $this->followedTicket( $customer, $follower );
        $r = $this->reply( $t, $this->admin() );
        $again = ( new ticketsystemMailer() )->sendPost( $t, $r['post'], $this->uid( $this->admin() ), false, true );
        $this->assertSame( 0, $again['queued'] );
        $this->assertSame( 1, $this->items( $follower, $t ) );
    }

    public function testOwnPostNeitherMailedNorQueuedWithDigest()
    {
        $customer = $this->customer();
        $this->prefer( $customer, array( 'delivery' => 'daily' ) );
        $this->actAs( $customer );
        $t = $this->openTicket( $customer );
        ticketsystemMailer::$capture = array();
        $r = $this->reply( $t, $customer );
        $this->assertSame( 0, $this->mailsTo( $customer ) );
        $this->assertSame( 0, $r['mail']['queued'] );
        $this->assertSame( 0, $this->items( $customer ) );
    }

    public function testStaffRecipientsAddressStillGetsEveryPost()
    {
        $this->setIni( 'MailSettings', 'StaffRecipients', array( 'desk@example.invalid' ) );
        ticketsystemSettings::setInstance( null );
        $customer = $this->customer();
        $this->actAs( $customer );
        $t = $this->openTicket( $customer );
        ticketsystemMailer::$capture = array();
        $this->reply( $t, $this->admin() );
        $got = 0;
        foreach ( (array)ticketsystemMailer::$capture as $mail )
            if ( $mail['to'] === 'desk@example.invalid' )
                $got++;
        $this->assertSame( 1, $got );
    }

    private function assignTo( ticketsystemTicket $t, eZUser $to ): void
    {
        $this->actAs( $this->admin() );
        $r = ( new ticketsystemService( new ticketsystemAccess( $this->admin() ) ) )->assign( $t, $this->uid( $to ) );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r ) );
    }

    public function testAssignmentNoticeMailedByDefault()
    {
        $assignee = $this->staffUser( 'a' );
        $this->actAs( $this->customer() );
        $t = $this->openTicket( $this->customer( 'c2' ) );
        ticketsystemMailer::$capture = array();
        $this->assignTo( $t, $assignee );
        $this->assertSame( 1, $this->mailsTo( $assignee ) );
        $this->assertSame( 0, $this->items( $assignee ) );
    }

    public function testAssignmentNoticeOff()
    {
        $assignee = $this->staffUser( 'a' );
        $this->prefer( $assignee, array( 'assignment' => 'disabled' ) );
        $t = $this->openTicket( $this->customer() );
        ticketsystemMailer::$capture = array();
        $this->assignTo( $t, $assignee );
        $this->assertSame( 0, $this->mailsTo( $assignee ) );
        $this->assertSame( 0, $this->items( $assignee ) );
        $this->assertTrue( ( new ticketsystemWatch( new ticketsystemAccess( $this->admin() ) ) )->isFollowing( ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) ), $this->uid( $assignee ) ) );
    }

    public function testAssignmentNoticeQueuedForDailyDigest()
    {
        $assignee = $this->staffUser( 'a' );
        $this->prefer( $assignee, array( 'delivery' => 'daily' ) );
        $t = $this->openTicket( $this->customer() );
        ticketsystemMailer::$capture = array();
        $this->assignTo( $t, $assignee );
        $this->assertSame( 0, $this->mailsTo( $assignee ) );
        $rows = ticketsystemDigest::fetchBy( array( 'user_id' => $this->uid( $assignee ), 'kind' => 'assignment' ) );
        $this->assertCount( 1, $rows );
        $this->assertSame( (int)$t->attribute( 'id' ), (int)$rows[0]->attribute( 'ticket_id' ) );
        $this->assertSame( 0, (int)$rows[0]->attribute( 'post_id' ) );
    }

    public function testAutoAssignHonoursPreference()
    {
        $this->setIni( 'AssignmentSettings', 'AutoAssign', array( 'general' => 'enabled' ) );
        foreach ( array_keys( ( new ticketsystemService( new ticketsystemAccess( $this->admin() ) ) )->staffMembers() ) as $uid )
            $this->prefer( eZUser::fetch( (int)$uid ), array( 'assignment' => 'disabled' ) );
        $customer = $this->customer();
        ticketsystemMailer::$capture = array();
        $t = $this->openTicket( $customer );
        $t = ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) );
        $assignee = eZUser::fetch( (int)$t->attribute( 'assignee_id' ) );
        $this->assertInstanceOf( eZUser::class, $assignee, 'the ticket was not auto-assigned' );
        $notices = 0;
        foreach ( (array)ticketsystemMailer::$capture as $mail )
            if ( $mail['to'] === strtolower( $assignee->attribute( 'email' ) ) && strpos( $mail['subject'], 'Assigned to you' ) !== false )
                $notices++;
        $this->assertSame( 0, $notices );
    }
}
