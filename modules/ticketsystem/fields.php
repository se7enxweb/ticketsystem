<?php
/**
 * ticketsystem/fields: the custom fields of tickets (doc/custom-fields.md).
 *
 * Policy ticketsystem/manage to see the list and the forms; creating, changing, retiring and deleting a field also
 * needs ticketsystem/fields. The list, with (queue)/<category> to show one queue's; (edit)/new or (edit)/<id> for the
 * form.
 *
 * POST with the form token, then post/redirect/get: FieldSave (FieldID, FieldIdentifier, FieldName, FieldDescription,
 * FieldType, FieldCategories[], FieldChoices, FieldMin, FieldMax, FieldDecimals, FieldMaxLength, FieldRequired,
 * FieldStaffOnly, FieldSearchable, FieldPosition), FieldDelete, FieldRetire, FieldRestore (FieldID), FieldFilter
 * (FieldQueue).
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/** @var eZModule $Module */
$Module = $Params['Module'];
if ( ( $denied = ticketsystemView::guard( $Module, 'manage', '/ticketsystem/fields' ) ) !== null )
    return $denied;
$http = eZHTTPTool::instance();
$user = eZUser::currentUser();
$access = new ticketsystemAccess( $user );
if ( !$access->isStaff() )
    return $Module->handleError( eZError::KERNEL_ACCESS_DENIED, 'kernel' );
$settings = ticketsystemSettings::instance();
$admin = new ticketsystemFieldAdmin( $access, $settings );
$params = isset( $Params['UserParameters'] ) ? (array)$Params['UserParameters'] : array();
$edit = isset( $params['edit'] ) ? (string)$params['edit'] : '';
$cats = $settings->categories();
$queue = isset( $params['queue'] ) && is_string( $params['queue'] ) && isset( $cats[$params['queue']] ) ? $params['queue'] : '';
$errors = array();
$fieldErrors = array();
$values = array( 'id' => 0, 'identifier' => '', 'name' => '', 'description' => '', 'field_type' => 'text', 'categories' => $queue !== '' ? array( $queue ) : array(),
                 'choices' => '', 'min' => '', 'max' => '', 'decimals' => 0, 'max_length' => 0, 'required' => 0, 'staff_only' => 0, 'searchable' => 0,
                 'position' => 0 );
$posted = function ( $name, $default = '' ) use ( $http ) {
    $v = $http->postVariable( $name, $default );
    return is_scalar( $v ) ? (string)$v : (string)$default;
};

if ( isset( $_SERVER['REQUEST_METHOD'] ) && $_SERVER['REQUEST_METHOD'] === 'POST' )
{
    if ( !ticketsystemFormToken::valid( $http->postVariable( ticketsystemFormToken::FIELD, '' ) ) )
        $errors[] = 'The form had expired. Nothing was saved; please send it again.';
    else if ( $http->hasPostVariable( 'FieldFilter' ) )
    {
        $q = $posted( 'FieldQueue' );
        return $Module->redirectTo( '/ticketsystem/fields' . ( isset( $cats[$q] ) ? '/(queue)/' . $q : '' ) );
    }
    else if ( $http->hasPostVariable( 'FieldDelete' ) || $http->hasPostVariable( 'FieldRetire' ) || $http->hasPostVariable( 'FieldRestore' ) )
    {
        $id = (int)$posted( 'FieldID', 0 );
        if ( $http->hasPostVariable( 'FieldDelete' ) )
            $r = $admin->delete( $id );
        else
            $r = $admin->retire( $id, $http->hasPostVariable( 'FieldRetire' ) );
        ticketsystemView::flash( $r['ok'] ? array( $r['message'] ) : array(), $r['ok'] ? array() : array( $r['message'] ) );
        return $Module->redirectTo( '/ticketsystem/fields' );
    }
    else if ( $http->hasPostVariable( 'FieldSave' ) )
    {
        $wanted = $http->postVariable( 'FieldCategories', array() );
        $values = array( 'id' => (int)$posted( 'FieldID', 0 ), 'identifier' => $posted( 'FieldIdentifier' ), 'name' => $posted( 'FieldName' ),
                         'description' => $posted( 'FieldDescription' ), 'field_type' => $posted( 'FieldType' ),
                         'categories' => is_array( $wanted ) ? array_values( array_filter( $wanted, 'is_scalar' ) ) : array(),
                         'choices' => $posted( 'FieldChoices' ), 'min' => $posted( 'FieldMin' ), 'max' => $posted( 'FieldMax' ),
                         'decimals' => $posted( 'FieldDecimals' ), 'max_length' => $posted( 'FieldMaxLength' ),
                         'required' => $http->hasPostVariable( 'FieldRequired' ) ? 1 : 0, 'staff_only' => $http->hasPostVariable( 'FieldStaffOnly' ) ? 1 : 0,
                         'searchable' => $http->hasPostVariable( 'FieldSearchable' ) ? 1 : 0, 'position' => $posted( 'FieldPosition', 0 ) );
        $r = $admin->save( $values['id'], $values );
        if ( $r['ok'] )
        {
            ticketsystemView::flash( array( $r['message'] ) );
            return $Module->redirectTo( '/ticketsystem/fields' );
        }
        $fieldErrors = $r['errors'];
        $errors[] = $r['message'];
        $edit = $values['id'] ? (string)$values['id'] : 'new';
    }
}
if ( ctype_digit( $edit ) && !$http->hasPostVariable( 'FieldSave' ) )
{
    $f = ticketsystemField::fetchByID( (int)$edit );
    if ( !$f )
        return $Module->handleError( eZError::KERNEL_NOT_FOUND, 'kernel' );
    $a = $f->asArray();
    $lines = array();
    foreach ( $a['options']['choices'] as $c )
        $lines[] = ( isset( $c['key'] ) ? $c['key'] : '' ) . '=' . ( isset( $c['label'] ) ? $c['label'] : '' );
    $values = array( 'id' => (int)$a['id'], 'identifier' => (string)$a['identifier'], 'name' => (string)$a['name'], 'description' => (string)$a['description'],
                     'field_type' => (string)$a['field_type'], 'categories' => $a['category_list'], 'choices' => implode( "\n", $lines ),
                     'min' => $a['options']['min'] === null ? '' : $a['options']['min'], 'max' => $a['options']['max'] === null ? '' : $a['options']['max'],
                     'decimals' => $a['options']['decimals'], 'max_length' => $a['options']['max_length'], 'required' => (int)$a['required'],
                     'staff_only' => (int)$a['staff_only'], 'searchable' => (int)$a['searchable'], 'position' => (int)$a['position'] );
}
$types = array( 'text' => 'Text (one line)', 'textarea' => 'Text (several lines)', 'number' => 'Number', 'date' => 'Date', 'choice' => 'Choice',
                'multichoice' => 'Multiple choice', 'user' => 'Staff member', 'checkbox' => 'Checkbox' );
$Result = ticketsystemView::render( $user, 'fields', 'fields', array(
    'fields' => $admin->rows( $queue ), 'edit' => $edit === 'new' || ctype_digit( $edit ), 'values' => $values, 'field_errors' => $fieldErrors,
    'ts_errors' => $errors, 'queue' => $queue, 'categories' => $cats, 'types' => $types, 'may_manage' => $admin->mayManage(), 'is_staff' => true,
), ticketsystemView::path( ezpI18n::tr( 'extension/ticketsystem', 'Custom fields' ) ) );
