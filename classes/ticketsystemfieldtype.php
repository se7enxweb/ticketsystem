<?php
/**
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/**
 * The rules of the types of custom ticket fields: normalising an input to its stored forms, display, filter values and
 * their SQL conditions, and the checks of a field definition. Pure: no database, no kernel; the caller supplies
 * the quoting function and the lists it needs (staff, queues).
 */
class ticketsystemFieldType
{
    const TYPES = array( 'text', 'textarea', 'number', 'date', 'choice', 'multichoice', 'user', 'checkbox' );
    const IDENTIFIER_PATTERN = '/^[a-z][a-z0-9_]{0,28}$/D';
    const CHOICE_KEY_PATTERN = '/^[a-z0-9_]{1,40}$/D';
    /** The largest value of the signed 32-bit column that holds numbers, dates, user ids and flags. */
    const INT_MAX = 2147483647;
    const TEXT_MAX = 255;
    const SEARCH_MAX = 255;
    const LABEL_MAX = 100;

    /** The row of a field with its options decoded (defaults filled) and its queues as a list. */
    public static function withOptions( array $row )
    {
        $o = isset( $row['options'] ) ? $row['options'] : array();
        if ( is_string( $o ) )
            $o = json_decode( $o, true );
        if ( !is_array( $o ) )
            $o = array();
        $o = array_merge( array( 'choices' => array(), 'min' => null, 'max' => null, 'decimals' => 0, 'max_length' => 0 ), $o );
        if ( !is_array( $o['choices'] ) )
            $o['choices'] = array();
        $o['min'] = ( $o['min'] === '' ) ? null : $o['min'];
        $o['max'] = ( $o['max'] === '' ) ? null : $o['max'];
        $o['decimals'] = max( 0, min( 4, (int)$o['decimals'] ) );
        $o['max_length'] = max( 0, (int)$o['max_length'] );
        $row['options'] = $o;
        $row += array( 'id' => 0, 'identifier' => '', 'name' => '', 'field_type' => '' );
        $row['category_list'] = array_values( array_filter( explode( '|', isset( $row['categories'] ) ? (string)$row['categories'] : '' ), 'strlen' ) );
        return $row;
    }

