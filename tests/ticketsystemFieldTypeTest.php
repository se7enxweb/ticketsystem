<?php
/**
 * DB-less tests of the type rules of custom fields: normalising, display, filters, definition checks.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

use PHPUnit\Framework\TestCase;

class ticketsystemFieldTypeTest extends TestCase
{
    private function field( $type, array $options = array(), array $more = array() )
    {
        return array_merge( array( 'id' => 7, 'identifier' => 'f', 'name' => 'Version count', 'field_type' => $type,
                                   'categories' => '', 'options' => json_encode( $options ) ), $more );
    }

    private function norm( $type, array $options, $input, array $context = array() )
    {
        $f = ticketsystemFieldType::withOptions( $this->field( $type, $options ) );
        return ticketsystemFieldType::normalise( $f, $input, $context );
    }

    private function choices()
    {
        return array( 'choices' => array( array( 'key' => 'a', 'label' => 'Alpha' ), array( 'key' => 'b', 'label' => 'Beta' ) ) );
    }

    public function testTextIsTrimmedAndLimited()
    {
        $r = $this->norm( 'text', array(), "  Hello\nWorld \x01 " );
        $this->assertSame( '', $r['error'] );
        $this->assertSame( 'Hello World', $r['value_text'] );
        $this->assertSame( 'hello world', $r['value_search'] );
        $this->assertSame( 0, $r['value_int'] );
        $r = $this->norm( 'text', array(), str_repeat( 'a', 256 ) );
        $this->assertSame( 'Version count can be at most 255 characters long.', $r['error'] );
        $r = $this->norm( 'text', array( 'max_length' => 5 ), 'abcdef' );
        $this->assertSame( 'Version count can be at most 5 characters long.', $r['error'] );
    }

    public function testTextareaKeepsLinesAndSearchHoldsFirst255LowerCase()
    {
        $text = "Line ONE\nLine two " . str_repeat( 'X', 300 );
        $r = $this->norm( 'textarea', array(), $text );
        $this->assertSame( '', $r['error'] );
        $this->assertSame( trim( $text ), $r['value_text'] );
        $this->assertSame( mb_strtolower( mb_substr( trim( $text ), 0, 255 ) ), $r['value_search'] );
        $this->assertSame( 255, mb_strlen( $r['value_search'] ) );
        $r = $this->norm( 'textarea', array(), str_repeat( 'a', 11 ), array( 'textarea_max' => 10 ) );
        $this->assertSame( 'Version count can be at most 10 characters long.', $r['error'] );
        $r = $this->norm( 'textarea', array(), str_repeat( 'a', 5001 ) );
        $this->assertSame( 'Version count can be at most 5000 characters long.', $r['error'] );
    }

    public function testNumberWithDecimalsAndComma()
    {
        $r = $this->norm( 'number', array( 'decimals' => 2 ), '3,5' );
        $this->assertSame( '', $r['error'] );
        $this->assertSame( '3.50', $r['value_text'] );
        $this->assertSame( 350, $r['value_int'] );
        $this->assertSame( '', $r['value_search'] );
        $r = $this->norm( 'number', array(), '-12' );
        $this->assertSame( '-12', $r['value_text'] );
        $this->assertSame( -12, $r['value_int'] );
        $r = $this->norm( 'number', array( 'decimals' => 2 ), '-0,05' );
        $this->assertSame( '-0.05', $r['value_text'] );
        $this->assertSame( -5, $r['value_int'] );
        $this->assertSame( 'Version count must be a number.', $this->norm( 'number', array(), '1e3' )['error'] );
        $this->assertSame( 'Version count must be a number.', $this->norm( 'number', array(), 'abc' )['error'] );
        $this->assertSame( 'Version count must be a number.', $this->norm( 'number', array(), array( '1' ) )['error'] );
        $this->assertSame( 'Version count can have at most 2 decimal places.', $this->norm( 'number', array( 'decimals' => 2 ), '1.234' )['error'] );
        $this->assertSame( 'Version count can have at most 0 decimal places.', $this->norm( 'number', array(), '1.5' )['error'] );
    }

    public function testNumberOutOfRange()
    {
        $r = $this->norm( 'number', array( 'max' => 100 ), '120' );
        $this->assertSame( 'Version count can be at most 100.', $r['error'] );
        $r = $this->norm( 'number', array( 'min' => 5 ), '3' );
        $this->assertSame( 'Version count must be at least 5.', $r['error'] );
        $r = $this->norm( 'number', array( 'min' => 0, 'max' => 100, 'decimals' => 1 ), '100.0' );
        $this->assertSame( '', $r['error'] );
        $r = $this->norm( 'number', array( 'max' => 2.5, 'decimals' => 1 ), '2.6' );
        $this->assertSame( 'Version count can be at most 2.5.', $r['error'] );
    }

    public function testNumberTooLargeForStorage()
    {
        $r = $this->norm( 'number', array( 'decimals' => 4 ), '300000' );
        $this->assertSame( 'Version count is too large.', $r['error'] );
        $this->assertSame( 'Version count is too large.', $this->norm( 'number', array(), '2147483648' )['error'] );
        $this->assertSame( 'Version count is too large.', $this->norm( 'number', array(), '99999999999999999999' )['error'] );
        $r = $this->norm( 'number', array(), '2147483647' );
        $this->assertSame( '', $r['error'] );
        $this->assertSame( 2147483647, $r['value_int'] );
    }

    public function testInvalidDate()
    {
        $r = $this->norm( 'date', array(), '2026-02-30' );
        $this->assertSame( 'Version count must be a date (YYYY-MM-DD).', $r['error'] );
        $this->assertSame( 'Version count must be a date (YYYY-MM-DD).', $this->norm( 'date', array(), 'yesterday' )['error'] );
        $this->assertSame( 'Version count must be a date (YYYY-MM-DD).', $this->norm( 'date', array(), '2026-2-3' )['error'] );
    }

    public function testDateStoredAsDayNumber()
    {
        $r = $this->norm( 'date', array(), '2026-12-02' );
        $this->assertSame( '', $r['error'] );
        $this->assertSame( '2026-12-02', $r['value_text'] );
        $this->assertSame( 20261202, $r['value_int'] );
        $this->assertSame( '', $r['value_search'] );
        foreach ( array( '20261202', '2026-1202', '202612-02' ) as $in )
        {
            $r = $this->norm( 'date', array(), $in );
            $this->assertSame( '2026-12-02', $r['value_text'], $in );
            $this->assertSame( 20261202, $r['value_int'], $in );
        }
        list( , $clean ) = ticketsystemFieldType::checkDefinition( $this->definition( array( 'position' => '99999999999' ) ), array(), null, false );
        $this->assertSame( 2147483647, $clean['position'] );
    }

    public function testUnknownChoice()
    {
        $r = $this->norm( 'choice', $this->choices(), 'c' );
        $this->assertSame( 'Version count has no choice "c".', $r['error'] );
        $r = $this->norm( 'choice', $this->choices(), 'b' );
        $this->assertSame( '', $r['error'] );
        $this->assertSame( 'b', $r['value_text'] );
        $this->assertSame( '|b|', $r['value_search'] );
        $this->assertSame( 0, $r['value_int'] );
    }

    public function testMultichoiceInChoiceOrderAndSearchKey()
    {
        $r = $this->norm( 'multichoice', $this->choices(), array( 'b', 'a', 'b' ) );
        $this->assertSame( '', $r['error'] );
        $this->assertSame( 'a|b', $r['value_text'] );
        $this->assertSame( '|a|b|', $r['value_search'] );
        $this->assertSame( 2, $r['value_int'] );
        $r = $this->norm( 'multichoice', $this->choices(), array( 'a', 'x' ) );
        $this->assertSame( 'Version count has no choice "x".', $r['error'] );
    }

    public function testMultichoiceAsStringIsRefused()
    {
        $r = $this->norm( 'multichoice', $this->choices(), 'a' );
        $this->assertSame( 'Version count has no choice "a".', $r['error'] );
        $this->assertFalse( $r['empty'] );
    }

    public function testUserMustBeStaff()
    {
        $ctx = array( 'staff' => array( 12 => 'Ann Staff' ) );
        $r = $this->norm( 'user', array(), '12', $ctx );
        $this->assertSame( '', $r['error'] );
        $this->assertSame( '12', $r['value_text'] );
        $this->assertSame( 12, $r['value_int'] );
        $r = $this->norm( 'user', array(), '13', $ctx );
        $this->assertSame( 'Version count must be a member of the support staff.', $r['error'] );
        $r = $this->norm( 'user', array(), 'abc', $ctx );
        $this->assertSame( 'Version count must be a member of the support staff.', $r['error'] );
        $this->assertSame( 'Version count must be a member of the support staff.', $this->norm( 'user', array(), '12' )['error'] );
    }

    public function testCheckboxSentUnchecked()
    {
        $r = $this->norm( 'checkbox', array(), '', array( 'sent' => true ) );
        $this->assertSame( '', $r['error'] );
        $this->assertFalse( $r['empty'] );
        $this->assertSame( '0', $r['value_text'] );
        $this->assertSame( 0, $r['value_int'] );
        $r = $this->norm( 'checkbox', array(), '1', array( 'sent' => true ) );
        $this->assertSame( '1', $r['value_text'] );
        $this->assertSame( 1, $r['value_int'] );
        $r = $this->norm( 'checkbox', array(), '1' );
        $this->assertSame( 1, $r['value_int'] );
        $this->assertTrue( $this->norm( 'checkbox', array(), '' )['empty'] );
    }

    public function testEmptyInputIsEmpty()
    {
        $ctx = array( 'staff' => array( 12 => 'Ann' ) );
        foreach ( array( 'text' => '  ', 'textarea' => "\n", 'number' => '', 'date' => '', 'choice' => '', 'multichoice' => array(),
                         'user' => '', 'checkbox' => '' ) as $type => $input )
        {
            $r = $this->norm( $type, $this->choices(), $input, $ctx );
            $this->assertSame( '', $r['error'], $type );
            $this->assertTrue( $r['empty'], $type );
            $this->assertSame( '', $r['value_text'], $type );
            $this->assertSame( 0, $r['value_int'], $type );
        }
        $this->assertTrue( $this->norm( 'multichoice', $this->choices(), '' )['empty'] );
        $this->assertTrue( $this->norm( 'text', array(), null )['empty'] );
    }

    public function testDisplayAndCsvValue()
    {
        $c = ticketsystemFieldType::withOptions( $this->field( 'choice', $this->choices() ) );
        $m = ticketsystemFieldType::withOptions( $this->field( 'multichoice', $this->choices() ) );
        $this->assertSame( 'Alpha', ticketsystemFieldType::display( $c, 'a' ) );
        $this->assertSame( 'gone', ticketsystemFieldType::display( $c, 'gone' ) );
        $this->assertSame( 'Alpha, Beta', ticketsystemFieldType::display( $m, 'a|b' ) );
        $u = ticketsystemFieldType::withOptions( $this->field( 'user' ) );
        $this->assertSame( 'Ann', ticketsystemFieldType::display( $u, '12', array( 12 => 'Ann' ) ) );
        $this->assertSame( '#13', ticketsystemFieldType::display( $u, '13', array( 12 => 'Ann' ) ) );
        $k = ticketsystemFieldType::withOptions( $this->field( 'checkbox' ) );
        $this->assertSame( 'yes', ticketsystemFieldType::display( $k, '1' ) );
        $this->assertSame( 'no', ticketsystemFieldType::display( $k, '0' ) );
        $this->assertSame( 1, ticketsystemFieldType::csvValue( $k, '1' ) );
        $this->assertSame( 0, ticketsystemFieldType::csvValue( $k, '0' ) );
        $n = ticketsystemFieldType::withOptions( $this->field( 'number', array( 'decimals' => 2 ) ) );
        $this->assertSame( 12.5, ticketsystemFieldType::csvValue( $n, '12.50' ) );
        $n0 = ticketsystemFieldType::withOptions( $this->field( 'number' ) );
        $this->assertSame( -12, ticketsystemFieldType::csvValue( $n0, '-12' ) );
        $this->assertSame( 'Alpha', ticketsystemFieldType::csvValue( $c, 'a' ) );
        $this->assertSame( '', ticketsystemFieldType::csvValue( $n, '' ) );
        $d = ticketsystemFieldType::withOptions( $this->field( 'date' ) );
        $this->assertSame( '2026-12-02', ticketsystemFieldType::display( $d, '2026-12-02' ) );
    }

    public function testParseFilterGrammar()
    {
        $p = function ( $type, array $o, $raw ) { return ticketsystemFieldType::parseFilter( ticketsystemFieldType::withOptions( $this->field( $type, $o ) ), $raw ); };
        $this->assertSame( 'two words', $p( 'text', array(), ' two   words ' ) );
        $this->assertNull( $p( 'text', array(), '  ' ) );
        $this->assertNull( $p( 'text', array(), '%_' ) );
        $this->assertSame( '350..350', $p( 'number', array( 'decimals' => 2 ), '3,5' ) );
        $this->assertSame( '500..', $p( 'number', array(), '500..' ) );
        $this->assertSame( '..900', $p( 'number', array(), '..900' ) );
        $this->assertSame( '150..250', $p( 'number', array( 'decimals' => 2 ), '1.5..2,5' ) );
        $this->assertNull( $p( 'number', array(), '..' ) );
        $this->assertNull( $p( 'number', array(), 'abc' ) );
        $this->assertNull( $p( 'number', array(), '1..x' ) );
        $this->assertNull( $p( 'number', array(), '99999999999' ) );
        $this->assertSame( '20261201..20261231', $p( 'date', array(), '2026-12-01..2026-12-31' ) );
        $this->assertSame( '20261201..20261201', $p( 'date', array(), '2026-12-01' ) );
        $this->assertSame( '20261201..', $p( 'date', array(), '2026-12-01..' ) );
        $this->assertSame( '..20261231', $p( 'date', array(), '..2026-12-31' ) );
        $this->assertNull( $p( 'date', array(), 'yesterday' ) );
        $this->assertNull( $p( 'date', array(), '2026-02-30' ) );
        $this->assertSame( 'a', $p( 'choice', $this->choices(), 'a' ) );
        $this->assertNull( $p( 'choice', $this->choices(), 'zz' ) );
        $this->assertNull( $p( 'choice', $this->choices(), "a'b" ) );
        $this->assertSame( 'b', $p( 'multichoice', $this->choices(), 'b' ) );
        $this->assertSame( '12', $p( 'user', array(), '12' ) );
        $this->assertSame( 'me', $p( 'user', array(), 'me' ) );
        $this->assertNull( $p( 'user', array(), '0' ) );
        $this->assertNull( $p( 'user', array(), 'x' ) );
        $this->assertSame( '1', $p( 'checkbox', array(), '1' ) );
        $this->assertSame( '0', $p( 'checkbox', array(), '0' ) );
        $this->assertNull( $p( 'checkbox', array(), 'yes' ) );
        $this->assertNull( $p( 'checkbox', array(), array( '1' ) ) );
    }

    public function testValueConditionPerType()
    {
        $q = function ( $v ) { return "'" . addslashes( $v ) . "'"; };
        $c = function ( $type, array $o, $filter, $me = 0 ) use ( $q ) {
            return ticketsystemFieldType::valueCondition( ticketsystemFieldType::withOptions( $this->field( $type, $o ) ), $filter, $q, $me );
        };
        $this->assertSame( "field_id = 7 AND LOWER(value_search) LIKE '%a%b%'", $c( 'text', array(), 'A b' ) );
        $this->assertSame( "field_id = 7 AND LOWER(value_search) LIKE '%a%b%'", $c( 'textarea', array(), 'A b' ) );
        $this->assertSame( 'field_id = 7 AND value_int >= 500', $c( 'number', array(), '500..' ) );
        $this->assertSame( 'field_id = 7 AND value_int <= 900', $c( 'number', array(), '..900' ) );
        $this->assertSame( 'field_id = 7 AND value_int >= 20261201 AND value_int <= 20261231', $c( 'date', array(), '20261201..20261231' ) );
        $this->assertSame( "field_id = 7 AND value_text = 'a_b'", $c( 'choice', array(), 'a_b' ) );
        $this->assertSame( "field_id = 7 AND value_text = 'axb'", $c( 'choice', array(), 'axb' ) );
        $this->assertSame( "field_id = 7 AND value_search LIKE '%|a!_b|%' ESCAPE '!'", $c( 'multichoice', array(), 'a_b' ) );
        $this->assertSame( "field_id = 7 AND value_search LIKE '%|axb|%' ESCAPE '!'", $c( 'multichoice', array(), 'axb' ) );
        $this->assertSame( 'field_id = 7 AND value_int = 12', $c( 'user', array(), '12' ) );
        $this->assertSame( 'field_id = 7 AND value_int = 33', $c( 'user', array(), 'me', 33 ) );
        $this->assertSame( 'field_id = 7 AND value_int = 1', $c( 'checkbox', array(), '1' ) );
        $this->assertSame( 'field_id = 7 AND value_int = 0', $c( 'checkbox', array(), '0' ) );
    }

    public function testDeskSpecTakesFieldFilters()
    {
        $due = ticketsystemFieldType::withOptions( $this->field( 'date', array(), array( 'identifier' => 'due', 'name' => 'Due' ) ) );
        $spec = ticketsystemDesk::listSpec( array( 'open' => 'Open' ), array( 'low' => 'Low' ), array( 'billing' => 'Billing' ),
                                            array( 'cf_due' => array( 'label' => 'Due', 'type' => 'field', 'field' => $due ) ) );
        $this->assertSame( 'field', $spec['filters']['cf_due']['type'] );
        $p = ticketsystemDesk::filter( array( 'cf_due' => '2026-12-01..2026-12-31' ), $spec );
        $this->assertSame( array( 'cf_due' => '2026-12-01..2026-12-31' ), $p['filter'] );
        $this->assertSame( array(), ticketsystemDesk::filter( array( 'cf_due' => 'yesterday' ), $spec )['filter'] );
        $this->assertSame( array(), ticketsystemDesk::filter( array( 'cf_other' => '2026-12-01' ), $spec )['filter'] );
        $this->assertSame( '/tickets/(cf_due)/2026-12-01..2026-12-31', ticketsystemDesk::url( '/tickets', $p['filter'] ) );
        $again = ticketsystemDesk::filter( array( 'cf_due' => rawurlencode( '2026-12-01..' ) ), $spec );
        $this->assertSame( array( 'cf_due' => '2026-12-01..' ), $again['filter'] );
    }

    private function definition( array $over = array() )
    {
        return array_merge( array( 'identifier' => 'due_date', 'name' => 'Due', 'description' => '', 'field_type' => 'text',
                                   'categories' => array(), 'choices' => '', 'required' => '', 'staff_only' => '1', 'searchable' => '1',
                                   'position' => '3' ), $over );
    }

    public function testIdentifierRules()
    {
        list( $e, $clean ) = ticketsystemFieldType::checkDefinition( $this->definition(), array( 'general' ), null, false );
        $this->assertSame( array(), $e );
        $this->assertSame( 'due_date', $clean['identifier'] );
        $this->assertSame( 1, $clean['staff_only'] );
        $this->assertSame( 0, $clean['required'] );
        $this->assertSame( 3, $clean['position'] );
        foreach ( array( '1st-version', 'Upper', '', str_repeat( 'a', 30 ), 'a b' ) as $bad )
        {
            list( $e ) = ticketsystemFieldType::checkDefinition( $this->definition( array( 'identifier' => $bad ) ), array(), null, false );
            $this->assertArrayHasKey( 'identifier', $e, $bad );
        }
        list( $e ) = ticketsystemFieldType::checkDefinition( $this->definition( array( 'identifier' => str_repeat( 'a', 29 ) ) ), array(), null, false );
        $this->assertArrayNotHasKey( 'identifier', $e );
        list( $e ) = ticketsystemFieldType::checkDefinition( $this->definition( array( 'name' => ' ', 'field_type' => 'bogus' ) ), array(), null, false );
        $this->assertArrayHasKey( 'name', $e );
        $this->assertArrayHasKey( 'field_type', $e );
    }

    public function testTypeChangeRefusedWithValues()
    {
        $existing = $this->field( 'text', array(), array( 'identifier' => 'due_date' ) );
        list( $e ) = ticketsystemFieldType::checkDefinition( $this->definition( array( 'field_type' => 'number' ) ), array(), $existing, true );
        $this->assertArrayHasKey( 'field_type', $e );
        list( $e ) = ticketsystemFieldType::checkDefinition( $this->definition( array( 'field_type' => 'number' ) ), array(), $existing, false );
        $this->assertArrayNotHasKey( 'field_type', $e );
    }

    public function testDecimalsChangeRefusedWithValues()
    {
        $existing = $this->field( 'number', array( 'decimals' => 2 ), array( 'identifier' => 'due_date' ) );
        $in = $this->definition( array( 'field_type' => 'number', 'decimals' => '1' ) );
        list( $e ) = ticketsystemFieldType::checkDefinition( $in, array(), $existing, true );
        $this->assertArrayHasKey( 'decimals', $e );
        list( $e ) = ticketsystemFieldType::checkDefinition( $in, array(), $existing, false );
        $this->assertArrayNotHasKey( 'decimals', $e );
        $in['decimals'] = '2';
        list( $e ) = ticketsystemFieldType::checkDefinition( $in, array(), $existing, true );
        $this->assertSame( array(), $e );
    }

    public function testChoiceKeyRemovalRefusedWithValues()
    {
        $existing = $this->field( 'choice', $this->choices(), array( 'identifier' => 'due_date' ) );
        $in = $this->definition( array( 'field_type' => 'choice', 'choices' => "a=Alpha renamed" ) );
        list( $e ) = ticketsystemFieldType::checkDefinition( $in, array(), $existing, true );
        $this->assertArrayHasKey( 'choices', $e );
        list( $e, $clean ) = ticketsystemFieldType::checkDefinition( $in, array(), $existing, false );
        $this->assertSame( array(), $e );
        $in['choices'] = "a=Alpha renamed\nb=Beta\nc=Gamma";
        list( $e, $clean ) = ticketsystemFieldType::checkDefinition( $in, array(), $existing, true );
        $this->assertSame( array(), $e );
        $o = json_decode( $clean['options'], true );
        $this->assertSame( array( array( 'key' => 'a', 'label' => 'Alpha renamed' ), array( 'key' => 'b', 'label' => 'Beta' ), array( 'key' => 'c', 'label' => 'Gamma' ) ), $o['choices'] );
    }

    public function testIdentifierNeverChanges()
    {
        $existing = $this->field( 'text', array(), array( 'identifier' => 'old_one' ) );
        list( $e, $clean ) = ticketsystemFieldType::checkDefinition( $this->definition( array( 'identifier' => 'new_one' ) ), array(), $existing, false );
        $this->assertSame( array(), $e );
        $this->assertSame( 'old_one', $clean['identifier'] );
    }

    public function testUnknownQueueIsDropped()
    {
        list( $e, $clean ) = ticketsystemFieldType::checkDefinition( $this->definition( array( 'categories' => array( 'billing', 'gone', 'general', 'billing' ) ) ), array( 'general', 'billing' ), null, false );
        $this->assertSame( array(), $e );
        $this->assertSame( '|billing|general|', $clean['categories'] );
        list( , $clean ) = ticketsystemFieldType::checkDefinition( $this->definition( array( 'categories' => array( 'gone' ) ) ), array( 'general' ), null, false );
        $this->assertSame( '', $clean['categories'] );
    }

    public function testDefinitionOptionRules()
    {
        $num = function ( array $o ) { return ticketsystemFieldType::checkDefinition( $this->definition( array_merge( array( 'field_type' => 'number' ), $o ) ), array(), null, false ); };
        list( $e, $clean ) = $num( array( 'min' => '1,5', 'max' => '10', 'decimals' => '2' ) );
        $this->assertSame( array(), $e );
        $this->assertSame( array( 'min' => 1.5, 'max' => 10, 'decimals' => 2 ), json_decode( $clean['options'], true ) );
        list( $e ) = $num( array( 'min' => '10', 'max' => '1' ) );
        $this->assertArrayHasKey( 'max', $e );
        list( $e ) = $num( array( 'decimals' => '5' ) );
        $this->assertArrayHasKey( 'decimals', $e );
        list( $e ) = $num( array( 'min' => 'x' ) );
        $this->assertArrayHasKey( 'min', $e );
        list( $e, $clean ) = $num( array() );
        $this->assertSame( array(), $e );
        $this->assertSame( array( 'min' => null, 'max' => null, 'decimals' => 0 ), json_decode( $clean['options'], true ) );
        list( $e ) = ticketsystemFieldType::checkDefinition( $this->definition( array( 'max_length' => '300' ) ), array(), null, false );
        $this->assertArrayHasKey( 'max_length', $e );
        list( $e ) = ticketsystemFieldType::checkDefinition( $this->definition( array( 'field_type' => 'choice', 'choices' => '' ) ), array(), null, false );
        $this->assertArrayHasKey( 'choices', $e );
        list( $e ) = ticketsystemFieldType::checkDefinition( $this->definition( array( 'field_type' => 'choice', 'choices' => "a=A\nb=B\nc=C" ) ), array(), null, false, 2 );
        $this->assertArrayHasKey( 'choices', $e );
    }

    public function testParseChoices()
    {
        list( $e, $c ) = ticketsystemFieldType::parseChoices( "high=High priority\n\nSehr Schön Größe\r\nlow = Low " );
        $this->assertSame( array(), $e );
        $this->assertSame( array( array( 'key' => 'high', 'label' => 'High priority' ), array( 'key' => 'sehr_schoen_groesse', 'label' => 'Sehr Schön Größe' ),
                                  array( 'key' => 'low', 'label' => 'Low' ) ), $c );
        list( $e ) = ticketsystemFieldType::parseChoices( "a=One\na=Two" );
        $this->assertCount( 1, $e );
        list( $e ) = ticketsystemFieldType::parseChoices( "Bad Key=One" );
        $this->assertCount( 1, $e );
        list( $e ) = ticketsystemFieldType::parseChoices( "a=" );
        $this->assertCount( 1, $e );
        list( $e ) = ticketsystemFieldType::parseChoices( "!!!" );
        $this->assertCount( 1, $e );
        list( $e, $c ) = ticketsystemFieldType::parseChoices( str_repeat( 'x', 60 ) );
        $this->assertSame( str_repeat( 'x', 40 ), $c[0]['key'] );
    }

    public function testCategoriesValueAndAppliesTo()
    {
        $this->assertSame( '', ticketsystemFieldType::categoriesValue( array() ) );
        $this->assertSame( '|b|a|', ticketsystemFieldType::categoriesValue( array( 'b', 'a', 'b', '' ) ) );
        $this->assertTrue( ticketsystemFieldType::appliesTo( '', 'general' ) );
        $this->assertTrue( ticketsystemFieldType::appliesTo( '|b|a|', 'a' ) );
        $this->assertFalse( ticketsystemFieldType::appliesTo( '|b|a|', 'c' ) );
        $this->assertFalse( ticketsystemFieldType::appliesTo( '|ab|', 'a' ) );
    }

    public function testWithOptionsDefaults()
    {
        $f = ticketsystemFieldType::withOptions( array( 'field_type' => 'text', 'categories' => '|a|b|', 'options' => '' ) );
        $this->assertSame( array( 'choices' => array(), 'min' => null, 'max' => null, 'decimals' => 0, 'max_length' => 0 ), $f['options'] );
        $this->assertSame( array( 'a', 'b' ), $f['category_list'] );
        $f = ticketsystemFieldType::withOptions( array( 'field_type' => 'text', 'categories' => '', 'options' => 'not json' ) );
        $this->assertSame( array(), $f['category_list'] );
        $this->assertSame( 0, $f['options']['decimals'] );
    }
}
