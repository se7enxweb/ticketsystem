{* ticketsystem/list (doc/views.md): the tickets the user may read, newest activity first.
   Input: $tickets (ticketsystemView::row), $total, $counts (open, done, all), $tab (open, done, all, query), $offset, $limit, $may_create,
   $is_staff, the frame's variables. Saved views (doc/saved-queries.md): $views (id, name, url, current) as tabs,
   $may_query, $save_url ("Save as view"), and with a view open $query (id, name, may_edit, edit_url, left_out,
   incomplete), $columns, $sort, $order, $pager_prev, $pager_next; $query is false otherwise. Mobile first: the table is a list of blocks on phones (katalyst.js / the
   ts-table rules). No inline CSS. *}
{def $tsI = 'extension/ticketsystem'}
{include uri='design:ticketsystem/parts/open.tpl'}

<div class="ktl-pagehead ts-pagehead">
    <div>
        <h1 class="ktl-h1 ts-h1">{'Support tickets'|i18n( $tsI )}</h1>
        <p class="ktl-lede ts-lede">{if $is_staff}{'Every ticket you can work on, newest activity first.'|i18n( $tsI )}{else}{'Ask us anything about your account, sites and billing. Every reply is also sent to your e-mail, so you keep your own record.'|i18n( $tsI )}{/if}</p>
    </div>
    <p class="ktl-actions ts-actions">{if $may_create}<a class="ktl-btn is-primary ts-btn is-primary" href={'ticketsystem/new'|ezurl} id="ts-new-ticket"><span class="ts-icon ts-bi-plus-lg" aria-hidden="true"></span> {'New ticket'|i18n( $tsI )}</a> {/if}<a class="ktl-btn is-ghost ts-btn is-ghost" href={'ticketsystem/notifications'|ezurl} id="ts-notify-link">{'Notification settings'|i18n( $tsI )}</a></p>
</div>

<nav class="ktl-tabs ts-tabs" aria-label="{'Filter tickets'|i18n( $tsI )|wash}">
    <a class="ktl-tab ts-tab{if $tab|eq( 'open' )} is-current{/if}" href={'ticketsystem/list'|ezurl}{if $tab|eq( 'open' )} aria-current="page"{/if}>{'Open'|i18n( $tsI )} <span class="ktl-badge ts-badge">{$counts.open}</span></a>
    <a class="ktl-tab ts-tab{if $tab|eq( 'done' )} is-current{/if}" href={'ticketsystem/list/(status)/done'|ezurl}{if $tab|eq( 'done' )} aria-current="page"{/if}>{'Solved and closed'|i18n( $tsI )} <span class="ktl-badge ts-badge">{$counts.done}</span></a>
    <a class="ktl-tab ts-tab{if $tab|eq( 'all' )} is-current{/if}" href={'ticketsystem/list/(status)/all'|ezurl}{if $tab|eq( 'all' )} aria-current="page"{/if}>{'All'|i18n( $tsI )} <span class="ktl-badge ts-badge">{$counts.all}</span></a>
    {foreach first_set( $views, array() ) as $tsVw}
    <a class="ktl-tab ts-tab{if $tsVw.current} is-current{/if}" href={$tsVw.url|ezurl}{if $tsVw.current} aria-current="page"{/if}>{$tsVw.name|wash}</a>
    {/foreach}
</nav>
{if or( first_set( $views, array() )|count, first_set( $may_query, false() ) )}
<p class="ktl-actions ts-actions" id="ts-views">{if $may_query}<a class="ktl-btn is-ghost ts-btn is-ghost" href={'ticketsystem/queries'|ezurl}>{'Manage views'|i18n( $tsI )}</a>{/if}{if first_set( $save_url, '' )} <a class="ktl-btn is-ghost ts-btn is-ghost" id="ts-save-view" href={$save_url|ezurl}>{'Save as view'|i18n( $tsI )}</a>{/if}</p>
{/if}
{if first_set( $query, false() )}
<h2 class="ktl-h2 ts-h2" id="ts-query-name">{$query.name|wash}</h2>
{if $query.may_edit}<p class="ktl-actions ts-actions"><a class="ktl-btn is-ghost ts-btn is-ghost" href={$query.edit_url|ezurl}>{'Change the view'|i18n( $tsI )}</a></p>{/if}
{if $query.left_out|count}<div class="ktl-notice is-warn ts-notice is-warn" role="status" id="ts-query-notes"><p>{'Parts of this view no longer fit and were left out:'|i18n( $tsI )}</p><ul>{foreach $query.left_out as $tsLo}<li>{$tsLo|wash}</li>{/foreach}</ul></div>{/if}
{if $query.incomplete}<div class="ktl-notice is-warn ts-notice is-warn" role="status" id="ts-query-incomplete"><p>{'More tickets match than are shown; narrow the view.'|i18n( $tsI )}</p></div>{/if}
{/if}
{if first_set( $truncated, false )}<p class="ktl-muted ts-muted" id="ts-filter-cut">{'The field filter matched more tickets than can be listed; only the newest are shown.'|i18n( $tsI )}</p>{/if}