    /**
     * Validates an input and gives its stored forms. Whether the field is required is the caller's concern.
     *
     * @param array $context staff (user id => name), textarea_max (default 5000), sent (a checkbox was on the form)
     * @return array error ('' when fine), empty, value_text, value_search, value_int
     */
    public static function normalise( array $field, $input, array $context = array() )
    {
        $field = self::withOptions( $field );
        $name = isset( $field['name'] ) ? (string)$field['name'] : '';
        $o = $field['options'];
        $r = array( 'error' => '', 'empty' => false, 'value_text' => '', 'value_search' => '', 'value_int' => 0 );
        $type = isset( $field['field_type'] ) ? $field['field_type'] : '';

        if ( $type === 'multichoice' )
        {
            if ( is_array( $input ) )
            {
                $keys = array();
                foreach ( $input as $k )
                {
                    if ( is_scalar( $k ) && trim( (string)$k ) !== '' )
                        $keys[] = trim( (string)$k );
                }
                if ( !$keys )
                    return self::emptyResult( $r );
                $known = self::choiceKeys( $o );
                foreach ( $keys as $k )
                {
                    if ( !in_array( $k, $known, true ) )
                        return self::fail( $r, sprintf( '%s has no choice "%s".', $name, $k ) );
                }
                $keys = array_values( array_intersect( $known, $keys ) );
                $r['value_text'] = implode( '|', $keys );
                $r['value_search'] = '|' . implode( '|', $keys ) . '|';
                $r['value_int'] = count( $keys );
                if ( strlen( $r['value_search'] ) > self::SEARCH_MAX )
                    return self::fail( $r, sprintf( '%s is too large.', $name ) );
                return $r;
            }
            // A list is required: a string is never read as one key.
            $s = is_scalar( $input ) ? trim( (string)$input ) : '';
            return $s === '' ? self::emptyResult( $r ) : self::fail( $r, sprintf( '%s has no choice "%s".', $name, $s ) );
        }

        $in = is_scalar( $input ) ? (string)$input : '';
        if ( $type === 'text' || $type === 'textarea' )
        {
            $text = ticketsystemText::clean( $in );
            if ( $type === 'text' )
                $text = trim( preg_replace( '/\s+/u', ' ', $text ) );
            if ( $text === '' )
                return self::emptyResult( $r );
            if ( $type === 'text' )
                $cap = self::TEXT_MAX;
            else
                $cap = isset( $context['textarea_max'] ) ? (int)$context['textarea_max'] : 5000;
            $limit = $o['max_length'] > 0 ? min( $o['max_length'], $cap ) : $cap;
            if ( mb_strlen( $text ) > $limit )
                return self::fail( $r, sprintf( '%s can be at most %d characters long.', $name, $limit ) );
            $r['value_text'] = $text;
            $r['value_search'] = mb_strtolower( mb_substr( $text, 0, self::SEARCH_MAX ) );
            return $r;
        }

        // A list where one value is expected is refused by the type's own check, never coerced.
        $s = is_array( $input ) && in_array( $type, array( 'number', 'date', 'choice', 'user' ), true ) ? '[list]' : trim( $in );
        if ( $type === 'checkbox' )
        {
            $on = $s !== '' && $s !== '0' && strtolower( $s ) !== 'off';
            if ( !$on && empty( $context['sent'] ) )
                return self::emptyResult( $r );
            $r['value_text'] = $on ? '1' : '0';
            $r['value_int'] = $on ? 1 : 0;
            return $r;
        }
        if ( $s === '' || ( $type === 'user' && $s === '0' ) )
            return self::emptyResult( $r );

        switch ( $type )
        {
            case 'number':
                $d = $o['decimals'];
                $n = self::parseNumber( $s, $d );
                if ( $n === 'format' )
                    return self::fail( $r, sprintf( '%s must be a number.', $name ) );
                if ( $n === 'places' )
                    return self::fail( $r, sprintf( '%s can have at most %d decimal places.', $name, $d ) );
                if ( $n === 'large' )
                    return self::fail( $r, sprintf( '%s is too large.', $name ) );
                if ( $o['min'] !== null && is_numeric( $o['min'] ) && $n < self::scale( $o['min'], $d ) )
                    return self::fail( $r, sprintf( '%s must be at least %s.', $name, number_format( (float)$o['min'], $d, '.', '' ) ) );
                if ( $o['max'] !== null && is_numeric( $o['max'] ) && $n > self::scale( $o['max'], $d ) )
                    return self::fail( $r, sprintf( '%s can be at most %s.', $name, number_format( (float)$o['max'], $d, '.', '' ) ) );
                $r['value_text'] = self::canonical( $n, $d );
                $r['value_int'] = $n;
                return $r;

            case 'date':
                $day = self::parseDay( $s );
                if ( $day === null )
                    return self::fail( $r, sprintf( '%s must be a date (YYYY-MM-DD).', $name ) );
                $r['value_text'] = sprintf( '%04d-%02d-%02d', intdiv( $day, 10000 ), intdiv( $day, 100 ) % 100, $day % 100 );
                $r['value_int'] = $day;
                return $r;

            case 'choice':
                if ( !in_array( $s, self::choiceKeys( $o ), true ) )
                    return self::fail( $r, sprintf( '%s has no choice "%s".', $name, $s ) );
                $r['value_text'] = $s;
                $r['value_search'] = '|' . $s . '|';
                return $r;

            case 'user':
                $staff = isset( $context['staff'] ) ? $context['staff'] : array();
                if ( !preg_match( '/^[1-9][0-9]{0,9}$/D', $s ) || (int)$s > self::INT_MAX || !isset( $staff[(int)$s] ) )
                    return self::fail( $r, sprintf( '%s must be a member of the support staff.', $name ) );
                $r['value_text'] = (string)(int)$s;
                $r['value_int'] = (int)$s;
                return $r;
        }
        return self::fail( $r, sprintf( '%s has no choice "%s".', $name, $s ) );
    }

