{* ticketsystem/queries in the administration (doc/saved-queries.md, doc/views.md): the saved views the user sees and
   the form of one (name and sharing, filters, custom fields, columns, sort and page size).
   Input: $queries (id, name, owner, own, visibility, group, group_missing, in_menu, url, may_edit), $edit, $values
   (id, name, visibility, group_id, in_menu, filter, fields, columns, sort, order, limit), $field_errors, $spec
   (filters, columns, page_sizes), $fields (identifier, name, type, choices), $sort_labels, $groups, $visibilities,
   $shared_note (a stored sharing the user may no longer choose), $is_staff, the form token. Only the shared admin components (.a4-*). *}
{def $tsI = 'extension/ticketsystem'
     $tsV = ''
     $tsE = ''}
{include uri='design:ticketsystem/parts/admin_open.tpl' title='Saved views'|i18n( $tsI )
         sub='Ticket lists kept under a name: their filters, columns, sort and page size. A view always shows only the tickets the person opening it may read.'|i18n( $tsI )}

{if $edit}
<section class="a4-card" aria-labelledby="ts-query-form-h">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-query-form-h">{if $values.id}{'Change the view'|i18n( $tsI )}{else}{'New view'|i18n( $tsI )}{/if}</h2>
        <div class="a4-card-actions"><a class="a4-btn a4-btn-small a4-btn-ghost" href={'ticketsystem/queries'|ezurl}><span class="a4-icon a4-bi-arrow-left" aria-hidden="true"></span>{'Back to the list'|i18n( $tsI )}</a></div></div>
    <div class="a4-card-body">
    <form class="a4-form is-wide" method="post" action={'ticketsystem/queries'|ezurl} id="ts-query-form">
        <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
        <input type="hidden" name="QueryID" value="{$values.id|int}" />

        <fieldset class="a4-stack" id="ts-q-sharing"><legend class="a4-h3">{'Name and sharing'|i18n( $tsI )}</legend>
        <div class="a4-field a4-field-wide{if is_set( $field_errors.name )} a4-field-error{/if}"><label for="ts-q-name">{'Name'|i18n( $tsI )}</label>
            <input class="a4-input" type="text" id="ts-q-name" name="QueryName" maxlength="100" required="required" value="{$values.name|wash}"{if is_set( $field_errors.name )} aria-invalid="true" aria-describedby="ts-q-name-e"{/if} />
            {if is_set( $field_errors.name )}<p class="a4-bad-text" id="ts-q-name-e">{$field_errors.name|i18n( $tsI )|wash}</p>{/if}</div>
        <div class="a4-grid is-narrow">
            {if $visibilities|count|gt( 1 )}
            <div class="a4-field{if is_set( $field_errors.visibility )} a4-field-error{/if}"><label for="ts-q-visibility">{'Who sees it'|i18n( $tsI )}</label>
                <select class="a4-input" id="ts-q-visibility" name="QueryVisibility"{if is_set( $field_errors.visibility )} aria-invalid="true" aria-describedby="ts-q-visibility-e"{/if}>
                {foreach $visibilities as $tsK => $tsL}<option value="{$tsK|wash}"{if $values.visibility|eq( $tsK )} selected="selected"{/if}>{$tsL|i18n( $tsI )|wash}</option>{/foreach}</select>
                {if is_set( $field_errors.visibility )}<p class="a4-bad-text" id="ts-q-visibility-e">{$field_errors.visibility|i18n( $tsI )|wash}</p>{/if}
                {if $shared_note}<p class="a4-help" id="ts-q-shared-note">{'This view is shared with %who. You may no longer share it this way: choose "Only me" to keep it, or delete it.'|i18n( $tsI,, hash( '%who', $shared_note|i18n( $tsI ) ) )|wash}</p>{/if}
            </div>
            {else}
            <div class="a4-field"><p class="a4-help">{'Only for you.'|i18n( $tsI )}</p>
                {if is_set( $field_errors.visibility )}<p class="a4-bad-text" id="ts-q-visibility-e">{$field_errors.visibility|i18n( $tsI )|wash}</p>{/if}</div>
            {/if}
            {if $groups|count}
            <div class="a4-field{if is_set( $field_errors.group_id )} a4-field-error{/if}"><label for="ts-q-group">{'Group (when shared with a group)'|i18n( $tsI )}</label>
                <select class="a4-input" id="ts-q-group" name="QueryGroup"{if is_set( $field_errors.group_id )} aria-invalid="true" aria-describedby="ts-q-group-e"{/if}><option value="">&ndash;</option>
                {foreach $groups as $tsK => $tsL}<option value="{$tsK|wash}"{if $values.group_id|eq( $tsK )} selected="selected"{/if}>{$tsL|wash}</option>{/foreach}</select>
                {if is_set( $field_errors.group_id )}<p class="a4-bad-text" id="ts-q-group-e">{$field_errors.group_id|i18n( $tsI )|wash}</p>{/if}</div>
            {/if}
        </div>
        <label class="a4-check"><input type="checkbox" name="QueryInMenu" value="1" id="ts-q-menu"{if $values.in_menu} checked="checked"{/if} /> <span>{'Show in the left menu'|i18n( $tsI )}</span></label>
        </fieldset>

        <fieldset class="a4-stack" id="ts-q-filters"><legend class="a4-h3">{'Filters'|i18n( $tsI )}</legend>
        <div class="a4-grid is-narrow">
        {foreach $spec.filters as $tsK => $tsF}
            {set $tsV = first_set( $values.filter[$tsK], '' )
                 $tsE = concat( 'filter.', $tsK )}
            <div class="a4-field{if is_set( $field_errors[$tsE] )} a4-field-error{/if}"><label for="ts-q-f-{$tsK|wash}">{$tsF.label|i18n( $tsI )|wash}</label>
            {if or( $tsF.type|eq( 'enum' ), $tsF.type|eq( 'assignee' ) )}
                <select class="a4-input" id="ts-q-f-{$tsK|wash}" name="QueryFilter[{$tsK|wash}]"><option value="">{'Any'|i18n( $tsI )}</option>
                {if $tsF.type|eq( 'assignee' )}<option value="me"{if $tsV|eq( 'me' )} selected="selected"{/if}>{'Me'|i18n( $tsI )}</option><option value="none"{if $tsV|eq( 'none' )} selected="selected"{/if}>{'Nobody'|i18n( $tsI )}</option>{/if}
                {foreach $tsF.values as $tsVK => $tsVL}<option value="{$tsVK|wash}"{if $tsV|eq( $tsVK )} selected="selected"{/if}>{$tsVL|i18n( $tsI )|wash}</option>{/foreach}</select>
            {else}
                <input class="a4-input" type="text" id="ts-q-f-{$tsK|wash}" name="QueryFilter[{$tsK|wash}]" value="{$tsV|wash}"{if $tsF.type|eq( 'text' )} maxlength="{$tsF.max|int}"{/if}{if $tsF.type|eq( 'date' )} placeholder="YYYY-MM-DD, today-7"{/if} />
            {/if}
            {if is_set( $field_errors[$tsE] )}<p class="a4-bad-text">{$field_errors[$tsE]|i18n( $tsI )|wash}</p>{/if}</div>
        {/foreach}
        </div>
        <p class="a4-help">{'Dates: YYYY-MM-DD, today, today-7 or today+2.'|i18n( $tsI )}</p>
        </fieldset>

        {if $fields|count}
        <fieldset class="a4-stack" id="ts-q-fields"><legend class="a4-h3">{'Custom fields'|i18n( $tsI )}</legend>
        <div class="a4-grid is-narrow">
        {foreach $fields as $tsF}
            {set $tsV = first_set( $values.fields[$tsF.identifier], '' )
                 $tsE = concat( 'fields.', $tsF.identifier )}
            <div class="a4-field{if is_set( $field_errors[$tsE] )} a4-field-error{/if}">
            {if or( $tsF.type|eq( 'number' ), $tsF.type|eq( 'date' ) )}
                <label for="ts-q-cf-{$tsF.identifier|wash}">{$tsF.name|wash} ({'from, to'|i18n( $tsI )})</label>
                <input class="a4-input" type="text" id="ts-q-cf-{$tsF.identifier|wash}" name="QueryField[{$tsF.identifier|wash}][from]" value="{first_set( $tsV.from, '' )|wash}" />
                <input class="a4-input" type="text" name="QueryField[{$tsF.identifier|wash}][to]" aria-label="{concat( $tsF.name, ' ', 'to'|i18n( $tsI ) )|wash}" value="{first_set( $tsV.to, '' )|wash}" />
            {elseif or( $tsF.type|eq( 'choice' ), $tsF.type|eq( 'multichoice' ), $tsF.type|eq( 'checkbox' ) )}
                <label for="ts-q-cf-{$tsF.identifier|wash}">{$tsF.name|wash}</label>
                <select class="a4-input" id="ts-q-cf-{$tsF.identifier|wash}" name="QueryField[{$tsF.identifier|wash}]"><option value="">{'Any'|i18n( $tsI )}</option>
                {if $tsF.type|eq( 'checkbox' )}<option value="1"{if $tsV|eq( '1' )} selected="selected"{/if}>{'Yes'|i18n( $tsI )}</option><option value="0"{if $tsV|eq( '0' )} selected="selected"{/if}>{'No'|i18n( $tsI )}</option>
                {else}{foreach $tsF.choices as $tsCK => $tsCL}<option value="{$tsCK|wash}"{if $tsV|eq( $tsCK )} selected="selected"{/if}>{$tsCL|wash}</option>{/foreach}{/if}</select>
            {else}
                <label for="ts-q-cf-{$tsF.identifier|wash}">{$tsF.name|wash}</label>
                <input class="a4-input" type="text" id="ts-q-cf-{$tsF.identifier|wash}" name="QueryField[{$tsF.identifier|wash}]" value="{$tsV|wash}" />
            {/if}
            {if is_set( $field_errors[$tsE] )}<p class="a4-bad-text">{$field_errors[$tsE]|i18n( $tsI )|wash}</p>{/if}</div>
        {/foreach}
        </div>
        </fieldset>
        {/if}

        <fieldset class="a4-field a4-field-wide{if is_set( $field_errors.columns )} a4-field-error{/if}" id="ts-q-columns"><legend class="a4-h3">{'Columns'|i18n( $tsI )}</legend>
            {foreach $spec.columns as $tsK => $tsC}
            <label class="a4-check"><input type="checkbox" name="QueryColumns[]" value="{$tsK|wash}"{if $values.columns|contains( $tsK )} checked="checked"{/if} /> <span>{if $tsK|begins_with( 'cf_' )}{$tsC.label|wash}{else}{$tsC.label|i18n( $tsI )|wash}{/if}</span></label>
            {/foreach}
            {if is_set( $field_errors.columns )}<p class="a4-bad-text">{$field_errors.columns|i18n( $tsI )|wash}</p>{/if}
        </fieldset>

        <fieldset class="a4-stack" id="ts-q-sort"><legend class="a4-h3">{'Sort and page size'|i18n( $tsI )}</legend>
        <div class="a4-grid is-narrow">
            <div class="a4-field{if is_set( $field_errors.sort )} a4-field-error{/if}"><label for="ts-q-sortby">{'Sort by'|i18n( $tsI )}</label>
                <select class="a4-input" id="ts-q-sortby" name="QuerySort">{foreach $sort_labels as $tsK => $tsL}<option value="{$tsK|wash}"{if $values.sort|eq( $tsK )} selected="selected"{/if}>{$tsL|i18n( $tsI )|wash}</option>{/foreach}</select></div>
            <div class="a4-field{if is_set( $field_errors.order )} a4-field-error{/if}"><label for="ts-q-order">{'Order'|i18n( $tsI )}</label>
                <select class="a4-input" id="ts-q-order" name="QueryOrder"><option value="desc"{if $values.order|eq( 'desc' )} selected="selected"{/if}>{'Newest or highest first'|i18n( $tsI )}</option><option value="asc"{if $values.order|eq( 'asc' )} selected="selected"{/if}>{'Oldest or lowest first'|i18n( $tsI )}</option></select></div>
            <div class="a4-field{if is_set( $field_errors.limit )} a4-field-error{/if}"><label for="ts-q-limit">{'Tickets per page'|i18n( $tsI )}</label>
                <select class="a4-input" id="ts-q-limit" name="QueryLimit"{if is_set( $field_errors.limit )} aria-invalid="true" aria-describedby="ts-q-limit-e"{/if}>{foreach $spec.page_sizes as $tsS}<option value="{$tsS|int}"{if $values.limit|eq( $tsS )} selected="selected"{/if}>{$tsS|int}</option>{/foreach}</select>
                {if is_set( $field_errors.limit )}<p class="a4-bad-text" id="ts-q-limit-e">{$field_errors.limit|i18n( $tsI )|wash}</p>{/if}</div>
        </div>
        </fieldset>

        <div class="a4-actions"><button type="submit" class="a4-btn a4-btn-primary" name="QuerySave" value="1" id="ts-q-save"><span class="a4-icon a4-bi-floppy" aria-hidden="true"></span>{'Save'|i18n( $tsI )}</button>
            <a class="a4-btn a4-btn-ghost" href={'ticketsystem/queries'|ezurl}><span class="a4-icon a4-bi-x-lg" aria-hidden="true"></span>{'Cancel'|i18n( $tsI )}</a></div>
    </form>
    </div>
