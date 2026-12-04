<?php
/**
 * ticketsystem/new: opens a ticket. POST TicketCreate with the form token, TicketSubject, TicketBody, TicketCategory,
 * TicketPriority, files TicketFiles[] ([AttachmentSettings]) and, with Katalyst, TicketSubscription (one of the
 * account's own sites; anything else is ignored).
 * Custom fields of the chosen queue: TicketField[<identifier>] with TicketFieldSent[<identifier>] for every field shown;
 * the button TicketFieldsRefresh redraws the form for another queue and opens nothing.
 * Post/redirect/get to the new ticket.
 *
 * 1.2, staff (ticketsystem/manage): a ticket for a customer (doc/staff-opened-tickets.md). The view parameters
 * (user)/<id> or (customer)/<Katalyst customer id> preselect the customer (the Katalyst customer page links here);
 * the form sends TicketForUser (a user id or login) or TicketForCustomer, and TicketNotify (1: the opening post is
 * mailed to the customer).
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/** @var eZModule $Module */
$Module = $Params['Module'];
if ( ( $denied = ticketsystemView::guard( $Module, 'create', '/ticketsystem/new' ) ) !== null )
    return $denied;
$http = eZHTTPTool::instance();
$user = eZUser::currentUser();
$access = new ticketsystemAccess( $user );
$settings = ticketsystemSettings::instance();

$values = array( 'subject' => '', 'body' => '', 'category' => $settings->defaultCategory(), 'priority' => $settings->defaultPriority(),
                 'subscription_id' => 0 );
$errors = array();
$fieldErrors = array();
$isStaff = $access->isStaff();
// staff: the customer the ticket is for (view parameters preselect; the form posts them back)
$for = array( 'user' => isset( $Params['UserParameters']['user'] ) ? (string)$Params['UserParameters']['user'] : '',
              'customer' => isset( $Params['UserParameters']['customer'] ) && ctype_digit( (string)$Params['UserParameters']['customer'] ) ? (int)$Params['UserParameters']['customer'] : 0,
              'notify' => true, 'label' => '' );
$posting = $http->hasPostVariable( 'TicketCreate' ) || $http->hasPostVariable( 'TicketFieldsRefresh' );
if ( $isStaff && $posting )
{
    $for['user'] = trim( (string)$http->postVariable( 'TicketForUser', '' ) );
    $for['customer'] = (int)$http->postVariable( 'TicketForCustomer', 0 );
    $for['notify'] = (bool)$http->postVariable( 'TicketNotify', 0 );
}
$forCustomer = $isStaff && ( $for['user'] !== '' || $for['customer'] > 0 );
if ( $forCustomer )
{
    list( $forUser, $forKey, $forWhy ) = ( new ticketsystemService( $access, $settings ) )->customerFor( $for['user'], $for['customer'] );
    $for['label'] = $forUser ? (string)( $forUser->contentObject() ? $forUser->contentObject()->attribute( 'name' ) : '' ) . ' (' . ticketsystemAccount::label( $forKey ) . ')' : '';
    if ( !$forUser )
        $fieldErrors['customer'] = $forWhy;
}

// the account's sites, to say which one the ticket is about (Katalyst only)
$sites = array();
$customer = $forCustomer ? ( isset( $forKey ) && preg_match( '/^katalyst:(\d+)$/', $forKey, $fm ) && class_exists( 'expKatalystCustomer' ) ? expKatalystCustomer::fetch( (int)$fm[1] ) : null )
                        : $access->account()->customerFor( $access->userId() );
if ( $customer && class_exists( 'expKatalystCustomerService' ) )
{
    try
    {
        $service = new expKatalystCustomerService( null, null, expKatalystAccessService::customerScope( $customer ) );
        foreach ( (array)$service->siteList( $customer ) as $s )
            $sites[] = array( 'id' => (int)$s['id'], 'label' => (string)( $s['domain'] !== '' ? $s['domain'] : '#' . $s['id'] ) );
    }
    catch ( Throwable $e )
    {
        $sites = array();
    }
}

// (subscription)/<id>: "Get help with this service" preselects the site, when it is one of the account's own
$wanted = isset( $Params['UserParameters']['subscription'] ) ? (int)$Params['UserParameters']['subscription'] : 0;
foreach ( $sites as $s )
    if ( $wanted > 0 && $s['id'] === $wanted )
        $values['subscription_id'] = $wanted;

