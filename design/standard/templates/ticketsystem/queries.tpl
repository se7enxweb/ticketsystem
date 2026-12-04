{* ticketsystem/queries (doc/saved-queries.md): the saved views the user sees and the form of one (name and sharing,
   filters, custom fields, columns, sort and page size); the administration has its own (design admin4).
   Input: $queries (id, name, owner, own, visibility, group, group_missing, in_menu, url, may_edit), $edit, $values
   (id, name, visibility, group_id, in_menu, filter, fields, columns, sort, order, limit), $field_errors, $spec
   (filters, columns, page_sizes), $fields (identifier, name, type, choices), $sort_labels, $groups, $visibilities,
   $shared_note (a stored sharing the user may no longer choose), $is_staff, the form token. No inline CSS. *}
{def $tsI = 'extension/ticketsystem'
     $tsV = ''
     $tsE = ''}
{include uri='design:ticketsystem/parts/open.tpl'}
<div class="ktl-pagehead ts-pagehead"><div><h1 class="ktl-h1 ts-h1">{'Saved views'|i18n( $tsI )}</h1>
    <p class="ktl-lede ts-lede">{'Ticket lists kept under a name: their filters, columns, sort and page size. A view always shows only the tickets the person opening it may read.'|i18n( $tsI )}</p></div>
    {if $edit|not}<p class="ktl-actions ts-actions"><a class="ktl-btn is-primary ts-btn is-primary" id="ts-q-new" href={'ticketsystem/queries/(edit)/new'|ezurl}>{'New view'|i18n( $tsI )}</a></p>{/if}</div>

