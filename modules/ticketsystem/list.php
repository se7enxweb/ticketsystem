<?php
/**
 * ticketsystem/list: the tickets the signed-in user may read, newest activity first (doc/views.md).
 *
 * - Customers: view parameters (status)/open (the default: not resolved or closed), done or all; (offset)/<n>.
 * - Staff (ticketsystem/manage): the staff desk (ticketsystemDesk): the status figures, the filter bar (search, status,
 *   priority, queue, last post, assigned to, SLA, account, subscription), sorting and paging, all as view parameters.
 *   The filter form posts here and is redirected to the address with its view parameters (never GET parameters).
 * - (query)/<id>: a saved view the user sees (doc/saved-queries.md), run within the user's own scope; staff get the
 *   desk with the view's columns, customers their list with the view as a tab. (sort), (order) and (offset) apply to
 *   this request only. A view the user does not see answers "not found"; with saved views switched off the
 *   parameter is ignored. With (format)/csv and the report right the view is sent as a CSV file.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/** @var eZModule $Module */
$Module = $Params['Module'];
if ( ( $denied = ticketsystemView::guard( $Module, 'read', '/ticketsystem/list' ) ) !== null )
    return $denied;
$http = eZHTTPTool::instance();
$user = eZUser::currentUser();
$access = new ticketsystemAccess( $user );
$settings = ticketsystemSettings::instance();
$set = $settings->statusSet();
$params = isset( $Params['UserParameters'] ) ? (array)$Params['UserParameters'] : array();
$limit = max( 5, $settings->limit( 'ListLimit', 25 ) );

$query = new ticketsystemQuery( $access, $settings );
$queriesOn = $query->enabled();
$mayQuery = $queriesOn && $access->may( 'query' );
$open = null;
if ( $queriesOn && isset( $params['query'] ) )
{
    $raw = $params['query'];
    $open = is_scalar( $raw ) && ctype_digit( (string)$raw ) ? $query->fetchVisible( (int)$raw ) : null;
    if ( !$open )
        return $Module->handleError( eZError::KERNEL_NOT_FOUND, 'kernel' );
}
// the views of the chooser (desk) or the tabs (customers)
$views = array();
if ( $queriesOn )
    foreach ( $query->visible() as $v )
        $views[] = array( 'id' => (int)$v->attribute( 'id' ), 'name' => (string)$v->attribute( 'name' ),
                          'url' => 'ticketsystem/list/(query)/' . (int)$v->attribute( 'id' ),
                          'current' => $open && (int)$v->attribute( 'id' ) === (int)$open->attribute( 'id' ) );