$postedFields = array();
if ( $posting )
{
    $values = array(
        'subject' => (string)$http->postVariable( 'TicketSubject', '' ),
        'body' => (string)$http->postVariable( 'TicketBody', '' ),
        'category' => (string)$http->postVariable( 'TicketCategory', '' ),
        'priority' => (string)$http->postVariable( 'TicketPriority', '' ),
        'subscription_id' => (int)$http->postVariable( 'TicketSubscription', 0 ),
    );
    // a queue or priority the form withheld arrives empty: the form was drawn for the one the rules leave
    $withheld = ticketsystemView::newFormVariables( new ticketsystemService( $access, $settings ), $values['category'], $values['priority'] );
    $values['category'] = $withheld['category'];
    $values['priority'] = $withheld['priority'];
    $postedFields = (array)$http->postVariable( 'TicketField', array() );
    if ( !ticketsystemFormToken::valid( $http->postVariable( ticketsystemFormToken::FIELD, '' ) ) )
        $errors[] = 'The form had expired. Nothing was sent; please send it again.';
    else if ( $http->hasPostVariable( 'TicketCreate' )
              && ( new ticketsystemFields( $access, $settings ) )->notShown( $values['category'], array_map( 'strval', array_keys( (array)$http->postVariable( 'TicketFieldSent', array() ) ) ) ) )
    {
        // the form was drawn for another queue: redraw it with the chosen queue's fields, like TicketFieldsRefresh
        $errors[] = 'The chosen queue has fields of its own. Please fill them in and send the form again.';
    }
    else if ( $http->hasPostVariable( 'TicketCreate' ) )
    {
        list( $upload, $uploadErrors ) = ( new ticketsystemFiles( $settings ) )->fromUpload( 'TicketFiles' );
        $service = new ticketsystemService( $access, $settings );
        $fieldInput = array( 'fields' => $postedFields, 'fields_sent' => array_map( 'strval', array_keys( (array)$http->postVariable( 'TicketFieldSent', array() ) ) ) );
        $r = $uploadErrors ? array( 'ok' => false, 'message' => 'Please check the files.', 'errors' => $uploadErrors )
                           : ( $forCustomer ? $service->openFor( $values + array( 'files' => $upload, 'user' => $for['user'], 'customer' => $for['customer'], 'notify' => $for['notify'] ) + $fieldInput )
                                            : $service->open( $values + array( 'files' => $upload ) + $fieldInput ) );
        if ( $r['ok'] )
        {
            ticketsystemView::flash( array( $r['message'] ) );
            return $Module->redirectTo( '/ticketsystem/view/' . rawurlencode( (string)$r['ticket']->attribute( 'number' ) ) );
        }
        $fieldErrors = array_filter( $r['errors'], 'is_string', ARRAY_FILTER_USE_KEY );
        $errors = array_values( array_diff_key( $r['errors'], $fieldErrors ) );
        if ( $fieldErrors )
            $errors[] = $r['message'];
    }
}

// the queue and priority the person may choose; the rest is shown as text or left out (the service decides again on send)
$rule = ticketsystemView::newFormVariables( new ticketsystemService( $access, $settings ), $values['category'], $values['priority'] );
$values['category'] = $rule['category'];
$values['priority'] = $rule['priority'];

$Result = ticketsystemView::render( $user, 'tickets', 'new', array(
    'field_rights' => $rule['field_rights'],
    'values' => $values, 'ts_errors' => $errors, 'field_errors' => $fieldErrors,
    'fields_any' => (bool)ticketsystemField::all(),
    'fields' => ( new ticketsystemFields( $access, $settings ) )->formRows( isset( $settings->categories()[$values['category']] ) ? $values['category'] : $settings->defaultCategory(), $postedFields, null, $fieldErrors ),
    'categories' => $settings->categories(), 'priorities' => $settings->priorities(), 'sites' => $sites,
    'attach' => ( new ticketsystemFiles( $settings ) )->formInfo(),
    'is_staff' => $isStaff, 'for' => $for, 'for_customer' => $forCustomer,
), ticketsystemView::path( ezpI18n::tr( 'extension/ticketsystem', 'New ticket' ) ) );
