import app from 'flarum/admin/app';
import Button from 'flarum/common/components/Button';
import Switch from 'flarum/common/components/Switch';
import type { IFormModalAttrs } from 'flarum/common/components/FormModal';
import KitFormModal from '../../common/kit/KitFormModal';
import FormRow from '../../common/kit/FormRow';
import { TYPES, GLYPHS, LEVELS, REQUIRED, keyFrom, type FieldAttributes, type FieldOption, type FieldRecord, type FieldType } from './types';
import { t } from '../util';
import type DossierField from './DossierField';

export interface FieldModalAttrs extends IFormModalAttrs {
  field: FieldRecord | null;
  onsaved: () => void;
}

const BLANK: FieldAttributes = {
  key: '',
  type: 'text',
  name: '',
  help: null,
  icon: null,
  config: {},
  visibility: 'everyone',
  memberMayNarrow: false,
  editBy: 'owner',
  groupIds: [],
  required: 'none',
  onSignup: false,
  searchable: false,
};

/**
 * One custom field: its type, name, settings for its type, and who sees, fills
 * in and has it. A pattern can be tried here as it is typed; the server checks
 * it again (and refuses one that could stall a request) when it is saved.
 */
export default class FieldModal extends KitFormModal<FieldModalAttrs> {
  values!: FieldAttributes;
  keyTouched = false;
  sample = '';

  oninit(vnode: any) {
    super.oninit(vnode);
    const field = this.attrs.field?.attributes;
    this.values = JSON.parse(JSON.stringify(field ? { ...BLANK, ...field } : BLANK));
    this.keyTouched = !!field;
  }

  className() {
    return 'DossierFieldModal Modal--large';
  }

  title() {
    return this.attrs.field ? t('fields.modal.edit_title', { name: this.attrs.field.attributes.name }) : t('fields.modal.new_title');
  }

  submitLabel() {
    return t('fields.modal.save');
  }

  /** Key and type are fixed once members have answered: no answer is ever read as another type. */
  locked() {
    return (this.attrs.field?.attributes.answerCount || 0) > 0;
  }

  get config() {
    return this.values.config;
  }

  fields() {
    const v = this.values;

    return [
      this.typePicker(),
      ...this.about(),
      <fieldset className="DossierFieldModal-settings">
        <legend>{t(`fields.types.${v.type}`)}</legend>
        {this.typeSettings(v.type)}
      </fieldset>,
      ...this.access(),
    ];
  }

  /** The type tiles; fixed once members have answered. */
  typePicker() {
    const v = this.values;

    return (
      <FormRow label={t('fields.modal.type')} help={this.locked() ? t('fields.modal.type_locked') : undefined}>
        <div className="DossierFieldModal-types" role="group" aria-label={t('fields.modal.type')}>
          {TYPES.map((type) => (
            <button
              type="button"
              className={'DossierFieldModal-type' + (v.type === type ? ' is-active' : '')}
              aria-pressed={String(v.type === type)}
              disabled={this.locked() && v.type !== type}
              onclick={() => this.pickType(type)}
            >
              <span className={`DossierAdmin-glyph DossierAdmin-glyph--${type}`} aria-hidden="true">
                {GLYPHS[type]}
              </span>
              {t(`fields.types.${type}`)}
            </button>
          ))}
        </div>
      </FormRow>
    );
  }

  /** Name, key, help and icon. */
  about() {
    return [this.nameRow(), this.helpRow()];
  }

  nameRow() {
    const v = this.values;

    return (
      <div className="DossierFieldModal-pair">
        <FormRow label={t('fields.modal.name')} for="dossier-field-name">
          <input
            id="dossier-field-name"
            className="FormControl"
            maxlength={80}
            required
            value={v.name}
            oninput={(e: InputEvent) => {
              v.name = (e.target as HTMLInputElement).value;
              if (!this.keyTouched && !this.attrs.field) v.key = keyFrom(v.name);
            }}
          />
        </FormRow>
        <FormRow label={t('fields.modal.key')} for="dossier-field-key" help={t('fields.modal.key_help')}>
          <input
            id="dossier-field-key"
            className="FormControl"
            maxlength={40}
            pattern="[a-z][a-z0-9_]{1,39}"
            required
            disabled={this.locked()}
            value={v.key}
            oninput={(e: InputEvent) => {
              v.key = (e.target as HTMLInputElement).value;
              this.keyTouched = true;
            }}
          />
        </FormRow>
      </div>
    );
  }

