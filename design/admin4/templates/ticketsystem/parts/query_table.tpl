{* The table of a saved view in the administration (doc/saved-queries.md): one column per key of $columns, in the
   list's order. Input: $columns (key => label, sort, url, field, identifier), $tickets (ticketsystemQuery::rows(),
   in_notes), $sort, $order, $is_staff. A column with an url sorts the view; custom field columns do not. The part's
   own variables carry the tsQ prefix (an include shares its caller's namespace). Only shared admin components. *}
{def $tsQI = 'extension/ticketsystem'
     $tsQLabel = ''}
<div class="a4-table-wrap"><table class="a4-table" id="ts-query-table">
    <thead><tr>
    {foreach $columns as $tsQKey => $tsQCol}
        {if $tsQCol.field}{set $tsQLabel = $tsQCol.label}{else}{set $tsQLabel = $tsQCol.label|i18n( $tsQI )}{/if}
        {if $tsQCol.url}
        <th scope="col"{if $tsQKey|eq( 'posts' )} class="a4-num"{/if} aria-sort="{if $sort|eq( $tsQCol.sort )}{if $order|eq( 'asc' )}ascending{else}descending{/if}{else}none{/if}"><a data-sort-key="{$tsQCol.sort|wash}" href={$tsQCol.url|ezurl}>{$tsQLabel|wash}{if $sort|eq( $tsQCol.sort )} <span aria-hidden="true">{if $order|eq( 'asc' )}&#9650;{else}&#9660;{/if}</span>{/if}</a></th>
        {else}
        <th scope="col">{$tsQLabel|wash}</th>
        {/if}
    {/foreach}
    </tr></thead>
    <tbody>
    {foreach $tickets as $tsQT}
    <tr data-ts-number="{$tsQT.number|wash}">
    {foreach $columns as $tsQKey => $tsQCol}
        {switch match=$tsQKey}
        {case match='number'}<td class="a4-nowrap"><a href={concat( 'ticketsystem/view/', $tsQT.number )|ezurl}>{$tsQT.number|wash}</a></td>{/case}
        {case match='subject'}<td><a href={concat( 'ticketsystem/view/', $tsQT.number )|ezurl}>{$tsQT.subject|wash}</a>{if and( $is_staff, first_set( $tsQT.in_notes, false() ) )} <span class="a4-badge is-accent">{'found in an internal note'|i18n( $tsQI )}</span>{/if}</td>{/case}
        {case match='account'}<td>{$tsQT.account_label|wash}</td>{/case}
        {case match='status'}<td>{include uri='design:ticketsystem/parts/status.tpl' label=$tsQT.status_label tone=$tsQT.status_tone}</td>{/case}
        {case match='priority'}<td>{if first_set( $tsQT.priority_high, false() )}<span class="a4-badge is-bad">{$tsQT.priority_label|i18n( $tsQI )|wash}</span>{else}{$tsQT.priority_label|i18n( $tsQI )|wash}{/if}</td>{/case}
        {case match='queue'}<td>{$tsQT.category_label|i18n( $tsQI )|wash}</td>{/case}
        {case match='assignee'}<td>{if $tsQT.assignee_id}{$tsQT.assignee|wash}{else}<span class="a4-muted">{'nobody'|i18n( $tsQI )}</span>{/if}</td>{/case}
        {case match='project'}<td>{$tsQT.project_key|wash}</td>{/case}
        {case match='sla'}<td class="a4-nowrap">{if $tsQT.escalation|ge( 2 )}<span class="a4-badge is-bad">{'breached'|i18n( $tsQI )}</span>{elseif $tsQT.escalation|ge( 1 )}<span class="a4-badge is-warn">{'escalated'|i18n( $tsQI )}</span>{/if}
            {if $tsQT.sla_due}<span class="a4-meta">{$tsQT.sla_due.text|i18n( $tsQI )|wash}</span>{elseif $tsQT.done|not}<span class="a4-muted">&ndash;</span>{/if}</td>{/case}
        {case match='due'}<td class="a4-nowrap">{if $tsQT.resolve_due}<time datetime="{$tsQT.resolve_due|datetime( 'custom', '%Y-%m-%dT%H:%i:%s' )}">{$tsQT.resolve_due|l10n( 'shortdatetime' )}</time>{else}<span class="a4-muted">&ndash;</span>{/if}</td>{/case}
        {case match='posts'}<td class="a4-num">{$tsQT.post_count|int}</td>{/case}
        {case match='created'}<td class="a4-nowrap">{$tsQT.created|l10n( 'shortdatetime' )}</td>{/case}
        {case match='updated'}<td class="a4-nowrap">{$tsQT.modified|l10n( 'shortdatetime' )}</td>{/case}
        {case match='last_post'}<td><time datetime="{$tsQT.last_post|datetime( 'custom', '%Y-%m-%dT%H:%i:%s' )}">{$tsQT.last_post|l10n( 'shortdatetime' )}</time>
            <span class="a4-meta">{if $tsQT.last_post_staff}{'staff'|i18n( $tsQI )}{else}{'customer'|i18n( $tsQI )}{/if}</span></td>{/case}
        {case match='source'}<td>{$tsQT.source|wash}</td>{/case}
        {case}<td>{if $tsQCol.field}{first_set( $tsQT.cf[$tsQCol.identifier], '' )|wash}{/if}</td>{/case}
        {/switch}
    {/foreach}
    </tr>
    {/foreach}
    </tbody>
</table></div>
{undef $tsQI}{undef $tsQLabel}
