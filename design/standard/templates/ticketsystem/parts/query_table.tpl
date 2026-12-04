{* The table of a saved view (doc/saved-queries.md): one column per key of $columns, in the list's order.
   Input: $columns (key => label, sort, url, field, identifier), $tickets (ticketsystemQuery::rows(), in_notes), $sort,
   $order, $is_staff. A column with an url sorts the view; custom field columns do not. The part's own variables carry
   the tsQ prefix (an include shares its caller's namespace). Mobile first: data-label per cell. No inline CSS. *}
{def $tsQI = 'extension/ticketsystem'
     $tsQLabel = ''}
<div class="ktl-table-wrap ts-table-wrap">
<table class="ktl-table ts-table" id="ts-query-table">
    <thead><tr>
    {foreach $columns as $tsQKey => $tsQCol}
        {if $tsQCol.field}{set $tsQLabel = $tsQCol.label}{else}{set $tsQLabel = $tsQCol.label|i18n( $tsQI )}{/if}
        {if $tsQCol.url}
        <th scope="col" aria-sort="{if $sort|eq( $tsQCol.sort )}{if $order|eq( 'asc' )}ascending{else}descending{/if}{else}none{/if}"><a data-sort-key="{$tsQCol.sort|wash}" href={$tsQCol.url|ezurl}>{$tsQLabel|wash}{if $sort|eq( $tsQCol.sort )} <span aria-hidden="true">{if $order|eq( 'asc' )}&#9650;{else}&#9660;{/if}</span>{/if}</a></th>
        {else}
        <th scope="col">{$tsQLabel|wash}</th>
        {/if}
    {/foreach}
    </tr></thead>
    <tbody>
    {foreach $tickets as $tsQT}
    <tr data-ts-number="{$tsQT.number|wash}">
    {foreach $columns as $tsQKey => $tsQCol}
        {if $tsQCol.field}{set $tsQLabel = $tsQCol.label}{else}{set $tsQLabel = $tsQCol.label|i18n( $tsQI )}{/if}
        <td data-label="{$tsQLabel|wash}">{switch match=$tsQKey}
        {case match='number'}<a class="ts-ticket-link" href={concat( 'ticketsystem/view/', $tsQT.number )|ezurl}>{$tsQT.number|wash}</a>{/case}
        {case match='subject'}<a class="ts-ticket-link" href={concat( 'ticketsystem/view/', $tsQT.number )|ezurl}><strong>{$tsQT.subject|wash}</strong></a>{if and( $is_staff, first_set( $tsQT.in_notes, false() ) )} <span class="ktl-badge ts-badge">{'found in an internal note'|i18n( $tsQI )}</span>{/if}{/case}
        {case match='account'}{$tsQT.account_label|wash}{/case}
        {case match='status'}{include uri='design:ticketsystem/parts/status.tpl' label=$tsQT.status_label tone=$tsQT.status_tone}{/case}
        {case match='priority'}{$tsQT.priority_label|i18n( $tsQI )|wash}{/case}
        {case match='queue'}{$tsQT.category_label|i18n( $tsQI )|wash}{/case}
        {case match='assignee'}{if $tsQT.assignee_id}{$tsQT.assignee|wash}{else}<span class="ktl-muted ts-muted">{'nobody'|i18n( $tsQI )}</span>{/if}{/case}
        {case match='project'}{$tsQT.project_key|wash}{/case}
        {case match='sla'}{if first_set( $tsQT.sla_state, '' )}{include uri='design:ticketsystem/parts/sla_badge.tpl' row=$tsQT}{else}<span class="ktl-muted ts-muted">&ndash;</span>{/if}{/case}
        {case match='due'}{if $tsQT.resolve_due}{$tsQT.resolve_due|l10n( 'shortdatetime' )}{else}<span class="ktl-muted ts-muted">&ndash;</span>{/if}{/case}
        {case match='posts'}{$tsQT.post_count|int}{/case}
        {case match='created'}{$tsQT.created|l10n( 'shortdatetime' )}{/case}
        {case match='updated'}{$tsQT.modified|l10n( 'shortdatetime' )}{/case}
        {case match='last_post'}{$tsQT.last_post|l10n( 'shortdatetime' )}{/case}
        {case match='source'}{$tsQT.source|wash}{/case}
        {case}{if $tsQCol.field}{first_set( $tsQT.cf[$tsQCol.identifier], '' )|wash}{/if}{/case}
        {/switch}</td>
    {/foreach}
    </tr>
    {/foreach}
    </tbody>
</table>
</div>
{undef $tsQI}{undef $tsQLabel}
