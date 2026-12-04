{* ticketsystem/unsubscribe/<token> (doc/watchers.md): a CC address stops the copies of one ticket, without sign-in.
   Input: $state (confirm, done, gone, invalid, expired_form), $number, $token, the form token, the frame's
   variables. Shows the ticket's number only. No inline CSS. *}
{def $tsI = 'extension/ticketsystem'}
{include uri='design:ticketsystem/parts/open.tpl'}
<div class="ktl-pagehead ts-pagehead">
    <div>
        <h1 class="ktl-h1 ts-h1">{'Copies of a ticket'|i18n( $tsI )}</h1>
        {if $number}<p class="ktl-lede ts-lede">{'Ticket %number'|i18n( $tsI,, hash( '%number', $number ) )|wash}</p>{/if}
    </div>
</div>
{if $state|eq( 'confirm' )}
<section class="ktl-card ts-card" aria-labelledby="ts-unsub-h" id="ts-unsub">
    <div class="ktl-card-head ts-card-head"><h2 class="ktl-h2 ts-h2" id="ts-unsub-h">{'Stop the copies?'|i18n( $tsI )}</h2></div>
    <form class="ktl-form ts-form" method="post" action={concat( 'ticketsystem/unsubscribe/', $token )|ezurl} id="ts-unsub-form">
        <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
        <p>{'This address will get no more copies of this ticket. Nothing is sent to confirm it.'|i18n( $tsI )}</p>
        <p class="ktl-actions ts-actions"><button type="submit" class="ktl-btn is-primary ts-btn is-primary" name="TicketUnsubscribe" value="1" id="ts-unsub-send">{'Stop the copies'|i18n( $tsI )}</button></p>
    </form>
</section>
{else}
<section class="ktl-card ktl-empty ts-card ts-empty" id="ts-unsub-{$state|wash}">
    {if $state|eq( 'done' )}<p>{'This address gets no more copies of this ticket. You can close this page.'|i18n( $tsI )}</p>
    {elseif $state|eq( 'gone' )}<p>{'This link does not stop any copies.'|i18n( $tsI )}</p>
    {elseif $state|eq( 'expired_form' )}<p>{'The form had expired. Nothing was changed; please open the link in the mail again.'|i18n( $tsI )}</p>
    {else}<p>{'This link is not valid.'|i18n( $tsI )}</p>{/if}
</section>
{/if}
{include uri='design:ticketsystem/parts/close.tpl'}
{undef $tsI}
