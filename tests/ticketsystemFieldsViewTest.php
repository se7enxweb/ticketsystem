<?php
/**
 * The custom fields page: module declaration, menu entry, templates and the order of token check and writes in the
 * view. File-only, no kernel.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

use PHPUnit\Framework\TestCase;

class ticketsystemFieldsViewTest extends TestCase
{
    private static function root()
    {
        return __DIR__ . '/..';
    }

    private static function moduleDefinition()
    {
        $load = function () {
            $ViewList = array();
            $FunctionList = array();
            include self::root() . '/modules/ticketsystem/module.php';
            return array( $ViewList, $FunctionList );
        };
        return $load();
    }

    public function testModuleDeclaresViewAndFunction()
    {
        list( $views, $functions ) = self::moduleDefinition();
        $this->assertArrayHasKey( 'fields', $views );
        $this->assertSame( 'fields.php', $views['fields']['script'] );
        $this->assertSame( 'ezticketsystemnavigationpart', $views['fields']['default_navigation_part'] );
        $this->assertSame( array( 'edit' => 'edit', 'queue' => 'queue' ), $views['fields']['unordered_params'] );
        $this->assertArrayHasKey( 'fields', $functions );
    }

    public function testMenuLinksFields()
    {
        $ini = file_get_contents( self::root() . '/settings/menu.ini.append.php' );
        $this->assertStringContainsString( "\nLinks[fields]=ticketsystem/fields\n", $ini );
        $this->assertStringContainsString( "\nPolicyList_fields[]=ticketsystem/manage\n", $ini );
        $this->assertMatchesRegularExpression( '/GroupLinks_manage\[\]=canned\nGroupLinks_manage\[\]=fields\n/', $ini );
        $this->assertStringContainsString( "ticketsystem/fields", file_get_contents( self::root() . '/settings/site.ini.append.php' ) );
    }

    public function testFieldTemplatesPostWithToken()
    {
        foreach ( array( 'admin4', 'standard' ) as $design )
        {
            $tpl = file_get_contents( self::root() . "/design/$design/templates/ticketsystem/fields.tpl" );
            $this->assertStringContainsString( '$ts_token_field', $tpl, $design );
            foreach ( array( 'FieldSave', 'FieldDelete', 'FieldRetire', 'FieldRestore', 'FieldFilter' ) as $button )
                $this->assertStringContainsString( 'name="' . $button . '"', $tpl, "$design $button" );
        }
    }

    public function testViewChecksTokenBeforeAnyWrite()
    {
        $src = file_get_contents( self::root() . '/modules/ticketsystem/fields.php' );
        $token = strpos( $src, 'ticketsystemFormToken::valid' );
        $this->assertNotFalse( $token );
        $first = PHP_INT_MAX;
        foreach ( array( '->save(', '->delete(', '->retire(' ) as $call )
        {
            $at = strpos( $src, $call );
            $this->assertNotFalse( $at, $call );
            $first = min( $first, $at );
        }
        $this->assertLessThan( $first, $token );
    }

    public function testSettingsTabsLinkTheFieldsPage()
    {
        foreach ( array( 'admin4', 'standard' ) as $design )
            $this->assertStringContainsString( 'ticketsystem/fields', file_get_contents( self::root() . "/design/$design/templates/ticketsystem/settings.tpl" ), $design );
    }
}