{if and( first_set( $query, false() ), $tickets|count )}
<section class="ktl-card ts-card" aria-labelledby="ts-list-h">
    <div class="ktl-card-head ts-card-head"><h2 class="ktl-h2 ts-h2" id="ts-list-h"><span class="ts-icon ts-bi-ticket-perforated ktl-icon" aria-hidden="true"></span>{'Tickets'|i18n( $tsI )}</h2><span class="ktl-muted ts-muted">{'%count in this list'|i18n( $tsI,, hash( '%count', $total ) )|wash}</span></div>
    {include uri='design:ticketsystem/parts/query_table.tpl'}
    {if or( $pager_prev, $pager_next )}
    <nav class="ktl-pager ts-pager" aria-label="{'Pages'|i18n( $tsI )|wash}">
        {if $pager_prev}<a class="ktl-btn is-ghost ts-btn is-ghost" href={$pager_prev|ezurl}>{'Newer'|i18n( $tsI )}</a>{/if}
        {if $pager_next}<a class="ktl-btn is-ghost ts-btn is-ghost" href={$pager_next|ezurl}>{'Older'|i18n( $tsI )}</a>{/if}
    </nav>
    {/if}
</section>
{elseif first_set( $query, false() )}
<section class="ktl-card ktl-empty ts-card ts-empty" id="ts-empty">
    <h2 class="ktl-h2 ts-h2">{'No tickets here'|i18n( $tsI )}</h2>
    <p>{'No ticket matches this view.'|i18n( $tsI )}</p>
</section>
{elseif $tickets|count|eq( 0 )}
<section class="ktl-card ktl-empty ts-card ts-empty" id="ts-empty">
    <span class="ktl-empty-icon ts-empty-icon" aria-hidden="true"><span class="ts-icon ts-bi-life-preserver"></span></span>
    <h2 class="ktl-h2 ts-h2">{if $tab|eq( 'open' )}{'No open tickets'|i18n( $tsI )}{else}{'No tickets here'|i18n( $tsI )}{/if}</h2>
    <p>{'When you open a ticket, it shows here with its status and every reply.'|i18n( $tsI )}</p>
    {if $may_create}<p class="ktl-actions ts-actions"><a class="ktl-btn is-primary ts-btn is-primary" href={'ticketsystem/new'|ezurl}>{'Open a ticket'|i18n( $tsI )}</a></p>{/if}
</section>
{else}
<section class="ktl-card ts-card" aria-labelledby="ts-list-h">
    <div class="ktl-card-head ts-card-head"><h2 class="ktl-h2 ts-h2" id="ts-list-h"><span class="ts-icon ts-bi-ticket-perforated ktl-icon" aria-hidden="true"></span>{'Tickets'|i18n( $tsI )}</h2><span class="ktl-muted ts-muted">{'%count in this list'|i18n( $tsI,, hash( '%count', $total ) )|wash}</span></div>
    <div class="ktl-table-wrap ts-table-wrap">
        <table class="ktl-table ts-table" id="ts-tickets">
            <thead><tr>
                <th scope="col">{'Ticket'|i18n( $tsI )}</th>
                <th scope="col">{'Status'|i18n( $tsI )}</th>
                <th scope="col" class="ktl-col-wide">{'Category'|i18n( $tsI )}</th>
                <th scope="col">{'Last update'|i18n( $tsI )}</th>
                <th scope="col" class="ktl-num">{'Posts'|i18n( $tsI )}</th>
            </tr></thead>
            <tbody>
            {foreach $tickets as $t}
                <tr data-ts-number="{$t.number|wash}">
                    <td data-label="{'Ticket'|i18n( $tsI )|wash}"><a class="ts-ticket-link" href={concat( 'ticketsystem/view/', $t.number )|ezurl}><strong>{$t.subject|wash}</strong></a><br><span class="ktl-muted ktl-small ts-muted ts-small">{$t.number|wash}{if $is_staff} &middot; {$t.account_label|wash}{/if}</span></td>
                    <td data-label="{'Status'|i18n( $tsI )|wash}">{include uri='design:ticketsystem/parts/status.tpl' label=$t.status_label tone=$t.status_tone}{if and( $t.last_post_staff, $t.done|not, $is_staff|not )} <span class="ktl-badge ts-badge">{'New reply'|i18n( $tsI )}</span>{/if}{if and( $is_staff, is_set( $t.sla_state ) )}<br>{include uri='design:ticketsystem/parts/sla_badge.tpl' row=$t}{/if}</td>
                    <td data-label="{'Category'|i18n( $tsI )|wash}" class="ktl-col-wide">{$t.category_label|i18n( $tsI )|wash}</td>
                    <td data-label="{'Last update'|i18n( $tsI )|wash}" class="ktl-nowrap">{$t.modified|l10n( 'shortdatetime' )}</td>
                    <td data-label="{'Posts'|i18n( $tsI )|wash}" class="ktl-num">{$t.post_count}</td>
                </tr>
            {/foreach}
            </tbody>
        </table>
    </div>
    {if $total|gt( $limit )}
    <nav class="ktl-pager ts-pager" aria-label="{'Pages'|i18n( $tsI )|wash}">
        {if $offset|gt( 0 )}<a class="ktl-btn is-ghost ts-btn is-ghost" href={concat( 'ticketsystem/list/(status)/', $tab, '/(offset)/', max( 0, $offset|sub( $limit ) ) )|ezurl}>{'Newer'|i18n( $tsI )}</a>{/if}
        {if $offset|sum( $limit )|lt( $total )}<a class="ktl-btn is-ghost ts-btn is-ghost" href={concat( 'ticketsystem/list/(status)/', $tab, '/(offset)/', $offset|sum( $limit ) )|ezurl}>{'Older'|i18n( $tsI )}</a>{/if}
    </nav>
    {/if}
</section>
{/if}

{include uri='design:ticketsystem/parts/close.tpl'}
{undef $tsI}
