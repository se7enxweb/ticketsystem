<?php
/**
 * The status chosen with a staff reply follows the transition table of the queue; automatic statuses never do.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

/** A service whose rules cannot be read. */
class ticketsystemUnreadableReplyRulesService extends ticketsystemService
{
    protected function rules(): ticketsystemRules
    {
        return new class( $this->access ) extends ticketsystemRules
        {
            protected function query( $sql )
            {
                return null;
            }
        };
    }
}

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemTransitionReplyTest extends ticketsystemDatabaseTestCase
{
    /** @var eZRole */
    private $first;
    /** @var eZRole */
    private $lead;

    protected function setUp(): void
    {
        parent::setUp();
        ticketsystemRules::reset();
        $db = eZDB::instance();
        $db->query( 'DELETE FROM ticketsystem_transition' );
        $this->first = $this->role( 'First-level' );
        $this->lead = $this->role( 'Lead' );
    }

    protected function tearDown(): void
    {
        eZDB::instance()->query( 'DELETE FROM ticketsystem_transition' );
        ticketsystemRules::reset();
        parent::tearDown();
    }

    private function role( string $name ): eZRole
    {
        $role = new eZRole( array( 'name' => 'ts-' . $name . '-' . bin2hex( random_bytes( 3 ) ) ) );
        $role->store();
        return $role;
    }

    private function give( eZRole $role, eZUser $user ): void
    {
        $role->assignToUser( (int)$user->attribute( 'contentobject_id' ) );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( (int)$user->attribute( 'contentobject_id' ) );
    }

    private function rule( eZRole $role, string $queue, string $from, string $to ): void
    {
        ticketsystemTransitionRule::make( array( 'role_id' => (int)$role->attribute( 'id' ), 'queue' => $queue,
            'from_status' => $from, 'to_status' => $to, 'modified' => time(), 'modified_by' => self::ADMIN_ID ) )->store();
        ticketsystemRules::reset();
    }

    private function service( eZUser $user ): ticketsystemService
    {
        $this->actAs( $user );
        return new ticketsystemService( new ticketsystemAccess( eZUser::fetch( (int)$user->attribute( 'contentobject_id' ) ) ) );
    }

    /** A staff member holding the first-level role. */
    private function agent(): eZUser
    {
        $user = $this->staffUser( 'agent' );
        $this->give( $this->first, $user );
        return $user;
    }

    private function ticketIn( string $queue, string $status = 'open' ): ticketsystemTicket
    {
        $t = $this->openTicket( $this->customer( 'opener' ), array( 'category' => $queue ) );
        return $this->force( $t, $status );
    }

    private function force( ticketsystemTicket $t, string $status ): ticketsystemTicket
    {
        $t->setAttribute( 'status', $status );
        $t->store();
        return ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) );
    }

    private function statusEvents( ticketsystemTicket $t ): int
    {
        return count( ticketsystemEvent::fetchBy( array( 'ticket_id' => (int)$t->attribute( 'id' ), 'kind' => 'status' ) ) );
    }

    private function statusOf( ticketsystemTicket $t ): string
    {
        return (string)ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) )->attribute( 'status' );
    }

    private function postCount( ticketsystemTicket $t ): int
    {
        return (int)ticketsystemTicket::fetch( (int)$t->attribute( 'id' ) )->attribute( 'post_count' );
    }

    private function assertNothingHappened( ticketsystemTicket $t, array $r, string $status, int $posts, int $events ): void
    {
        $this->assertFalse( $r['ok'] );
        $this->assertArrayHasKey( 'status', $r['errors'] );
        $this->assertArrayNotHasKey( 'post', $r );
        $this->assertSame( $status, $this->statusOf( $t ) );
        $this->assertSame( $posts, $this->postCount( $t ) );
        $this->assertSame( $events, $this->statusEvents( $t ) );
        $this->assertSame( array(), ticketsystemMailer::$capture );
    }

    private function canned( string $status ): int
    {
        $c = ticketsystemCannedReply::make( array( 'title' => 'Macro', 'body' => 'Hello', 'category' => '', 'owner_id' => 0,
            'set_status' => $status, 'created_by' => self::ADMIN_ID, 'created' => time() ) );
        $c->store();
        return (int)$c->attribute( 'id' );
    }

    public function testReplyWithAStatusTheRoleMayNotSet()
    {
        $this->rule( $this->first, 'technical', 'open', 'waiting_staff' );
        $t = $this->ticketIn( 'technical' );
        $posts = $this->postCount( $t );
        ticketsystemMailer::$capture = array();
        $r = $this->service( $this->agent() )->reply( $t, 'On it.', 'on_hold' );
        $this->assertSame( 'You cannot change the status from Open to On hold.', $r['message'] );
        $this->assertNothingHappened( $t, $r, 'open', $posts, 0 );
    }

    public function testReplyWithTheReplysOwnStatusPosts()
    {
        $this->rule( $this->first, 'technical', 'open', 'waiting_staff' );
        $t = $this->ticketIn( 'technical' );
        $r = $this->service( $this->agent() )->reply( $t, 'On it.', 'waiting_customer' );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 'waiting_customer', $this->statusOf( $t ) );
    }

    public function testReplyWithTheCurrentStatusPosts()
    {
        $this->rule( $this->first, 'technical', 'open', 'waiting_staff' );
        $t = $this->ticketIn( 'technical', 'waiting_staff' );
        $r = $this->service( $this->agent() )->reply( $t, 'Still on it.', 'waiting_staff' );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 'waiting_staff', $this->statusOf( $t ) );
        $this->assertSame( 0, $this->statusEvents( $t ) );
    }

    public function testReplyWithAnAllowedStatusPosts()
    {
        $this->rule( $this->first, 'technical', 'open', 'waiting_staff' );
        $t = $this->ticketIn( 'technical' );
        $r = $this->service( $this->agent() )->reply( $t, 'Looking.', 'waiting_staff' );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 'waiting_staff', $this->statusOf( $t ) );
        $this->assertSame( 1, $this->statusEvents( $t ) );
    }

    public function testReplyWithoutAChoiceNeedsNoRow()
    {
        $this->rule( $this->first, 'technical', 'open', 'waiting_staff' );
        $t = $this->ticketIn( 'technical', 'on_hold' );
        $r = $this->service( $this->agent() )->reply( $t, 'Back on it.' );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 'waiting_customer', $this->statusOf( $t ) );
    }

    public function testUnknownStatusIsRefusedInAGovernedQueue()
    {
        $this->rule( $this->first, 'technical', 'open', 'waiting_staff' );
        $t = $this->ticketIn( 'technical' );
        $posts = $this->postCount( $t );
        ticketsystemMailer::$capture = array();
        $r = $this->service( $this->agent() )->reply( $t, 'On it.', 'no_such_status' );
        $this->assertNothingHappened( $t, $r, 'open', $posts, 0 );
    }

    public function testPersonWithTwoRoles()
    {
        $this->rule( $this->first, 'technical', 'open', 'waiting_staff' );
        $this->rule( $this->lead, 'technical', 'open', 'on_hold' );
        $user = $this->staffUser( 'two' );
        $this->give( $this->first, $user );
        $t = $this->ticketIn( 'technical' );
        $this->assertFalse( $this->service( $user )->reply( $t, 'Hold it.', 'on_hold' )['ok'] );
        $this->give( $this->lead, $user );
        ticketsystemRules::reset();
        $r = $this->service( $user )->reply( $t, 'Hold it.', 'on_hold' );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 'on_hold', $this->statusOf( $t ) );
    }

    public function testCannedReplyWithAStatus()
    {
        $this->rule( $this->first, 'technical', 'open', 'waiting_staff' );
        $id = $this->canned( 'on_hold' );
        $t = $this->ticketIn( 'technical' );
        $posts = $this->postCount( $t );
        ticketsystemMailer::$capture = array();
        $agent = $this->agent();
        $r = $this->service( $agent )->reply( $t, 'Hello', '', array(), $id );
        $this->assertNothingHappened( $t, $r, 'open', $posts, 0 );
        $this->rule( $this->first, 'technical', 'open', 'on_hold' );
        $r = $this->service( $agent )->reply( $t, 'Hello', '', array(), $id );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 'on_hold', $this->statusOf( $t ) );
    }

    public function testCustomerPostsOnAResolvedTicket()
    {
        $this->rule( $this->first, 'billing', 'open', 'waiting_staff' );
        $customer = $this->customer( 'again' );
        $t = $this->force( $this->openTicket( $customer, array( 'category' => 'billing' ) ), 'resolved' );
        $r = $this->service( $customer )->reply( $t, 'It is still broken.' );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 'waiting_staff', $this->statusOf( $t ) );
    }

    public function testStaffReplyWithoutChoiceOnAResolvedTicket()
    {
        $this->rule( $this->first, 'billing', 'open', 'waiting_staff' );
        $t = $this->ticketIn( 'billing', 'resolved' );
        $r = $this->service( $this->agent() )->reply( $t, 'Anything else?' );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 'waiting_customer', $this->statusOf( $t ) );
    }

    public function testReplyByEmail()
    {
        $this->setIni( 'MailInSettings', 'Enabled', 'enabled' );
        $this->setIni( 'MailInSettings', 'RequireToken', 'disabled' );
        ticketsystemSettings::setInstance( null );
        $this->rule( $this->first, 'billing', 'open', 'waiting_staff' );
        $customer = $this->customer( 'mail' );
        $t = $this->force( $this->openTicket( $customer, array( 'category' => 'billing' ) ), 'resolved' );
        $raw = "From: " . $customer->attribute( 'email' ) . "\r\nTo: support@example.com\r\nSubject: Re: [" . $t->attribute( 'number' )
             . "] Question\r\nMessage-ID: <" . bin2hex( random_bytes( 4 ) ) . "@example.com>\r\n\r\nThe problem is back.\r\n";
        $result = ( new ticketsystemMailIn( ticketsystemSettings::instance() ) )->handle( $raw );
        $this->assertSame( 'posted', $result['result'], json_encode( $result ) );
        $this->assertSame( 'waiting_staff', $this->statusOf( $t ) );
    }

    public function testMailThatWouldOpenATicketNamesTheReadErrorWhenHeldBack()
    {
        $this->setIni( 'MailInSettings', 'Enabled', 'enabled' );
        $this->setIni( 'MailInSettings', 'OpenNewTickets', 'enabled' );
        $this->setIni( 'MailInSettings', 'RefusedAction', 'quarantine' );
        $this->setIni( 'MailInSettings', 'QuarantineDirectory', '' );
        $this->setIni( 'MailInSettings', 'NoticeToSender', 'disabled' );
        ticketsystemRules::reset();
        $customer = $this->customer( 'mailrd' );
        $before = ticketsystemTicket::countWhere( '1 = 1' );
        $raw = "From: " . $customer->attribute( 'email' ) . "\r\nTo: support@example.com\r\nSubject: New question\r\nMessage-ID: <"
             . bin2hex( random_bytes( 4 ) ) . "@example.com>\r\n\r\nPlease help.\r\n";
        $mailIn = new class( ticketsystemSettings::instance() ) extends ticketsystemMailIn
        {
            protected function service( ticketsystemAccess $access )
            {
                return new ticketsystemUnreadableReplyRulesService( $access, $this->settings );
            }
        };
        $result = $mailIn->handle( $raw );
        $this->assertSame( 'quarantined', $result['result'], json_encode( $result ) );
        $this->assertStringContainsString( ticketsystemRules::READ_ERROR, $result['reason'], 'the log names why the mail was held back' );
        $this->assertSame( $before, ticketsystemTicket::countWhere( '1 = 1' ) );
    }

    public function testRefusalReasonListsEachReasonOnce()
    {
        $this->assertSame( 'Please check the form. ' . ticketsystemRules::READ_ERROR,
            ticketsystemMailIn::refusalReason( array( 'message' => 'Please check the form.', 'errors' => array( 'queue' => ticketsystemRules::READ_ERROR ) ) ) );
        $this->assertSame( ticketsystemRules::READ_ERROR,
            ticketsystemMailIn::refusalReason( array( 'message' => ticketsystemRules::READ_ERROR, 'errors' => array( 'status' => ticketsystemRules::READ_ERROR ) ) ) );
        $this->assertSame( 'You cannot reply to this ticket.',
            ticketsystemMailIn::refusalReason( array( 'message' => 'You cannot reply to this ticket.', 'errors' => array( 'You cannot reply to this ticket.' ) ) ) );
    }

    public function testAutoCloseStillCloses()
    {
        $this->rule( $this->first, 'billing', 'open', 'waiting_staff' );
        $t = $this->ticketIn( 'billing', 'resolved' );
        $t->setAttribute( 'resolved', time() - 3 * 86400 );
        $t->store();
        $this->assertGreaterThanOrEqual( 1, ticketsystemService::autoClose( 1 ) );
        $this->assertSame( 'closed', $this->statusOf( $t ) );
    }

    public function testClosedTicketKeepsItsOwnMessage()
    {
        $this->rule( $this->first, 'technical', 'open', 'waiting_staff' );
        $t = $this->ticketIn( 'technical', 'closed' );
        $posts = $this->postCount( $t );
        ticketsystemMailer::$capture = array();
        $r = $this->service( $this->agent() )->reply( $t, 'Too late.', 'on_hold' );
        $this->assertFalse( $r['ok'] );
        $this->assertStringStartsWith( 'This ticket is closed.', $r['message'] );
        $this->assertSame( 'closed', $this->statusOf( $t ) );
        $this->assertSame( $posts, $this->postCount( $t ) );
        $this->assertSame( array(), ticketsystemMailer::$capture );
    }

    public function testStaffMemberWhoOwnsTheTicketPostsAsCustomer()
    {
        $this->rule( $this->first, 'technical', 'open', 'waiting_staff' );
        $user = $this->agent();
        $t = $this->force( $this->openTicket( $user, array( 'category' => 'technical' ) ), 'resolved' );
        $r = $this->service( $user )->reply( $t, 'Not fixed.', 'on_hold' );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 'waiting_staff', $this->statusOf( $t ) );
    }

    public function testReadErrorRefusesChosenReply()
    {
        ticketsystemRules::reset();
        $t = $this->ticketIn( 'technical' );
        $posts = $this->postCount( $t );
        $this->actAs( $this->staffUser( 'rd' ) );
        $s = new ticketsystemUnreadableReplyRulesService( new ticketsystemAccess( eZUser::currentUser() ) );
        ticketsystemMailer::$capture = array();
        $r = $s->reply( $t, 'On it.', 'on_hold' );
        $this->assertSame( ticketsystemRules::READ_ERROR, $r['message'] );
        $this->assertNothingHappened( $t, $r, 'open', $posts, 0 );
        $this->assertSame( ticketsystemRules::READ_ERROR, $r['errors']['status'] );
    }

    public function testUngovernedQueueKeepsSilentFallback()
    {
        $t = $this->ticketIn( 'technical' );
        $s = $this->service( $this->staffUser( 'free' ) );
        $r = $s->reply( $t, 'Done for now.', 'no_such_status' );
        $this->assertTrue( $r['ok'], $r['message'] );
        $this->assertSame( 'waiting_customer', $this->statusOf( $t ) );
        $t = $this->ticketIn( 'technical' );
        $this->assertTrue( $s->reply( $t, 'Hold.', 'on_hold' )['ok'] );
        $this->assertSame( 'on_hold', $this->statusOf( $t ) );
    }
}
