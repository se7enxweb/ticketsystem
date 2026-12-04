{* ticketsystem/notifications (doc/notifications.md): the mail preferences of the signed-in user.
   Input: $pref (scope, delivery, assignment, sla), $custom, $is_staff, $options (key => value => label), $defaults,
   the form token. No inline CSS. *}
{def $tsI = 'extension/ticketsystem'}
{include uri='design:ticketsystem/parts/open.tpl'}
<div class="ktl-pagehead ts-pagehead"><div><h1 class="ktl-h1 ts-h1">{'Notification settings'|i18n( $tsI )}</h1>
    <p class="ktl-lede ts-lede">{'Choose which ticket mails you get and when.'|i18n( $tsI )}</p></div></div>
<section class="ktl-card ts-card" aria-labelledby="ts-n-h">
<div class="ktl-card-head ts-card-head"><h2 class="ktl-h2 ts-h2" id="ts-n-h">{'Your mails'|i18n( $tsI )}</h2></div>
{if $custom|not}<p class="ktl-muted ts-muted" id="ts-n-default">{'(default of the site)'|i18n( $tsI )}</p>{/if}
<form class="ktl-form ts-form" method="post" action={'ticketsystem/notifications'|ezurl} id="ts-notify-form">
    <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
    <fieldset class="ktl-field ts-field" id="ts-n-scope"><legend>{'Ticket mails'|i18n( $tsI )}</legend>
        {foreach $options.scope as $tsK => $tsL}<label class="ts-choice"><input type="radio" name="TicketNotifyScope" value="{$tsK|wash}"{if $pref.scope|eq( $tsK )} checked="checked"{/if} /> {$tsL|i18n( $tsI )|wash}</label>
        {/foreach}</fieldset>
    <fieldset class="ktl-field ts-field" id="ts-n-delivery"><legend>{'Delivery'|i18n( $tsI )}</legend>
        {foreach $options.delivery as $tsK => $tsL}<label class="ts-choice"><input type="radio" name="TicketNotifyDelivery" value="{$tsK|wash}"{if $pref.delivery|eq( $tsK )} checked="checked"{/if} /> {$tsL|i18n( $tsI )|wash}</label>
        {/foreach}</fieldset>
    {if $is_staff}
    <fieldset class="ktl-field ts-field" id="ts-n-assignment"><legend>{'Assignment notices'|i18n( $tsI )}</legend>
        {foreach $options.assignment as $tsK => $tsL}<label class="ts-choice"><input type="radio" name="TicketNotifyAssignment" value="{$tsK|wash}"{if $pref.assignment|eq( $tsK )} checked="checked"{/if} /> {$tsL|i18n( $tsI )|wash}</label>
        {/foreach}</fieldset>
    <fieldset class="ktl-field ts-field" id="ts-n-sla"><legend>{'SLA alerts'|i18n( $tsI )}</legend>
        {foreach $options.sla as $tsK => $tsL}<label class="ts-choice"><input type="radio" name="TicketNotifySla" value="{$tsK|wash}"{if $pref.sla|eq( $tsK )} checked="checked"{/if} /> {$tsL|i18n( $tsI )|wash}</label>
        {/foreach}</fieldset>
    {/if}
    <p class="ktl-muted ts-muted" id="ts-n-always">{'Some mails always arrive: replies to a ticket you opened as a customer, and SLA breaches and escalations addressed to you.'|i18n( $tsI )}</p>
    <p class="ktl-actions ts-actions"><button type="submit" class="ktl-btn is-primary ts-btn is-primary" name="TicketNotifySave" value="1" id="ts-n-save">{'Save'|i18n( $tsI )}</button>
        <button type="submit" class="ktl-btn is-ghost ts-btn is-ghost" name="TicketNotifyReset" value="1" id="ts-n-reset">{'Back to the default'|i18n( $tsI )}</button></p>
</form>
</section>
{include uri='design:ticketsystem/parts/close.tpl'}
{undef $tsI}