if ( $open )
{
    $now = time();
    $spec = $query->specFor();
    $n = ticketsystemQuery::normalize( $open->decoded(), $spec );
    $def = $n['definition'];
    $qid = (int)$open->attribute( 'id' );
    $base = 'ticketsystem/list/(query)/' . $qid;
    $param = static function ( $k ) use ( $params ) {
        return isset( $params[$k] ) && is_scalar( $params[$k] ) ? (string)$params[$k] : '';
    };
    // a sort, an order and an offset for this request only
    $sort = isset( $spec['sorts'][$param( 'sort' )] ) ? $param( 'sort' ) : $def['sort'];
    $order = in_array( $param( 'order' ), array( 'asc', 'desc' ), true ) ? $param( 'order' ) : $def['order'];
    $offset = ctype_digit( $param( 'offset' ) ) ? (int)$param( 'offset' ) : 0;
    $pageSize = (int)$def['limit'];
    $viewUrl = static function ( $s, $o, $off ) use ( $base, $def ) {
        $u = $base;
        if ( $s !== $def['sort'] || $o !== $def['order'] )
            $u .= '/(sort)/' . $s . '/(order)/' . $o;
        return (int)$off > 0 ? $u . '/(offset)/' . (int)$off : $u;
    };
    if ( isset( $params['format'] ) && $params['format'] === 'csv' )
    {
        if ( !ticketsystemQuery::mayExport( $access->isStaff(), $access->may( 'report' ) ) )
            return $Module->handleError( eZError::KERNEL_ACCESS_DENIED, 'kernel' );
        $csv = $query->csv( $def, $now );
        if ( $csv === null )
        {
            ticketsystemView::flash( array(), array( ezpI18n::tr( 'extension/ticketsystem', 'More tickets match than are shown; narrow the view.' ) ) );
            return $Module->redirectTo( '/' . $base );
        }
        while ( ob_get_level() > 0 )
            ob_end_clean();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="view-' . $qid . '.csv"' );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Cache-Control: private, no-store' );
        echo $csv;
        eZExecution::cleanExit();
    }
    $r = $query->run( $def, $offset, $pageSize, $sort, $order, $now );
    $incomplete = $r['incomplete'];
    $rows = $query->rows( $r['tickets'], $def['columns'] );
    foreach ( $rows as $i => $row )
        $rows[$i]['in_notes'] = isset( $r['in_notes'][(int)$row['id']] );
    $columns = array();
    foreach ( $def['columns'] as $c )
    {
        $sk = (string)$spec['columns'][$c]['sort'];
        $field = strncmp( $c, 'cf_', 3 ) === 0;
        $columns[$c] = array( 'label' => (string)$spec['columns'][$c]['label'], 'sort' => $sk, 'field' => $field, 'identifier' => $field ? substr( $c, 3 ) : '',
                              'url' => $sk !== '' && isset( $spec['sorts'][$sk] ) ? $viewUrl( $sk, $sort === $sk && $order === 'desc' ? 'asc' : 'desc', 0 ) : '' );
    }
    $vars = array(
        'query' => array( 'id' => $qid, 'name' => (string)$open->attribute( 'name' ), 'may_edit' => $query->mayEdit( $open ),
                          'edit_url' => 'ticketsystem/queries/(edit)/' . $qid,
                          'csv_url' => ticketsystemQuery::mayExport( $access->isStaff(), $access->may( 'report' ) ) ? $base . '/(format)/csv' : '', 'left_out' => $n['left_out'], 'incomplete' => false ),
        'columns' => $columns, 'views' => $views, 'save_url' => '', 'may_query' => $mayQuery,
        'tickets' => $rows, 'total' => $r['total'], 'offset' => $offset, 'limit' => $pageSize, 'sort' => $sort, 'order' => $order, 'filter' => $def['filter'],
        'pager_prev' => $offset > 0 ? $viewUrl( $sort, $order, max( 0, $offset - $pageSize ) ) : '',
        'pager_next' => $offset + $pageSize < $r['total'] ? $viewUrl( $sort, $order, $offset + $pageSize ) : '',
        'tab' => 'query', 'may_create' => $access->may( 'create' ), 'scope' => $access->scope( 'read' ),
    );
    if ( $access->isStaff() )
    {
        // the status figures of the view's filter without its status
        $figures = ticketsystemDesk::figures( $set->rows(), $query->statusCounts( $def, $now ) );
        $incomplete = $incomplete || $query->incomplete();
        $figures['urls'] = array();
        foreach ( $figures['statuses'] as $i => $f )
            $figures['statuses'][$i]['url'] = '';
        $vars += array( 'desk' => true, 'is_staff' => true, 'figures' => $figures,
                        'counts' => array( 'open' => $figures['active'], 'done' => $figures['done'], 'all' => $figures['all'] ) );
    }
    else
    {
        $counts = array( 'open' => 0, 'done' => 0, 'all' => 0 );
        if ( $access->listConditions() !== null )
        {
            $counts['open'] = ticketsystemTicket::countWhere( $access->listConditions( $set->active() ) );
            $counts['done'] = ticketsystemTicket::countWhere( $access->listConditions( $set->done ) );
            $counts['all'] = ticketsystemTicket::countWhere( $access->listConditions() );
        }
        $vars += array( 'desk' => false, 'is_staff' => false, 'counts' => $counts );
    }
    $vars['query']['incomplete'] = $incomplete;
    $Result = ticketsystemView::render( $user, 'tickets', 'list', $vars, ticketsystemView::path( ezpI18n::tr( 'extension/ticketsystem', 'Saved views' ) ) );
    $Result['content_info']['persistent_variable']['ticketsystem_menu_uri'] = $base;
    return;
}

