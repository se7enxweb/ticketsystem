<?php
/**
 * Custom fields in a saved view: filters by type, columns read once per page, and the field rights of the reader who
 * opens the view (staff-only fields, user fields and the per-role rules by queue and status).
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

/** A saved view whose field rules cannot be read. */
class ticketsystemUnreadableRulesQuery extends ticketsystemQuery
{
    protected function rules()
    {
        return new class( $this->access ) extends ticketsystemRules
        {
            protected function query( $sql )
            {
                return null;
            }
        };
    }

    protected function fields()
    {
        return new class( $this->access ) extends ticketsystemFields
        {
            protected function rules()
            {
                return new class( $this->access ) extends ticketsystemRules
                {
                    protected function query( $sql )
                    {
                        return null;
                    }
                };
            }
        };
    }
}

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemSavedQueryFieldsTest extends ticketsystemDatabaseTestCase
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
        ticketsystemRules::reset();
        parent::tearDown();
    }

    private function query( eZUser $user ): ticketsystemQuery
    {
        return new ticketsystemQuery( new ticketsystemAccess( eZUser::fetch( (int)$user->attribute( 'contentobject_id' ) ) ) );
    }

    private function ids( array $tickets ): array
    {
        $out = array_map( function ( $t ) { return (int)$t->attribute( 'id' ); }, $tickets );
        sort( $out );
        return $out;
    }

    private function id( ticketsystemTicket $t ): int
    {
        return (int)$t->attribute( 'id' );
    }

    private function ticket( eZUser $as, array $in = array(), array $set = array() ): ticketsystemTicket
    {
        $this->actAs( $as );
        $t = $this->openTicket( $as, $in );
        foreach ( $set as $k => $v )
            $t->setAttribute( $k, $v );
        if ( $set )
            $t->store();
        $this->actAs( $this->admin() );
        return $t;
    }

    private function contract( array $more = array() ): ticketsystemField
    {
        return $this->makeField( $more + array( 'identifier' => 'contract', 'name' => 'Contract', 'field_type' => 'choice', 'categories' => '|billing|',
            'searchable' => 1, 'options' => array( 'choices' => array( array( 'key' => 'gold', 'label' => 'Gold' ), array( 'key' => 'silver', 'label' => 'Silver' ) ) ) ) );
    }

    /** A value row written as it is, for a ticket whose queue the field does not apply to (a ticket moved later). */
    private function rawValue( ticketsystemTicket $t, ticketsystemField $f, string $text, int $int = 0 ): void
    {
        ticketsystemFieldValue::make( array( 'ticket_id' => $this->id( $t ), 'field_id' => (int)$f->attribute( 'id' ), 'value_text' => $text,
            'value_search' => strtolower( $text ), 'value_int' => $int, 'modified' => time(), 'modified_by' => self::ADMIN_ID ) )->store();
    }

    private function hide( string $roleName, string $queue, string $status, string $field ): void
    {
        ticketsystemFieldRule::make( array( 'role_id' => (int)eZRole::fetchByName( $roleName )->attribute( 'id' ), 'queue' => $queue, 'status' => $status,
            'field_key' => $field, 'field_mode' => 'hidden', 'modified' => time(), 'modified_by' => self::ADMIN_ID ) )->store();
        ticketsystemRules::reset();
    }

    private function cell( array $rows, ticketsystemTicket $t, string $identifier )
    {
        foreach ( $rows as $r )
            if ( (int)$r['id'] === $this->id( $t ) )
                return array_key_exists( $identifier, $r['cf'] ) ? $r['cf'][$identifier] : null;
        $this->fail( 'no row for ticket ' . $this->id( $t ) );
    }

    public function testChoiceFilterShowsOnlyMatchingTickets()
    {
        $staff = $this->staffUser( 'cf' );
        $f = $this->contract();
        $gold = $this->ticket( $staff, array( 'category' => 'billing' ) );
        $silver = $this->ticket( $staff, array( 'category' => 'billing' ) );
        $none = $this->ticket( $staff, array( 'category' => 'billing' ) );
        $elsewhere = $this->ticket( $staff, array( 'category' => 'general' ) );
        $this->fieldValue( $gold, $f, 'gold' );
        $this->fieldValue( $silver, $f, 'silver' );
        $this->rawValue( $elsewhere, $f, 'gold' );

        $view = array( 'filter' => array( 'status' => 'all' ), 'fields' => array( 'contract' => 'gold' ) );
        $q = $this->query( $staff );
        $r = $q->run( $view, 0, 25 );
        $this->assertSame( array( $this->id( $gold ) ), $this->ids( $r['tickets'] ) );
        $this->assertSame( 1, $r['total'] );
        $this->assertSame( array(), $r['left_out'] );
        $this->assertNotContains( $this->id( $none ), $this->ids( $r['tickets'] ) );
        // the counts by status and the plain where clause agree with the run
        $this->assertSame( 1, array_sum( $q->statusCounts( $view, time() ) ) );
        $this->assertSame( 1, ticketsystemTicket::countWhere( $q->where( $view, time() ) ) );
    }

    public function testNumberRangeAndCheckboxFilters()
    {
        $staff = $this->staffUser( 'num' );
        $seats = $this->makeField( array( 'identifier' => 'seats', 'field_type' => 'number', 'searchable' => 1 ) );
        $onsite = $this->makeField( array( 'identifier' => 'onsite', 'field_type' => 'checkbox', 'searchable' => 1 ) );
        $five = $this->ticket( $staff );
        $twenty = $this->ticket( $staff );
        $blank = $this->ticket( $staff );
        $this->fieldValue( $five, $seats, '5' );
        $this->fieldValue( $twenty, $seats, '20' );
        $this->fieldValue( $five, $onsite, '1' );
        $this->fieldValue( $twenty, $onsite, '0' );

        $q = $this->query( $staff );
        $r = $q->run( array( 'filter' => array( 'status' => 'all' ), 'fields' => array( 'seats' => array( 'from' => '1', 'to' => '10' ) ) ), 0, 25 );
        $this->assertSame( array( $this->id( $five ) ), $this->ids( $r['tickets'] ) );

        $on = $q->run( array( 'filter' => array( 'status' => 'all' ), 'fields' => array( 'onsite' => '1' ) ), 0, 25 );
        $this->assertSame( array( $this->id( $five ) ), $this->ids( $on['tickets'] ) );
        // 0 also matches a ticket without a value
        $off = $q->run( array( 'filter' => array( 'status' => 'all' ), 'fields' => array( 'onsite' => '0' ) ), 0, 25 );
        $this->assertContains( $this->id( $twenty ), $this->ids( $off['tickets'] ) );
        $this->assertContains( $this->id( $blank ), $this->ids( $off['tickets'] ) );
        $this->assertNotContains( $this->id( $five ), $this->ids( $off['tickets'] ) );
        // tickets of earlier tests have no value either: every ticket but the one holding 1
        $this->assertSame( ticketsystemTicket::countWhere( '1=1' ) - 1, $off['total'] );
        $this->assertSame( $off['total'], array_sum( $q->statusCounts( array( 'filter' => array( 'status' => 'all' ), 'fields' => array( 'onsite' => '0' ) ), time() ) ) );
    }

    public function testFieldColumnShowsValueOrEmpty()
    {
        $staff = $this->staffUser( 'col' );
        $f = $this->contract();
        $gold = $this->ticket( $staff, array( 'category' => 'billing' ) );
        $none = $this->ticket( $staff, array( 'category' => 'billing' ) );
        $elsewhere = $this->ticket( $staff, array( 'category' => 'general' ) );
        $this->fieldValue( $gold, $f, 'gold' );
        $this->rawValue( $elsewhere, $f, 'gold' );

        $q = $this->query( $staff );
        $r = $q->run( array( 'filter' => array( 'status' => 'all' ), 'columns' => array( 'number', 'cf_contract' ) ), 0, 25 );
        $this->assertContains( 'cf_contract', $r['definition']['columns'] );
        $rows = $q->rows( $r['tickets'], $r['definition']['columns'] );
        $this->assertSame( 'Gold', $this->cell( $rows, $gold, 'contract' ) );
        $this->assertSame( '', $this->cell( $rows, $none, 'contract' ) );
        // a value of a queue the field does not apply to is not shown
        $this->assertSame( '', $this->cell( $rows, $elsewhere, 'contract' ) );
        foreach ( $rows as $row )
        {
            $this->assertArrayHasKey( 'project_key', $row );
            $this->assertArrayHasKey( 'modified', $row );
            $this->assertArrayHasKey( 'resolve_due', $row );
        }
        $this->assertSame( '', $q->specFor()['columns']['cf_contract']['sort'] );
    }

    public function testStaffOnlyFieldIsLeftOutForCustomers()
    {
        $customer = $this->customer( 'so' );
        $secret = $this->contract( array( 'identifier' => 'secret', 'name' => 'Secret', 'staff_only' => 1, 'categories' => '' ) );
        $this->makeField( array( 'identifier' => 'owner', 'field_type' => 'user', 'searchable' => 1 ) );
        $silver = $this->ticket( $customer );
        $gold = $this->ticket( $customer );
        $this->fieldValue( $silver, $secret, 'silver' );
        $this->fieldValue( $gold, $secret, 'gold' );

        // a definition made by hand: filter and column on a staff-only and on a user field
        $view = array( 'filter' => array( 'status' => 'all' ), 'fields' => array( 'secret' => 'gold', 'owner' => 'me' ),
                       'columns' => array( 'number', 'cf_secret', 'cf_owner' ) );
        $q = $this->query( $customer );
        $r = $q->run( $view, 0, 25 );
        $text = implode( "\n", $r['left_out'] );
        $this->assertStringContainsString( 'field secret', $text );
        $this->assertStringContainsString( 'field owner', $text );
        $this->assertStringContainsString( 'column cf_secret', $text );
        $this->assertStringContainsString( 'column cf_owner', $text );
        // the filter was left out, so it does not tell which ticket holds gold
        $this->assertSame( array( $this->id( $silver ), $this->id( $gold ) ), $this->ids( $r['tickets'] ) );
        foreach ( array( $r['definition']['columns'], $view['columns'] ) as $columns )
            foreach ( $q->rows( $r['tickets'], $columns ) as $row )
            {
                $this->assertArrayNotHasKey( 'secret', $row['cf'] );
                $this->assertArrayNotHasKey( 'owner', $row['cf'] );
            }
    }

    public function testFieldReadRightOfTheViewerApplies()
    {
        $customer = $this->customer( 'rr' );
        $staff = $this->staffUser( 'rr' );
        $f = $this->contract();
        $open = $this->ticket( $customer, array( 'category' => 'billing' ) );
        $waiting = $this->ticket( $customer, array( 'category' => 'billing' ) );
        $this->fieldValue( $open, $f, 'gold' );
        $this->fieldValue( $waiting, $f, 'gold' );
        $waiting->setAttribute( 'status', 'waiting_customer' );
        $waiting->store();
        $this->hide( ticketsystemInstaller::CUSTOMER_ROLE, 'billing', 'waiting_customer', 'cf_contract' );

        $view = array( 'filter' => array( 'status' => 'all' ), 'fields' => array( 'contract' => 'gold' ), 'columns' => array( 'number', 'cf_contract' ) );
        $q = $this->query( $customer );
        $r = $q->run( $view, 0, 25 );
        $this->assertSame( array(), $r['left_out'] );
        $this->assertSame( array( $this->id( $open ) ), $this->ids( $r['tickets'] ) );
        $this->assertSame( 1, array_sum( $q->statusCounts( $view, time() ) ) );

        $all = $q->run( array( 'filter' => array( 'status' => 'all' ), 'columns' => array( 'number', 'cf_contract' ) ), 0, 25 );
        $rows = $q->rows( $all['tickets'], $all['definition']['columns'] );
        $this->assertSame( 'Gold', $this->cell( $rows, $open, 'contract' ) );
        $this->assertSame( '', $this->cell( $rows, $waiting, 'contract' ) );

        // the same view opened by staff, whom the rule does not hide it from, finds both
        $this->assertSame( array( $this->id( $open ), $this->id( $waiting ) ), $this->ids( $this->query( $staff )->run( $view, 0, 25 )['tickets'] ) );
    }

    public function testFieldIsOfferedWhereverTheReaderSeesIt()
    {
        $customer = $this->customer( 'offer' );
        $staff = $this->staffUser( 'offers' );
        $this->contract();
        $this->makeField( array( 'identifier' => 'secret', 'name' => 'Secret', 'field_type' => 'text', 'categories' => '|billing|', 'staff_only' => 1, 'searchable' => 1 ) );
        $statuses = array_keys( ticketsystemSettings::instance()->statusSet()->statuses );
        $default = ticketsystemSettings::instance()->statusSet()->role( 'Default' );
        $other = null;
        foreach ( $statuses as $s )
            if ( $s !== $default )
                $other = $s;
        $this->assertNotNull( $other );
        $offered = function () use ( $customer ) { return array_keys( $this->query( $customer )->specFor()['fields'] ); };
        $this->assertSame( array( 'contract' ), $offered() );

        // hidden in the default status only: still seen in the other statuses, so offered (and fieldScope() agrees)
        $this->hide( ticketsystemInstaller::CUSTOMER_ROLE, 'billing', $default, 'cf_contract' );
        $this->assertSame( array( 'contract' ), $offered() );

        // seen in one status only
        foreach ( $statuses as $s )
            if ( $s !== $other && $s !== $default )
                $this->hide( ticketsystemInstaller::CUSTOMER_ROLE, 'billing', $s, 'cf_contract' );
        $this->assertSame( array( 'contract' ), $offered() );

        // hidden everywhere: not offered, and a stored view naming it is left out
        $this->hide( ticketsystemInstaller::CUSTOMER_ROLE, 'billing', $other, 'cf_contract' );
        $this->assertSame( array(), $offered() );

        // staff-only fields never reach the customer, the staff member sees both
        $this->assertSame( array( 'contract', 'secret' ), array_keys( $this->query( $staff )->specFor()['fields'] ) );
    }

    public function testCheckboxZeroDoesNotRevealAHiddenValue()
    {
        $customer = $this->customer( 'cb' );
        $onsite = $this->makeField( array( 'identifier' => 'onsite', 'field_type' => 'checkbox', 'searchable' => 1, 'categories' => '|billing|' ) );
        $open = $this->ticket( $customer, array( 'category' => 'billing' ) );
        $hidden = $this->ticket( $customer, array( 'category' => 'billing' ) );
        $this->ticket( $customer, array( 'category' => 'general' ) );
        $this->fieldValue( $hidden, $onsite, '1' );
        $hidden->setAttribute( 'status', 'waiting_customer' );
        $hidden->store();
        $this->hide( ticketsystemInstaller::CUSTOMER_ROLE, 'billing', 'waiting_customer', 'cf_onsite' );

        // neither 0 nor 1 matches where the reader does not see the field, nor in a queue without it
        $q = $this->query( $customer );
        $this->assertSame( array( $this->id( $open ) ), $this->ids( $q->run( array( 'filter' => array( 'status' => 'all' ), 'fields' => array( 'onsite' => '0' ) ), 0, 25 )['tickets'] ) );
        $this->assertSame( array(), $this->ids( $q->run( array( 'filter' => array( 'status' => 'all' ), 'fields' => array( 'onsite' => '1' ) ), 0, 25 )['tickets'] ) );
    }

    public function testCheckboxZeroOverCutCandidatesNeverShowsATicketHolding1()
    {
        $customer = $this->customer( 'cut' );
        $onsite = $this->makeField( array( 'identifier' => 'onsite', 'field_type' => 'checkbox', 'searchable' => 1 ) );
        $older = $this->ticket( $customer, array(), array( 'last_post' => 1000 ) );
        $newer = $this->ticket( $customer, array(), array( 'last_post' => 2000 ) );
        $this->fieldValue( $older, $onsite, '1' );
        $this->setIni( 'SavedQuerySettings', 'MaxCandidates', '1' );

        // only the newest ticket is a candidate; the older one holds 1 and must not count as 0
        $view = array( 'filter' => array( 'status' => 'all' ), 'fields' => array( 'onsite' => '0' ) );
        $q = $this->query( $customer );
        $r = $q->run( $view, 0, 25 );
        $this->assertNotContains( $this->id( $older ), $this->ids( $r['tickets'] ) );
        $this->assertSame( array( $this->id( $newer ) ), $this->ids( $r['tickets'] ) );
        $this->assertSame( 1, $r['total'] );
        $this->assertTrue( $r['incomplete'] );
        $this->assertSame( 1, array_sum( $q->statusCounts( $view, time() ) ) );
    }

    public function testCheckboxZeroOverCutMatchesNeverShowsATicketHolding1()
    {
        $staff = $this->staffUser( 'cutm' );
        $onsite = $this->makeField( array( 'identifier' => 'onsite', 'field_type' => 'checkbox', 'searchable' => 1 ) );
        $one = $this->ticket( $staff );
        $two = $this->ticket( $staff );
        $zero = $this->ticket( $staff );
        $this->fieldValue( $one, $onsite, '1' );
        $this->fieldValue( $two, $onsite, '1' );
        $this->fieldValue( $zero, $onsite, '0' );
        $this->setIni( 'SavedQuerySettings', 'MaxCandidates', '1' );
        $this->setIni( 'SavedQuerySettings', 'MaxMatches', '1' );

        $r = $this->query( $staff )->run( array( 'filter' => array( 'status' => 'all' ), 'fields' => array( 'onsite' => '0' ) ), 0, 100 );
        $found = $this->ids( $r['tickets'] );
        $this->assertNotContains( $this->id( $one ), $found );
        $this->assertNotContains( $this->id( $two ), $found );
        $this->assertContains( $this->id( $zero ), $found );
        $this->assertTrue( $r['incomplete'] );
    }

    public function testUnreadableRulesLeaveTheFieldOut()
    {
        $staff = $this->staffUser( 'unr' );
        $f = $this->contract();
        $gold = $this->ticket( $staff, array( 'category' => 'billing' ) );
        $this->fieldValue( $gold, $f, 'gold' );

        $q = new ticketsystemUnreadableRulesQuery( new ticketsystemAccess( eZUser::fetch( (int)$staff->attribute( 'contentobject_id' ) ) ) );
        $view = array( 'filter' => array( 'status' => 'all' ), 'fields' => array( 'contract' => 'gold' ), 'columns' => array( 'number', 'cf_contract' ) );
        $r = $q->run( $view, 0, 25 );
        $text = implode( "\n", $r['left_out'] );
        $this->assertStringContainsString( 'field contract', $text );
        $this->assertStringContainsString( 'column cf_contract', $text );
        foreach ( $q->rows( array( $gold ), $view['columns'] ) as $row )
            $this->assertArrayNotHasKey( 'contract', $row['cf'] );
        $this->assertSame( array(), $q->fieldValues( array( $gold ), array( 'contract' ) ) );
    }

    public function testWordsMatchSearchableFieldTextTheReaderSees()
    {
        $customer = $this->customer( 'wd' );
        $serial = $this->makeField( array( 'identifier' => 'serial', 'field_type' => 'text', 'searchable' => 1, 'categories' => '|billing|' ) );
        $internal = $this->makeField( array( 'identifier' => 'internal', 'field_type' => 'text', 'searchable' => 1, 'staff_only' => 1 ) );
        $w = 'w' . bin2hex( random_bytes( 5 ) );
        $open = $this->ticket( $customer, array( 'category' => 'billing' ) );
        $waiting = $this->ticket( $customer, array( 'category' => 'billing' ) );
        $staffNote = $this->ticket( $customer, array( 'category' => 'billing' ) );
        $this->fieldValue( $open, $serial, 'SN ' . $w );
        $this->fieldValue( $waiting, $serial, 'SN ' . $w );
        $this->fieldValue( $staffNote, $internal, 'about ' . $w );
        $waiting->setAttribute( 'status', 'waiting_customer' );
        $waiting->store();
        $this->hide( ticketsystemInstaller::CUSTOMER_ROLE, 'billing', 'waiting_customer', 'cf_serial' );

        $view = array( 'filter' => array( 'q' => $w, 'status' => 'all' ) );
        $q = $this->query( $customer );
        $r = $q->run( $view, 0, 25 );
        $this->assertSame( array( $this->id( $open ) ), $this->ids( $r['tickets'] ) );
        $this->assertSame( array(), $r['in_notes'] );
        $this->assertSame( 1, array_sum( $q->statusCounts( $view, time() ) ) );

        $staff = $this->staffUser( 'wd' );
        $this->assertSame( array( $this->id( $open ), $this->id( $waiting ), $this->id( $staffNote ) ),
                           $this->ids( $this->query( $staff )->run( $view, 0, 25 )['tickets'] ) );
    }
}
