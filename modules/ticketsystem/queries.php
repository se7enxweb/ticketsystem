<?php
/**
 * ticketsystem/queries: the saved ticket views the user sees (doc/saved-queries.md), and the form of one.
 *
 * Policy ticketsystem/query (limitation QueryShare). (edit)/new opens the form, filled from the desk's view parameters
 * (status, q, priority, category, reply, assignee, sla, sort, order); a GET stores nothing. (edit)/<id> edits a view
 * the user may change. POST with the form token, then post/redirect/get: QuerySave (QueryID, QueryName,
 * QueryVisibility, QueryGroup, QueryInMenu, QueryFilter[...], QueryField[<identifier>] or [<identifier>][from|to],
 * QueryColumns[], QuerySort, QueryOrder, QueryLimit), QueryDelete (QueryID). A view the user may not change, or the
 * feature switched off, answers "not found".
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/** @var eZModule $Module */
$Module = $Params['Module'];
$user = eZUser::currentUser();
$access = new ticketsystemAccess( $user );
$query = new ticketsystemQuery( $access );
if ( !$query->enabled() )
    return $Module->handleError( eZError::KERNEL_NOT_FOUND, 'kernel' );
if ( ( $denied = ticketsystemView::guard( $Module, 'query', '/ticketsystem/queries' ) ) !== null )
    return $denied;
$http = eZHTTPTool::instance();
$params = isset( $Params['UserParameters'] ) ? (array)$Params['UserParameters'] : array();
$edit = isset( $params['edit'] ) && is_scalar( $params['edit'] ) ? (string)$params['edit'] : '';
$spec = $query->specFor();
$errors = array();
$fieldErrors = array();
$values = null;

if ( isset( $_SERVER['REQUEST_METHOD'] ) && $_SERVER['REQUEST_METHOD'] === 'POST' )
{
    $id = (int)$http->postVariable( 'QueryID', 0 );
    $posted = static function () use ( $http ) {
        $array = static function ( $name ) use ( $http ) {
            $v = $http->postVariable( $name, array() );
            return is_array( $v ) ? $v : array();
        };
        $scalar = static function ( $name ) use ( $http ) {
            $v = $http->postVariable( $name, '' );
            return is_scalar( $v ) ? (string)$v : '';
        };
        // never an owner: the owner is the signed-in user (a new view) or stays (a changed one)
        return array( 'name' => $scalar( 'QueryName' ), 'visibility' => $scalar( 'QueryVisibility' ) !== '' ? $scalar( 'QueryVisibility' ) : 'private',
                      'group_id' => $scalar( 'QueryGroup' ), 'in_menu' => $http->hasPostVariable( 'QueryInMenu' ) ? '1' : '',
                      'filter' => $array( 'QueryFilter' ), 'fields' => $array( 'QueryField' ), 'columns' => $array( 'QueryColumns' ),
                      'sort' => $scalar( 'QuerySort' ), 'order' => $scalar( 'QueryOrder' ), 'limit' => $scalar( 'QueryLimit' ) );
    };
    if ( !ticketsystemFormToken::valid( $http->postVariable( ticketsystemFormToken::FIELD, '' ) ) )
    {
        $errors[] = 'The form had expired. Nothing was saved; please send it again.';
        if ( $http->hasPostVariable( 'QuerySave' ) )
        {
            if ( $id > 0 && !$query->fetchEditable( $id ) )
                return $Module->handleError( eZError::KERNEL_NOT_FOUND, 'kernel' );
            $values = array( 'id' => $id ) + $posted();
            $edit = $id > 0 ? (string)$id : 'new';
        }
    }
    else if ( $http->hasPostVariable( 'QueryDelete' ) )
    {
        $r = $query->delete( $id );
        if ( !$r['found'] )
            return $Module->handleError( eZError::KERNEL_NOT_FOUND, 'kernel' );
        ticketsystemView::flash( array( $r['message'] ) );
        return $Module->redirectTo( '/ticketsystem/queries' );
    }
    else if ( $http->hasPostVariable( 'QuerySave' ) )
    {
        $input = $posted();
        $r = $query->save( $id, $input );
        if ( !$r['found'] )
            return $Module->handleError( eZError::KERNEL_NOT_FOUND, 'kernel' );
        if ( $r['ok'] )
        {
            ticketsystemView::flash( array( $r['message'] ) );
            return $Module->redirectTo( '/ticketsystem/queries' );
        }
        $errors[] = $r['message'];
        $fieldErrors = $r['errors'];
        $values = array( 'id' => $id ) + $input;
        $edit = $id > 0 ? (string)$id : 'new';
    }
}

if ( $values === null && $edit === 'new' )
    $values = $query->formValues( null, $params );
