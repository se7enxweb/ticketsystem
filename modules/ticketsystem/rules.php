<?php
/**
 * ticketsystem/rules/<section>: which status changes each role may make per queue (doc/transitions.md). Policy
 * ticketsystem/rules (not granted by the installer: whoever holds it decides what every role may do). Sections
 * transitions and fields; view parameters (role)/<role id> and (queue)/<queue identifier, or "all" for every queue>; a
 * queue named "all" or starting with "~" travels with a leading "~".
 *
 * POST with the form token, then post/redirect/get: RulesSave (RulesRole, RulesQueue, Transition[<from>][]),
 * RulesSaveFields (RulesRole, RulesQueue, FieldMode[<field>][<status>]), RulesSeed (RulesQueue), RulesReset (RulesQueue, RulesResetConfirm), RulesRemoveStale.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package ticketsystem
 */

/** @var eZModule $Module */
$Module = $Params['Module'];
$section = isset( $Params['Section'] ) && in_array( $Params['Section'], ticketsystemRulesAdmin::SECTIONS, true ) ? (string)$Params['Section'] : 'transitions';
if ( ( $denied = ticketsystemView::guard( $Module, 'rules', '/ticketsystem/rules/' . $section ) ) !== null )
    return $denied;
$user = eZUser::currentUser();
$admin = new ticketsystemRulesAdmin( new ticketsystemAccess( $user ) );

// "*" (every queue) travels as "all" in the address; a queue that is itself named "all" is escaped.
$address = function ( $roleId, $queue ) use ( $section ) {
    return '/ticketsystem/rules/' . $section . ( $roleId ? '/(role)/' . (int)$roleId : '' )
         . ( $queue !== '' ? '/(queue)/' . rawurlencode( ticketsystemRulesAdmin::queueToAddress( $queue ) ) : '' );
};

if ( isset( $_SERVER['REQUEST_METHOD'] ) && $_SERVER['REQUEST_METHOD'] === 'POST' )
{
    $http = eZHTTPTool::instance();
    $r = $admin->handle( $_POST, ticketsystemFormToken::valid( $http->postVariable( ticketsystemFormToken::FIELD, '' ) ) );
    if ( $r['ok'] !== null )
        ticketsystemView::flash( $r['ok'] ? array( $r['message'] ) : array(), $r['ok'] ? array() : array_values( $r['errors'] ) );
    return $Module->redirectTo( $address( $r['role'], $r['queue'] ) );
}

$params = isset( $Params['UserParameters'] ) ? (array)$Params['UserParameters'] : array();
$roleId = isset( $params['role'] ) && is_string( $params['role'] ) && ctype_digit( $params['role'] ) ? (int)$params['role'] : 0;
$queue = isset( $params['queue'] ) && is_string( $params['queue'] ) ? ticketsystemRulesAdmin::queueFromAddress( $params['queue'] ) : '';
$vars = $admin->pageVars( $section, $roleId, $queue );
$Result = ticketsystemView::render( $user, 'rules', 'rules', $vars,
                                    ticketsystemView::path( ezpI18n::tr( 'extension/ticketsystem', 'Rules' ) ) );