if ( $access->isStaff() )
{
    $desk = new ticketsystemDesk( $access, $settings );
    $spec = $desk->spec();
    // the filter form: POST, then the address with its view parameters
    if ( isset( $_SERVER['REQUEST_METHOD'] ) && $_SERVER['REQUEST_METHOD'] === 'POST' && $http->hasPostVariable( 'TicketFilter' ) )
    {
        if ( !ticketsystemFormToken::valid( $http->postVariable( ticketsystemFormToken::FIELD, '' ) ) )
            return $Module->redirectTo( '/ticketsystem/list' );
        $in = $http->hasPostVariable( 'TicketReset' ) ? array() : (array)$http->postVariable( 'Filter', array() );
        $parsed = ticketsystemDesk::filter( array_map( function ( $v ) { return is_array( $v ) ? '' : (string)$v; }, $in ), $spec );
        return $Module->redirectTo( ticketsystemDesk::url( '/ticketsystem/list', $parsed['filter'] ) );
    }
    $p = ticketsystemDesk::filter( $params, $spec );
    // the customer's (status)/open is the desk's default
    if ( isset( $params['status'] ) && $params['status'] === 'open' )
        unset( $p['filter']['status'] );
    $fieldsView = new ticketsystemFields( $access, $settings );
    $page = $desk->page( $p['filter'], $p['sort'], $p['order'], $p['offset'], $limit );
    $names = array();
    $rows = array();
    foreach ( $page['tickets'] as $t )
        $rows[] = ticketsystemView::deskRow( $t, $names, $settings );
    $figures = ticketsystemDesk::figures( $set->rows(), $desk->statusCounts( $p['filter'] ) );
    $base = $p['filter'];
    unset( $base['status'] );
    $figures['urls'] = array( 'active' => ticketsystemDesk::url( 'ticketsystem/list', $base ),
                              'done' => ticketsystemDesk::url( 'ticketsystem/list', $base + array( 'status' => 'done' ) ),
                              'all' => ticketsystemDesk::url( 'ticketsystem/list', $base + array( 'status' => 'all' ) ) );
    foreach ( $figures['statuses'] as $i => $f )
        $figures['statuses'][$i]['url'] = ticketsystemDesk::url( 'ticketsystem/list', $base + array( 'status' => $f['id'] ) );
    $sortUrls = array();
    foreach ( array_keys( $spec['sorts'] ) as $k )
        $sortUrls[$k] = ticketsystemDesk::url( 'ticketsystem/list', $p['filter'], $k, $p['sort'] === $k && $p['order'] === 'desc' ? 'asc' : 'desc' );
    $staff = array();
    foreach ( ( new ticketsystemService( $access, $settings ) )->staffMembers() as $id => $name )
        $staff[$id] = $name;
    $chips = array();
    foreach ( $p['filter'] as $k => $v )
    {
        $rest = $p['filter'];
        unset( $rest[$k] );
        $label = $v;
        if ( isset( $spec['filters'][$k]['values'][$v] ) )
            $label = $spec['filters'][$k]['values'][$v];
        else if ( $k === 'assignee' )
            $label = $v === 'me' ? 'Me' : ( $v === 'none' ? 'Nobody' : ( isset( $staff[(int)$v] ) ? $staff[(int)$v] : '#' . $v ) );
        else if ( $k === 'account' )
            $label = ticketsystemAccount::label( str_replace( '-', ':', $v ) );
        else if ( isset( $spec['filters'][$k]['field'] ) )
            $label = $v === 'me' ? 'Me' : ticketsystemFieldType::display( $spec['filters'][$k]['field'], $v, $staff );
        $chips[] = array( 'name' => $spec['filters'][$k]['label'], 'value' => $label, 'url' => ticketsystemDesk::url( 'ticketsystem/list', $rest, $p['sort'], $p['order'], 0, $spec ) );
    }
    $Result = ticketsystemView::render( $user, 'tickets', 'list', array(
        'desk' => true, 'tab' => isset( $p['filter']['status'] ) && in_array( $p['filter']['status'], array( 'done', 'all' ), true ) ? $p['filter']['status'] : 'open',
        'tickets' => $rows, 'total' => $page['total'], 'filter' => $p['filter'], 'sort' => $p['sort'], 'order' => $p['order'],
        'offset' => $p['offset'], 'limit' => $limit, 'figures' => $figures, 'sort_urls' => $sortUrls, 'chips' => $chips, 'field_filters' => $fieldsView->filterRows( $p['filter'] ), 'truncated' => $desk->truncated(),
        'status_options' => $spec['filters']['status']['values'], 'priorities' => $settings->priorities(), 'categories' => $settings->categories(),
        'reply_options' => $spec['filters']['reply']['values'], 'sla_options' => $spec['filters']['sla']['values'], 'staff' => $staff,
        'pager_prev' => $p['offset'] > 0 ? ticketsystemDesk::url( 'ticketsystem/list', $p['filter'], $p['sort'], $p['order'], max( 0, $p['offset'] - $limit ), $spec ) : '',
        'pager_next' => $p['offset'] + $limit < $page['total'] ? ticketsystemDesk::url( 'ticketsystem/list', $p['filter'], $p['sort'], $p['order'], $p['offset'] + $limit, $spec ) : '',
        'counts' => array( 'open' => $figures['active'], 'done' => $figures['done'], 'all' => $figures['all'] ),
        'may_create' => $access->may( 'create' ), 'is_staff' => true, 'scope' => $access->scope( 'read' ),
        'query' => false, 'views' => $views, 'may_query' => $mayQuery,
        // "Save as view" opens the form filled with the desk's filter and sort
        'save_url' => $mayQuery ? ticketsystemDesk::url( 'ticketsystem/queries/(edit)/new', array_intersect_key( $p['filter'], array_flip( array( 'status', 'q', 'priority', 'category', 'reply', 'assignee', 'sla' ) ) ),
                                                         $p['sort'], $p['order'], 0, $spec ) : '',
    ), ticketsystemView::path( ezpI18n::tr( 'extension/ticketsystem', ticketsystemDesk::listName( $p['filter'] ) ) ) );
    // the left menu of admin4 marks the list shown: the address with the view parameters its links use (the kernel's
    // uri_string leaves view parameters out; design/admin4/templates/parts/ticketsystem/menu.tpl reads it)
    $Result['content_info']['persistent_variable']['ticketsystem_menu_uri'] = ticketsystemDesk::menuUri( $p['filter'] );
    return;
}