    /** The stored text as shown: choice labels, user names, yes/no. */
    public static function display( array $field, $valueText, array $names = array() )
    {
        $field = self::withOptions( $field );
        $v = (string)$valueText;
        if ( $v === '' )
            return '';
        switch ( $field['field_type'] )
        {
            case 'choice':
                return self::label( $field['options'], $v );
            case 'multichoice':
                $out = array();
                foreach ( explode( '|', $v ) as $k )
                    $out[] = self::label( $field['options'], $k );
                return implode( ', ', $out );
            case 'user':
                return isset( $names[(int)$v] ) ? (string)$names[(int)$v] : '#' . (int)$v;
            case 'checkbox':
                return $v === '1' ? 'yes' : 'no';
        }
        return $v;
    }

    /** The cell of a CSV export: a number as number, a checkbox as 1/0, everything else as displayed. */
    public static function csvValue( array $field, $valueText, array $names = array() )
    {
        $field = self::withOptions( $field );
        $v = (string)$valueText;
        if ( $v === '' )
            return '';
        if ( $field['field_type'] === 'checkbox' )
            return $v === '1' ? 1 : 0;
        if ( $field['field_type'] === 'number' && is_numeric( $v ) )
            return $field['options']['decimals'] > 0 ? (float)$v : (int)$v;
        return self::display( $field, $v, $names );
    }

    /**
     * The normalised form of a filter value from the address, or null when it is not valid for the type: words (text),
     * "v", "a..b", "a..", "..b" scaled to integers (number) or YYYYMMDD (date), a choice key, a user id or "me", 1/0.
     */
    public static function parseFilter( array $field, $raw )
    {
        if ( !is_scalar( $raw ) )
            return null;
        $field = self::withOptions( $field );
        $s = trim( (string)$raw );
        switch ( $field['field_type'] )
        {
            case 'text':
            case 'textarea':
                $t = trim( preg_replace( '/\s+/u', ' ', ticketsystemText::clean( $s ) ) );
                return ticketsystemDesk::likePattern( $t ) === '' ? null : mb_substr( $t, 0, self::TEXT_MAX );
            case 'number':
                $d = $field['options']['decimals'];
                return self::parseRange( $s, function ( $p ) use ( $d ) {
                    $n = ticketsystemFieldType::parseNumber( $p, $d );
                    return is_int( $n ) ? $n : null;
                } );
            case 'date':
                return self::parseRange( $s, array( __CLASS__, 'parseDay' ) );
            case 'choice':
            case 'multichoice':
                return in_array( $s, self::choiceKeys( $field['options'] ), true ) ? $s : null;
            case 'user':
                if ( $s === 'me' )
                    return 'me';
                return preg_match( '/^[1-9][0-9]{0,9}$/D', $s ) && (int)$s <= self::INT_MAX ? $s : null;
            case 'checkbox':
                return $s === '1' || $s === '0' ? $s : null;
        }
        return null;
    }

    /**
     * The conditions of a filter on ticketsystem_field_value (single table, plain comparisons and LIKE). The filter has
     * to come from parseFilter(); $quote quotes a string for the database.
     */
    public static function valueCondition( array $field, $filter, $quote, $me = 0 )
    {
        $field = self::withOptions( $field );
        $filter = (string)$filter;
        $c = 'field_id = ' . (int)$field['id'];
        switch ( $field['field_type'] )
        {
            case 'text':
            case 'textarea':
                return $c . ' AND LOWER(value_search) LIKE ' . call_user_func( $quote, ticketsystemDesk::likePattern( $filter ) );
            case 'number':
            case 'date':
                $p = explode( '..', $filter, 2 );
                if ( isset( $p[0] ) && $p[0] !== '' )
                    $c .= ' AND value_int >= ' . (int)$p[0];
                if ( isset( $p[1] ) && $p[1] !== '' )
                    $c .= ' AND value_int <= ' . (int)$p[1];
                return $c;
            case 'choice':
                return $c . ' AND value_text = ' . call_user_func( $quote, $filter );
            case 'multichoice':
                // '_' is allowed in keys and is a LIKE wildcard: escaped, with '!' as the escape character.
                return $c . ' AND value_search LIKE ' . call_user_func( $quote, '%|' . strtr( $filter, array( '!' => '!!', '%' => '!%', '_' => '!_' ) ) . '|%' ) . " ESCAPE '!'";
            case 'user':
                return $c . ' AND value_int = ' . ( $filter === 'me' ? (int)$me : (int)$filter );
            case 'checkbox':
                return $c . ' AND value_int = ' . ( $filter === '1' ? 1 : 0 );
        }
        return $c . ' AND 0=1';
    }

