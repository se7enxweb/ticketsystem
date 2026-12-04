<?php
/**
 * Guard for the admin4 templates of ticketsystem: every form there posts the same buttons and fields as the record in
 * tests/fixtures/admin4-submit-fields.json, so moving a template or changing its markup cannot drop or rename a field
 * a module action reads.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

use PHPUnit\Framework\TestCase;

class ticketsystemAdmin4TemplatesTest extends TestCase
{
    /**
     * The submit and plain buttons of a template, in source order. Template comments are removed first; a tag may
     * contain {...} template code with a ">" inside. A <button> without type or with type="submit" and an <input> with
     * type="submit" or "image" are submit controls; type="button" (button or input) goes to 'button'. 'disabled' is
     * true when the word stands in the tag outside a quoted value, also inside a {if} block (raw presence).
     *
     * @return array{submit: array, button: array} each entry: name, value (raw text), form, disabled
     */
    public static function controls( string $source ): array
    {
        $source = preg_replace( '/\{\*.*?\*\}/s', '', $source );
        $out = array( 'submit' => array(), 'button' => array() );
        $tc = '(?<tc>\{(?:[^{}]|(?&tc))*\})';
        preg_match_all( '/<(?:button|input)\b(?:[^>{]|' . $tc . ')*>/i', $source, $m );
        foreach ( $m[0] as $tag )
        {
            $isButton = stripos( $tag, '<button' ) === 0;
            $type = self::attribute( $tag, 'type' );
            $type = $type === null ? null : strtolower( $type );
            if ( $isButton )
                $kind = ( $type === null || $type === 'submit' ) ? 'submit' : ( $type === 'button' ? 'button' : null );
            else
                $kind = in_array( $type, array( 'submit', 'image' ), true ) ? 'submit' : ( $type === 'button' ? 'button' : null );
            if ( $kind === null )
                continue;
            $bare = preg_replace( '/"[^"]*"|\'[^\']*\'/', '""', $tag );
            $out[$kind][] = array(
                'name' => (string) self::attribute( $tag, 'name' ),
                'value' => (string) self::attribute( $tag, 'value' ),
                'form' => (string) self::attribute( $tag, 'form' ),
                'disabled' => (bool) preg_match( '/(?<![\w-])disabled(?![\w-])/i', $bare ),
            );
        }
        return $out;
    }

    private static function attribute( string $tag, string $name ): ?string
    {
        if ( preg_match( '/\s' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $m ) )
            return $m[2] ?? $m[1];
        return null;
    }

    public function testControlsReadsAButton()
    {
        $src = '{* <button name="gone">x</button> *}<button type="submit" class="a4-btn" name="X" value="{\'L\'|i18n( $t )}">L</button>';
        $this->assertSame(
            array( 'submit' => array( array( 'name' => 'X', 'value' => '{\'L\'|i18n( $t )}', 'form' => '', 'disabled' => false ) ), 'button' => array() ),
            self::controls( $src )
        );
    }

    public function testControlsSortsInputsAndPlainButtons()
    {
        $src = '<input type="text" name="q"><input type="submit" name="S" value="Go" disabled><button type="button" form="f">b</button>'
             . '<button name="B" {if $x}disabled{/if}>{if $a>1}y{/if}</button>';
        $c = self::controls( $src );
        $this->assertSame( array( 'S', 'B' ), array_column( $c['submit'], 'name' ) );
        $this->assertSame( array( true, true ), array_column( $c['submit'], 'disabled' ) );
        $this->assertSame( array( 'f' ), array_column( $c['button'], 'form' ) );
    }

    /** @return string[] key (path below templates/) => file of the classic admin design */
    private static function templateKeys(): array
    {
        $out = array();
        $root = __DIR__ . '/../design';
        foreach ( array( 'admin4' ) as $design )
        {
            foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( "$root/$design/templates", FilesystemIterator::SKIP_DOTS ) ) as $f )
                if ( substr( $f->getFilename(), -4 ) === '.tpl' )
                    $out[substr( $f->getPathname(), strlen( "$root/$design/templates/" ) )] = true;
        }
        ksort( $out );
        return array_keys( $out );
    }

    /** Template, label and the admin4 icon its button carries; labels without a row, or whose icon the kernel lacks, are not listed. */
    const ICONS = array(
        array( 'ticketsystem/import.tpl', 'Store the export', 'floppy' ),
        array( 'ticketsystem/import.tpl', 'Run the import', 'upload' ),
        array( 'ticketsystem/time.tpl', 'Show', 'search' ),
        array( 'ticketsystem/time.tpl', 'Download CSV', 'download' ),
        array( 'ticketsystem/reports.tpl', 'Show', 'search' ),
        array( 'ticketsystem/reports.tpl', 'Download CSV', 'download' ),
        array( 'ticketsystem/canned.tpl', 'Back to the list', 'arrow-left' ),
        array( 'ticketsystem/canned.tpl', 'Save', 'floppy' ),
        array( 'ticketsystem/canned.tpl', 'Cancel', 'x-lg' ),
        array( 'ticketsystem/canned.tpl', 'Show', 'search' ),
        array( 'ticketsystem/canned.tpl', 'New canned reply', 'plus-lg' ),
        array( 'ticketsystem/canned.tpl', 'Change', 'pencil' ),
        array( 'ticketsystem/canned.tpl', 'Delete', 'trash' ),
        array( 'ticketsystem/queries.tpl', 'Back to the list', 'arrow-left' ),
        array( 'ticketsystem/queries.tpl', 'Save', 'floppy' ),
        array( 'ticketsystem/queries.tpl', 'Cancel', 'x-lg' ),
        array( 'ticketsystem/queries.tpl', 'New view', 'plus-lg' ),
        array( 'ticketsystem/queries.tpl', 'Change', 'pencil' ),
        array( 'ticketsystem/queries.tpl', 'Delete', 'trash' ),
        array( 'ticketsystem/fields.tpl', 'Back to the list', 'arrow-left' ),
        array( 'ticketsystem/fields.tpl', 'Save', 'floppy' ),
        array( 'ticketsystem/fields.tpl', 'Cancel', 'x-lg' ),
        array( 'ticketsystem/fields.tpl', 'Show', 'search' ),
        array( 'ticketsystem/fields.tpl', 'New field', 'plus-lg' ),
        array( 'ticketsystem/fields.tpl', 'Change', 'pencil' ),
        array( 'ticketsystem/fields.tpl', 'Retire', 'archive' ),
        array( 'ticketsystem/fields.tpl', 'Restore', 'arrow-counterclockwise' ),
        array( 'ticketsystem/fields.tpl', 'Delete', 'trash' ),
        array( 'ticketsystem/search.tpl', 'Search', 'search' ),
        array( 'ticketsystem/search.tpl', 'Previous', 'chevron-left' ),
        array( 'ticketsystem/search.tpl', 'Next', 'chevron-right' ),
        array( 'ticketsystem/list.tpl', 'Filter', 'search' ),
        array( 'ticketsystem/list.tpl', 'Reset', 'arrow-counterclockwise' ),
        array( 'ticketsystem/list.tpl', 'Newer', 'chevron-left' ),
        array( 'ticketsystem/list.tpl', 'Older', 'chevron-right' ),
        array( 'ticketsystem/new.tpl', 'Cancel', 'x-lg' ),
        array( 'ticketsystem/view.tpl', 'Set status', 'check-lg' ),
        array( 'ticketsystem/view.tpl', 'Mark as solved', 'check-circle-fill' ),
        array( 'ticketsystem/view.tpl', 'Reopen the ticket', 'arrow-counterclockwise' ),
        array( 'ticketsystem/view.tpl', 'Take it', 'link-45deg' ),
        array( 'ticketsystem/view.tpl', 'Assign', 'link-45deg' ),
        array( 'ticketsystem/view.tpl', 'Set priority', 'check-lg' ),
        array( 'ticketsystem/view.tpl', 'Move', 'arrows-move' ),
        array( 'ticketsystem/view.tpl', 'Save the fields', 'floppy' ),
        array( 'ticketsystem/view.tpl', 'Save the note', 'floppy' ),
        array( 'ticketsystem/view.tpl', 'Send the reply', 'envelope' ),
        array( 'ticketsystem/view.tpl', 'Send the rating', 'envelope' ),
        array( 'ticketsystem/view.tpl', 'Follow', 'bell' ),
        array( 'ticketsystem/view.tpl', 'Remove', 'trash' ),
        array( 'ticketsystem/view.tpl', 'Add as watcher', 'plus-lg' ),
        array( 'ticketsystem/view.tpl', 'Add', 'plus-lg' ),
        array( 'ticketsystem/parts/admin_open.tpl', 'New ticket', 'plus-lg' ),
    );

    /** @return string[] contents of all admin4 templates, keyed by path relative to design/admin4/templates */
    private static function templateSources(): array
    {
        $out = array();
        foreach ( self::templateKeys() as $key )
            $out[$key] = file_get_contents( __DIR__ . '/../design/admin4/templates/' . $key );
        return $out;
    }

    public function testButtonsCarryTheirIcon()
    {
        $tc = '(?<tc>\{(?:[^{}]|(?&tc))*\})';
        foreach ( self::ICONS as list( $template, $label, $icon ) )
        {
            $source = preg_replace( '/\{\*.*?\*\}/s', '', file_get_contents( __DIR__ . '/../design/admin4/templates/' . $template ) );
            $span = '<span class="a4-icon a4-bi-' . $icon . '" aria-hidden="true"></span>';
            preg_match_all( '/<(?<el>button|a)\b(?:[^>{]|' . $tc . ')*>(?<inner>.*?)<\/(?P=el)>/s', $source, $m );
            $found = 0;
            foreach ( $m['inner'] as $inner )
            {
                if ( !preg_match( '/^(?:<span class="a4-icon[^>]*><\/span>)?\{\'' . preg_quote( $label, '/' ) . '\'\|i18n/', $inner ) )
                    continue;
                $found++;
                $this->assertStringStartsWith( $span, $inner, "$template: '$label'" );
            }
            $this->assertGreaterThan( 0, $found, "$template: no button labelled '$label'" );
        }
    }

    public function testIconsAreDefinedByTheKernel()
    {
        $css = dirname( __DIR__, 3 ) . '/design/admin4/stylesheets/components.css';
        if ( !is_file( $css ) )
            $this->markTestSkipped( "kernel admin4 stylesheet not found at $css" );
        preg_match_all( '/\.a4-bi-([a-z0-9-]+)/', file_get_contents( $css ), $m );
        $defined = array_flip( $m[1] );
        $used = array();
        foreach ( self::templateSources() as $key => $src )
        {
            preg_match_all( '/a4-bi-([a-z0-9-]+)/', $src, $u );
            foreach ( $u[1] as $name )
                $used[$name] = $key;
        }
        $this->assertNotEmpty( $used );
        foreach ( $used as $name => $key )
            $this->assertArrayHasKey( $name, $defined, "a4-bi-$name in $key has no rule in the kernel stylesheet" );
    }

    public function testNoInputButtons()
    {
        foreach ( self::templateSources() as $key => $src )
            $this->assertDoesNotMatchRegularExpression( '/<input\b[^>]*\ba4-btn\b/i', $src, $key );
    }

    public function testNoClassicDesign()
    {
        $this->assertDirectoryDoesNotExist( __DIR__ . '/../design/admin' );
    }

    public function testFormsPostTheSameFields()
    {
        $record = json_decode( file_get_contents( __DIR__ . '/fixtures/admin4-submit-fields.json' ), true );
        $this->assertGreaterThan( 10, count( $record ) );
        $this->assertSame( array_keys( $record ), self::templateKeys(), 'templates and record list the same files' );
        foreach ( $record as $key => $expected )
        {
            $file = __DIR__ . '/../design/admin4/templates/' . $key;
            $this->assertFileExists( $file );
            $this->assertSame( $expected, self::controls( file_get_contents( $file ) ), $key );
        }
    }

    public function testCustomerIconsHaveRuleAndFile()
    {
        $css = file_get_contents( __DIR__ . '/../design/standard/stylesheets/ticketsystem.css' );
        preg_match_all( '/\.ts-bi-([a-z0-9-]+)\s*\{\s*-webkit-mask-image:\s*url\(\'\.\.\/images\/bootstrap-icons\/\1\.svg\'\);\s*mask-image:\s*url\(\'\.\.\/images\/bootstrap-icons\/\1\.svg\'\);/', $css, $m );
        $rules = $m[1];
        $this->assertCount( 19, $rules );
        $dir = __DIR__ . '/../design/standard/images/bootstrap-icons';
        $this->assertFileExists( "$dir/LICENSE" );
        $files = array();
        foreach ( glob( "$dir/*.svg" ) as $file )
        {
            $files[] = basename( $file, '.svg' );
            $svg = file_get_contents( $file );
            $this->assertStringStartsWith( '<svg', $svg, $file );
            $this->assertStringContainsString( 'viewBox="0 0 16 16"', $svg, $file );
        }
        sort( $rules );
        sort( $files );
        $this->assertSame( $rules, $files, 'one rule per shipped SVG and one SVG per rule' );

        $used = array();
        foreach ( glob( __DIR__ . '/../design/standard/{templates,override/templates}/{,*/,*/*/,*/*/*/}*.tpl', GLOB_BRACE ) as $tpl )
        {
            preg_match_all( '/\bts-bi-([a-z0-9-]+)/', file_get_contents( $tpl ), $u );
            foreach ( $u[1] as $name )
                $used[$name] = basename( $tpl );
        }
        $this->assertNotEmpty( $used, 'the customer templates use icons' );
        foreach ( $used as $name => $tpl )
            $this->assertContains( $name, $rules, "ts-bi-$name in $tpl has no rule" );
        foreach ( $rules as $name )
            $this->assertArrayHasKey( $name, $used, "ts-bi-$name is shipped but no template uses it" );
    }

    public function testNoFontAwesomeInCustomerTemplates()
    {
        $files = glob( __DIR__ . '/../design/standard/{templates,override/templates}/{,*/,*/*/,*/*/*/}*.tpl', GLOB_BRACE );
        $this->assertNotEmpty( $files );
        foreach ( $files as $tpl )
            $this->assertDoesNotMatchRegularExpression( '/\bfa-(?:solid|regular|brands|[a-z0-9-]+)\b/', file_get_contents( $tpl ), basename( $tpl ) );
    }

    /** Two templates of the classic content-edit frame predate the guard and still carry an inline handler or an inline script block; the guard skips them (design D6a). */
    private const LEGACY_INLINE = array( 'design/standard/override/templates/edit_ticket.tpl', 'design/standard/templates/ticketsystem/ticketsystem.tpl' );

    public function testNoJqueryAndNoInlineScriptOrStyle()
    {
        $root = dirname( __DIR__ );
        $js = glob( "$root/design/*/javascript/*.js" );
        $this->assertNotEmpty( $js );
        foreach ( $js as $file )
            $this->assertDoesNotMatchRegularExpression( '/jquery|\$\(|\$\./i', file_get_contents( $file ), basename( $file ) );

        $tpl = array();
        foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( "$root/design", FilesystemIterator::SKIP_DOTS ) ) as $f )
            if ( $f->getExtension() === 'tpl' )
                $tpl[] = $f->getPathname();
        $this->assertNotEmpty( $tpl );
        $checked = 0;
        foreach ( $tpl as $file )
        {
            $rel = substr( $file, strlen( $root ) + 1 );
            $src = preg_replace( '/\{\*.*?\*\}/s', '', file_get_contents( $file ) );
            $this->assertDoesNotMatchRegularExpression( '/jquery|\$\(|\$\./i', $src, $rel );
            if ( in_array( $rel, self::LEGACY_INLINE, true ) )
                continue;
            $checked++;
            $this->assertDoesNotMatchRegularExpression( '/\son[a-z]+\s*=|<style\b|<script\b(?![^>]*\ssrc=)|\sstyle\s*=/i', $src, $rel );
        }
        $this->assertGreaterThan( 45, $checked );
        foreach ( self::LEGACY_INLINE as $rel )
            $this->assertFileExists( "$root/$rel" );
    }
}
