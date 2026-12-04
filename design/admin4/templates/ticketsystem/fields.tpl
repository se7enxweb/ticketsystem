{* ticketsystem/fields in the administration (doc/custom-fields.md): the custom fields of tickets, the form of one.
   The queue filter posts and is redirected to a view parameter. Without the policy "fields" the page is read only.
   Input: $fields (id, identifier, name, type, categories, scope, required, staff_only, searchable, retired, position,
   values), $edit, $values, $field_errors, $queue, $categories, $types, $may_manage, the form token. Only the shared
   admin components (.a4-*). *}
{def $tsI = 'extension/ticketsystem'}
{include uri='design:ticketsystem/parts/admin_open.tpl' title='Custom fields'|i18n( $tsI )
         sub='Extra entries on a ticket, for one queue or for all of them; some for staff only.'|i18n( $tsI )}

{if $edit}
<section class="a4-card" aria-labelledby="ts-fields-form-h">
    <div class="a4-card-head"><h2 class="a4-card-title a4-h3" id="ts-fields-form-h">{if $values.id}{'Change the field'|i18n( $tsI )}{else}{'New field'|i18n( $tsI )}{/if}</h2>
        <div class="a4-card-actions"><a class="a4-btn a4-btn-small a4-btn-ghost" href={'ticketsystem/fields'|ezurl}><span class="a4-icon a4-bi-arrow-left" aria-hidden="true"></span>{'Back to the list'|i18n( $tsI )}</a></div></div>
    <div class="a4-card-body">
    <form class="a4-form is-wide" method="post" action={'ticketsystem/fields'|ezurl} id="ts-fields-form">
        <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
        <input type="hidden" name="FieldID" value="{$values.id}" />
        <fieldset class="a4-stack"{if $may_manage|not} disabled="disabled"{/if}>
        <div class="a4-grid is-narrow">
            <div class="a4-field{if is_set( $field_errors.identifier )} a4-field-error{/if}"><label for="ts-f-identifier">{'Identifier'|i18n( $tsI )}</label>
                <input class="a4-input" type="text" id="ts-f-identifier" name="FieldIdentifier" maxlength="29" pattern="[a-z][a-z0-9_]*" required="required" value="{$values.identifier|wash}"{if $values.id} readonly="readonly"{/if} aria-describedby="ts-f-identifier-h{if is_set( $field_errors.identifier )} ts-f-identifier-e{/if}"{if is_set( $field_errors.identifier )} aria-invalid="true"{/if} />
                <p class="a4-help" id="ts-f-identifier-h">{'Lower case letters, digits and _; used in filters and exports. It cannot be changed later.'|i18n( $tsI )}</p>
                {if is_set( $field_errors.identifier )}<p class="a4-bad-text" id="ts-f-identifier-e">{$field_errors.identifier|i18n( $tsI )|wash}</p>{/if}</div>
            <div class="a4-field{if is_set( $field_errors.name )} a4-field-error{/if}"><label for="ts-f-name">{'Name'|i18n( $tsI )}</label>
                <input class="a4-input" type="text" id="ts-f-name" name="FieldName" maxlength="100" required="required" value="{$values.name|wash}"{if is_set( $field_errors.name )} aria-invalid="true" aria-describedby="ts-f-name-e"{/if} />
                {if is_set( $field_errors.name )}<p class="a4-bad-text" id="ts-f-name-e">{$field_errors.name|i18n( $tsI )|wash}</p>{/if}</div>
            <div class="a4-field{if is_set( $field_errors.field_type )} a4-field-error{/if}"><label for="ts-f-type">{'Type'|i18n( $tsI )}</label>
                <select class="a4-input" id="ts-f-type" name="FieldType"{if is_set( $field_errors.field_type )} aria-invalid="true" aria-describedby="ts-f-type-e"{/if}>
                {foreach $types as $tsK => $tsL}<option value="{$tsK|wash}"{if $values.field_type|eq( $tsK )} selected="selected"{/if}>{$tsL|i18n( $tsI )|wash}</option>{/foreach}</select>
                {if is_set( $field_errors.field_type )}<p class="a4-bad-text" id="ts-f-type-e">{$field_errors.field_type|i18n( $tsI )|wash}</p>{/if}</div>
        </div>
        <div class="a4-field a4-field-wide{if is_set( $field_errors.description )} a4-field-error{/if}"><label for="ts-f-description">{'Help text'|i18n( $tsI )}</label>
            <input class="a4-input" type="text" id="ts-f-description" name="FieldDescription" maxlength="255" value="{$values.description|wash}"{if is_set( $field_errors.description )} aria-invalid="true" aria-describedby="ts-f-description-e"{/if} />
            {if is_set( $field_errors.description )}<p class="a4-bad-text" id="ts-f-description-e">{$field_errors.description|i18n( $tsI )|wash}</p>{/if}</div>

        <fieldset class="a4-field" id="ts-f-queues">
            <legend>{'Queues'|i18n( $tsI )}</legend>
            {foreach $categories as $tsK => $tsL}
            <label class="a4-check"><input type="checkbox" name="FieldCategories[]" value="{$tsK|wash}"{if $values.categories|contains( $tsK )} checked="checked"{/if} /> <span>{$tsL|i18n( $tsI )|wash}</span></label>
            {/foreach}
            <p class="a4-help">{'No queue ticked: the field applies to every queue.'|i18n( $tsI )}</p>
        </fieldset>

        <div class="a4-grid is-narrow">
            <div class="a4-field{if is_set( $field_errors.max_length )} a4-field-error{/if}"><label for="ts-f-maxlength">{'Text: maximum length'|i18n( $tsI )}</label>
                <input class="a4-input" type="text" inputmode="numeric" id="ts-f-maxlength" name="FieldMaxLength" value="{$values.max_length|wash}"{if is_set( $field_errors.max_length )} aria-invalid="true" aria-describedby="ts-f-maxlength-e"{/if} />
                {if is_set( $field_errors.max_length )}<p class="a4-bad-text" id="ts-f-maxlength-e">{$field_errors.max_length|i18n( $tsI )|wash}</p>{/if}</div>
            <div class="a4-field{if is_set( $field_errors.decimals )} a4-field-error{/if}"><label for="ts-f-decimals">{'Number: decimal places'|i18n( $tsI )}</label>
                <input class="a4-input" type="text" inputmode="numeric" id="ts-f-decimals" name="FieldDecimals" value="{$values.decimals|wash}"{if is_set( $field_errors.decimals )} aria-invalid="true" aria-describedby="ts-f-decimals-e"{/if} />
                {if is_set( $field_errors.decimals )}<p class="a4-bad-text" id="ts-f-decimals-e">{$field_errors.decimals|i18n( $tsI )|wash}</p>{/if}</div>
            <div class="a4-field{if is_set( $field_errors.min )} a4-field-error{/if}"><label for="ts-f-min">{'Number: minimum'|i18n( $tsI )}</label>
                <input class="a4-input" type="text" inputmode="decimal" id="ts-f-min" name="FieldMin" value="{$values.min|wash}"{if is_set( $field_errors.min )} aria-invalid="true" aria-describedby="ts-f-min-e"{/if} />
                {if is_set( $field_errors.min )}<p class="a4-bad-text" id="ts-f-min-e">{$field_errors.min|i18n( $tsI )|wash}</p>{/if}</div>
            <div class="a4-field{if is_set( $field_errors.max )} a4-field-error{/if}"><label for="ts-f-max">{'Number: maximum'|i18n( $tsI )}</label>
                <input class="a4-input" type="text" inputmode="decimal" id="ts-f-max" name="FieldMax" value="{$values.max|wash}"{if is_set( $field_errors.max )} aria-invalid="true" aria-describedby="ts-f-max-e"{/if} />
                {if is_set( $field_errors.max )}<p class="a4-bad-text" id="ts-f-max-e">{$field_errors.max|i18n( $tsI )|wash}</p>{/if}</div>
        </div>
        <div class="a4-field a4-field-wide{if is_set( $field_errors.choices )} a4-field-error{/if}"><label for="ts-f-choices">{'Choices (for the types Choice and Multiple choice)'|i18n( $tsI )}</label>
            <textarea class="a4-input" id="ts-f-choices" name="FieldChoices" rows="6" aria-describedby="ts-f-choices-h{if is_set( $field_errors.choices )} ts-f-choices-e{/if}"{if is_set( $field_errors.choices )} aria-invalid="true"{/if}>{$values.choices|wash}</textarea>
            <p class="a4-help" id="ts-f-choices-h">{'One choice per line, as key=Label; a line without = gets a key made from its label.'|i18n( $tsI )}</p>
            {if is_set( $field_errors.choices )}<p class="a4-bad-text" id="ts-f-choices-e">{$field_errors.choices|i18n( $tsI )|wash}</p>{/if}</div>

        <div class="a4-field"><label for="ts-f-position">{'Position'|i18n( $tsI )}</label>
            <input class="a4-input" type="text" inputmode="numeric" id="ts-f-position" name="FieldPosition" value="{$values.position|wash}" /></div>
        <label class="a4-check"><input type="checkbox" name="FieldRequired" value="1"{if $values.required} checked="checked"{/if} /> <span>{'Required on the form that shows it'|i18n( $tsI )}</span></label>
        <label class="a4-check"><input type="checkbox" name="FieldStaffOnly" value="1"{if $values.staff_only} checked="checked"{/if} /> <span>{'For staff only: customers neither see nor set it'|i18n( $tsI )}</span></label>
        <label class="a4-check"><input type="checkbox" name="FieldSearchable" value="1"{if $values.searchable} checked="checked"{/if} /> <span>{'Searchable'|i18n( $tsI )}</span></label>
        </fieldset>
        {if $may_manage}
        <div class="a4-actions"><button type="submit" class="a4-btn a4-btn-primary" name="FieldSave" value="1" id="ts-f-save"><span class="a4-icon a4-bi-floppy" aria-hidden="true"></span>{'Save'|i18n( $tsI )}</button>
            <a class="a4-btn a4-btn-ghost" href={'ticketsystem/fields'|ezurl}><span class="a4-icon a4-bi-x-lg" aria-hidden="true"></span>{'Cancel'|i18n( $tsI )}</a></div>
        {else}<p class="a4-help">{'You can look at the field but not change it.'|i18n( $tsI )}</p>{/if}
    </form>
    </div>
