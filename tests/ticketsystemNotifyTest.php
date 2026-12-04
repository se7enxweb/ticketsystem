<?php
/**
 * DB-less tests of the notification preference model and the decision per mail.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

use PHPUnit\Framework\TestCase;

class ticketsystemNotifyTest extends TestCase
{
    protected function pref( $scope = 'all', $delivery = 'immediate', $assignment = 'enabled', $sla = 'all' )
    {
        return array( 'scope' => $scope, 'delivery' => $delivery, 'assignment' => $assignment, 'sla' => $sla );
    }

    protected function facts( array $over = array() )
    {
        return $over + array( 'own' => false, 'required' => false, 'involved' => true );
    }

    public function testCleanReplacesInvalidValues()
    {
        $c = ticketsystemNotify::clean( array( 'scope' => 'bogus', 'delivery' => 'daily', 'assignment' => array(), 'extra' => 'x' ) );
        $this->assertSame( array( 'scope' => 'all', 'delivery' => 'daily', 'assignment' => 'enabled', 'sla' => 'all' ), $c );
        $this->assertSame( ticketsystemNotify::DEFAULTS, ticketsystemNotify::clean( array() ) );
    }

    public function testProfileReadsTheBlockAndFallsBack()
    {
        $s = new ticketsystemSettings( array( 'NotificationProfile_lead' => array( 'Scope' => 'involved', 'Delivery' => 'weekly', 'Assignment' => 'disabled', 'SLA' => 'breaches' ) ) );
        $this->assertSame( $this->pref( 'involved', 'immediate', 'disabled', 'breaches' ), ticketsystemNotify::profile( $s, 'lead' ) );
        $this->assertSame( ticketsystemNotify::DEFAULTS, ticketsystemNotify::profile( $s, 'missing' ) );
    }

    public function testRoleProfileFirstListedRoleWins()
    {
        $map = array( 'Leads' => 'lead', 'Ticket Support' => 'staff' );
        $this->assertSame( 'lead', ticketsystemNotify::roleProfile( $map, array( 'Ticket Support', 'Leads' ), true, 'staff', 'customer' ) );
    }

    public function testRoleProfileFallsBackToStaffOrCustomer()
    {
        $map = array( 'Leads' => 'lead' );
        $this->assertSame( 'staff', ticketsystemNotify::roleProfile( $map, array( 'Other' ), true, 'staff', 'customer' ) );
        $this->assertSame( 'customer', ticketsystemNotify::roleProfile( $map, array(), false, 'staff', 'customer' ) );
    }

    public function testRequiredPostIsAlwaysSent()
    {
        $this->assertSame( 'send', ticketsystemNotify::decidePost( $this->pref( 'none', 'daily' ), $this->facts( array( 'required' => true ) ) ) );
    }

    public function testScopeNoneSkips()
    {
        $this->assertSame( 'skip', ticketsystemNotify::decidePost( $this->pref( 'none' ), $this->facts() ) );
    }

    public function testInvolvedScopeSkipsUninvolved()
    {
        $p = $this->pref( 'involved' );
        $this->assertSame( 'skip', ticketsystemNotify::decidePost( $p, $this->facts( array( 'involved' => false ) ) ) );
        $this->assertSame( 'send', ticketsystemNotify::decidePost( $p, $this->facts() ) );
    }

    public function testOwnCopyOnlyWithImmediate()
    {
        $this->assertSame( 'skip', ticketsystemNotify::decidePost( $this->pref( 'all', 'hourly' ), $this->facts( array( 'own' => true ) ) ) );
        $this->assertSame( 'send', ticketsystemNotify::decidePost( $this->pref( 'all', 'immediate' ), $this->facts( array( 'own' => true ) ) ) );
    }

    public function testDigestDeliveryQueues()
    {
        $this->assertSame( 'digest', ticketsystemNotify::decidePost( $this->pref( 'all', 'hourly' ), $this->facts() ) );
        $this->assertSame( 'digest', ticketsystemNotify::decidePost( $this->pref( 'all', 'daily' ), $this->facts() ) );
    }

    public function testStaffOpenerIsNotRequired()
    {
        $this->assertSame( 'skip', ticketsystemNotify::decidePost( $this->pref( 'none' ), $this->facts( array( 'required' => false ) ) ) );
    }

    public function testAssignmentDecisions()
    {
        $this->assertSame( 'skip', ticketsystemNotify::decideStaff( $this->pref( 'all', 'immediate', 'disabled' ), 'assignment' ) );
        $this->assertSame( 'send', ticketsystemNotify::decideStaff( $this->pref( 'all', 'immediate' ), 'assignment' ) );
        $this->assertSame( 'digest', ticketsystemNotify::decideStaff( $this->pref( 'all', 'daily' ), 'assignment' ) );
    }

    public function testSlaWarningSkippedForBreachesOnly()
    {
        $p = $this->pref( 'all', 'immediate', 'enabled', 'breaches' );
        $this->assertSame( 'skip', ticketsystemNotify::decideStaff( $p, 'sla', ticketsystemSla::WARNED ) );
        $this->assertSame( 'send', ticketsystemNotify::decideStaff( $this->pref(), 'sla', ticketsystemSla::WARNED ) );
    }

    public function testSlaBreachAndManualAlwaysSent()
    {
        $p = $this->pref( 'all', 'immediate', 'enabled', 'breaches' );
        $this->assertSame( 'send', ticketsystemNotify::decideStaff( $p, 'sla', ticketsystemSla::BREACHED ) );
        $this->assertSame( 'send', ticketsystemNotify::decideStaff( $p, 'sla', ticketsystemSla::WARNED, true ) );
    }

    public function testSlaNeverDigest()
    {
        foreach ( array( 'hourly', 'daily' ) as $d )
            foreach ( array( 'all', 'breaches' ) as $sla )
                foreach ( array( 0, 1, 2 ) as $level )
                    $this->assertNotSame( 'digest', ticketsystemNotify::decideStaff( $this->pref( 'all', $d, 'enabled', $sla ), 'sla', $level ) );
    }

    protected function mailData( array $over = array() )
    {
        return $over + array( 'number' => '7X-2026-00042', 'subject' => 'Printer', 'status' => 'Open', 'category' => '', 'priority' => '',
                              'author' => 'Ann', 'author_is_staff' => false, 'is_opening' => false, 'own_copy' => false,
                              'paragraphs' => array( 'Hello' ), 'url' => 'https://example.com/ticketsystem/view/7X-2026-00042', 'brand' => 'Support' );
    }

    public function testPostMailFooterLinksToPreferences()
    {
        $line = 'Choose which mails you get: https://example.com/ticketsystem/notifications';
        $c = ticketsystemMailer::content( $this->mailData( array( 'prefs_url' => 'https://example.com/ticketsystem/notifications' ) ) );
        $this->assertStringContainsString( $line, $c['text'] );
        $this->assertStringContainsString( $line, $c['footer'] );
    }

    public function testCcCopyHasNoPreferencesLink()
    {
        $c = ticketsystemMailer::content( $this->mailData( array( 'cc' => true, 'prefs_url' => 'https://example.com/ticketsystem/notifications' ) ) );
        $this->assertStringNotContainsString( 'Choose which mails', $c['text'] );
        $this->assertStringNotContainsString( 'Choose which mails', $c['footer'] );
    }

    public function testCcFooterHasUnsubscribeLink()
    {
        $url = 'https://example.com/ticketsystem/unsubscribe/5.' . str_repeat( 'a', 32 );
        $c = ticketsystemMailer::content( $this->mailData( array( 'cc' => true, 'unsubscribe_url' => $url ) ) );
        $line = 'To stop the copies of this ticket: ' . $url;
        $this->assertStringContainsString( $line, $c['text'] );
        $this->assertStringContainsString( $line, $c['footer'] );
        $this->assertStringNotContainsString( 'ask the person who added you', $c['text'] );
    }

    public function testCcFooterWithoutLinkKeepsTheHint()
    {
        $c = ticketsystemMailer::content( $this->mailData( array( 'cc' => true ) ) );
        $this->assertStringContainsString( 'ask the person who added you', $c['footer'] );
    }

    public function testUnsubscribeUrlIsBuiltFromRowAndSecret()
    {
        $row = ticketsystemCC::make( array( 'ticket_id' => 3, 'email' => 'Anna@Example.com', 'added_by' => 1, 'created' => 1 ) );
        $row->setAttribute( 'id', 42 );
        $url = ticketsystemCcUnsubscribe::url( $row, 'secret', 'https://example.com/' );
        $this->assertSame( 'https://example.com/ticketsystem/unsubscribe/' . ticketsystemCcUnsubscribe::token( 42, 'anna@example.com', 'secret' ), $url );
    }

    public function testNoLinkWithoutPrefsUrl()
    {
        $c = ticketsystemMailer::content( $this->mailData() );
        $this->assertStringNotContainsString( 'Choose which mails', $c['text'] );
        $this->assertStringNotContainsString( 'Choose which mails', $c['footer'] );
        $this->assertSame( $c, ticketsystemMailer::withPreferences( $c, '' ) );
    }

    public function testNotificationsViewIsGuardedByRead()
    {
        $src = file_get_contents( __DIR__ . '/../modules/ticketsystem/notifications.php' );
        $this->assertStringContainsString( "ticketsystemView::guard( \$Module, 'read', '/ticketsystem/notifications' )", $src );
    }

    public function testNotificationTemplatesFollowTheDesignRules()
    {
        foreach ( array( 'standard', 'admin4' ) as $design )
        {
            $src = file_get_contents( __DIR__ . "/../design/$design/templates/ticketsystem/notifications.tpl" );
            $this->assertStringContainsString( '{$ts_token_field|wash}', $src, $design );
            $this->assertStringContainsString( '{$ts_token|wash}', $src, $design );
            $this->assertSame( 0, ticketsystemAdminStylingTest::inlineCssCount( $src ), $design );
            $plain = preg_replace( '/\{\*.*?\*\}/s', '', $src );
            preg_match_all( '/\{\$([\w.]+)(\|[^}]*)?\}/', $plain, $m, PREG_SET_ORDER );
            foreach ( $m as $out )
                $this->assertStringContainsString( '|wash', $out[0], "$design: $out[0] is not washed" );
        }
    }

    protected function at( $local, $zone )
    {
        return ( new DateTimeImmutable( $local, new DateTimeZone( $zone ) ) )->getTimestamp();
    }

    public function testImmediateCutoffFlushesEverything()
    {
        $this->assertSame( 1001, ticketsystemDigestRun::cutoff( 'immediate', 1000, 7, new DateTimeZone( 'UTC' ) ) );
    }

    public function testHourlyCutoffIsStartOfHour()
    {
        $tz = new DateTimeZone( 'Europe/Berlin' );
        $this->assertSame( $this->at( '2026-06-01 11:00', 'Europe/Berlin' ), ticketsystemDigestRun::cutoff( 'hourly', $this->at( '2026-06-01 11:02', 'Europe/Berlin' ), 7, $tz ) );
        $this->assertSame( $this->at( '2026-06-01 11:00', 'Europe/Berlin' ), ticketsystemDigestRun::cutoff( 'hourly', $this->at( '2026-06-01 11:00', 'Europe/Berlin' ), 7, $tz ) );
    }

    public function testHourlyCutoffInHalfHourZone()
    {
        $tz = new DateTimeZone( 'Asia/Kolkata' );
        $this->assertSame( $this->at( '2026-06-01 16:00', 'Asia/Kolkata' ), ticketsystemDigestRun::cutoff( 'hourly', $this->at( '2026-06-01 16:32', 'Asia/Kolkata' ), 7, $tz ) );
    }

    public function testDailyCutoffBeforeAndAfterTheHour()
    {
        $tz = new DateTimeZone( 'Europe/Berlin' );
        $this->assertSame( $this->at( '2026-05-31 07:00', 'Europe/Berlin' ), ticketsystemDigestRun::cutoff( 'daily', $this->at( '2026-06-01 06:30', 'Europe/Berlin' ), 7, $tz ) );
        $this->assertSame( $this->at( '2026-06-01 07:00', 'Europe/Berlin' ), ticketsystemDigestRun::cutoff( 'daily', $this->at( '2026-06-01 07:00', 'Europe/Berlin' ), 7, $tz ) );
        $this->assertSame( $this->at( '2026-06-01 07:00', 'Europe/Berlin' ), ticketsystemDigestRun::cutoff( 'daily', $this->at( '2026-06-01 23:59', 'Europe/Berlin' ), 7, $tz ) );
    }

    public function testDailyCutoffAcrossDstChange()
    {
        $tz = new DateTimeZone( 'Europe/Berlin' );
        // Clocks go back on 2026-10-25: the day has 25 hours, the cutoff stays 07:00 local.
        $this->assertSame( $this->at( '2026-10-25 07:00', 'Europe/Berlin' ), ticketsystemDigestRun::cutoff( 'daily', $this->at( '2026-10-25 08:00', 'Europe/Berlin' ), 7, $tz ) );
        $this->assertSame( $this->at( '2026-10-25 07:00', 'Europe/Berlin' ), ticketsystemDigestRun::cutoff( 'daily', $this->at( '2026-10-26 06:30', 'Europe/Berlin' ), 7, $tz ) );
    }

    public function testDailyCutoffInTheSpringForwardGap()
    {
        $tz = new DateTimeZone( 'Europe/Berlin' );
        // 02:00 does not exist on 2026-03-29; the cutoff rolls forward to 03:00 local.
        $this->assertSame( $this->at( '2026-03-29 03:00', 'Europe/Berlin' ), ticketsystemDigestRun::cutoff( 'daily', $this->at( '2026-03-29 12:00', 'Europe/Berlin' ), 2, $tz ) );
    }

    public function testUnknownDeliveryFlushesAndHourIsClamped()
    {
        $tz = new DateTimeZone( 'UTC' );
        $this->assertSame( 501, ticketsystemDigestRun::cutoff( 'weekly', 500, 7, $tz ) );
        $this->assertSame( $this->at( '2026-06-01 23:00', 'UTC' ), ticketsystemDigestRun::cutoff( 'daily', $this->at( '2026-06-01 23:30', 'UTC' ), 99, $tz ) );
    }

    protected function digestInput( array $over = array() )
    {
        return $over + array(
            'brand' => 'Acme', 'prefs_url' => 'https://example.invalid/ticketsystem/notifications', 'max_chars' => 20,
            'tickets' => array(
                array( 'number' => 'T-1', 'subject' => 'First', 'status' => 'Open', 'url' => 'https://example.invalid/ticketsystem/view/T-1', 'items' => array(
                    array( 'kind' => 'post', 'author' => 'Ann', 'created' => '2026-06-01 10:00', 'text' => 'Short text' ),
                    array( 'kind' => 'post', 'author' => 'Bob', 'created' => '2026-06-01 11:00', 'text' => str_repeat( 'x', 50 ) ),
                ) ),
                array( 'number' => 'T-2', 'subject' => 'Second', 'status' => 'Pending', 'url' => 'https://example.invalid/ticketsystem/view/T-2', 'items' => array(
                    array( 'kind' => 'assignment', 'author' => '', 'created' => '2026-06-01 12:00', 'text' => '' ),
                ) ),
            ),
        );
    }

    public function testDigestContentCountsAndShortens()
    {
        $c = ticketsystemMailer::digestContent( $this->digestInput() );
        $this->assertSame( '[Acme] 3 updates on 2 tickets', $c['subject'] );
        $this->assertStringContainsString( 'T-1', $c['text'] );
        $this->assertStringContainsString( 'Pending', $c['text'] );
        $this->assertStringContainsString( 'https://example.invalid/ticketsystem/view/T-2', $c['text'] );
        $this->assertStringContainsString( str_repeat( 'x', 20 ) . ' (shortened, the whole post is on the ticket page)', $c['text'] );
        $this->assertStringNotContainsString( str_repeat( 'x', 21 ), $c['text'] );
        $this->assertStringContainsString( 'Short text', $c['text'] );
        $one = $this->digestInput( array( 'tickets' => array( array( 'number' => 'T-1', 'subject' => 'S', 'status' => 'Open', 'url' => 'u', 'items' => array(
            array( 'kind' => 'post', 'author' => 'Ann', 'created' => 'now', 'text' => 'Hi' ) ) ) ) ) );
        $this->assertSame( '[Acme] 1 update on 1 ticket', ticketsystemMailer::digestContent( $one )['subject'] );
    }

    public function testDigestContentHasAssignmentLine()
    {
        $c = ticketsystemMailer::digestContent( $this->digestInput() );
        $this->assertStringContainsString( 'Assigned to you', $c['text'] );
    }

    public function testDigestContentLinksPreferences()
    {
        $c = ticketsystemMailer::digestContent( $this->digestInput() );
        $this->assertStringContainsString( 'Answers to this summary do not reach the tickets; answer on the ticket page. Choose which mails you get: https://example.invalid/ticketsystem/notifications', $c['footer'] );
        $this->assertStringContainsString( 'Choose which mails you get: https://example.invalid/ticketsystem/notifications', $c['text'] );
        foreach ( array( 'subject', 'text', 'title', 'intro', 'notice', 'body', 'rows', 'url', 'footer', 'rate_url' ) as $k )
            $this->assertArrayHasKey( $k, $c );
    }

    public function testDigestContentLinksEveryTicketInTheHtmlParts()
    {
        $in = $this->digestInput();
        $c = ticketsystemMailer::digestContent( $in );
        $urls = array();
        foreach ( $c['body'] as $parts )
            foreach ( $parts as $part )
                if ( isset( $part['url'] ) )
                    $urls[] = $part['url'];
        foreach ( $in['tickets'] as $t )
        {
            $this->assertContains( $t['url'], $urls );
            $this->assertStringContainsString( $t['url'], $c['text'] );
        }
    }

    public function testTokenRoundTrip()
    {
        $t = ticketsystemCcUnsubscribe::token( 42, 'Anna@Example.com', 'secret' );
        $this->assertMatchesRegularExpression( '/^42\.[a-f0-9]{32}\z/', $t );
        $this->assertSame( array( 'id' => 42, 'signature' => substr( $t, 3 ) ), ticketsystemCcUnsubscribe::parse( $t ) );
        $this->assertTrue( ticketsystemCcUnsubscribe::verify( $t, 42, 'Anna@Example.com', 'secret' ) );
    }

    public function testTokenRefusesOtherIdAddressSecretOrSignature()
    {
        $t = ticketsystemCcUnsubscribe::token( 42, 'anna@example.com', 'secret' );
        $this->assertFalse( ticketsystemCcUnsubscribe::verify( $t, 43, 'anna@example.com', 'secret' ) );
        $this->assertFalse( ticketsystemCcUnsubscribe::verify( $t, 42, 'bob@example.com', 'secret' ) );
        $this->assertFalse( ticketsystemCcUnsubscribe::verify( $t, 42, 'anna@example.com', 'other' ) );
        $this->assertFalse( ticketsystemCcUnsubscribe::verify( '43.' . substr( $t, 3 ), 43, 'anna@example.com', 'secret' ) );
        $this->assertFalse( ticketsystemCcUnsubscribe::verify( ticketsystemCcUnsubscribe::token( 42, 'anna@example.com', '' ), 42, 'anna@example.com', '' ) );
        $altered = substr( $t, 0, -1 ) . ( substr( $t, -1 ) === 'a' ? 'b' : 'a' );
        $this->assertFalse( ticketsystemCcUnsubscribe::verify( $altered, 42, 'anna@example.com', 'secret' ) );
        $this->assertTrue( ticketsystemCcUnsubscribe::verify( $t, 42, '  ANNA@Example.com ', 'secret' ) );
        $upper = ticketsystemCcUnsubscribe::token( 42, 'ANNA@EXAMPLE.COM', 'secret' );
        $this->assertSame( $t, $upper );
        $this->assertTrue( ticketsystemCcUnsubscribe::verify( $upper, 42, 'anna@example.com', 'secret' ) );
    }

    public function testParseRefusesJunk()
    {
        $sig = str_repeat( 'a', 32 );
        foreach ( array( '', 'abc', '1.xyz', '042.' . $sig, '0.' . $sig, '123456789012.' . $sig, '1.' . $sig . "\n", '1.' . strtoupper( $sig ), array( '1.' . $sig ), null ) as $junk )
            $this->assertNull( ticketsystemCcUnsubscribe::parse( $junk ) );
    }
}
