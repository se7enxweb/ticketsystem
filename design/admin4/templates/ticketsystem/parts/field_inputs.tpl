{* The custom fields of a ticket form (admin4): one row per field of $fields (ticketsystemFields::formRows()). Every
   field shown also sends TicketFieldSent[<identifier>], so an unchecked box or an emptied list counts as a change and
   a field that was not shown is never touched. Only shared admin components (.a4-*), no inline CSS. *}
{def $tsI = 'extension/ticketsystem'}
{foreach $fields as $f}
    <input type="hidden" name="TicketFieldSent[{$f.identifier|wash}]" value="1" />
    {if $f.type|eq( 'multichoice' )}
    <fieldset class="a4-field a4-field-wide"{if $f.error} aria-invalid="true" aria-describedby="ts-cf-{$f.identifier|wash}-error"{/if}>
        <legend>{$f.name|wash}{if $f.required} <span aria-hidden="true">*</span>{/if}{if $f.staff_only} <span class="a4-help">({'staff only'|i18n( $tsI )})</span>{/if}</legend>
        {foreach $f.choices as $tsKey => $tsLabel}
        <label class="a4-check"><input type="checkbox" name="{$f.input|wash}[]" value="{$tsKey|wash}"{if $f.value|contains( $tsKey )} checked="checked"{/if} /> <span>{$tsLabel|wash}</span></label>
        {/foreach}
        {if $f.description}<p class="a4-help" id="ts-cf-{$f.identifier|wash}-help">{$f.description|wash}</p>{/if}
        {if $f.error}<p class="a4-field-error" id="ts-cf-{$f.identifier|wash}-error">{$f.error|wash}</p>{/if}
    </fieldset>
    {elseif $f.type|eq( 'checkbox' )}
    <div class="a4-field a4-field-wide">
        <label class="a4-check"><input type="checkbox" id="ts-cf-{$f.identifier|wash}" name="{$f.input|wash}" value="1"{if $f.value|eq( '1' )} checked="checked"{/if}{if $f.error} aria-invalid="true" aria-describedby="ts-cf-{$f.identifier|wash}-error"{elseif $f.description} aria-describedby="ts-cf-{$f.identifier|wash}-help"{/if} /> <span>{$f.name|wash}</span>{if $f.required} <span aria-hidden="true">*</span>{/if}</label>
        {if $f.description}<p class="a4-help" id="ts-cf-{$f.identifier|wash}-help">{$f.description|wash}</p>{/if}
        {if $f.error}<p class="a4-field-error" id="ts-cf-{$f.identifier|wash}-error">{$f.error|wash}</p>{/if}
    </div>
    {else}
    <div class="a4-field a4-field-wide">
        <label for="ts-cf-{$f.identifier|wash}">{$f.name|wash}{if $f.required} <span aria-hidden="true">*</span>{/if}{if $f.staff_only} <span class="a4-help">({'staff only'|i18n( $tsI )})</span>{/if}</label>
        {if $f.type|eq( 'textarea' )}
        <textarea class="a4-input" id="ts-cf-{$f.identifier|wash}" name="{$f.input|wash}" rows="5"{if $f.required} required="required"{/if}{if $f.error} aria-invalid="true" aria-describedby="ts-cf-{$f.identifier|wash}-error"{elseif $f.description} aria-describedby="ts-cf-{$f.identifier|wash}-help"{/if}>{$f.value|wash}</textarea>
        {elseif $f.type|eq( 'choice' )}
        <select class="a4-input" id="ts-cf-{$f.identifier|wash}" name="{$f.input|wash}"{if $f.required} required="required"{/if}{if $f.error} aria-invalid="true" aria-describedby="ts-cf-{$f.identifier|wash}-error"{elseif $f.description} aria-describedby="ts-cf-{$f.identifier|wash}-help"{/if}>
            <option value="">{'Not set'|i18n( $tsI )}</option>
            {foreach $f.choices as $tsKey => $tsLabel}<option value="{$tsKey|wash}"{if $f.value|eq( $tsKey )} selected="selected"{/if}>{$tsLabel|wash}</option>{/foreach}
        </select>
        {elseif $f.type|eq( 'user' )}
        <select class="a4-input" id="ts-cf-{$f.identifier|wash}" name="{$f.input|wash}"{if $f.required} required="required"{/if}{if $f.error} aria-invalid="true" aria-describedby="ts-cf-{$f.identifier|wash}-error"{elseif $f.description} aria-describedby="ts-cf-{$f.identifier|wash}-help"{/if}>
            <option value="">{'Nobody'|i18n( $tsI )}</option>
            {foreach $f.staff as $tsKey => $tsLabel}<option value="{$tsKey|wash}"{if $f.value|eq( $tsKey )} selected="selected"{/if}>{$tsLabel|wash}</option>{/foreach}
        </select>
        {else}
        <input class="a4-input" type="{if $f.type|eq( 'number' )}number{elseif $f.type|eq( 'date' )}date{else}text{/if}" id="ts-cf-{$f.identifier|wash}" name="{$f.input|wash}" value="{$f.value|wash}"{if $f.type|eq( 'number' )} step="{$f.step|wash}"{/if}{if $f.type|eq( 'text' )} maxlength="255"{/if}{if $f.required} required="required"{/if} autocomplete="off"{if $f.error} aria-invalid="true" aria-describedby="ts-cf-{$f.identifier|wash}-error"{elseif $f.description} aria-describedby="ts-cf-{$f.identifier|wash}-help"{/if} />
        {/if}
        {if $f.description}<p class="a4-help" id="ts-cf-{$f.identifier|wash}-help">{$f.description|wash}</p>{/if}
        {if $f.error}<p class="a4-field-error" id="ts-cf-{$f.identifier|wash}-error">{$f.error|wash}</p>{/if}
    </div>
    {/if}
{/foreach}
{undef $tsI}