{if $edit}
<section class="ktl-card ts-card" aria-labelledby="ts-query-form-h">
<div class="ktl-card-head ts-card-head"><h2 class="ktl-h2 ts-h2" id="ts-query-form-h">{if $values.id}{'Change the view'|i18n( $tsI )}{else}{'New view'|i18n( $tsI )}{/if}</h2></div>
<form class="ktl-form ts-form" method="post" action={'ticketsystem/queries'|ezurl} id="ts-query-form">
    <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" /><input type="hidden" name="QueryID" value="{$values.id|int}" />

    <fieldset class="ktl-field ts-field" id="ts-q-sharing"><legend>{'Name and sharing'|i18n( $tsI )}</legend>
    <div class="ktl-field ts-field"><label for="ts-q-name">{'Name'|i18n( $tsI )}</label>
        <input class="ktl-input ts-input{if is_set( $field_errors.name )} is-invalid{/if}" type="text" id="ts-q-name" name="QueryName" maxlength="100" required value="{$values.name|wash}"{if is_set( $field_errors.name )} aria-invalid="true" aria-describedby="ts-q-name-e"{/if} />
        {if is_set( $field_errors.name )}<p class="ktl-field-error ts-field-error" id="ts-q-name-e">{$field_errors.name|i18n( $tsI )|wash}</p>{/if}</div>
    {if $visibilities|count|gt( 1 )}
    <div class="ktl-field ts-field"><label for="ts-q-visibility">{'Who sees it'|i18n( $tsI )}</label>
        <select class="ktl-input ts-input{if is_set( $field_errors.visibility )} is-invalid{/if}" id="ts-q-visibility" name="QueryVisibility">
        {foreach $visibilities as $tsK => $tsL}<option value="{$tsK|wash}"{if $values.visibility|eq( $tsK )} selected="selected"{/if}>{$tsL|i18n( $tsI )|wash}</option>{/foreach}</select>
        {if is_set( $field_errors.visibility )}<p class="ktl-field-error ts-field-error">{$field_errors.visibility|i18n( $tsI )|wash}</p>{/if}
        {if $shared_note}<p class="ktl-muted ts-muted" id="ts-q-shared-note">{'This view is shared with %who. You may no longer share it this way: choose "Only me" to keep it, or delete it.'|i18n( $tsI,, hash( '%who', $shared_note|i18n( $tsI ) ) )|wash}</p>{/if}
    </div>
    {else}
    <p class="ktl-muted ts-muted">{'Only for you.'|i18n( $tsI )}</p>
    {if is_set( $field_errors.visibility )}<p class="ktl-field-error ts-field-error">{$field_errors.visibility|i18n( $tsI )|wash}</p>{/if}
    {/if}
    {if $groups|count}
    <div class="ktl-field ts-field"><label for="ts-q-group">{'Group (when shared with a group)'|i18n( $tsI )}</label>
        <select class="ktl-input ts-input{if is_set( $field_errors.group_id )} is-invalid{/if}" id="ts-q-group" name="QueryGroup"><option value="">&ndash;</option>
        {foreach $groups as $tsK => $tsL}<option value="{$tsK|wash}"{if $values.group_id|eq( $tsK )} selected="selected"{/if}>{$tsL|wash}</option>{/foreach}</select>
        {if is_set( $field_errors.group_id )}<p class="ktl-field-error ts-field-error">{$field_errors.group_id|i18n( $tsI )|wash}</p>{/if}</div>
    {/if}
    <label><input type="checkbox" name="QueryInMenu" value="1" id="ts-q-menu"{if $values.in_menu} checked="checked"{/if} /> {'Show in the menu'|i18n( $tsI )}</label>
    </fieldset>

    <fieldset class="ktl-field ts-field" id="ts-q-filters"><legend>{'Filters'|i18n( $tsI )}</legend>
    {foreach $spec.filters as $tsK => $tsF}
        {set $tsV = first_set( $values.filter[$tsK], '' )
             $tsE = concat( 'filter.', $tsK )}
        <div class="ktl-field ts-field"><label for="ts-q-f-{$tsK|wash}">{$tsF.label|i18n( $tsI )|wash}</label>
        {if or( $tsF.type|eq( 'enum' ), $tsF.type|eq( 'assignee' ) )}
            <select class="ktl-input ts-input{if is_set( $field_errors[$tsE] )} is-invalid{/if}" id="ts-q-f-{$tsK|wash}" name="QueryFilter[{$tsK|wash}]"><option value="">{'Any'|i18n( $tsI )}</option>
            {if $tsF.type|eq( 'assignee' )}<option value="me"{if $tsV|eq( 'me' )} selected="selected"{/if}>{'Me'|i18n( $tsI )}</option><option value="none"{if $tsV|eq( 'none' )} selected="selected"{/if}>{'Nobody'|i18n( $tsI )}</option>{/if}
            {foreach $tsF.values as $tsVK => $tsVL}<option value="{$tsVK|wash}"{if $tsV|eq( $tsVK )} selected="selected"{/if}>{$tsVL|i18n( $tsI )|wash}</option>{/foreach}</select>
        {else}
            <input class="ktl-input ts-input{if is_set( $field_errors[$tsE] )} is-invalid{/if}" type="text" id="ts-q-f-{$tsK|wash}" name="QueryFilter[{$tsK|wash}]" value="{$tsV|wash}"{if $tsF.type|eq( 'text' )} maxlength="{$tsF.max|int}"{/if}{if $tsF.type|eq( 'date' )} placeholder="YYYY-MM-DD, today-7"{/if} />
        {/if}
        {if is_set( $field_errors[$tsE] )}<p class="ktl-field-error ts-field-error">{$field_errors[$tsE]|i18n( $tsI )|wash}</p>{/if}</div>
    {/foreach}
    <p class="ktl-muted ts-muted">{'Dates: YYYY-MM-DD, today, today-7 or today+2.'|i18n( $tsI )}</p>
    </fieldset>

    {if $fields|count}
    <fieldset class="ktl-field ts-field" id="ts-q-fields"><legend>{'Custom fields'|i18n( $tsI )}</legend>
    {foreach $fields as $tsF}
        {set $tsV = first_set( $values.fields[$tsF.identifier], '' )
             $tsE = concat( 'fields.', $tsF.identifier )}
        <div class="ktl-field ts-field">
        {if or( $tsF.type|eq( 'number' ), $tsF.type|eq( 'date' ) )}
            <label for="ts-q-cf-{$tsF.identifier|wash}">{$tsF.name|wash} ({'from, to'|i18n( $tsI )})</label>
            <input class="ktl-input ts-input" type="text" id="ts-q-cf-{$tsF.identifier|wash}" name="QueryField[{$tsF.identifier|wash}][from]" value="{first_set( $tsV.from, '' )|wash}" />
            <input class="ktl-input ts-input" type="text" name="QueryField[{$tsF.identifier|wash}][to]" aria-label="{concat( $tsF.name, ' ', 'to'|i18n( $tsI ) )|wash}" value="{first_set( $tsV.to, '' )|wash}" />
        {elseif or( $tsF.type|eq( 'choice' ), $tsF.type|eq( 'multichoice' ), $tsF.type|eq( 'checkbox' ) )}
            <label for="ts-q-cf-{$tsF.identifier|wash}">{$tsF.name|wash}</label>
            <select class="ktl-input ts-input" id="ts-q-cf-{$tsF.identifier|wash}" name="QueryField[{$tsF.identifier|wash}]"><option value="">{'Any'|i18n( $tsI )}</option>
            {if $tsF.type|eq( 'checkbox' )}<option value="1"{if $tsV|eq( '1' )} selected="selected"{/if}>{'Yes'|i18n( $tsI )}</option><option value="0"{if $tsV|eq( '0' )} selected="selected"{/if}>{'No'|i18n( $tsI )}</option>
            {else}{foreach $tsF.choices as $tsCK => $tsCL}<option value="{$tsCK|wash}"{if $tsV|eq( $tsCK )} selected="selected"{/if}>{$tsCL|wash}</option>{/foreach}{/if}</select>
        {else}
            <label for="ts-q-cf-{$tsF.identifier|wash}">{$tsF.name|wash}</label>
            <input class="ktl-input ts-input" type="text" id="ts-q-cf-{$tsF.identifier|wash}" name="QueryField[{$tsF.identifier|wash}]" value="{$tsV|wash}" />
        {/if}
        {if is_set( $field_errors[$tsE] )}<p class="ktl-field-error ts-field-error">{$field_errors[$tsE]|i18n( $tsI )|wash}</p>{/if}</div>
    {/foreach}
    </fieldset>
    {/if}

    <fieldset class="ktl-field ts-field" id="ts-q-columns"><legend>{'Columns'|i18n( $tsI )}</legend>
    {foreach $spec.columns as $tsK => $tsC}
        <label><input type="checkbox" name="QueryColumns[]" value="{$tsK|wash}"{if $values.columns|contains( $tsK )} checked="checked"{/if} /> {if $tsK|begins_with( 'cf_' )}{$tsC.label|wash}{else}{$tsC.label|i18n( $tsI )|wash}{/if}</label>
    {/foreach}
    {if is_set( $field_errors.columns )}<p class="ktl-field-error ts-field-error">{$field_errors.columns|i18n( $tsI )|wash}</p>{/if}
    </fieldset>

    <fieldset class="ktl-field ts-field" id="ts-q-sort"><legend>{'Sort and page size'|i18n( $tsI )}</legend>
    <div class="ktl-field ts-field"><label for="ts-q-sortby">{'Sort by'|i18n( $tsI )}</label>
        <select class="ktl-input ts-input" id="ts-q-sortby" name="QuerySort">{foreach $sort_labels as $tsK => $tsL}<option value="{$tsK|wash}"{if $values.sort|eq( $tsK )} selected="selected"{/if}>{$tsL|i18n( $tsI )|wash}</option>{/foreach}</select></div>
    <div class="ktl-field ts-field"><label for="ts-q-order">{'Order'|i18n( $tsI )}</label>
        <select class="ktl-input ts-input" id="ts-q-order" name="QueryOrder"><option value="desc"{if $values.order|eq( 'desc' )} selected="selected"{/if}>{'Newest or highest first'|i18n( $tsI )}</option><option value="asc"{if $values.order|eq( 'asc' )} selected="selected"{/if}>{'Oldest or lowest first'|i18n( $tsI )}</option></select></div>
    <div class="ktl-field ts-field"><label for="ts-q-limit">{'Tickets per page'|i18n( $tsI )}</label>
        <select class="ktl-input ts-input{if is_set( $field_errors.limit )} is-invalid{/if}" id="ts-q-limit" name="QueryLimit">{foreach $spec.page_sizes as $tsS}<option value="{$tsS|int}"{if $values.limit|eq( $tsS )} selected="selected"{/if}>{$tsS|int}</option>{/foreach}</select>
        {if is_set( $field_errors.limit )}<p class="ktl-field-error ts-field-error">{$field_errors.limit|i18n( $tsI )|wash}</p>{/if}</div>
    </fieldset>

    <p class="ktl-actions ts-actions"><button type="submit" class="ktl-btn is-primary ts-btn is-primary" name="QuerySave" value="1" id="ts-q-save">{'Save'|i18n( $tsI )}</button> <a class="ktl-btn is-ghost ts-btn is-ghost" href={'ticketsystem/queries'|ezurl}>{'Cancel'|i18n( $tsI )}</a></p>