  helpRow() {
    const v = this.values;

    return (
      <div className="DossierFieldModal-pair">
        <FormRow label={t('fields.modal.help')} for="dossier-field-help">
          <input
            id="dossier-field-help"
            className="FormControl"
            maxlength={255}
            value={v.help || ''}
            oninput={(e: InputEvent) => (v.help = (e.target as HTMLInputElement).value || null)}
          />
        </FormRow>
        <FormRow label={t('fields.modal.icon')} for="dossier-field-icon" help={t('fields.modal.icon_help')}>
          <input
            id="dossier-field-icon"
            className="FormControl"
            maxlength={60}
            placeholder="fas fa-gamepad"
            value={v.icon || ''}
            oninput={(e: InputEvent) => (v.icon = (e.target as HTMLInputElement).value || null)}
          />
        </FormRow>
      </div>
    );
  }

  /** Who sees it, who fills it in, required, sign-up, finding members, groups. */
  access() {
    return [this.visibilityRow(), this.editRow(), this.signupRow(), this.groupsRow()];
  }

  visibilityRow() {
    const v = this.values;

    return (
      <div className="DossierFieldModal-pair">
        <FormRow label={t('fields.modal.visibility')} for="dossier-field-visibility" help={t('fields.modal.visibility_help')}>
          {this.select('dossier-field-visibility', v.visibility, LEVELS, (value) => (v.visibility = value as any), 'fields.levels')}
        </FormRow>
        <FormRow label={t('fields.modal.required')} for="dossier-field-required" help={t(`fields.modal.required_help_${v.required}`)}>
          {this.select('dossier-field-required', v.required, REQUIRED, (value) => (v.required = value as any), 'fields.modal.required_options')}
        </FormRow>
      </div>
    );
  }

  editRow() {
    const v = this.values;

    return (
      <div className="DossierFieldModal-pair">
        <FormRow label={t('fields.modal.edit_by')} for="dossier-field-edit-by">
          {this.select('dossier-field-edit-by', v.editBy, ['owner', 'staff'], (value) => (v.editBy = value as any), 'fields.modal.edit_by_options')}
        </FormRow>
        <FormRow label={t('fields.modal.narrow')}>
          <Switch state={v.memberMayNarrow} onchange={(on: boolean) => (v.memberMayNarrow = on)}>
            {t('fields.modal.narrow_label')}
          </Switch>
        </FormRow>
      </div>
    );
  }

  signupRow() {
    const v = this.values;

    return (
      <div className="DossierFieldModal-pair">
        <FormRow label={t('fields.modal.signup')} help={t('fields.modal.signup_help')}>
          <Switch state={v.onSignup} disabled={v.editBy === 'staff' || v.groupIds.length > 0} onchange={(on: boolean) => (v.onSignup = on)}>
            {t('fields.modal.signup_label')}
          </Switch>
        </FormRow>
        <FormRow label={t('fields.modal.searchable')} help={t('fields.modal.searchable_help')}>
          <Switch
            state={v.searchable}
            disabled={!['dropdown', 'multi', 'number', 'checkbox'].includes(v.type)}
            onchange={(on: boolean) => (v.searchable = on)}
          >
            {t('fields.modal.searchable_label')}
          </Switch>
        </FormRow>
      </div>
    );
  }

  groupsRow() {
    const v = this.values;

    return (
      <FormRow label={t('fields.modal.groups')} help={t('fields.modal.groups_help')}>
        <div className="DossierFieldModal-groups">
          {app.store
            .all<any>('groups')
            .filter((group) => !['2', '3'].includes(group.id()))
            .map((group) => {
              const id = Number(group.id());
              const on = v.groupIds.includes(id);

              return (
                <label className="checkbox">
                  <input type="checkbox" checked={on} onchange={() => (v.groupIds = on ? v.groupIds.filter((g) => g !== id) : [...v.groupIds, id])} />
                  {group.namePlural()}
                </label>
              );
            })}
        </div>
      </FormRow>
    );
  }

