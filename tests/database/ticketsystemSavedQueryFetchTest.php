<?php
/**
 * The fetch function saved_queries and the left menu group "Saved views" of the administration: nothing for a user
 * who may neither keep nor see views, the menu list limited to MaxInMenu, views shared with a group for its members,
 * and the names washed in the rendered menu.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

require_once __DIR__ . '/ticketsystemDatabaseTestCase.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class ticketsystemSavedQueryFetchTest extends ticketsystemDatabaseTestCase
{
    /** The database is shared by the tests of a class: start every test without views. */
    protected function setUp(): void
    {
        parent::setUp();
        eZDB::instance()->query( 'DELETE FROM ticketsystem_query' );
        ticketsystemQuery::forget();
        // a template's fetch() finds the module through the module path list, which a test process sets without
        // this extension
        $this->savedPaths = array_key_exists( 'eZModuleGlobalPathList', $GLOBALS ) ? array( $GLOBALS['eZModuleGlobalPathList'] ) : null;
        $this->savedInfo = isset( $GLOBALS['eZGlobalModuleFunctionList']['ticketsystem'] ) ? array( $GLOBALS['eZGlobalModuleFunctionList']['ticketsystem'] ) : null;
        eZModule::setGlobalPathList( array_merge( array( dirname( __DIR__, 2 ) . '/modules' ), (array)eZModule::globalPathList() ) );
        unset( $GLOBALS['eZGlobalModuleFunctionList']['ticketsystem'] );
    }

    protected function tearDown(): void
    {
        ticketsystemQuery::forget();
        if ( $this->savedPaths === null )
            unset( $GLOBALS['eZModuleGlobalPathList'] );
        else
            $GLOBALS['eZModuleGlobalPathList'] = $this->savedPaths[0];
        if ( $this->savedInfo === null )
            unset( $GLOBALS['eZGlobalModuleFunctionList']['ticketsystem'] );
        else
            $GLOBALS['eZGlobalModuleFunctionList']['ticketsystem'] = $this->savedInfo[0];
        parent::tearDown();
    }

    /** @var array|null */
    private $savedPaths;
    /** @var array|null */
    private $savedInfo;

    /** Stores a view row as it is. */
    private function view( eZUser $owner, string $name, array $over = array() ): int
    {
        $uid = (int)$owner->attribute( 'contentobject_id' );
        $q = ticketsystemSavedQuery::make( $over + array( 'owner_id' => $uid, 'name' => $name, 'visibility' => 'private', 'group_id' => 0, 'in_menu' => 0,
                                                          'definition' => json_encode( array( 'filter' => array( 'status' => 'active' ) ) ),
                                                          'created' => time(), 'modified' => time(), 'modified_by' => $uid ) );
        $q->store();
        return (int)$q->attribute( 'id' );
    }

    /** The fetch function as a template calls it, through the module's function definition. */
    private function fetch( bool $menu = false )
    {
        ticketsystemQuery::forget();
        return eZFunctionHandler::execute( 'ticketsystem', 'saved_queries', array( 'menu' => $menu ) );
    }

    private function names( $list ): array
    {
        $this->assertIsArray( $list );
        return array_map( function ( $v ) { return $v['name']; }, $list );
    }

    public function testFetchIsEmptyForCustomerWithoutRight()
    {
        $staff = $this->staffUser( 'shared' );
        $this->view( $staff, 'Shared with all staff', array( 'visibility' => 'staff', 'in_menu' => 1 ) );
        $customer = $this->customer( 'noright' );
        // a private view of the customer's from a time they held the right
        $this->view( $customer, 'Old view of mine', array( 'in_menu' => 1 ) );
        $this->actAs( $customer );
        $this->assertSame( array(), $this->fetch() );
        $this->assertSame( array(), $this->fetch( true ) );

        // the staff member sees their view, with what a template needs
        $this->actAs( $staff );
        $list = $this->fetch();
        $this->assertSame( array( 'Shared with all staff' ), $this->names( $list ) );
        foreach ( array( 'id', 'name', 'owner_id', 'owner', 'visibility', 'group_id', 'in_menu', 'url', 'may_edit' ) as $key )
            $this->assertArrayHasKey( $key, $list[0], $key );
        $this->assertSame( 'ticketsystem/list/(query)/' . $list[0]['id'], $list[0]['url'] );
        $this->assertTrue( $list[0]['may_edit'] );

        // switched off: nothing, for staff as well
        $this->setIni( 'SavedQuerySettings', 'Enabled', 'disabled' );
        $this->assertSame( array(), $this->fetch() );
    }

    public function testFetchIsEmptyForAnonymous()
    {
        $staff = $this->staffUser( 'anon' );
        $this->view( $staff, 'Shared', array( 'visibility' => 'staff', 'in_menu' => 1 ) );
        $this->actAs( eZUser::fetch( eZUser::anonymousId() ) );
        $this->assertSame( array(), $this->fetch() );
        $this->assertSame( array(), ticketsystemFunctionCollection::savedQueries( true )['result'] );
    }

    public function testFetchMenuOnlyAndLimited()
    {
        $this->setIni( 'SavedQuerySettings', 'MaxInMenu', '2' );
        $staff = $this->staffUser( 'menu' );
        foreach ( array( 'Charlie', 'Alpha', 'Bravo' ) as $name )
            $this->view( $staff, $name, array( 'in_menu' => 1 ) );
        $this->view( $staff, 'Aardvark' );
        $this->actAs( $staff );
        $this->assertSame( array( 'Aardvark', 'Alpha', 'Bravo', 'Charlie' ), $this->names( $this->fetch() ) );
        $this->assertSame( array( 'Alpha', 'Bravo' ), $this->names( $this->fetch( true ) ) );
    }

    public function testFetchListsSharedViewsForGroupMembers()
    {
        $admin = $this->admin();
        $groups = array_map( 'intval', (array)$admin->groups() );
        $this->assertNotEmpty( $groups );
        $owner = $this->staffUser( 'gowner' );
        $this->view( $owner, 'For the group', array( 'visibility' => 'group', 'group_id' => $groups[0], 'in_menu' => 1 ) );
        $this->view( $owner, 'Private of the owner', array( 'in_menu' => 1 ) );

        $this->actAs( $admin );
        $list = $this->fetch( true );
        $this->assertSame( array( 'For the group' ), $this->names( $list ) );
        $this->assertSame( 'group', $list[0]['visibility'] );
        $this->assertSame( $groups[0], $list[0]['group_id'] );
        $this->assertSame( (int)$owner->attribute( 'contentobject_id' ), $list[0]['owner_id'] );

        // a staff member in none of the groups does not see it
        $outsider = $this->staffUser( 'gout' );
        $this->assertNotContains( $groups[0], array_map( 'intval', (array)$outsider->groups() ), 'the outsider is not in the group' );
        $this->actAs( $outsider );
        $this->assertSame( array(), $this->fetch( true ) );
    }

    /** The admin4 left menu of the tab, with the views marked for the menu as a group "Saved views", names washed. */
    public function testMenuNamesAreWashed()
    {
        $staff = $this->staffUser( 'wash' );
        $bad = $this->view( $staff, '<img src=x onerror=alert(1)>', array( 'in_menu' => 1 ) );
        $second = $this->view( $staff, 'Second', array( 'in_menu' => 1 ) );
        $this->view( $staff, 'Third', array( 'in_menu' => 1 ) );
        $this->view( $staff, 'Not in the menu' );
        $this->actAs( $staff );
        ticketsystemQuery::forget();

        $html = $this->renderMenu( 'ticketsystem/list/(query)/' . $second );
        $this->assertStringContainsString( 'id="ts-saved-views"', $html );
        $this->assertSame( 1, preg_match( '#<details class="a4-navgroup" id="ts-saved-views"[^>]*>\s*<summary class="a4-nav-title">Saved views</summary>(.*?)</details>#s', $html, $m ), 'the group' );
        $group = $m[1];
        $this->assertStringContainsString( '&lt;img', $group );
        $this->assertStringNotContainsString( '<img src=x', $html );
        $this->assertStringContainsString( 'ticketsystem/list/(query)/' . $bad . '"', $group );
        $this->assertSame( 1, preg_match( '#<a href="[^"]*ticketsystem/list/\(query\)/' . $second . '" aria-current="page">Second</a>#', $group ), 'the view shown is marked' );
        $this->assertStringContainsString( '>Third</a>', $group );
        $this->assertStringNotContainsString( 'Not in the menu', $html );
        $this->assertSame( 1, preg_match( '#<a href="[^"]*ticketsystem/queries">All saved views</a>#', $group ), 'the link to all views' );

        // switched off: no group
        $this->setIni( 'SavedQuerySettings', 'Enabled', 'disabled' );
        $this->assertStringNotContainsString( 'ts-saved-views', $this->renderMenu( 'ticketsystem/list' ) );
    }

    /** Renders the admin4 menu.tpl of the extension as the administration does, with the given menu address. */
    private function renderMenu( string $menuUri ): string
    {
        $site = eZINI::instance( 'site.ini' );
        $savedDesigns = $site->hasVariable( 'DesignSettings', 'AdditionalSiteDesignList' ) ? array( $site->variable( 'DesignSettings', 'AdditionalSiteDesignList' ) ) : null;
        $savedGlobals = array();
        foreach ( array( 'eZSiteBasics', 'eZOverrideTemplateCacheMap', 'eZTemplateDesignSetting', 'eZTemplateDesignResourceBases', 'eZCurrentAccess' ) as $name )
            $savedGlobals[$name] = array_key_exists( $name, $GLOBALS ) ? array( $GLOBALS[$name] ) : null;
        $overrides = new ReflectionProperty( 'eZTemplateDesignResource', 'overrideArrayCache' );
        try
        {
            $site->setVariable( 'DesignSettings', 'AdditionalSiteDesignList', array() );
            // its own override cache, not the one of the test's siteaccess
            $GLOBALS['eZSiteBasics']['no-cache-adviced'] = true;
            $GLOBALS['eZCurrentAccess'] = array( 'name' => 'ts_saved_views_menu_test', 'type' => 1 );
            unset( $GLOBALS['eZOverrideTemplateCacheMap'], $GLOBALS['eZTemplateDesignResourceBases'] );
            $GLOBALS['eZTemplateDesignSetting'] = array( 'site' => 'admin4' );
            $overrides->setValue( null, null );
            $tpl = eZTemplate::factory();
            $tpl->setVariable( 'uri_string', 'ticketsystem/list' );
            $tpl->setVariable( 'module_result', array( 'content_info' => array( 'persistent_variable' => array( 'ticketsystem_menu_uri' => $menuUri ) ) ) );
            $html = $tpl->fetch( dirname( __DIR__, 2 ) . '/design/admin4/templates/parts/ticketsystem/menu.tpl' );
            $this->assertSame( array(), $tpl->errorLog() );
            return $html;
        }
        finally
        {
            eZTemplate::resetInstance();
            if ( $savedDesigns === null )
                $site->removeSetting( 'DesignSettings', 'AdditionalSiteDesignList' );
            else
                $site->setVariable( 'DesignSettings', 'AdditionalSiteDesignList', $savedDesigns[0] );
            $overrides->setValue( null, null );
            foreach ( $savedGlobals as $name => $value )
                if ( $value === null )
                    unset( $GLOBALS[$name] );
                else
                    $GLOBALS[$name] = $value[0];
        }
    }
}