else if ( $values === null && ctype_digit( $edit ) )
{
    $q = $query->fetchEditable( (int)$edit );
    if ( !$q )
        return $Module->handleError( eZError::KERNEL_NOT_FOUND, 'kernel' );
    $values = $query->formValues( $q );
}
$isEdit = $values !== null;
if ( $isEdit )
{
    // the form shows what was sent or stored: scalars as text, the lists as lists
    $values += array( 'id' => 0, 'name' => '', 'visibility' => 'private', 'group_id' => 0, 'in_menu' => 0, 'filter' => array(), 'fields' => array(),
                      'columns' => array(), 'sort' => $spec['default_sort'], 'order' => $spec['default_order'], 'limit' => $spec['default_page_size'] );
    foreach ( array( 'filter', 'fields', 'columns' ) as $k )
        $values[$k] = is_array( $values[$k] ) ? $values[$k] : array();
    $values['filter'] = array_filter( $values['filter'], 'is_scalar' );
    $values['columns'] = array_values( array_filter( $values['columns'], 'is_scalar' ) );
    foreach ( $values['fields'] as $k => $v )
        if ( is_array( $v ) )
            $values['fields'][$k] = array( 'from' => isset( $v['from'] ) && is_scalar( $v['from'] ) ? (string)$v['from'] : '',
                                           'to' => isset( $v['to'] ) && is_scalar( $v['to'] ) ? (string)$v['to'] : '' );
        else if ( !is_scalar( $v ) )
            unset( $values['fields'][$k] );
}

$levels = ticketsystemQuery::levels( $access );
$isStaff = $access->isStaff();
$groupIds = $query->groupIds();
$groups = array();
foreach ( $spec['groups'] as $gid => $gname )
    if ( in_array( (int)$gid, $groupIds, true ) )
        $groups[(int)$gid] = (string)$gname;
$visibilities = array( 'private' => 'Only me' );
if ( $isStaff && !empty( $levels['group'] ) && $groups )
    $visibilities['group'] = 'A group of mine';
if ( $isStaff && !empty( $levels['staff'] ) )
    $visibilities['staff'] = 'All staff';

// a stored sharing the user may no longer choose stays shown, with "Only me" as the way out
$sharedNote = '';
$stored = $isEdit && (int)$values['id'] > 0 ? $query->fetchEditable( (int)$values['id'] ) : null;
if ( $stored && !isset( $visibilities[(string)$stored->attribute( 'visibility' )] ) )
{
    $sv = (string)$stored->attribute( 'visibility' );
    $sharedNote = $sv === 'group' ? ( isset( $spec['groups'][(int)$stored->attribute( 'group_id' )] ) ? (string)$spec['groups'][(int)$stored->attribute( 'group_id' )] : 'a group that no longer exists' ) : 'all staff';
    $visibilities[$sv] = $sv === 'group' ? 'A group of mine' : 'All staff';
}

$names = array();
$ownerName = static function ( $id ) use ( &$names ) {
    if ( !isset( $names[$id] ) )
    {
        $o = $id > 0 ? eZContentObject::fetch( $id ) : null;
        $names[$id] = $o instanceof eZContentObject ? (string)$o->attribute( 'name' ) : '';
    }
    return $names[$id];
};
$rows = array();
foreach ( $query->visible() as $q )
{
    $gid = (int)$q->attribute( 'group_id' );
    $rows[] = array( 'id' => (int)$q->attribute( 'id' ), 'name' => (string)$q->attribute( 'name' ),
                     'owner' => $ownerName( (int)$q->attribute( 'owner_id' ) ), 'own' => (int)$q->attribute( 'owner_id' ) === $access->userId(),
                     'visibility' => (string)$q->attribute( 'visibility' ), 'group' => isset( $spec['groups'][$gid] ) ? (string)$spec['groups'][$gid] : '',
                     'group_missing' => (string)$q->attribute( 'visibility' ) === 'group' && !isset( $spec['groups'][$gid] ) && $isStaff,
                     'in_menu' => (bool)$q->attribute( 'in_menu' ), 'url' => 'ticketsystem/list/(query)/' . (int)$q->attribute( 'id' ),
                     'may_edit' => $query->mayEdit( $q ) );
}

$sortLabels = array();
$known = array( 'number' => 'Number', 'subject' => 'Subject', 'status' => 'Status', 'priority' => 'Priority', 'category' => 'Queue', 'posts' => 'Posts',
                'last_post' => 'Last post', 'created' => 'Opened', 'due' => 'Due', 'assignee' => 'Assigned to', 'updated' => 'Last update' );
foreach ( array_keys( $spec['sorts'] ) as $k )
    $sortLabels[$k] = isset( $known[$k] ) ? $known[$k] : $k;
$fields = array();
foreach ( $spec['fields'] as $identifier => $f )
{
    $choices = array();
    foreach ( ticketsystemFieldType::withOptions( $f )['options']['choices'] as $c )
        if ( is_array( $c ) && isset( $c['key'] ) )
            $choices[(string)$c['key']] = isset( $c['label'] ) ? (string)$c['label'] : (string)$c['key'];
    $fields[] = array( 'identifier' => (string)$identifier, 'name' => (string)$f['name'], 'type' => (string)$f['field_type'], 'choices' => $choices );
}

$Result = ticketsystemView::render( $user, 'queries', 'queries', array(
    'queries' => $rows, 'edit' => $isEdit, 'values' => $isEdit ? $values : array(), 'ts_errors' => $errors, 'field_errors' => $fieldErrors,
    'spec' => array( 'filters' => $spec['filters'], 'columns' => $spec['columns'], 'page_sizes' => $spec['page_sizes'] ),
    'fields' => $fields, 'sort_labels' => $sortLabels, 'groups' => $groups, 'visibilities' => $visibilities,
    'may_levels' => $levels, 'is_staff' => $isStaff, 'shared_note' => $sharedNote,
), ticketsystemView::path( ezpI18n::tr( 'extension/ticketsystem', 'Saved views' ) ) );
