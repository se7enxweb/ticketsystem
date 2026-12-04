<?php
/**
 * The policy ticketsystem/query: the installer grants it to the support role, not to customers.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemSavedQueryPolicyTest extends ticketsystemDatabaseTestCase
{
    /** @return eZPolicy[] the policies ticketsystem/query of a role */
    private function queryPolicies( string $roleName ): array
    {
        $role = eZRole::fetchByName( $roleName );
        $this->assertNotNull( $role, "role $roleName is missing" );
        $out = array();
        foreach ( $role->policyList() as $p )
            if ( $p->attribute( 'module_name' ) === 'ticketsystem' && $p->attribute( 'function_name' ) === 'query' )
                $out[] = $p;
        return $out;
    }

    public function testInstallerAddsQueryToTheSupportRole()
    {
        // an installation from before saved views: the support role without the policy
        foreach ( $this->queryPolicies( ticketsystemInstaller::STAFF_ROLE ) as $p )
            $p->removeThis();
        eZRole::expireCache();
        $this->assertSame( array(), $this->queryPolicies( ticketsystemInstaller::STAFF_ROLE ) );

        $dry = new ticketsystemInstaller( true );
        $dry->roles( array(), '', '' );
        $this->assertStringContainsString( 'role "Ticket Support": add ticketsystem/query', implode( "\n", $dry->lines ) );

        $installer = new ticketsystemInstaller( false );
        $installer->roles( array(), '', '' );
        $this->assertTrue( $installer->ok, implode( "\n", $installer->lines ) );

        $policies = $this->queryPolicies( ticketsystemInstaller::STAFF_ROLE );
        $this->assertCount( 1, $policies );
        $this->assertSame( array(), $policies[0]->limitationList(), 'granted without a limitation' );
        $this->assertSame( array(), $this->queryPolicies( ticketsystemInstaller::CUSTOMER_ROLE ) );

        $again = new ticketsystemInstaller( false );
        $again->roles( array(), '', '' );
        $this->assertStringContainsString( 'role "Ticket Support" has ticketsystem/query', implode( "\n", $again->lines ) );
        $this->assertCount( 1, $this->queryPolicies( ticketsystemInstaller::STAFF_ROLE ) );

        ticketsystemQuery::forget();
        $staff = eZUser::fetch( (int)$this->staffUser( 'q' )->attribute( 'contentobject_id' ) );
        $customer = eZUser::fetch( (int)$this->customer( 'q' )->attribute( 'contentobject_id' ) );
        $this->assertSame( array( 'private' => true, 'group' => true, 'staff' => true ),
                           ticketsystemQuery::levels( new ticketsystemAccess( $staff ) ) );
        $this->assertSame( array( 'private' => false, 'group' => false, 'staff' => false ),
                           ticketsystemQuery::levels( new ticketsystemAccess( $customer ) ) );
    }

    public function testLimitedPolicyGivesItsLevelsOnly()
    {
        $role = eZRole::create( 'Ticket query private ' . bin2hex( random_bytes( 3 ) ) );
        $role->store();
        $role->appendPolicy( 'ticketsystem', 'query', array( 'QueryShare' => array( '1' ) ) );
        $role->appendPolicy( 'ticketsystem', 'manage', array() );
        $user = $this->customer( 'qp' );
        $id = (int)$user->attribute( 'contentobject_id' );
        $role->assignToUser( $id );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( $id );

        ticketsystemQuery::forget();
        $this->assertSame( array( 'private' => true, 'group' => false, 'staff' => false ),
                           ticketsystemQuery::levels( new ticketsystemAccess( eZUser::fetch( $id ) ) ) );
    }
}