$filter = isset( $params['status'] ) ? (string)$params['status'] : 'open';
if ( !in_array( $filter, array( 'open', 'done', 'all' ), true ) )
    $filter = 'open';
$offset = isset( $params['offset'] ) ? max( 0, (int)$params['offset'] ) : 0;

$statuses = $filter === 'open' ? $set->active() : ( $filter === 'done' ? $set->done : array() );
$where = $access->listConditions( $statuses );
$rows = array();
$total = 0;
$counts = array( 'open' => 0, 'done' => 0, 'all' => 0 );
if ( $where !== null )
{
    foreach ( ticketsystemTicket::fetchWhere( $where, $offset, $limit ) as $t )
        $rows[] = ticketsystemView::row( $t, $settings );
    $total = ticketsystemTicket::countWhere( $where );
    $counts['open'] = ticketsystemTicket::countWhere( $access->listConditions( $set->active() ) );
    $counts['done'] = ticketsystemTicket::countWhere( $access->listConditions( $set->done ) );
    $counts['all'] = ticketsystemTicket::countWhere( $access->listConditions() );
}

$Result = ticketsystemView::render( $user, 'tickets', 'list', array(
    'desk' => false, 'tab' => $filter, 'tickets' => $rows, 'total' => $total, 'counts' => $counts, 'filter' => $filter, 'offset' => $offset, 'limit' => $limit,
    'may_create' => $access->may( 'create' ), 'is_staff' => false, 'scope' => $access->scope( 'read' ),
    'query' => false, 'views' => $views, 'may_query' => $mayQuery, 'save_url' => '',
), ticketsystemView::path() );