</section>
{else}
<div class="a4-section"><div class="a4-actions"><a class="a4-btn a4-btn-primary" id="ts-q-new" href={'ticketsystem/queries/(edit)/new'|ezurl}><span class="a4-icon a4-bi-plus-lg" aria-hidden="true"></span>{'New view'|i18n( $tsI )}</a></div></div>
{if $queries|count}
<div class="a4-table-wrap"><table class="a4-table" id="ts-queries-list">
    <caption class="a4-sr-only">{'Your views and the views shared with you'|i18n( $tsI )}</caption>
    <thead><tr><th scope="col">{'Name'|i18n( $tsI )}</th><th scope="col">{'Owner'|i18n( $tsI )}</th><th scope="col">{'Who sees it'|i18n( $tsI )}</th><th scope="col">{'In the menu'|i18n( $tsI )}</th>
        <th scope="col"><span class="a4-sr-only">{'Actions'|i18n( $tsI )}</span></th></tr></thead>
    <tbody>
    {foreach $queries as $tsQ}
    <tr data-ts-query-id="{$tsQ.id|int}">
        <td><a href={$tsQ.url|ezurl}>{$tsQ.name|wash}</a></td>
        <td>{if $tsQ.own}{'You'|i18n( $tsI )}{else}{$tsQ.owner|wash}{/if}</td>
        <td>{if $tsQ.visibility|eq( 'staff' )}<span class="a4-badge is-info">{'All staff'|i18n( $tsI )}</span>
            {elseif $tsQ.visibility|eq( 'group' )}<span class="a4-badge is-info">{if $tsQ.group_missing}{'A group that no longer exists'|i18n( $tsI )}{else}{$tsQ.group|wash}{/if}</span>
            {else}<span class="a4-tag">{'Only the owner'|i18n( $tsI )}</span>{/if}</td>
        <td>{if $tsQ.in_menu}{'yes'|i18n( $tsI )}{else}<span class="a4-muted">&ndash;</span>{/if}</td>
        <td>{if $tsQ.may_edit}<form class="a4-actions" method="post" action={'ticketsystem/queries'|ezurl}><input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" /><input type="hidden" name="QueryID" value="{$tsQ.id|int}" />
            <a class="a4-btn a4-btn-small" href={concat( 'ticketsystem/queries/(edit)/', $tsQ.id|int )|ezurl}><span class="a4-icon a4-bi-pencil" aria-hidden="true"></span>{'Change'|i18n( $tsI )}</a>
            <button type="submit" class="a4-btn a4-btn-small a4-btn-outline-danger" name="QueryDelete" value="1"><span class="a4-icon a4-bi-trash" aria-hidden="true"></span>{'Delete'|i18n( $tsI )}</button></form>{/if}</td>
    </tr>
    {/foreach}
    </tbody>
</table></div>
{else}
<p class="a4-empty" id="ts-queries-empty">{'No saved views yet. Filter the ticket list and choose "Save as view", or start a new one here.'|i18n( $tsI )}</p>
{/if}
{/if}

{include uri='design:ticketsystem/parts/admin_close.tpl'}
{undef $tsI $tsV $tsE}
