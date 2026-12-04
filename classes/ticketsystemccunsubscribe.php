<?php
/**
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/**
 * The signed token of an unsubscribe link for a CC address: "<id>.<signature>", the signature an HMAC of the CC row's
 * id and the lower-cased address. A link works only for the row and address it was made for.
 */
class ticketsystemCcUnsubscribe
{
    public static function token( $ccId, $email, $secret )
    {
        return (int)$ccId . '.' . self::signature( $ccId, $email, $secret );
    }

    /** @return array|null array( 'id' => int, 'signature' => string ), null unless the token has the exact shape */
    public static function parse( $token )
    {
        if ( !is_string( $token ) || !preg_match( '/^([1-9]\d{0,9})\.([a-f0-9]{32})\z/', $token, $m ) )
            return null;
        return array( 'id' => (int)$m[1], 'signature' => $m[2] );
    }

    public static function verify( $token, $ccId, $email, $secret )
    {
        $parsed = self::parse( $token );
        // An empty secret would let anyone sign a link.
        if ( (string)$secret === '' || $parsed === null || $parsed['id'] !== (int)$ccId )
            return false;
        return hash_equals( self::signature( $ccId, $email, $secret ), $parsed['signature'] );
    }

    /** The unsubscribe link of a CC row: <site url>/ticketsystem/unsubscribe/<token> (the site url without a trailing slash). */
    public static function url( ticketsystemCC $row, $secret, $siteUrl )
    {
        return rtrim( (string)$siteUrl, '/' ) . '/ticketsystem/unsubscribe/' . self::token( (int)$row->attribute( 'id' ), (string)$row->attribute( 'email' ), $secret );
    }

    /**
     * Answers a request to the unsubscribe page. A one-click request (a POST whose body is exactly
     * "List-Unsubscribe=One-Click") needs only the signed token; the page's own POST needs its form token; a GET
     * changes nothing.
     *
     * @return array state (confirm, done, gone, invalid, expired_form) and number (the ticket's, or '')
     */
    public static function handle( $method, $token, array $post, $rawBody, $tokenValid )
    {
        $found = self::find( $token );
        if ( $found['state'] !== 'ok' )
            return array( 'state' => $found['state'], 'number' => '' );
        $number = (string)$found['ticket']->attribute( 'number' );
        if ( $method === 'POST' )
        {
            $oneClick = self::isOneClick( $method, $post, $rawBody );
            if ( !$oneClick && !isset( $post['TicketUnsubscribe'] ) )
                return array( 'state' => 'confirm', 'number' => $number );
            if ( !$oneClick && !$tokenValid )
                return array( 'state' => 'expired_form', 'number' => $number );
            return self::unsubscribe( $token );
        }
        return array( 'state' => 'confirm', 'number' => $number );
    }

    /** Whether a request is the RFC 8058 one-click POST: the body is exactly that, or the form has exactly that one field. */
    public static function isOneClick( $method, array $post, $rawBody )
    {
        return $method === 'POST' && ( trim( (string)$rawBody ) === 'List-Unsubscribe=One-Click' || $post === array( 'List-Unsubscribe' => 'One-Click' ) );
    }

    /**
     * Removes the CC row of a token and keeps the hash of its address, so the address is not added to the ticket again.
     * Sends no mail.
     *
     * @return array state (done, gone, invalid) and number
     */
    public static function unsubscribe( $token )
    {
        $found = self::find( $token );
        if ( $found['state'] !== 'ok' )
            return array( 'state' => $found['state'], 'number' => '' );
        $row = $found['row'];
        $ticket = $found['ticket'];
        $hash = hash( 'sha256', strtolower( trim( (string)$row->attribute( 'email' ) ) ) );
        $tid = (int)$ticket->attribute( 'id' );
        $ccId = (int)$row->attribute( 'id' );
        $db = eZDB::instance();
        $db->begin();
        try
        {
            if ( !ticketsystemCcRefusal::fetchBy( array( 'ticket_id' => $tid, 'email_hash' => $hash ), null, 0, 1 ) )
                ticketsystemCcRefusal::make( array( 'ticket_id' => $tid, 'email_hash' => $hash, 'created' => time() ) )->store();
            $row->remove();
            ticketsystemService::event( $ticket, 0, 'uncc', (string)$ccId, 'self' );
            $db->commit();
        }
        catch ( \Throwable $e )
        {
            // a concurrent request did the same: the address is unsubscribed either way
            $db->rollback();
            return array( 'state' => ticketsystemCC::fetchByID( $ccId ) ? 'invalid' : 'done', 'number' => (string)$ticket->attribute( 'number' ) );
        }
        return array( 'state' => 'done', 'number' => (string)$ticket->attribute( 'number' ) );
    }

    /** @return array state (ok, gone, invalid), row, ticket: the live CC row a verified token names */
    protected static function find( $token )
    {
        $parsed = self::parse( $token );
        if ( $parsed === null )
            return array( 'state' => 'invalid' );
        $row = ticketsystemCC::fetchByID( $parsed['id'] );
        // A missing row cannot be verified and a wrong signature must look the same, so a guessed id says nothing
        // about which rows exist.
        if ( !$row )
            return array( 'state' => 'gone' );
        $secret = ( new ticketsystemMailer() )->secret();
        if ( !self::verify( $token, $parsed['id'], (string)$row->attribute( 'email' ), $secret ) )
            return array( 'state' => 'gone' );
        $ticket = ticketsystemTicket::fetch( (int)$row->attribute( 'ticket_id' ) );
        return $ticket ? array( 'state' => 'ok', 'row' => $row, 'ticket' => $ticket ) : array( 'state' => 'gone' );
    }

    private static function signature( $ccId, $email, $secret )
    {
        return substr( hash_hmac( 'sha256', 'ccunsub|' . (int)$ccId . '|' . strtolower( trim( (string)$email ) ), (string)$secret ), 0, 32 );
    }
}