  pickType(type: FieldType) {
    if (this.locked()) return;
    this.values.type = type;
    this.values.config = {};
  }

  /** A number setting of the field's type. */
  num(key: string, label: string, attrs: Record<string, unknown> = {}) {
    const c = this.config;

    return (
      <FormRow label={label} for={`dossier-config-${key}`}>
        <input
          id={`dossier-config-${key}`}
          className="FormControl"
          type="number"
          value={c[key] ?? ''}
          oninput={(e: InputEvent) => {
            const value = (e.target as HTMLInputElement).value;
            c[key] = value === '' ? undefined : Number(value);
          }}
          {...attrs}
        />
      </FormRow>
    );
  }

  /** A text setting of the field's type. */
  text(key: string, label: string, attrs: Record<string, unknown> = {}, help?: string) {
    const c = this.config;

    return (
      <FormRow label={label} for={`dossier-config-${key}`} help={help}>
        <input
          id={`dossier-config-${key}`}
          className="FormControl"
          value={c[key] ?? ''}
          oninput={(e: InputEvent) => (c[key] = (e.target as HTMLInputElement).value || undefined)}
          {...attrs}
        />
      </FormRow>
    );
  }

  typeSettings(type: FieldType) {
    switch (type) {
      case 'text':
        return this.textSettings();
      case 'textarea':
        return [
          this.num('max', t('fields.modal.max_length'), { min: 1, max: 5000, placeholder: '1000' }),
          <p className="helpText">{t('fields.modal.markdown_help')}</p>,
        ];
      case 'number':
        return [
          <div className="DossierFieldModal-pair">
            {this.num('min', t('fields.modal.min'))}
            {this.num('max', t('fields.modal.max'))}
          </div>,
          <div className="DossierFieldModal-pair">
            {this.num('decimals', t('fields.modal.decimals'), { min: 0, max: 4, placeholder: '0' })}
            {this.text('unit', t('fields.modal.unit'), { maxlength: 20 })}
          </div>,
        ];
      case 'dropdown':
      case 'multi':
        return [
          this.options(),
          type === 'multi' ? (
            <div className="DossierFieldModal-pair">
              {this.num('minPicks', t('fields.modal.min_picks'), { min: 0, max: 100 })}
              {this.num('maxPicks', t('fields.modal.max_picks'), { min: 1, max: 100 })}
            </div>
          ) : null,
        ];
      case 'checkbox':
        return this.text('label', t('fields.modal.checkbox_label'), { maxlength: 80 }, t('fields.modal.checkbox_help'));
      case 'date':
        return this.dateSettings();
      case 'url':
        return this.urlSettings();
    }
  }

  textSettings() {
    const c = this.config;

    return [
      <div className="DossierFieldModal-pair">
        {this.num('max', t('fields.modal.max_length'), { min: 1, max: 255, placeholder: '100' })}
        {this.text('prefix', t('fields.modal.prefix'), { maxlength: 20, placeholder: '@' })}
      </div>,
      this.text('placeholder', t('fields.modal.placeholder'), { maxlength: 80 }),
      <div className="DossierFieldModal-pattern">
        <div className="DossierFieldModal-pair">
          {this.text(
            'pattern',
            t('fields.modal.pattern'),
            { maxlength: 200, spellcheck: false, className: 'FormControl DossierFieldModal-mono' },
            t('fields.modal.pattern_help')
          )}
          {this.text('patternMessage', t('fields.modal.pattern_message'), { maxlength: 150 })}
        </div>
        {c.pattern ? this.tester(c.pattern) : null}
      </div>,
    ];
  }