    /**
     * Checks the form of a field definition.
     *
     * @param array $in the posted values (identifier, name, description, field_type, categories, choices, min, max,
     *                  decimals, max_length, required, staff_only, searchable, position)
     * @param string[] $categories the queue ids that exist
     * @param array|null $existing the stored field when it is changed; its identifier is kept
     * @param bool $hasValues whether tickets carry values of the existing field
     * @return array array( errors (key => message), clean ) with the columns of ticketsystem_field the form decides
     */
    public static function checkDefinition( array $in, array $categories, $existing, $hasValues, $maxChoices = 200 )
    {
        $errors = array();
        $get = function ( $k ) use ( $in ) { return isset( $in[$k] ) && is_scalar( $in[$k] ) ? trim( (string)$in[$k] ) : ''; };
        $old = is_array( $existing ) ? self::withOptions( $existing ) : null;

        $identifier = $old ? (string)$old['identifier'] : $get( 'identifier' );
        if ( !$old && !preg_match( self::IDENTIFIER_PATTERN, $identifier ) )
            $errors['identifier'] = 'The identifier must start with a letter and use only a-z, 0-9 and _ (at most 29 characters).';

        $name = ticketsystemText::clean( $get( 'name' ) );
        if ( $name === '' )
            $errors['name'] = 'The name is required.';
        elseif ( mb_strlen( $name ) > 100 )
            $errors['name'] = 'The name can be at most 100 characters long.';
        $description = ticketsystemText::clean( $get( 'description' ) );
        if ( mb_strlen( $description ) > 255 )
            $errors['description'] = 'The help text can be at most 255 characters long.';

        $type = $get( 'field_type' );
        if ( !in_array( $type, self::TYPES, true ) )
            $errors['field_type'] = 'Choose a type.';
        elseif ( $old && $hasValues && $old['field_type'] !== $type )
            $errors['field_type'] = 'The type cannot be changed while tickets have values.';

        $queues = array();
        $wanted = isset( $in['categories'] ) && is_array( $in['categories'] ) ? $in['categories'] : array();
        foreach ( $wanted as $c )
        {
            if ( is_scalar( $c ) && in_array( (string)$c, $categories, true ) )
                $queues[] = (string)$c;
        }

        $options = array();
        if ( $type === 'text' || $type === 'textarea' )
        {
            $len = self::wholeNumber( $get( 'max_length' ), 0, $type === 'text' ? self::TEXT_MAX : 65535 );
            if ( $len === null )
                $errors['max_length'] = 'The maximum length must be a whole number' . ( $type === 'text' ? ' up to 255.' : ' up to 65535.' ) . ' 0 means the default.';
            $options['max_length'] = (int)$len;
        }
        elseif ( $type === 'number' )
        {
            $dec = self::wholeNumber( $get( 'decimals' ), 0, 4 );
            if ( $dec === null )
                $errors['decimals'] = 'The decimal places must be a whole number from 0 to 4.';
            // stored values are scaled by the decimal places (value_int), so a change would shift every filter on them
            elseif ( $old && $hasValues && $old['field_type'] === 'number' && (int)$old['options']['decimals'] !== (int)$dec )
                $errors['decimals'] = 'The decimal places cannot be changed while tickets have values.';
            $d = (int)$dec;
            $min = self::boundary( $get( 'min' ), $d );
            $max = self::boundary( $get( 'max' ), $d );
            if ( $min === false )
                $errors['min'] = 'The minimum must be a number within the range of the field.';
            if ( $max === false )
                $errors['max'] = 'The maximum must be a number within the range of the field.';
            if ( is_numeric( $min ) && is_numeric( $max ) && $min > $max )
                $errors['max'] = 'The maximum must not be below the minimum.';
            $options['min'] = $min === false ? null : $min;
            $options['max'] = $max === false ? null : $max;
            $options['decimals'] = $d;
        }
        elseif ( $type === 'choice' || $type === 'multichoice' )
        {
            list( $cerr, $choices ) = self::parseChoices( $get( 'choices' ) );
            if ( !$cerr && !$choices )
                $cerr[] = 'Add at least one choice.';
            if ( count( $choices ) > $maxChoices )
                $cerr[] = sprintf( 'A field can have at most %d choices.', $maxChoices );
            if ( $old && $hasValues && in_array( $old['field_type'], array( 'choice', 'multichoice' ), true ) )
            {
                $keep = array_column( $choices, 'key' );
                $lost = array_diff( self::choiceKeys( $old['options'] ), $keep );
                if ( $lost )
                    $cerr[] = sprintf( 'Choices cannot be removed while tickets have values: %s.', implode( ', ', $lost ) );
            }
            if ( $cerr )
                $errors['choices'] = implode( ' ', $cerr );
            $options['choices'] = $choices;
        }

        $clean = array(
            'identifier' => $identifier,
            'name' => $name,
            'description' => $description,
            'field_type' => $type,
            'categories' => self::categoriesValue( $queues ),
            'options' => json_encode( (object)$options, JSON_UNESCAPED_UNICODE ),
            'required' => $get( 'required' ) !== '' && $get( 'required' ) !== '0' ? 1 : 0,
            'staff_only' => $get( 'staff_only' ) !== '' && $get( 'staff_only' ) !== '0' ? 1 : 0,
            'searchable' => $get( 'searchable' ) !== '' && $get( 'searchable' ) !== '0' ? 1 : 0,
            'position' => max( -self::INT_MAX, min( self::INT_MAX, (int)$get( 'position' ) ) ),
        );
        return array( $errors, $clean );
    }

