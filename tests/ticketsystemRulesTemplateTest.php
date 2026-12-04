<?php
/**
 * The ticket view templates offer the statuses and fields the rules allow: the status selects iterate the variables of
 * ticketsystemView::ruleVariables(), the priority, queue and assignee blocks sit inside a check of their field right,
 * and no template carries inline CSS.
 *
 * @copyright Copyright (C) 2026 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

use PHPUnit\Framework\TestCase;

class ticketsystemRulesTemplateTest extends TestCase
{
    const DESIGNS = array( 'admin4', 'standard' );

    private function template( $design )
    {
        $file = __DIR__ . '/../design/' . $design . '/templates/ticketsystem/view.tpl';
        $this->assertFileExists( $file );
        return preg_replace( '/\{\*.*?\*\}/s', '', file_get_contents( $file ) );
    }

    /** The select with this name attribute, as markup. */
    private function select( $src, $name )
    {
        $this->assertSame( 1, preg_match( '/<select[^>]*name="' . $name . '".*?<\/select>/s', $src, $m ), "select $name" );
        return $m[0];
    }

    public function testStatusSelectsUseStaffChoices()
    {
        foreach ( self::DESIGNS as $design )
        {
            $src = $this->template( $design );
            $this->assertMatchesRegularExpression( '/<select[^>]*id="ts-set-status".*?foreach \$staff_choices as/s', $src, $design );
            $this->assertMatchesRegularExpression( '/<select[^>]*id="ts-reply-status".*?foreach \$reply_choices as/s', $src, $design );
            $this->assertStringContainsString( '$may_set_status', $src, $design );
            $this->assertStringContainsString( '$may_resolve', $src, $design );
            $this->assertStringContainsString( '$may_reopen', $src, $design );
        }
    }

    /** The conditions of the {if} blocks still open at a position of the template. */
    private function openConditions( $src, $pos )
    {
        $stack = array();
        preg_match_all( '/\{(if\b[^}]*|\/if)\}/', substr( $src, 0, $pos ), $m );
        foreach ( $m[1] as $tag )
        {
            if ( $tag === '/if' )
                array_pop( $stack );
            else
                $stack[] = $tag;
        }
        return implode( ' ', $stack );
    }

    public function testHiddenFieldsAreGuarded()
    {
        $places = array(
            'priority' => array( 'id="ts-priority-select"', 'id="ts-priority-value"' ),
            'queue' => array( 'id="ts-queue-select"', 'id="ts-queue-value"' ),
            'assignee' => array( 'id="ts-assignee-select"', 'id="ts-assignee"' ),
        );
        foreach ( self::DESIGNS as $design )
        {
            $src = $this->template( $design );
            foreach ( $places as $field => $ids )
                foreach ( $ids as $id )
                {
                    $pos = strpos( $src, $id );
                    if ( $pos === false )
                        continue; // the site's design has no control or value element with this id
                    $this->assertStringContainsString( "\$field_rights.$field", $this->openConditions( $src, $pos ), "$design $id is not inside a check of its field right" );
                }
            $this->assertStringContainsString( "'hidden'", $src, $design );
            $this->assertStringContainsString( "'required'", $src, $design );
            if ( $design === 'admin4' )
                $this->assertStringContainsString( "'readonly'", $src, $design );
        }
        // the site's design shows the category and priority in its facts list, the assignee in the work card
        $standard = $this->template( 'standard' );
        foreach ( array( 'Category' => 'queue', 'Priority' => 'priority', 'Assigned to' => 'assignee' ) as $label => $field )
        {
            $pos = strpos( $standard, "<dt>{'$label'|i18n" );
            $this->assertNotFalse( $pos, $label );
            $this->assertStringContainsString( "\$field_rights.$field", $this->openConditions( $standard, $pos + 3 ) . substr( $standard, strrpos( substr( $standard, 0, $pos ), '{if' ), $pos - strrpos( substr( $standard, 0, $pos ), '{if' ) ), "standard $label" );
        }
    }

    public function testHeaderLeavesOutAHiddenQueue()
    {
        $src = $this->template( 'admin4' );
        $this->assertSame( 1, preg_match( '/admin_open\.tpl[^\n]*/', $src, $m ) );
        $this->assertStringContainsString( "\$field_rights.queue", $m[0] );
    }

    public function testAccountAndOpenedByStayWhenTheAssigneeIsHidden()
    {
        $src = $this->template( 'admin4' );
        foreach ( array( "<dt>{'Account'|i18n", "<dt>{'Opened by'|i18n" ) as $needle )
        {
            $cond = $this->openConditions( $src, strpos( $src, $needle ) );
            $this->assertStringContainsString( '$is_staff', $cond );
            $this->assertStringNotContainsString( 'field_rights', $cond, $needle );
        }
    }

    public function testNoInlineStyle()
    {
        foreach ( self::DESIGNS as $design )
            $this->assertSame( 0, ticketsystemAdminStylingTest::inlineCssCount( file_get_contents( __DIR__ . '/../design/' . $design . '/templates/ticketsystem/view.tpl' ) ), $design );
    }

    public function testNewFormGuardsQueueAndPriority()
    {
        foreach ( self::DESIGNS as $design )
        {
            $file = __DIR__ . '/../design/' . $design . '/templates/ticketsystem/new.tpl';
            $this->assertFileExists( $file );
            $src = preg_replace( '/\{\*.*?\*\}/s', '', file_get_contents( $file ) );
            foreach ( array( 'queue' => 'ts-category', 'priority' => 'ts-priority' ) as $field => $id )
            {
                $pos = strpos( $src, 'id="' . $id . '"' );
                $this->assertNotFalse( $pos, "$design $id" );
                $cond = $this->openConditions( $src, $pos );
                $this->assertStringContainsString( "\$field_rights.$field", $cond, "$design $id is not inside a check of its field right" );
                // a read-only value is text, not a control
                $this->assertStringContainsString( 'id="' . $id . '-readonly"', $src, $design );
            }
            foreach ( array( 'queue' => array( 'ts-category', 'select' ), 'priority' => array( 'ts-priority', 'select' ) ) as $field => $ids )
            {
                $wrap = strpos( $src, "{if \$field_rights.$field|ne( 'hidden' )}" );
                $else = strpos( $src, "{if \$field_rights.$field|eq( 'readonly' )}" );
                $this->assertNotFalse( $wrap, "$design $field is not wrapped in a hidden check" );
                $this->assertNotFalse( $else, "$design $field has no readonly branch" );
                $readonly = strpos( $src, 'id="' . $ids[0] . '-readonly"', $else );
                $elsePos = strpos( $src, '{else}', $else );
                $selectPos = strpos( $src, '<select', $else );
                $this->assertLessThan( $elsePos, $readonly, "$design $field: the text comes before {else}" );
                $this->assertLessThan( $selectPos, $elsePos, "$design $field: the control comes after {else}" );
                $this->assertGreaterThan( $wrap, $else, $design );
                $this->assertStringNotContainsString( '<select', substr( $src, $else, $elsePos - $else ), "$design $field: no control in the readonly branch" );
            }
            // the refresh button only makes sense while the queue can be chosen
            $guard = "{if and( \$fields_any, \$field_rights.queue|ne( 'readonly' ), \$field_rights.queue|ne( 'hidden' ) )}";
            $this->assertMatchesRegularExpression( '/' . preg_quote( $guard, '/' ) . '<button[^>]*TicketFieldsRefresh/', $src, $design );
            foreach ( array( "'hidden'", "'readonly'", "'required'" ) as $mode )
                $this->assertStringContainsString( $mode, $src, $design );
            $this->assertSame( 0, ticketsystemAdminStylingTest::inlineCssCount( file_get_contents( $file ) ), $design );
        }
    }
    /** @return string source of the rules page template of a design, comments removed */
    private function rulesPage( $design )
    {
        $file = __DIR__ . '/../design/' . $design . '/templates/ticketsystem/rules.tpl';
        $this->assertFileExists( $file );
        return preg_replace( '/\{\*.*?\*\}/s', '', file_get_contents( $file ) );
    }

    public function testRulesTemplatesCarryTheFormToken()
    {
        foreach ( self::DESIGNS as $design )
        {
            $src = $this->rulesPage( $design );
            $n = preg_match_all( '/<form method="post"|<form [^>]*method="post"/', $src );
            $this->assertGreaterThanOrEqual( 5, $n, "$design: the forms of the page (seed, reset, matrix, fields, stale)" );
            foreach ( preg_split( '/(?=<form\b)/', $src ) as $i => $chunk )
            {
                if ( $i === 0 )
                    continue;
                $form = substr( $chunk, 0, strpos( $chunk, '</form>' ) ?: strlen( $chunk ) );
                $this->assertStringContainsString( 'name="{$ts_token_field|wash}" value="{$ts_token|wash}"', $form, "$design: a form without the token field" );
            }
        }
    }

    public function testRulesTemplatesWashOutput()
    {
        foreach ( self::DESIGNS as $design )
        {
            $src = $this->rulesPage( $design );
            $this->assertGreaterThan( 20, preg_match_all( '/\{(?:\$|concat\()[^{}]*\}/', $src, $m ), $design );
            foreach ( $m[0] as $out )
                if ( strpos( $out, '|ezurl' ) === false )
                    $this->assertMatchesRegularExpression( '/\|wash\}$/', $out, "$design: $out is not washed" );
        }
    }

    public function testRulesTemplatesHaveNoInlineStyleOrHandler()
    {
        foreach ( self::DESIGNS as $design )
        {
            $src = $this->rulesPage( $design );
            $this->assertSame( 0, ticketsystemAdminStylingTest::inlineCssCount( file_get_contents( __DIR__ . '/../design/' . $design . '/templates/ticketsystem/rules.tpl' ) ), $design );
            $this->assertDoesNotMatchRegularExpression( '/\son[a-z]+\s*=|<script\b|jquery/i', $src, $design );
        }
    }

    public function testRulesTemplatesShowBothSections()
    {
        foreach ( self::DESIGNS as $design )
        {
            $src = $this->rulesPage( $design );
            $this->assertStringContainsString( "ticketsystem/rules/', \$section", $src, "$design: the chooser links keep the section" );
            $this->assertStringContainsString( 'name="RulesSaveFields"', $src, $design );
            $this->assertStringContainsString( 'name="FieldMode[{$tsF', $src, $design );
            $this->assertStringContainsString( '$section|eq( \'fields\' )', $src, $design );
            $this->assertStringContainsString( 'name="RulesRemoveStale"', $src, $design );
        }
    }

    public function testAdmin4RulesButtonsAreIconButtons()
    {
        $src = $this->rulesPage( 'admin4' );
        $css = file_get_contents( __DIR__ . '/../../../design/admin4/stylesheets/components.css' );
        $this->assertSame( 0, preg_match( '/<input[^>]*type="(submit|button|image)"/', $src ) );
        $this->assertSame( 0, preg_match( '/<a[^>]*class="a4-btn/', $src ) );
        $this->assertGreaterThanOrEqual( 5, preg_match_all( '/<button\b[^>]*>(.*?)<\/button>/s', $src, $m ) );
        foreach ( $m[1] as $inner )
        {
            $this->assertMatchesRegularExpression( '/^<span class="a4-icon a4-bi-([a-z0-9-]+)" aria-hidden="true"><\/span>/', $inner );
            preg_match( '/a4-bi-([a-z0-9-]+)/', $inner, $icon );
            $this->assertStringContainsString( '.a4-bi-' . $icon[1] . ' {', $css, "{$icon[1]} is not defined by the kernel" );
        }
    }

    public function testSettingsPagesLinkToTheRulesPageForItsHolders()
    {
        foreach ( self::DESIGNS as $design )
        {
            $src = preg_replace( '/\{\*.*?\*\}/s', '', file_get_contents( __DIR__ . '/../design/' . $design . '/templates/ticketsystem/settings.tpl' ) );
            $this->assertMatchesRegularExpression( '/\{if \$ts_admin\.may_rules\}.*?ticketsystem\/rules\/transitions/s', $src, $design );
        }
    }

    public function testTheRulesViewChecksThePolicyBeforeAnythingElse()
    {
        $src = file_get_contents( __DIR__ . '/../modules/ticketsystem/rules.php' );
        $guard = strpos( $src, "ticketsystemView::guard( \$Module, 'rules'" );
        $this->assertNotFalse( $guard );
        $this->assertLessThan( strpos( $src, 'REQUEST_METHOD' ), $guard, 'the guard comes before any POST is read' );
        $this->assertLessThan( strpos( $src, 'new ticketsystemRulesAdmin' ), $guard );
        $module = file_get_contents( __DIR__ . '/../modules/ticketsystem/module.php' );
        $this->assertMatchesRegularExpression( "/\\\$ViewList\\['rules'\\].*?'functions' => array\\( 'rules' \\)/s", $module );
        $this->assertStringContainsString( "\$FunctionList['rules']", $module );
    }
}