</form>
</section>
{else}
<section class="ktl-card ts-card" aria-labelledby="ts-queries-list-h">
    <div class="ktl-card-head ts-card-head"><h2 class="ktl-h2 ts-h2" id="ts-queries-list-h">{'Your views and the views shared with you'|i18n( $tsI )}</h2></div>
{if $queries|count}
    <div class="ktl-table-wrap ts-table-wrap"><table class="ktl-table ts-table" id="ts-queries-list">
        <thead><tr><th scope="col">{'Name'|i18n( $tsI )}</th>{if $is_staff}<th scope="col">{'Owner'|i18n( $tsI )}</th><th scope="col">{'Who sees it'|i18n( $tsI )}</th>{/if}<th scope="col">{'In the menu'|i18n( $tsI )}</th><th scope="col"><span class="ktl-muted ts-muted">{'Actions'|i18n( $tsI )}</span></th></tr></thead>
        <tbody>{foreach $queries as $tsQ}<tr data-ts-query-id="{$tsQ.id|int}">
            <td data-label="{'Name'|i18n( $tsI )|wash}"><a href={$tsQ.url|ezurl}>{$tsQ.name|wash}</a></td>
            {if $is_staff}<td data-label="{'Owner'|i18n( $tsI )|wash}">{if $tsQ.own}{'You'|i18n( $tsI )}{else}{$tsQ.owner|wash}{/if}</td>
            <td data-label="{'Who sees it'|i18n( $tsI )|wash}"><span class="ktl-badge ts-badge">{if $tsQ.visibility|eq( 'staff' )}{'All staff'|i18n( $tsI )}{elseif $tsQ.visibility|eq( 'group' )}{if $tsQ.group_missing}{'A group that no longer exists'|i18n( $tsI )}{else}{$tsQ.group|wash}{/if}{else}{'Only the owner'|i18n( $tsI )}{/if}</span></td>{/if}
            <td data-label="{'In the menu'|i18n( $tsI )|wash}">{if $tsQ.in_menu}{'yes'|i18n( $tsI )}{else}&ndash;{/if}</td>
            <td data-label="{'Actions'|i18n( $tsI )|wash}">{if $tsQ.may_edit}<a class="ktl-btn is-ghost ts-btn is-ghost" href={concat( 'ticketsystem/queries/(edit)/', $tsQ.id|int )|ezurl}>{'Change'|i18n( $tsI )}</a>
                <form class="ts-inline-form" method="post" action={'ticketsystem/queries'|ezurl}><input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" /><input type="hidden" name="QueryID" value="{$tsQ.id|int}" />
                <button type="submit" class="ktl-btn is-ghost ts-btn is-ghost" name="QueryDelete" value="1">{'Delete'|i18n( $tsI )}</button></form>{/if}</td></tr>{/foreach}</tbody>
    </table></div>
{else}<p class="ktl-empty-line ts-empty" id="ts-queries-empty">{'No saved views yet. Filter the ticket list and choose "Save as view", or start a new one here.'|i18n( $tsI )}</p>{/if}
</section>
{/if}
{include uri='design:ticketsystem/parts/close.tpl'}
{undef $tsI $tsV $tsE}
