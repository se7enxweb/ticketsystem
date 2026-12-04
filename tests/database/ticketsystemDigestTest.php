<?php
/**
 * The digest mail: one mail per user that is not part of any ticket conversation.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemDigestTest extends ticketsystemDatabaseTestCase
{
    public function testDigestMailCarriesNoReplyReference()
    {
        $this->setIni( 'MailInSettings', 'Enabled', 'enabled' );
        $this->setIni( 'MailInSettings', 'TokenSecret', 'digest-test-secret' );
        $customer = $this->customer();
        ticketsystemMailer::$capture = array();
        $mailer = new ticketsystemMailer();
        $r = $mailer->sendDigest( $customer, array( array( 'number' => 'T-1', 'subject' => 'Printer', 'status' => 'Open',
            'url' => 'https://example.invalid/ticketsystem/view/T-1', 'items' => array(
                array( 'kind' => 'post', 'author' => 'Ann', 'created' => '2026-06-01 10:00', 'text' => 'A reply.' ) ) ) ) );
        $this->assertSame( array( 'sent' => 0, 'captured' => 1, 'failed' => 0 ), $r );
        $this->assertCount( 1, ticketsystemMailer::$capture );
        $m = ticketsystemMailer::$capture[0];
        $this->assertSame( strtolower( $customer->attribute( 'email' ) ), $m['to'] );
        $this->assertSame( '', $m['reply_to'] );
        $this->assertMatchesRegularExpression( '/^<ticketsystem\.digest\.\d+\.[0-9a-f]{8}@/', $m['message_id'] );
        $this->assertSame( array(), ticketsystemReplyToken::find( array( $m['message_id'], $m['text'], $m['reply_to'] ), 'digest-test-secret' ) );
        $this->assertStringNotContainsString( ticketsystemReplyToken::MARKER, $m['text'] );
        $this->assertStringNotContainsString( ticketsystemReplyToken::MARKER, $m['html'] );
        // positive control: the same search finds a real reference signed with the same secret
        $real = ticketsystemReplyToken::reference( 'T-1', 7, 'digest-test-secret' );
        $this->assertCount( 1, ticketsystemReplyToken::find( array( $real ), 'digest-test-secret' ) );
    }

    // --- the digest run ---

    private function uid( eZUser $u ): int
    {
        return (int)$u->attribute( 'contentobject_id' );
    }

    private function prefer( eZUser $user, array $pref ): void
    {
        $r = ( new ticketsystemNotify() )->save( $user, $pref, true );
        $this->assertTrue( $r['ok'], json_encode( $r ) );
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

    private function reply( ticketsystemTicket $t, eZUser $by, string $text = 'A reply.' ): void
    {
        $this->actAs( $by );
        $r = ( new ticketsystemService( new ticketsystemAccess( $by ) ) )->reply( $t, $text );
        $this->assertTrue( !empty( $r['ok'] ), json_encode( $r ) );
        $this->actAs( $this->admin() );
    }

    /** An hourly follower with two queued posts on a ticket; returns array( follower, ticket ). */
    private function hourlyWithTwoItems(): array
    {
        $customer = $this->customer();
        $follower = $this->staffUser( 'f' );
        $this->prefer( $follower, array( 'delivery' => 'hourly' ) );
        $t = $this->followedTicket( $customer, $follower );
        $this->reply( $t, $this->admin(), 'First.' );
        $this->reply( $t, $this->admin(), 'Second.' );
        $this->assertSame( 2, $this->rows( $follower )['count'] );
        ticketsystemMailer::$capture = array();
        return array( $follower, $t );
    }

    /** @return array count, and the result values */
    private function rows( eZUser $u ): array
    {
        $rows = ticketsystemDigest::fetchBy( array( 'user_id' => $this->uid( $u ) ) );
        $r = array();
        foreach ( $rows as $row )
            $r[] = (string)$row->attribute( 'result' );
        return array( 'count' => count( $rows ), 'results' => $r, 'rows' => $rows );
    }

    private function mailsTo( eZUser $u ): int
    {
        $n = 0;
        foreach ( (array)ticketsystemMailer::$capture as $mail )
            if ( $mail['to'] === strtolower( $u->attribute( 'email' ) ) )
                $n++;
        return $n;
    }

    private function later(): int
    {
        return time() + 7200;
    }

    public function testHourlyDigestSendsBothItemsOnce()
    {
        list( $follower, $t ) = $this->hourlyWithTwoItems();
        // positive control: within the hour of the items nothing is due yet
        $r = ( new ticketsystemDigestRun() )->run( time() - 7200 );
        $this->assertSame( 0, $r['digests'] );
        $this->assertSame( 0, $this->mailsTo( $follower ) );

        $r = ( new ticketsystemDigestRun() )->run( $this->later() );
        $this->assertFalse( $r['locked'] );
        $this->assertSame( 1, $r['digests'] );
        $this->assertSame( 1, $r['users'] );
        $this->assertSame( 2, $r['items'] );
        $this->assertSame( 1, $this->mailsTo( $follower ) );
        $mail = ticketsystemMailer::$capture[0];
        $this->assertStringContainsString( 'First.', $mail['text'] );
        $this->assertStringContainsString( 'Second.', $mail['text'] );
        $this->assertStringContainsString( (string)$t->attribute( 'number' ), $mail['text'] );
        $this->assertSame( array( 'sent', 'sent' ), $this->rows( $follower )['results'] );
    }

    public function testRunRepeatedSendsNothing()
    {
        list( $follower ) = $this->hourlyWithTwoItems();
        $now = $this->later();
        $first = ( new ticketsystemDigestRun() )->run( $now );
        $this->assertSame( 1, $first['digests'] );
        $again = ( new ticketsystemDigestRun() )->run( $now + 60 );
        $this->assertSame( 0, $again['digests'] );
        $this->assertSame( 0, $again['items'] );
        $this->assertSame( 1, $this->mailsTo( $follower ), 'only the first run mailed' );
    }

    public function testChangedToNoneDropsItems()
    {
        list( $follower ) = $this->hourlyWithTwoItems();
        $this->prefer( $follower, array( 'scope' => 'none' ) );
        $r = ( new ticketsystemDigestRun() )->run( $this->later() );
        $this->assertSame( 2, $r['dropped'] );
        $this->assertSame( 0, $r['digests'] );
        $this->assertSame( 0, $this->mailsTo( $follower ) );
        $this->assertSame( array( 'dropped', 'dropped' ), $this->rows( $follower )['results'] );
        // positive control: the same items are mailed when the user did not mute
        list( $other ) = $this->hourlyWithTwoItems();
        $r = ( new ticketsystemDigestRun() )->run( $this->later() );
        $this->assertSame( 1, $this->mailsTo( $other ) );
    }

    public function testUnreadableTicketDropped()
    {
        $a = $this->customer( 'a' );
        $b = $this->customer( 'b' );
        $this->prefer( $a, array( 'delivery' => 'hourly' ) );
        $this->prefer( $b, array( 'delivery' => 'hourly' ) );
        $this->actAs( $a );
        $t = $this->openTicket( $a );
        $this->actAs( $this->admin() );
        $notify = new ticketsystemNotify();
        $this->assertTrue( $notify->queue( $this->uid( $a ), $t, 'assignment', 0 ) );
        $this->assertTrue( $notify->queue( $this->uid( $b ), $t, 'assignment', 0 ) );
        $r = ( new ticketsystemDigestRun() )->run( $this->later() );
        $this->assertSame( 1, $r['dropped'], 'a customer of another account may not read the ticket' );
        $this->assertSame( 1, $r['digests'] );
        $this->assertSame( 1, $this->mailsTo( $a ), 'positive control: the opener gets it' );
        $this->assertSame( 0, $this->mailsTo( $b ) );
        $this->assertSame( array( 'dropped' ), $this->rows( $b )['results'] );
    }

    /** Runs the cron script and returns what it printed. */
    private function cronOutput(): array
    {
        $cli = new class {
            public $lines = array();
            public function output( $text ) { $this->lines[] = $text; }
        };
        $isQuiet = false;
        include __DIR__ . '/../../cronjobs/ticketsystem_digest.php';
        return $cli->lines;
    }

    public function testCronScriptReportsLockedRun()
    {
        list( $follower ) = $this->hourlyWithTwoItems();
        $h = fopen( eZSys::cacheDirectory() . '/ticketsystem-digest.lock', 'c' );
        $this->assertTrue( flock( $h, LOCK_EX | LOCK_NB ) );
        try
        {
            $lines = $this->cronOutput();
        }
        finally
        {
            flock( $h, LOCK_UN );
            fclose( $h );
        }
        $this->assertSame( array( 'ticketsystem: digest skipped, another run is busy' ), $lines );
        $this->assertSame( 0, $this->mailsTo( $follower ) );
    }

    public function testCronScriptReportsCounts()
    {
        // rows left by earlier tests would change the global counts
        foreach ( ticketsystemDigest::fetchBy( array() ) as $old )
            $old->remove();
        list( $follower ) = $this->hourlyWithTwoItems();
        foreach ( $this->rows( $follower )['rows'] as $row )
        {
            $row->setAttribute( 'created', time() - 7200 );
            $row->store();
        }
        $lines = $this->cronOutput();
        $this->assertSame( array( 'ticketsystem: digest sent 1 mail(s) with 2 item(s) to 1 user(s); 0 dropped, 0 failed' ), $lines );
        $this->assertSame( 1, $this->mailsTo( $follower ) );
    }

    public function testLockedRunDoesNothing()
    {
        list( $follower ) = $this->hourlyWithTwoItems();
        $h = fopen( eZSys::cacheDirectory() . '/ticketsystem-digest.lock', 'c' );
        $this->assertTrue( flock( $h, LOCK_EX | LOCK_NB ) );
        try
        {
            $r = ( new ticketsystemDigestRun() )->run( $this->later() );
        }
        finally
        {
            flock( $h, LOCK_UN );
            fclose( $h );
        }
        $this->assertTrue( $r['locked'] );
        $this->assertSame( 0, $this->mailsTo( $follower ) );
        $this->assertSame( array( '', '' ), $this->rows( $follower )['results'] );
        // positive control: without the lock the run sends
        $r = ( new ticketsystemDigestRun() )->run( $this->later() );
        $this->assertFalse( $r['locked'] );
        $this->assertSame( 1, $this->mailsTo( $follower ) );
    }

    public function testTransportFailureRetriesThenDrops()
    {
        list( $follower ) = $this->hourlyWithTwoItems();
        $this->setIni( 'NotificationSettings', 'DigestAttempts', '2' );
        $failing = new class extends ticketsystemMailer {
            public function sendDigest( eZUser $user, array $tickets ) { return array( 'sent' => 0, 'captured' => 0, 'failed' => 1 ); }
        };
        $now = $this->later();
        $r = ( new ticketsystemDigestRun( null, $failing ) )->run( $now );
        $this->assertSame( 1, $r['failed'] );
        $rows = $this->rows( $follower );
        $this->assertSame( array( '', '' ), $rows['results'], 'still waiting after the first failure' );
        $this->assertSame( 1, (int)$rows['rows'][0]->attribute( 'attempts' ) );
        $this->assertSame( 0, (int)$rows['rows'][0]->attribute( 'claimed' ) );
        $r = ( new ticketsystemDigestRun( null, $failing ) )->run( $now + 60 );
        $this->assertSame( 1, $r['failed'] );
        $this->assertSame( array( 'failed', 'failed' ), $this->rows( $follower )['results'] );
        // given up: a working mailer finds nothing to send
        $r = ( new ticketsystemDigestRun() )->run( $now + 120 );
        $this->assertSame( 0, $r['digests'] );
        $this->assertSame( 0, $this->mailsTo( $follower ) );
    }

    public function testStaleClaimTakenAgain()
    {
        list( $follower ) = $this->hourlyWithTwoItems();
        $now = $this->later();
        foreach ( $this->rows( $follower )['rows'] as $row )
        {
            $row->setAttribute( 'claimed', $now - 100 );
            $row->store();
        }
        $r = ( new ticketsystemDigestRun() )->run( $now );
        $this->assertSame( 0, $r['digests'], 'a fresh claim belongs to another run' );
        $this->assertSame( 0, $this->mailsTo( $follower ) );
        $r = ( new ticketsystemDigestRun() )->run( $now + 4000 );
        $this->assertSame( 1, $r['digests'], 'a claim past DigestClaimTimeout is taken again' );
        $this->assertSame( 1, $this->mailsTo( $follower ) );
    }

    public function testDryRunChangesNothing()
    {
        list( $follower ) = $this->hourlyWithTwoItems();
        $r = ( new ticketsystemDigestRun() )->run( $this->later(), true );
        $this->assertSame( array( $this->uid( $follower ) => 2 ), $r['due'] );
        $this->assertSame( 0, $r['digests'] );
        $this->assertSame( 0, $this->mailsTo( $follower ) );
        $rows = $this->rows( $follower );
        $this->assertSame( array( '', '' ), $rows['results'] );
        $this->assertSame( 0, (int)$rows['rows'][0]->attribute( 'claimed' ) );
        // positive control: the real run sends what the dry run announced
        $r = ( new ticketsystemDigestRun() )->run( $this->later() );
        $this->assertSame( 2, $r['items'] );
    }

    public function testOldRowsPurged()
    {
        list( $follower ) = $this->hourlyWithTwoItems();
        $now = $this->later();
        ( new ticketsystemDigestRun() )->run( $now );
        $r = ( new ticketsystemDigestRun() )->run( $now + 3600 );
        $this->assertSame( 0, $r['purged'], 'sent rows are kept for DigestKeepDays' );
        $this->assertSame( 2, $this->rows( $follower )['count'] );
        // the database is shared by the tests of this class: expect every sent row of it to go
        $sentRows = ticketsystemDigest::countBy( array( 'sent' => array( '>', 0 ) ) );
        $this->assertGreaterThanOrEqual( 2, $sentRows );
        $r = ( new ticketsystemDigestRun() )->run( $now + 15 * 86400 );
        $this->assertSame( $sentRows, $r['purged'] );
        $this->assertSame( 0, $this->rows( $follower )['count'] );
    }

    public function testChangedToImmediateFlushesOnce()
    {
        list( $follower ) = $this->hourlyWithTwoItems();
        $created = strtotime( '2026-06-01 10:15:00 UTC' );
        foreach ( $this->rows( $follower )['rows'] as $row )
        {
            $row->setAttribute( 'created', $created );
            $row->store();
        }
        $inside = strtotime( '2026-06-01 10:40:00 UTC' );
        // control: still hourly, inside the hour of the items, nothing is due
        $r = ( new ticketsystemDigestRun() )->run( $inside );
        $this->assertSame( 0, $r['digests'] );
        $this->assertSame( 0, $this->mailsTo( $follower ) );
        $this->prefer( $follower, array( 'delivery' => 'immediate' ) );
        $r = ( new ticketsystemDigestRun() )->run( $inside );
        $this->assertSame( 1, $r['digests'] );
        $this->assertSame( 2, $r['items'] );
        $r = ( new ticketsystemDigestRun() )->run( $inside + 60 );
        $this->assertSame( 0, $r['digests'] );
        $this->assertSame( 1, $this->mailsTo( $follower ) );
    }

    public function testLostAccessToOneOfTwoTicketsListsTheOther()
    {
        $a = $this->customer( 'a' );
        $b = $this->customer( 'b' );
        $this->prefer( $b, array( 'delivery' => 'hourly' ) );
        $this->actAs( $a );
        $mine = $this->openTicket( $a );
        $this->actAs( $b );
        $own = $this->openTicket( $b );
        $this->actAs( $this->admin() );
        $notify = new ticketsystemNotify();
        $notify->queue( $this->uid( $b ), $mine, 'assignment', 0 );
        $notify->queue( $this->uid( $b ), $own, 'assignment', 0 );
        ticketsystemMailer::$capture = array();
        $r = ( new ticketsystemDigestRun() )->run( $this->later() );
        $this->assertSame( 1, $r['dropped'] );
        $this->assertSame( 1, $r['items'] );
        $this->assertCount( 1, ticketsystemMailer::$capture );
        $text = ticketsystemMailer::$capture[0]['text'];
        $this->assertStringContainsString( (string)$own->attribute( 'number' ), $text );
        $this->assertStringNotContainsString( (string)$mine->attribute( 'number' ), $text );
        $results = array();
        foreach ( $this->rows( $b )['rows'] as $row )
            $results[(int)$row->attribute( 'ticket_id' )] = (string)$row->attribute( 'result' );
        $this->assertSame( array( (int)$mine->attribute( 'id' ) => 'dropped', (int)$own->attribute( 'id' ) => 'sent' ), $results );
    }

    public function testMissingPostDropped()
    {
        list( $follower ) = $this->hourlyWithTwoItems();
        $rows = $this->rows( $follower )['rows'];
        foreach ( ticketsystemPostIndex::fetchBy( array( 'object_id' => (int)$rows[0]->attribute( 'post_id' ) ) ) as $post )
            $post->remove();
        $r = ( new ticketsystemDigestRun() )->run( $this->later() );
        $this->assertSame( 1, $r['dropped'] );
        $this->assertSame( 1, $r['items'], 'the item whose post still exists is mailed' );
        $results = $this->rows( $follower )['results'];
        sort( $results );
        $this->assertSame( array( 'dropped', 'sent' ), $results );
    }

    public function testThrowingMailerResetsClaimAndReleasesLock()
    {
        list( $follower ) = $this->hourlyWithTwoItems();
        $throwing = new class extends ticketsystemMailer {
            public function sendDigest( eZUser $user, array $tickets ) { throw new RuntimeException( 'boom' ); }
        };
        $now = $this->later();
        $r = ( new ticketsystemDigestRun( null, $throwing ) )->run( $now );
        $this->assertSame( 1, $r['failed'] );
        foreach ( $this->rows( $follower )['rows'] as $row )
        {
            $this->assertSame( 1, (int)$row->attribute( 'attempts' ) );
            $this->assertSame( 0, (int)$row->attribute( 'claimed' ) );
            $this->assertSame( '', (string)$row->attribute( 'result' ) );
        }
        $r = ( new ticketsystemDigestRun() )->run( $now + 60 );
        $this->assertFalse( $r['locked'], 'the lock was released' );
        $this->assertSame( 1, $r['digests'] );
    }

    public function testExhaustedWaitingItemsAreGivenUp()
    {
        list( $follower ) = $this->hourlyWithTwoItems();
        foreach ( $this->rows( $follower )['rows'] as $row )
        {
            $row->setAttribute( 'attempts', 3 );
            $row->store();
        }
        $now = $this->later();
        // dry run changes nothing
        ( new ticketsystemDigestRun() )->run( $now, true );
        $this->assertSame( array( '', '' ), $this->rows( $follower )['results'] );
        $r = ( new ticketsystemDigestRun() )->run( $now );
        $this->assertSame( 0, $r['digests'] );
        $rows = $this->rows( $follower );
        $this->assertSame( array( 'failed', 'failed' ), $rows['results'] );
        $this->assertSame( $now, (int)$rows['rows'][0]->attribute( 'sent' ) );
        // control: with a higher limit the same items are mailed
        list( $other ) = $this->hourlyWithTwoItems();
        foreach ( $this->rows( $other )['rows'] as $row )
        {
            $row->setAttribute( 'attempts', 3 );
            $row->store();
        }
        $this->setIni( 'NotificationSettings', 'DigestAttempts', '4' );
        $r = ( new ticketsystemDigestRun() )->run( $now );
        $this->assertSame( 1, $this->mailsTo( $other ) );
    }

    public function testLogHasNoAddress()
    {
        list( $follower ) = $this->hourlyWithTwoItems();
        $file = rtrim( eZDebug::instance()->logDirectory(), '/' ) . '/ticketsystem.log';
        $before = file_exists( $file ) ? strlen( (string)file_get_contents( $file ) ) : 0;
        ( new ticketsystemDigestRun() )->run( $this->later() );
        clearstatcache();
        $added = (string)substr( (string)file_get_contents( $file ), $before );
        // positive control: the run did log, with counts
        $this->assertMatchesRegularExpression( '/digest run: users 1, digests 1, items 2, dropped 0, failed 0, purged 0/', $added );
        $this->assertStringNotContainsString( '@', $added );
        $this->assertStringNotContainsString( (string)$follower->attribute( 'login' ), $added );
    }

    public function testRepeatedAssignmentAfterSendIsQueuedAgain()
    {
        $a = $this->customer( 'a' );
        $this->prefer( $a, array( 'delivery' => 'hourly' ) );
        $this->actAs( $a );
        $t = $this->openTicket( $a );
        $this->actAs( $this->admin() );
        $notify = new ticketsystemNotify();
        $this->assertTrue( $notify->queue( $this->uid( $a ), $t, 'assignment', 0 ) );
        $this->assertFalse( $notify->queue( $this->uid( $a ), $t, 'assignment', 0 ), 'a waiting item is not doubled' );
        ( new ticketsystemDigestRun() )->run( $this->later() );
        $this->assertSame( array( 'sent' ), $this->rows( $a )['results'] );
        ticketsystemMailer::$capture = array();
        $this->assertTrue( $notify->queue( $this->uid( $a ), $t, 'assignment', 0 ), 'the same event again after the send is new' );
        $this->assertSame( array( '' ), $this->rows( $a )['results'] );
        $r = ( new ticketsystemDigestRun() )->run( $this->later() + 60 );
        $this->assertSame( 1, $r['digests'] );
        $this->assertSame( 1, $this->mailsTo( $a ) );
    }

    public function testUnopenableLockSkipsTheRun()
    {
        list( $follower ) = $this->hourlyWithTwoItems();
        $run = new class extends ticketsystemDigestRun {
            protected static function lock() { return null; }
        };
        $r = $run->run( $this->later() );
        $this->assertTrue( $r['locked'] );
        $this->assertSame( 0, $this->mailsTo( $follower ) );
        $this->assertSame( array( '', '' ), $this->rows( $follower )['results'] );
    }

    public function testCrashAfterClaimUsesUpAnAttempt()
    {
        list( $follower ) = $this->hourlyWithTwoItems();
        $this->setIni( 'NotificationSettings', 'DigestAttempts', '1' );
        $now = $this->later();
        // a run that died after the claim: claimed, attempt counted at the claim, no result
        foreach ( $this->rows( $follower )['rows'] as $row )
        {
            $row->setAttribute( 'claimed', $now - 7200 );
            $row->setAttribute( 'attempts', 1 );
            $row->store();
        }
        $r = ( new ticketsystemDigestRun() )->run( $now );
        $this->assertSame( 0, $this->mailsTo( $follower ), 'the attempt was used up by the dead run' );
        $this->assertSame( array( 'failed', 'failed' ), $this->rows( $follower )['results'] );
    }

    public function testClaimCountsTheAttemptBeforeTheSend()
    {
        list( $follower ) = $this->hourlyWithTwoItems();
        $probe = new class extends ticketsystemMailer {
            public $seen = array();
            public function sendDigest( eZUser $user, array $tickets )
            {
                foreach ( ticketsystemDigest::fetchBy( array( 'user_id' => (int)$user->attribute( 'contentobject_id' ) ) ) as $row )
                    $this->seen[] = (int)$row->attribute( 'attempts' );
                return array( 'sent' => 1, 'captured' => 0, 'failed' => 0 );
            }
        };
        ( new ticketsystemDigestRun( null, $probe ) )->run( $this->later() );
        $this->assertSame( array( 1, 1 ), $probe->seen );
    }
}
