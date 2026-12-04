<?php
/**
 * ticketsystem/notifications: the mail preferences of the signed-in user (doc/notifications.md).
 *
 * Policy ticketsystem/read; everybody who may read tickets sets their own mails. POST with the form token, then
 * post/redirect/get: TicketNotifySave (TicketNotifyScope, TicketNotifyDelivery, and for staff TicketNotifyAssignment,
 * TicketNotifySla) or TicketNotifyReset.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/** @var eZModule $Module */
$Module = $Params['Module'];
if ( ( $denied = ticketsystemView::guard( $Module, 'read', '/ticketsystem/notifications' ) ) !== null )
    return $denied;
$notify = new ticketsystemNotify();
if ( !$notify->enabled() )
    return $Module->handleError( eZError::KERNEL_NOT_FOUND, 'kernel' );
$user = eZUser::currentUser();

if ( isset( $_SERVER['REQUEST_METHOD'] ) && $_SERVER['REQUEST_METHOD'] === 'POST' )
{
    $http = eZHTTPTool::instance();
    $r = $notify->handle( $user, $_POST, ticketsystemFormToken::valid( $http->postVariable( ticketsystemFormToken::FIELD, '' ) ) );
    if ( $r['ok'] !== null )
        ticketsystemView::flash( $r['ok'] ? array( $r['message'] ) : array(), $r['ok'] ? array() : $r['errors'] );
    return $Module->redirectTo( '/ticketsystem/notifications' );
}
$Result = ticketsystemView::render( $user, 'notifications', 'notifications', $notify->pageVars( $user ),
                                    ticketsystemView::path( ezpI18n::tr( 'extension/ticketsystem', 'Notification settings' ) ) );
