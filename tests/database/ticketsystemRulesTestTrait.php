<?php
/**
 * Helpers of the database tests that work with roles, transition rows and field rule rows.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

trait ticketsystemRulesTestTrait
{
    protected function clearRuleTables(): void
    {
        $db = eZDB::instance();
        $db->query( 'DELETE FROM ticketsystem_transition' );
        $db->query( 'DELETE FROM ticketsystem_field_rule' );
        ticketsystemRules::reset();
    }

    protected function makeRole( string $name ): eZRole
    {
        $role = new eZRole( array( 'name' => 'ts-' . $name . '-' . bin2hex( random_bytes( 3 ) ) ) );
        $role->store();
        return $role;
    }

    protected function giveRole( eZRole $role, eZUser $user ): void
    {
        $role->assignToUser( (int)$user->attribute( 'contentobject_id' ) );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( (int)$user->attribute( 'contentobject_id' ) );
    }

    protected function transitionRow( eZRole $role, string $queue, string $from, string $to ): void
    {
        ticketsystemTransitionRule::make( array( 'role_id' => (int)$role->attribute( 'id' ), 'queue' => $queue,
            'from_status' => $from, 'to_status' => $to, 'modified' => time(), 'modified_by' => self::ADMIN_ID ) )->store();
        ticketsystemRules::reset();
    }

    protected function fieldRuleRow( eZRole $role, string $queue, string $status, string $field, string $mode ): void
    {
        ticketsystemFieldRule::make( array( 'role_id' => (int)$role->attribute( 'id' ), 'queue' => $queue, 'status' => $status,
            'field_key' => $field, 'field_mode' => $mode, 'modified' => time(), 'modified_by' => self::ADMIN_ID ) )->store();
        ticketsystemRules::reset();
    }

    protected function serviceFor( eZUser $user ): ticketsystemService
    {
        $this->actAs( $user );
        return new ticketsystemService( new ticketsystemAccess( eZUser::fetch( (int)$user->attribute( 'contentobject_id' ) ) ) );
    }
}