  dateSettings() {
    const c = this.config;

    return [
      <FormRow label={t('fields.modal.month')}>
        <Switch state={!!c.month} onchange={(on: boolean) => (c.month = on || undefined)}>
          {t('fields.modal.month_label')}
        </Switch>
      </FormRow>,
      <div className="DossierFieldModal-pair">
        {this.text('min', t('fields.modal.earliest'), { type: 'date' })}
        {this.text('max', t('fields.modal.latest'), { type: 'date' })}
      </div>,
    ];
  }

  urlSettings() {
    const c = this.config;

    return (
      <FormRow label={t('fields.modal.domains')} for="dossier-config-domains" help={t('fields.modal.domains_help')}>
        <input
          id="dossier-config-domains"
          className="FormControl"
          placeholder="twitch.tv, youtube.com"
          value={(c.domains || []).join(', ')}
          oninput={(e: InputEvent) =>
            (c.domains = (e.target as HTMLInputElement).value
              .split(',')
              .map((d) => d.trim())
              .filter(Boolean))
          }
        />
      </FormRow>
    );
  }

  /** The admin's pattern tried on a sample, in the browser (the server's check is the one that counts). */
  tester(pattern: string) {
    let result: boolean | null = null;
    try {
      result = new RegExp(pattern, 'u').test(this.sample);
    } catch (e) {
      result = null;
    }
    const state = result === null ? 'invalid' : !this.sample ? 'idle' : result ? 'match' : 'miss';

    return (
      <FormRow label={t('fields.modal.try_it')} for="dossier-pattern-sample">
        <div className={`DossierFieldModal-tester DossierFieldModal-tester--${state}`}>
          <input
            id="dossier-pattern-sample"
            className="FormControl"
            value={this.sample}
            oninput={(e: InputEvent) => (this.sample = (e.target as HTMLInputElement).value)}
          />
          <span role="status">{t(`fields.modal.tester_${state}`)}</span>
        </div>
      </FormRow>
    );
  }

  options() {
    const c = this.config;
    const options: FieldOption[] = (c.options = c.options || []);

    return (
      <FormRow label={t('fields.modal.options')} help={t('fields.modal.options_help')}>
        <ol className="DossierFieldModal-options">
          {options.map((option, index) => (
            <li key={option.key || `new-${index}`}>
              <input
                className="FormControl"
                maxlength={80}
                aria-label={t('fields.modal.option_label', { number: index + 1 })}
                value={option.label}
                oninput={(e: InputEvent) => (option.label = (e.target as HTMLInputElement).value)}
              />
              <Button
                className="Button Button--icon"
                icon="fas fa-arrow-up"
                aria-label={t('fields.modal.option_up')}
                disabled={index === 0}
                onclick={() => options.splice(index - 1, 0, ...options.splice(index, 1))}
              />
              <Button
                className="Button Button--icon"
                icon="fas fa-times"
                aria-label={t('fields.modal.option_remove')}
                onclick={() => options.splice(index, 1)}
              />
            </li>
          ))}
        </ol>
        <Button className="Button" icon="fas fa-plus" onclick={() => options.push({ label: '' })}>
          {t('fields.modal.option_add')}
        </Button>
      </FormRow>
    );
  }

  select(id: string, value: string, choices: readonly string[], onchange: (value: string) => void, prefix: string) {
    return (
      <span className="Select">
        <select id={id} className="Select-input FormControl" value={value} onchange={(e: Event) => onchange((e.target as HTMLSelectElement).value)}>
          {choices.map((choice) => (
            <option value={choice}>{t(`${prefix}.${choice}`)}</option>
          ))}
        </select>
        <i aria-hidden="true" className="icon fas fa-sort Select-caret" />
      </span>
    );
  }

  save() {
    const field = this.attrs.field;
    const attributes = { ...this.values };
    delete attributes.answerCount;
    delete attributes.position;
    if (attributes.config.options) attributes.config.options = attributes.config.options.filter((o: FieldOption) => o.label.trim());

    const record = field ? field.model : app.store.createRecord<DossierField>('dossier-fields');

    return record.save(attributes as unknown as Record<string, unknown>, { errorHandler: this.onerror.bind(this) }).then(() => this.attrs.onsaved());
  }
}