</section>
{else}
<form class="a4-section" method="post" action={'ticketsystem/fields'|ezurl} id="ts-fields-filter">
    <input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" />
    <div class="a4-filterbar">
        <div class="a4-field"><label for="ts-f-filter">{'Show the fields of'|i18n( $tsI )}</label>
            <select class="a4-input" id="ts-f-filter" name="FieldQueue"><option value="">{'Every queue'|i18n( $tsI )}</option>
            {foreach $categories as $tsK => $tsL}<option value="{$tsK|wash}"{if $queue|eq( $tsK )} selected="selected"{/if}>{$tsL|i18n( $tsI )|wash}</option>{/foreach}</select></div>
        <div class="a4-field"><div class="a4-actions">
            <button type="submit" class="a4-btn" name="FieldFilter" value="1"><span class="a4-icon a4-bi-search" aria-hidden="true"></span>{'Show'|i18n( $tsI )}</button>
            {if $may_manage}<a class="a4-btn a4-btn-primary" id="ts-f-new" href={'ticketsystem/fields/(edit)/new'|ezurl}><span class="a4-icon a4-bi-plus-lg" aria-hidden="true"></span>{'New field'|i18n( $tsI )}</a>{/if}
        </div></div>
    </div>
</form>
{if $fields|count}
<div class="a4-table-wrap"><table class="a4-table" id="ts-fields-list">
    <caption class="a4-sr-only">{'The custom fields'|i18n( $tsI )}</caption>
    <thead><tr><th scope="col">{'Name'|i18n( $tsI )}</th><th scope="col">{'Identifier'|i18n( $tsI )}</th><th scope="col">{'Type'|i18n( $tsI )}</th><th scope="col">{'Queues'|i18n( $tsI )}</th>
        <th scope="col">{'Flags'|i18n( $tsI )}</th><th scope="col" class="a4-num">{'In use'|i18n( $tsI )}</th><th scope="col"><span class="a4-sr-only">{'Actions'|i18n( $tsI )}</span></th></tr></thead>
    <tbody>
    {foreach $fields as $f}
    <tr data-ts-field-id="{$f.id}">
        <td><a href={concat( 'ticketsystem/fields/(edit)/', $f.id )|ezurl}>{$f.name|wash}</a></td>
        <td><code class="a4-code">{$f.identifier|wash}</code></td>
        <td>{first_set( $types[$f.type], $f.type )|i18n( $tsI )|wash}</td>
        <td>{if $f.scope|eq( 'all' )}<span class="a4-muted">{'every queue'|i18n( $tsI )}</span>{elseif $f.scope|eq( 'none' )}<span class="a4-badge is-warn">{'no queue'|i18n( $tsI )}</span>{else}{foreach $f.categories as $tsC}<span class="a4-tag">{$tsC|i18n( $tsI )|wash}</span> {/foreach}{/if}</td>
        <td>{if $f.required}<span class="a4-badge">{'required'|i18n( $tsI )}</span> {/if}{if $f.staff_only}<span class="a4-badge is-info">{'staff only'|i18n( $tsI )}</span> {/if}{if $f.searchable}<span class="a4-badge">{'searchable'|i18n( $tsI )}</span> {/if}{if $f.retired}<span class="a4-badge is-warn">{'retired'|i18n( $tsI )}</span>{/if}{if and( $f.required|not, $f.staff_only|not, $f.searchable|not, $f.retired|not )}<span class="a4-muted">&ndash;</span>{/if}</td>
        <td class="a4-num">{$f.values}</td>
        <td>{if $may_manage}<form class="a4-actions" method="post" action={'ticketsystem/fields'|ezurl}><input type="hidden" name="{$ts_token_field|wash}" value="{$ts_token|wash}" /><input type="hidden" name="FieldID" value="{$f.id}" />
            <a class="a4-btn a4-btn-small" href={concat( 'ticketsystem/fields/(edit)/', $f.id )|ezurl}><span class="a4-icon a4-bi-pencil" aria-hidden="true"></span>{'Change'|i18n( $tsI )}</a>
            {if $f.retired}<button type="submit" class="a4-btn a4-btn-small" name="FieldRestore" value="1"><span class="a4-icon a4-bi-arrow-counterclockwise" aria-hidden="true"></span>{'Restore'|i18n( $tsI )}</button>
            {else}<button type="submit" class="a4-btn a4-btn-small" name="FieldRetire" value="1"><span class="a4-icon a4-bi-archive" aria-hidden="true"></span>{'Retire'|i18n( $tsI )}</button>{/if}
            <button type="submit" class="a4-btn a4-btn-small a4-btn-outline-danger" name="FieldDelete" value="1" data-a4-confirm="{'Delete this field? A field with values is retired instead.'|i18n( $tsI )|wash}"><span class="a4-icon a4-bi-trash" aria-hidden="true"></span>{'Delete'|i18n( $tsI )}</button></form>{/if}</td>
    </tr>
    {/foreach}
    </tbody>
</table></div>
{else}
<p class="a4-empty" id="ts-fields-empty">{'No custom fields yet.'|i18n( $tsI )}</p>
{/if}
{/if}

{include uri='design:ticketsystem/parts/admin_close.tpl'}
{undef $tsI}
