<?php
/**
 * The CSV export of a saved view: the view's columns and sort, within the exporting user's scope, without any post
 * text, formula cells defused, and only with the report right.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

/** A query with a small row limit. */
class ticketsystemTinyLimitQuery extends ticketsystemQuery
{
    protected function maxRows()
    {
        return 2;
    }
}

/** A query that exports two tickets per page and counts how often the condition of a view is evaluated. */
class ticketsystemPagedCountingQuery extends ticketsystemQuery
{
    public $evaluations = 0;

    protected function csvPageSize()
    {
        return 2;
    }

    protected function whereFor( array $def, $now, $withStatus, $onlyStatus = null )
    {
        $this->evaluations++;
        return parent::whereFor( $def, $now, $withStatus, $onlyStatus );
    }
}

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemSavedQueryCsvTest extends ticketsystemDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $db = eZDB::instance();
        $db->query( 'DELETE FROM ticketsystem_field_rule' );
        $db->query( 'DELETE FROM ticketsystem_field_value' );
        $db->query( 'DELETE FROM ticketsystem_field' );
        ticketsystemField::forget();
        ticketsystemRules::reset();
    }

    protected function tearDown(): void
    {
        $db = eZDB::instance();
        $db->query( 'DELETE FROM ticketsystem_field_rule' );
        $db->query( 'DELETE FROM ticketsystem_field_value' );
        $db->query( 'DELETE FROM ticketsystem_field' );
        ticketsystemField::forget();
        ticketsystemRules::reset();
        parent::tearDown();
    }

    private function query( eZUser $user, string $class = 'ticketsystemQuery' ): ticketsystemQuery
    {
        return new $class( new ticketsystemAccess( $user ) );
    }

    /** The lines of a file without its byte order mark, split at CRLF. */
    private function lines( string $csv ): array
    {
        $this->assertSame( "\xEF\xBB\xBF", substr( $csv, 0, 3 ) );
        return explode( "\r\n", rtrim( substr( $csv, 3 ), "\r\n" ) );
    }

    public function testExportHasHeaderAndOneLinePerTicket()
    {
        $user = $this->staffUser( 'csv' );
        $this->actAs( $this->admin() );
        $field = $this->makeField( array( 'identifier' => 'contract', 'name' => 'Contract' ) );
        $a = $this->openTicket( $user, array( 'subject' => 'First' ) );
        $b = $this->openTicket( $user, array( 'subject' => 'Second' ) );
        $this->fieldValue( $a, $field, 'C-100' );

        $view = array( 'filter' => array(), 'columns' => array( 'number', 'subject', 'status', 'cf_contract' ), 'sort' => 'number', 'order' => 'asc' );
        $csv = $this->query( $user )->csv( $view );
        $this->assertNotNull( $csv );
        $lines = $this->lines( $csv );
        $this->assertSame( 'Number,Subject,Status,Contract', $lines[0] );
        $this->assertCount( 3, $lines );
        $this->assertStringStartsWith( $a->attribute( 'number' ) . ',First,', $lines[1] );
        $this->assertStringEndsWith( ',C-100', $lines[1] );
        $this->assertStringStartsWith( $b->attribute( 'number' ) . ',Second,', $lines[2] );
        $this->assertStringEndsWith( ',', $lines[2] );
    }

    public function testExportFollowsTheViewsSort()
    {
        $user = $this->staffUser( 'sort' );
        $this->openTicket( $user, array( 'subject' => 'Bravo' ) );
        $this->openTicket( $user, array( 'subject' => 'Alpha' ) );
        $view = array( 'filter' => array(), 'columns' => array( 'subject' ), 'sort' => 'subject', 'order' => 'asc' );
        $lines = $this->lines( $this->query( $user )->csv( $view ) );
        $this->assertSame( array( 'Subject', 'Alpha', 'Bravo' ), array_slice( $lines, 0, 3 ) );
    }

    public function testFormulaCellIsDefused()
    {
        $user = $this->staffUser( 'inj' );
        $this->openTicket( $user, array( 'subject' => '=HYPERLINK("x")' ) );
        $view = array( 'filter' => array(), 'columns' => array( 'subject' ) );
        $lines = $this->lines( $this->query( $user )->csv( $view ) );
        $this->assertSame( '"\'=HYPERLINK(""x"")"', $lines[1] );
    }

    public function testExportWithoutReportRightIsDenied()
    {
        $staff = $this->staffUser( 'rep' );
        $this->assertTrue( ( new ticketsystemAccess( $staff ) )->may( 'report' ) );
        // manage without report, and a customer
        $noReport = $this->customer( 'noreport' );
        $id = (int)$noReport->attribute( 'contentobject_id' );
        $role = eZRole::create( 'Ticket Manage Only ' . bin2hex( random_bytes( 3 ) ) );
        $role->store();
        $role->appendPolicy( 'ticketsystem', 'manage', array() );
        $role->assignToUser( $id );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( $id );
        $noReport = eZUser::fetch( $id );
        $this->assertTrue( ( new ticketsystemAccess( $noReport ) )->isStaff() );
        $this->assertFalse( ( new ticketsystemAccess( $noReport ) )->may( 'report' ) );
        $this->assertFalse( ( new ticketsystemAccess( $this->customer( 'cust' ) ) )->may( 'report' ) );
        // list.php refuses the file with the kernel's access denied unless mayExport() allows it
        $this->assertTrue( ticketsystemQuery::mayExport( ( new ticketsystemAccess( $staff ) )->isStaff(), ( new ticketsystemAccess( $staff ) )->may( 'report' ) ) );
        foreach ( array( $noReport, $this->customer( 'cust3' ) ) as $u )
        {
            $a = new ticketsystemAccess( $u );
            $this->assertFalse( ticketsystemQuery::mayExport( $a->isStaff(), $a->may( 'report' ) ) );
        }
        // a non-staff user holding the report right is refused too
        $this->assertFalse( ticketsystemQuery::mayExport( false, true ) );
    }

    public function testExportStaysInTheViewersScope()
    {
        $narrow = $this->customer( 'narrow' );
        $id = (int)$narrow->attribute( 'contentobject_id' );
        $role = eZRole::create( 'Ticket Manage Report ' . bin2hex( random_bytes( 3 ) ) );
        $role->store();
        $role->appendPolicy( 'ticketsystem', 'manage', array() );
        $role->appendPolicy( 'ticketsystem', 'report', array() );
        $role->assignToUser( $id );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( $id );
        $narrow = eZUser::fetch( $id );
        $other = $this->customer( 'foreign' );
        $this->openTicket( $narrow, array( 'subject' => 'Mine' ) );
        $this->openTicket( $other, array( 'subject' => 'Foreign' ) );
        $this->actAs( $this->admin() );

        $view = array( 'filter' => array(), 'columns' => array( 'subject' ) );
        $csv = $this->query( $narrow )->csv( $view );
        $this->assertStringContainsString( 'Mine', $csv );
        $this->assertStringNotContainsString( 'Foreign', $csv );
        $all = $this->query( $this->staffUser( 'wide' ) )->csv( $view );
        $this->assertStringContainsString( 'Foreign', $all );
    }

    public function testIncompleteViewIsNotExported()
    {
        $user = $this->staffUser( 'inc' );
        for ( $i = 0; $i < 5; $i++ )
            $this->openTicket( $this->customer( 'many' . $i ), array( 'body' => 'The quokkaword again' ) );
        $this->setIni( 'SavedQuerySettings', 'MaxCandidates', '2' );
        $this->setIni( 'SavedQuerySettings', 'MaxMatches', '3' );
        $q = $this->query( $user );
        $view = array( 'filter' => array( 'q' => 'quokkaword' ), 'columns' => array( 'subject' ) );
        $this->assertNull( $q->csv( $view ) );
        $this->assertTrue( $q->incomplete() );
    }

    public function testExportNeverCarriesPostText()
    {
        $user = $this->staffUser( 'body' );
        $t = $this->openTicket( $user, array( 'subject' => 'Plain', 'body' => 'zebrapostword' ) );
        $view = array( 'filter' => array(), 'columns' => array( 'number', 'subject', 'status' ) );
        $csv = $this->query( $user )->csv( $view );
        $this->assertStringContainsString( 'Plain', $csv );
        $this->assertStringNotContainsString( 'zebrapostword', $csv );
        // a text search that hits only a post does not put the post into the file either
        $found = $this->query( $user )->csv( array( 'filter' => array( 'q' => 'zebrapostword' ), 'columns' => array( 'subject' ) ) );
        $this->assertStringContainsString( 'Plain', (string)$found );
        $this->assertStringNotContainsString( 'zebrapostword', (string)$found );
    }

    public function testPagesShareOneEvaluationOfTheViewAndMatchTheRun()
    {
        $user = $this->staffUser( 'pages' );
        $subjects = array();
        for ( $i = 1; $i <= 5; $i++ )
        {
            $subjects[] = 'Page ' . $i;
            $this->openTicket( $user, array( 'subject' => 'Page ' . $i, 'body' => 'The pagingword is here' ) );
        }
        $this->openTicket( $user, array( 'subject' => 'Other', 'body' => 'Nothing' ) );
        $view = array( 'filter' => array( 'q' => 'pagingword' ), 'columns' => array( 'subject' ), 'sort' => 'subject', 'order' => 'asc' );
        $q = $this->query( $user, 'ticketsystemPagedCountingQuery' );
        $lines = $this->lines( $q->csv( $view ) );
        $this->assertSame( 1, $q->evaluations, 'three pages, one evaluation of the words' );
        $this->assertSame( array_merge( array( 'Subject' ), $subjects ), $lines );

        // the same tickets in the same order as one run of the view
        $run = $this->query( $user )->run( $view, 0, 100 );
        $this->assertSame( $subjects, array_map( function ( $t ) { return (string)$t->attribute( 'subject' ); }, $run['tickets'] ) );
    }

    public function testExportRespectsMaxRows()
    {
        $user = $this->staffUser( 'max' );
        for ( $i = 0; $i < 4; $i++ )
            $this->openTicket( $user );
        $csv = $this->query( $user, 'ticketsystemTinyLimitQuery' )->csv( array( 'filter' => array(), 'columns' => array( 'number' ) ) );
        $this->assertCount( 3, $this->lines( $csv ) );
    }

    public function testCellsAreOnePerColumnWithLabelsAndDates()
    {
        $row = array( 'number' => 'T-1', 'subject' => 'S', 'account_label' => 'Acme', 'status_label' => 'Open', 'priority_label' => 'High',
                      'category_label' => 'Billing', 'assignee' => 'Ann', 'assignee_id' => 5, 'project_key' => 'P', 'escalation' => 0, 'sla_due' => null,
                      'resolve_due' => 0, 'post_count' => 3, 'created' => 86400, 'modified' => 90000, 'last_post' => 100000, 'source' => 'web',
                      'cf' => array( 'contract' => 'C-1' ) );
        $cols = array( 'number', 'status', 'queue', 'due', 'posts', 'created', 'cf_contract', 'cf_missing' );
        $cells = ticketsystemQuery::csvCells( $row, $cols );
        $this->assertSame( array( 'T-1', 'Open', 'Billing', '', '3', date( 'c', 86400 ), 'C-1', '' ), $cells );
    }
}
