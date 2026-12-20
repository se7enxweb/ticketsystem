<?php
/**
 * The stylesheets of the Bootstrap 5 frame: ticketsystem-bootstrap5.css uses only Bootstrap's own variables inside the
 * frame's wrapper; ticketsystem.css stays loaded and none of its frame rules reaches that wrapper; parts/open.tpl
 * requires the new file in the Bootstrap 5 branch only.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

use PHPUnit\Framework\TestCase;

class ticketsystemBootstrap5StylesheetTest extends TestCase
{
    private static function css( $name )
    {
        return preg_replace( '#/\*.*?\*/#s', '', file_get_contents( __DIR__ . '/../design/standard/stylesheets/' . $name ) );
    }

    /** @return string[] every selector of a stylesheet, at-rules unwrapped */
    private static function selectors( $css )
    {
        preg_match_all( '/([^{}@;]+)\{[^{}]*\}/', $css, $m );
        $out = array();
        foreach ( $m[1] as $group )
            foreach ( explode( ',', $group ) as $s )
                if ( trim( $s ) !== '' )
                    $out[] = trim( $s );
        return $out;
    }

    public function testTheNewStylesheetUsesBootstrapVariablesOnly()
    {
        $css = self::css( 'ticketsystem-bootstrap5.css' );
        $this->assertSame( 0, preg_match( '/#[0-9a-f]{3,8}\b|\brgba?\(|\bhsla?\(/i', $css ), 'no colour literal' );
        $this->assertStringNotContainsString( '--ts-', $css );
        $this->assertStringNotContainsString( 'prefers-color-scheme', $css );
        $this->assertStringContainsString( 'var(--bs-', $css );
        foreach ( self::selectors( $css ) as $s )
            $this->assertStringStartsWith( '.ts-bs', $s, $s );
    }

    public function testTheOwnStylesheetStaysLoadedAndKeepsToItsFrames()
    {
        $ini = file_get_contents( __DIR__ . '/../settings/design.ini.append.php' );
        $this->assertStringContainsString( "FrontendCSSFileList[]=ticketsystem.css\n", $ini );
        $this->assertStringNotContainsString( 'ticketsystem-bootstrap5.css', $ini, 'required by the frame, not loaded everywhere' );
        foreach ( self::selectors( self::css( 'ticketsystem.css' ) ) as $s )
        {
            // the icon masks and the 1.x content views have no frame wrapper; the Bootstrap 5 frame turns the masks off
            if ( preg_match( '/^\.ts-(icon|bi-[a-z0-9-]+|legacy-[a-z0-9-]+)\b/', $s ) || preg_match( '/^\.ts-app\b|^\.ktl-app\b/', $s ) )
                continue;
            $this->fail( "selector outside .ts-app/.ktl-app: $s" );
        }
        $this->assertMatchesRegularExpression( '/\.ts-bs \.ts-icon\s*\{[^}]*mask:\s*none/', self::css( 'ticketsystem-bootstrap5.css' ) );
    }

    /**
     * What a template requires (ezcss_require) reaches the page also on a view that sets its own persistent values
     * (the list sets the menu address): render() hands the template's persistent_variable on in content_info.
     */
    public function testRenderHandsOnTheTemplatesPersistentValues()
    {
        $src = file_get_contents( __DIR__ . '/../classes/ticketsystemview.php' );
        $this->assertStringContainsString( "\$tpl->setVariable( 'persistent_variable', array() );", $src );
        $this->assertStringContainsString( "\$result['content_info'] = array( 'persistent_variable' => \$persistent );", $src );
        $list = file_get_contents( __DIR__ . '/../modules/ticketsystem/list.php' );
        $this->assertSame( 0, preg_match( "/\\['content_info'\\]\\['persistent_variable'\\]\\s*=\\s*array/", $list ), 'the list adds to the values, it does not replace them' );
    }

    public function testOpenRequiresTheStylesheetInTheBootstrap5BranchOnly()
    {
        $open = preg_replace( '/\{\*.*?\*\}/s', '', file_get_contents( __DIR__ . '/../design/standard/templates/ticketsystem/parts/open.tpl' ) );
        $this->assertSame( 1, substr_count( $open, "ezcss_require( 'ticketsystem-bootstrap5.css' )" ) );
        $this->assertMatchesRegularExpression( "/\\{elseif \\\$ts_chrome\\|eq\\( 'bootstrap5' \\)\\}\\s*\\{ezcss_require\\( 'ticketsystem-bootstrap5\\.css' \\)\\}\\s*<div class=\"ts-bs container-xl py-4\" data-ts-app>/", $open );
        $close = file_get_contents( __DIR__ . '/../design/standard/templates/ticketsystem/parts/close.tpl' );
        $this->assertStringContainsString( "{elseif \$ts_chrome|eq( 'bootstrap5' )}", $close );
    }
    /**
     * Bootstrap's "small" also matches the ".small" rule of a classic site's own stylesheet (85 % or 10px in the
     * standard design), so in the own frame each element with it needs a ts-* class that sets its font size.
     */
    public function testSmallKeepsItsSizeInTheOwnFrame()
    {
        $css = self::css( 'ticketsystem.css' );
        $dir = __DIR__ . '/../design/standard/templates/ticketsystem';
        $files = array_merge( glob( $dir . '/*.tpl' ), glob( $dir . '/parts/*.tpl' ) );
        $checked = 0;
        foreach ( $files as $file )
        {
            preg_match_all( '/class="([^"{}]*)"/', file_get_contents( $file ), $m );
            foreach ( $m[1] as $list )
            {
                $classes = preg_split( '/\s+/', trim( $list ) );
                if ( !in_array( 'small', $classes, true ) )
                    continue;
                $sized = false;
                foreach ( preg_grep( '/^ts-/', $classes ) as $own )
                    if ( preg_match( '/\.ts-app \.' . preg_quote( $own, '/' ) . '\s*\{[^}]*font-size\s*:/', $css ) )
                        $sized = true;
                $this->assertTrue( $sized, basename( $file ) . ': class="' . $list . '" has no ts-* class with a font size' );
                $checked++;
            }
        }
        $this->assertGreaterThan( 0, $checked );
    }
}
