<?php
/**
 * ticketsystem/unsubscribe/<token>: a CC address stops the copies of one ticket (doc/watchers.md). No sign-in: the
 * signed token names the CC entry and its address. GET shows the ticket number and a confirm button and changes
 * nothing (a link checker may open it); the page's POST needs the session's form token. A mail program's one-click
 * POST (body or form exactly "List-Unsubscribe=One-Click", RFC 8058) needs only the token and gets an empty 200 answer. No
 * mail is sent; the page never shows the subject, the posts or the address.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/** @var eZModule $Module */
$Module = $Params['Module'];
$http = eZHTTPTool::instance();
$token = isset( $Params['Token'] ) ? (string)$Params['Token'] : '';
$method = isset( $_SERVER['REQUEST_METHOD'] ) ? (string)$_SERVER['REQUEST_METHOD'] : 'GET';
$rawBody = $method === 'POST' ? (string)file_get_contents( 'php://input' ) : '';
$post = array();
$tokenValid = false;
if ( $method === 'POST' )
{
    foreach ( $_POST as $key => $value )
        if ( is_string( $value ) )
            $post[(string)$key] = $value;
    $tokenValid = ticketsystemFormToken::valid( $http->postVariable( ticketsystemFormToken::FIELD, '' ) );
}
$answer = ticketsystemCcUnsubscribe::handle( $method, $token, $post, $rawBody, $tokenValid );

if ( ticketsystemCcUnsubscribe::isOneClick( $method, $_POST, $rawBody ) && in_array( $answer['state'], array( 'done', 'gone' ), true ) )
{
    $Result = array( 'content' => '', 'pagelayout' => false );
    return;
}

$Result = ticketsystemView::render( eZUser::currentUser(), 'unsubscribe', 'unsubscribe', array(
    'state' => $answer['state'], 'number' => $answer['number'], 'token' => $token,
), ticketsystemView::path( ezpI18n::tr( 'extension/ticketsystem', 'Copies of a ticket' ) ) );