    /**
     * One "key=Label" per line; a line without "=" gets a key from its label (lower case, umlauts transliterated, other
     * runs of characters as "_", at most 40 characters).
     *
     * @return array array( errors (string[]), choices (list of array( key, label )) )
     */
    public static function parseChoices( $text )
    {
        $errors = array();
        $choices = array();
        $seen = array();
        foreach ( explode( "\n", ticketsystemText::clean( $text ) ) as $line )
        {
            $line = trim( $line );
            if ( $line === '' )
                continue;
            if ( strpos( $line, '=' ) !== false )
            {
                list( $key, $label ) = array_map( 'trim', explode( '=', $line, 2 ) );
                $explicit = true;
            }
            else
            {
                $key = self::keyFromLabel( $line );
                $label = $line;
                $explicit = false;
            }
            if ( $label === '' )
            {
                $errors[] = sprintf( 'The choice "%s" has no label.', $key );
                continue;
            }
            if ( mb_strlen( $label ) > self::LABEL_MAX )
            {
                $errors[] = sprintf( 'The label "%s" is longer than %d characters.', mb_substr( $label, 0, 20 ), self::LABEL_MAX );
                continue;
            }
            if ( !preg_match( self::CHOICE_KEY_PATTERN, $key ) )
            {
                $errors[] = $explicit ? sprintf( 'The key "%s" can use only a-z, 0-9 and _ (1 to 40 characters).', $key )
                                      : sprintf( 'No key can be made from "%s"; write it as key=Label.', $line );
                continue;
            }
            if ( isset( $seen[$key] ) )
            {
                $errors[] = sprintf( 'The key "%s" is used twice.', $key );
                continue;
            }
            $seen[$key] = true;
            $choices[] = array( 'key' => $key, 'label' => $label );
        }
        return array( $errors, $choices );
    }

    /** The stored queue list: '' (every queue) or '|a|b|', unique, in the given order. */
    public static function categoriesValue( array $ids )
    {
        $out = array();
        foreach ( $ids as $id )
        {
            $id = trim( str_replace( '|', '', (string)$id ) );
            if ( $id !== '' && !in_array( $id, $out, true ) )
                $out[] = $id;
        }
        return $out ? '|' . implode( '|', $out ) . '|' : '';
    }

    /** Whether a field with this stored queue list applies to the queue. */
    public static function appliesTo( $value, $category )
    {
        $value = (string)$value;
        return $value === '' || strpos( $value, '|' . $category . '|' ) !== false;
    }

