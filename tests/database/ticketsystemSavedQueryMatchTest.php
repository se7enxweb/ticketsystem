<?php
/**
 * Words in a saved view: matched among the reader's own tickets first, internal notes for staff only, and a limit
 * that still cuts the result is reported.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemSavedQueryMatchTest extends ticketsystemDatabaseTestCase
{
    private function query( eZUser $user ): ticketsystemQuery
    {
        return new ticketsystemQuery( new ticketsystemAccess( $user ) );
    }

    private function ids( array $tickets ): array
    {
        return array_map( function ( $t ) { return (int)$t->attribute( 'id' ); }, $tickets );
    }

    /** A word no other test of this class uses, so tickets of earlier tests do not match it. */
    private function word(): string
    {
        return 'w' . bin2hex( random_bytes( 5 ) );
    }

    private function ticket( eZUser $as, array $in = array(), array $set = array() ): ticketsystemTicket
    {
        $this->actAs( $as );
        $t = $this->openTicket( $as, $in );
        foreach ( $set as $k => $v )
            $t->setAttribute( $k, $v );
        if ( $set )
            $t->store();
        return $t;
    }

    private function note( eZUser $staff, ticketsystemTicket $t, string $body ): void
    {
        $this->actAs( $staff );
        $r = ( new ticketsystemService( new ticketsystemAccess( $staff ) ) )->addNote( $t, $body );
        $this->assertTrue( !empty( $r['ok'] ), 'the note was not saved' );
    }

    private function view( string $q ): array
    {
        return array( 'filter' => array( 'q' => $q, 'status' => 'all' ) );
    }

    public function testWordsMatchSubjectPostsAndNotesForStaff()
    {
        $staff = $this->staffUser( 'words' );
        $w = $this->word();
        $inSubject = $this->ticket( $staff, array( 'subject' => 'Wrong invoice ' . $w . ' here' ) );
        $inPost = $this->ticket( $staff, array( 'body' => 'Please change the INVOICE of ' . strtoupper( $w ) . ' today.' ) );
        $inNote = $this->ticket( $staff );
        $this->note( $staff, $inNote, 'Checked the invoice ' . $w . ' with accounting.' );
        $reversed = $this->ticket( $staff, array( 'body' => $w . ' and the invoice' ) );
        $this->ticket( $staff, array( 'body' => 'Nothing of interest' ) );

        $r = $this->query( $staff )->run( $this->view( 'invoice ' . $w ), 0, 25 );
        $found = $this->ids( $r['tickets'] );
        sort( $found );
        $want = array( (int)$inSubject->attribute( 'id' ), (int)$inPost->attribute( 'id' ), (int)$inNote->attribute( 'id' ) );
        sort( $want );
        $this->assertSame( $want, $found );
        $this->assertNotContains( (int)$reversed->attribute( 'id' ), $found );
        $this->assertSame( 3, $r['total'] );
        $this->assertSame( array( (int)$inNote->attribute( 'id' ) => true ), $r['in_notes'] );
        $this->assertFalse( $r['incomplete'] );

        // the counts by status use the same matching as the list
        $this->assertSame( 3, array_sum( $this->query( $staff )->statusCounts( $this->view( 'invoice ' . $w ), time() ) ) );
    }

    public function testCustomerWordsNeverMatchANote()
    {
        $customer = $this->customer( 'nonote' );
        $staff = $this->staffUser( 'noter' );
        $w = $this->word();
        $own = $this->ticket( $customer );
        $this->note( $staff, $own, 'Internal remark ' . $w );

        $r = $this->query( $customer )->run( $this->view( $w ), 0, 25 );
        $this->assertSame( 0, $r['total'] );
        $this->assertSame( array(), $r['tickets'] );
        $this->assertSame( array(), $r['in_notes'] );
        $this->assertSame( 0, array_sum( $this->query( $customer )->statusCounts( $this->view( $w ), time() ) ) );

        // staff find the same ticket through the note
        $s = $this->query( $staff )->run( $this->view( $w ), 0, 25 );
        $this->assertSame( array( (int)$own->attribute( 'id' ) ), $this->ids( $s['tickets'] ) );
        $this->assertSame( array( (int)$own->attribute( 'id' ) => true ), $s['in_notes'] );
    }

    public function testNarrowScopeFindsOwnTicketDespiteManyOtherMatches()
    {
        $this->setIni( 'SavedQuerySettings', 'MaxMatches', '3' );
        $w = $this->word();
        $customer = $this->customer( 'printer' );
        $own = $this->ticket( $customer, array( 'body' => 'My ' . $w . ' is jammed' ) );
        for ( $i = 0; $i < 6; $i++ )
            $this->ticket( $this->customer( 'other' . $i ), array( 'body' => 'Another ' . $w . ' problem' ) );

        $r = $this->query( $customer )->run( $this->view( $w ), 0, 25 );
        $this->assertSame( array( (int)$own->attribute( 'id' ) ), $this->ids( $r['tickets'] ) );
        $this->assertSame( 1, $r['total'] );
        $this->assertFalse( $r['incomplete'] );
    }

    public function testAllScopeLimitIsFlagged()
    {
        $this->setIni( 'SavedQuerySettings', 'MaxCandidates', '2' );
        $this->setIni( 'SavedQuerySettings', 'MaxMatches', '3' );
        $w = $this->word();
        $staff = $this->staffUser( 'every' );
        $made = array();
        for ( $i = 0; $i < 5; $i++ )
            $made[] = (int)$this->ticket( $this->customer( 'many' . $i ), array( 'body' => 'The ' . $w . ' again' ) )->attribute( 'id' );

        $q = $this->query( $staff );
        $r = $q->run( $this->view( $w ), 0, 25 );
        $this->assertSame( 3, $r['total'] );
        $this->assertCount( 3, $r['tickets'] );
        $this->assertTrue( $r['incomplete'] );
        // the newest matches are the ones shown
        $found = $this->ids( $r['tickets'] );
        sort( $found );
        $this->assertSame( array_slice( $made, 2 ), $found );
        $this->assertSame( 3, array_sum( $q->statusCounts( $this->view( $w ), time() ) ) );
    }

    public function testNarrowScopeOverCandidateLimitIsFlagged()
    {
        $this->setIni( 'SavedQuerySettings', 'MaxCandidates', '2' );
        $w = $this->word();
        $customer = $this->customer( 'four' );
        $mine = array();
        for ( $i = 0; $i < 4; $i++ )
            $mine[] = (int)$this->ticket( $customer, array( 'body' => 'Again ' . $w ), array( 'last_post' => 1000 + $i ) )->attribute( 'id' );
        $foreign = (int)$this->ticket( $this->customer( 'foreign' ), array( 'body' => 'Again ' . $w ) )->attribute( 'id' );

        $r = $this->query( $customer )->run( $this->view( $w ), 0, 25 );
        $this->assertTrue( $r['incomplete'] );
        $found = $this->ids( $r['tickets'] );
        sort( $found );
        // the newest candidates by last post, never a ticket outside the reader's scope
        $this->assertSame( array( $mine[2], $mine[3] ), $found );
        $this->assertNotContains( $foreign, $found );
        $this->assertSame( 2, $r['total'] );
    }

    public function testTicketNumberWordMatchesTheNumber()
    {
        $staff = $this->staffUser( 'number' );
        $t = $this->ticket( $staff );
        $this->ticket( $staff );
        $number = (string)$t->attribute( 'number' );
        $this->assertNotSame( '', $number );

        $r = $this->query( $staff )->run( $this->view( strtolower( $number ) ), 0, 25 );
        $this->assertSame( array( (int)$t->attribute( 'id' ) ), $this->ids( $r['tickets'] ) );
        $this->assertSame( 1, $r['total'] );
    }

    public function testMatchIdsSideFirstAndWithinCandidates()
    {
        $staff = $this->staffUser( 'match' );
        $w = $this->word();
        $a = (int)$this->ticket( $staff, array( 'body' => 'one ' . $w ) )->attribute( 'id' );
        $b = (int)$this->ticket( $staff, array( 'body' => 'two ' . $w ) )->attribute( 'id' );
        $cond = 'LOWER(body) LIKE ' . call_user_func( ticketsystemDesk::quoter(), '%' . $w . '%' );

        $incomplete = false;
        $this->assertSame( array( $b ), ticketsystemQuery::matchIds( 'ticketsystem_post', $cond, null, 1, $incomplete ) );
        $this->assertTrue( $incomplete );

        $incomplete = false;
        $this->assertSame( array( $a ), ticketsystemQuery::matchIds( 'ticketsystem_post', $cond, array( $a, 999999 ), 1, $incomplete ) );
        $this->assertFalse( $incomplete );
        $this->assertSame( array(), ticketsystemQuery::matchIds( 'ticketsystem_post', $cond, array(), 1, $incomplete ) );
        $this->assertSame( array(), ticketsystemQuery::matchIds( 'ticketsystem_post; DROP', $cond, null, 5, $incomplete ) );
    }

    public function testStatusCountMatchesTheRunWhenCandidatesAreCut()
    {
        $this->setIni( 'SavedQuerySettings', 'MaxCandidates', '2' );
        $w = $this->word();
        $customer = $this->customer( 'cut' );
        $first = $this->ticket( $customer, array( 'body' => 'Older ' . $w ), array( 'last_post' => 1000 ) );
        $status = (string)$first->attribute( 'status' );
        $other = '';
        foreach ( array_keys( ticketsystemSettings::instance()->statusSet()->statuses ) as $s )
            if ( (string)$s !== $status )
                $other = (string)$s;
        $this->assertNotSame( '', $other );
        $this->ticket( $customer, array( 'body' => 'Older ' . $w ), array( 'last_post' => 1001 ) );
        $this->ticket( $customer, array( 'body' => 'Older ' . $w ), array( 'last_post' => 1002 ) );
        // the two newest tickets are in another status
        $this->ticket( $customer, array( 'body' => 'Newer ' . $w ), array( 'last_post' => 2000, 'status' => $other ) );
        $this->ticket( $customer, array( 'body' => 'Newer ' . $w ), array( 'last_post' => 2001, 'status' => $other ) );

        $view = array( 'filter' => array( 'q' => $w, 'status' => $status ) );
        $q = $this->query( $customer );
        $r = $q->run( $view, 0, 25 );
        $this->assertSame( 2, $r['total'] );
        $this->assertTrue( $r['incomplete'] );
        $counts = $q->statusCounts( $view, time() );
        $this->assertSame( $r['total'], $counts[$status] );
    }

    public function testBusyTicketDoesNotUseUpTheMatchLimit()
    {
        $this->setIni( 'SavedQuerySettings', 'MaxCandidates', '1' );
        $this->setIni( 'SavedQuerySettings', 'MaxMatches', '3' );
        $w = $this->word();
        $staff = $this->staffUser( 'busy' );
        $quiet = $this->ticket( $staff, array( 'body' => 'Once ' . $w ) );
        $busy = $this->ticket( $staff, array( 'body' => 'First ' . $w ) );
        $service = new ticketsystemService( new ticketsystemAccess( $staff ) );
        for ( $i = 0; $i < 3; $i++ )
        {
            $r = $service->reply( $busy, 'Again ' . $w . ' ' . $i );
            $this->assertTrue( !empty( $r['ok'] ), 'the reply was not saved' );
        }

        $r = $this->query( $staff )->run( $this->view( $w ), 0, 25 );
        $found = $this->ids( $r['tickets'] );
        sort( $found );
        $this->assertSame( array( (int)$quiet->attribute( 'id' ), (int)$busy->attribute( 'id' ) ), $found );
        $this->assertFalse( $r['incomplete'] );
    }

    public function testExactlyMaxMatchesIsNotIncomplete()
    {
        $staff = $this->staffUser( 'exact' );
        $w = $this->word();
        $made = array();
        for ( $i = 0; $i < 3; $i++ )
            $made[] = (int)$this->ticket( $staff, array( 'body' => 'Exact ' . $w ) )->attribute( 'id' );
        $cond = 'LOWER(body) LIKE ' . call_user_func( ticketsystemDesk::quoter(), '%' . $w . '%' );

        $incomplete = false;
        $ids = ticketsystemQuery::matchIds( 'ticketsystem_post', $cond, null, 3, $incomplete );
        sort( $ids );
        $this->assertSame( $made, $ids );
        $this->assertFalse( $incomplete );

        $ids = ticketsystemQuery::matchIds( 'ticketsystem_post', $cond, null, 2, $incomplete );
        $this->assertSame( array( $made[2], $made[1] ), $ids );
        $this->assertTrue( $incomplete );
    }

    public function testMatchInTheSecondChunkOfCandidatesIsFound()
    {
        $staff = $this->staffUser( 'chunk' );
        $w = $this->word();
        $t = (int)$this->ticket( $staff, array( 'body' => 'Late ' . $w ) )->attribute( 'id' );
        $cond = 'LOWER(body) LIKE ' . call_user_func( ticketsystemDesk::quoter(), '%' . $w . '%' );
        // 500 candidates without a match fill the first chunk
        $candidates = range( $t + 100000, $t + 100499 );
        $candidates[] = $t;
        $this->assertCount( 501, $candidates );

        $incomplete = false;
        $this->assertSame( array( $t ), ticketsystemQuery::matchIds( 'ticketsystem_post', $cond, $candidates, 1, $incomplete ) );
        $this->assertFalse( $incomplete );
    }
}