    /**
     * A number as scaled integer, or the reason it is refused: 'format', 'places', 'large'. Public for the filter.
     *
     * @return int|string
     */
    public static function parseNumber( $text, $decimals )
    {
        if ( !preg_match( '/^(-)?(\d+)(?:[.,](\d+))?$/D', trim( (string)$text ), $m ) )
            return 'format';
        $frac = isset( $m[3] ) ? $m[3] : '';
        if ( strlen( $frac ) > $decimals )
            return 'places';
        $digits = ltrim( $m[2] . str_pad( $frac, $decimals, '0' ), '0' );
        if ( $digits === '' )
            return 0;
        if ( strlen( $digits ) > 10 || (int)$digits > self::INT_MAX )
            return 'large';
        return $m[1] === '-' ? -(int)$digits : (int)$digits;
    }

    /** YYYY-MM-DD or YYYYMMDD as the day number 20261202; null when it is no date. */
    public static function parseDay( $text )
    {
        if ( !preg_match( '/^(\d{4})-?(\d{2})-?(\d{2})$/D', trim( (string)$text ), $m ) || !checkdate( (int)$m[2], (int)$m[3], (int)$m[1] ) )
            return null;
        return (int)( $m[1] . $m[2] . $m[3] );
    }

    private static function parseRange( $s, $parse )
    {
        if ( $s === '' )
            return null;
        if ( !preg_match( '/^(.*?)\.\.(.*)$/Ds', $s, $m ) )
        {
            $v = call_user_func( $parse, $s );
            return $v === null ? null : $v . '..' . $v;
        }
        $a = trim( $m[1] );
        $b = trim( $m[2] );
        if ( $a === '' && $b === '' )
            return null;
        $from = $a === '' ? '' : call_user_func( $parse, $a );
        $to = $b === '' ? '' : call_user_func( $parse, $b );
        if ( $from === null || $to === null )
            return null;
        return $from . '..' . $to;
    }

    private static function emptyResult( array $r )
    {
        $r['empty'] = true;
        return $r;
    }

    private static function fail( array $r, $message )
    {
        $r['error'] = $message;
        return $r;
    }

    private static function choiceKeys( array $options )
    {
        $keys = array();
        foreach ( $options['choices'] as $c )
        {
            if ( is_array( $c ) && isset( $c['key'] ) )
                $keys[] = (string)$c['key'];
        }
        return $keys;
    }

    private static function label( array $options, $key )
    {
        foreach ( $options['choices'] as $c )
        {
            if ( is_array( $c ) && isset( $c['key'] ) && (string)$c['key'] === (string)$key )
                return isset( $c['label'] ) && $c['label'] !== '' ? (string)$c['label'] : (string)$key;
        }
        return (string)$key;
    }

    private static function scale( $value, $decimals )
    {
        return (int)round( (float)$value * pow( 10, $decimals ) );
    }

    private static function canonical( $scaled, $decimals )
    {
        $abs = abs( $scaled );
        $text = str_pad( (string)$abs, $decimals + 1, '0', STR_PAD_LEFT );
        $out = $decimals > 0 ? substr( $text, 0, -$decimals ) . '.' . substr( $text, -$decimals ) : $text;
        return ( $scaled < 0 ? '-' : '' ) . $out;
    }

    /** A whole number within the range from a form value; '' is 0; null when invalid. */
    private static function wholeNumber( $text, $min, $max )
    {
        if ( $text === '' )
            return 0;
        if ( !preg_match( '/^\d{1,9}$/D', $text ) || (int)$text < $min || (int)$text > $max )
            return null;
        return (int)$text;
    }

    /** A min/max bound: null when empty, an int or float rounded to the decimals, false when invalid or too large. */
    private static function boundary( $text, $decimals )
    {
        if ( $text === '' )
            return null;
        if ( !preg_match( '/^-?\d+(?:[.,]\d+)?$/D', $text ) )
            return false;
        $v = round( (float)str_replace( ',', '.', $text ), $decimals );
        if ( abs( $v ) * pow( 10, $decimals ) > self::INT_MAX )
            return false;
        return $v == (int)$v ? (int)$v : $v;
    }

    private static function keyFromLabel( $label )
    {
        $s = strtr( mb_strtolower( $label ), array( 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss' ) );
        if ( class_exists( 'Normalizer' ) )
        {
            $n = Normalizer::normalize( $s, Normalizer::FORM_D );
            if ( is_string( $n ) )
                $s = preg_replace( '/\p{Mn}+/u', '', $n );
        }
        return substr( trim( preg_replace( '/[^a-z0-9]+/', '_', $s ), '_' ), 0, 40 );
    }
}
