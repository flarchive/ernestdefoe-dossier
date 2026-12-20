import type { IFormModalAttrs } from 'flarum/common/components/FormModal';
import KitFormModal from '../../common/kit/KitFormModal';
import FormRow from '../../common/kit/FormRow';
import { t } from '../util';

interface CustomField {
  key: string;
  type: 'text' | 'textarea' | 'number' | 'dropdown' | 'multi' | 'checkbox' | 'date' | 'url';
  name: string;
  help: string | null;
  config: Record<string, any>;
  visibility: string;
  memberMayNarrow: boolean;
  ownLevel: string | null;
  required: 'none' | 'nudge' | 'posting';
  canEdit: boolean;
  value: any;
}

export interface FieldsModalAttrs extends IFormModalAttrs {
  page: any;
}

const LEVELS = ['everyone', 'members', 'staff', 'owner'];

/**
 * The member's answers to the admin's profile fields. Each answer is checked
 * by the server, which has the last word; a pattern is tried here first so a
 * mistake shows before saving.
 */
export default class FieldsModal extends KitFormModal<FieldsModalAttrs> {
  answers: Record<string, any> = {};
  levels: Record<string, string | null> = {};
  errors: Record<string, string> = {};

  oninit(vnode: any) {
    super.oninit(vnode);
    for (const field of this.editable()) {
      this.answers[field.key] = field.value ?? (field.type === 'multi' ? [] : field.type === 'checkbox' ? false : '');
      this.levels[field.key] = field.ownLevel;
    }
  }

  className() {
    return 'DossierModal DossierFieldsModal Modal--medium';
  }

  title() {
    return t('fields.modal_title');
  }

  submitLabel() {
    return t('modals.save');
  }

  editable(): CustomField[] {
    return (this.attrs.page.dossier.customFields || []).filter((field: CustomField) => field.canEdit);
  }

  fields() {
    return this.editable().map((field) => {
      const id = `dossier-field-${field.key}`;

      return (
        <FormRow
          label={[field.name, field.required !== 'none' ? <span className="DossierFieldsModal-required"> {t('fields.required')}</span> : null]}
          for={field.type === 'multi' ? undefined : id}
          help={field.help || undefined}
          error={this.errors[field.key]}
        >
          {this.control(field, id)}
          {field.memberMayNarrow ? this.narrow(field) : null}
        </FormRow>
      );
    });
  }

  control(field: CustomField, id: string) {
    const c = field.config || {};
    const set = (value: any) => {
      this.answers[field.key] = value;
      delete this.errors[field.key];
    };
    const value = this.answers[field.key];
    const input = (attrs: Record<string, unknown>) => (
      <input id={id} className="FormControl" value={value ?? ''} oninput={(e: InputEvent) => set((e.target as HTMLInputElement).value)} {...attrs} />
    );

    switch (field.type) {
      case 'text':
        return (
          <div className="DossierFieldsModal-prefixed">
            {c.prefix ? <span className="DossierFieldsModal-prefix">{c.prefix}</span> : null}
            {input({ maxlength: c.max || 100, placeholder: c.placeholder || '', onblur: () => this.checkPattern(field) })}
          </div>
        );
      case 'textarea':
        return this.textarea(field, id, value, set);
      case 'number':
        return (
          <div className="DossierFieldsModal-prefixed">
            {input({
              type: 'number',
              min: c.min,
              max: c.max,
              step: c.decimals ? 1 / 10 ** c.decimals : 1,
              inputmode: c.decimals ? 'decimal' : 'numeric',
            })}
            {c.unit ? <span className="DossierFieldsModal-unit">{c.unit}</span> : null}
          </div>
        );
      case 'dropdown':
        return this.dropdown(field, id, value, set);
      case 'multi':
        return this.choices(field, id, value, set);
      case 'checkbox':
        return (
          <label className="checkbox">
            <input id={id} type="checkbox" checked={!!value} onchange={(e: Event) => set((e.target as HTMLInputElement).checked)} />
            {c.label || field.name}
          </label>
        );
      case 'date':
        return c.month ? input({ type: 'month', value: value ? String(value).slice(0, 7) : '' }) : input({ type: 'date', min: c.min, max: c.max });
      case 'url':
        return input({ type: 'url', inputmode: 'url', maxlength: 255, placeholder: c.domains?.length ? `https://${c.domains[0]}/…` : 'https://' });
    }
  }

  textarea(field: CustomField, id: string, value: any, set: (value: any) => void) {
    return (
      <textarea
        id={id}
        className="FormControl"
        rows={5}
        maxlength={field.config?.max || 1000}
        value={value ?? ''}
        oninput={(e: InputEvent) => set((e.target as HTMLTextAreaElement).value)}
      />
    );
  }

  /** A native select: works with every screen reader and phone picker. */
  dropdown(field: CustomField, id: string, value: any, set: (value: any) => void) {
    const c = field.config || {};

    return (
      <span className="Select">
        <select id={id} className="Select-input FormControl" value={value ?? ''} onchange={(e: Event) => set((e.target as HTMLSelectElement).value)}>
          <option value="">{t('fields.none_picked')}</option>
          {(c.options || []).map((option: { key: string; label: string }) => (
            <option value={option.key}>{option.label}</option>
          ))}
        </select>
        <i aria-hidden="true" className="icon fas fa-sort Select-caret" />
      </span>
    );
  }

  /** Multi-select options as tick boxes, chip-shaped. */
  choices(field: CustomField, id: string, value: any, set: (value: any) => void) {
    const c = field.config || {};

    return (
      <div className="DossierFieldsModal-choices" role="group" aria-label={field.name}>
        {(c.options || []).map((option: { key: string; label: string }) => {
          const on = (value || []).includes(option.key);

          return (
            <label className={'DossierFieldsModal-choice' + (on ? ' is-on' : '')}>
              <input
                type="checkbox"
                checked={on}
                onchange={() => set(on ? value.filter((k: string) => k !== option.key) : [...(value || []), option.key])}
              />
              {option.label}
            </label>
          );
        })}
      </div>
    );
  }

  /** A member may show their answer to fewer people than the field does, never more. */
  narrow(field: CustomField) {
    const widest = LEVELS.indexOf(field.visibility);
    const choices = LEVELS.slice(Math.max(0, widest));

    return (
      <span className="Select DossierFieldsModal-narrow">
        <select
          className="Select-input FormControl"
          aria-label={t('fields.narrow_for', { name: field.name })}
          value={this.levels[field.key] || field.visibility}
          onchange={(e: Event) => {
            const level = (e.target as HTMLSelectElement).value;
            this.levels[field.key] = level === field.visibility ? null : level;
          }}
        >
          {choices.map((level) => (
            <option value={level}>{t(`fields.levels.${level}`)}</option>
          ))}
        </select>
        <i aria-hidden="true" className="icon fas fa-sort Select-caret" />
      </span>
    );
  }

  /** The admin's pattern, tried in the browser; one the browser can't read is left to the server. */
  checkPattern(field: CustomField): boolean {
    const pattern = field.config?.pattern;
    const value = String(this.answers[field.key] ?? '').trim();
    if (!pattern || !value) return true;

    try {
      if (!new RegExp(pattern, 'u').test(value)) {
        this.errors[field.key] = field.config.patternMessage || t('fields.pattern_mismatch');
        return false;
      }
    } catch (e) {
      // A pattern only the server's PCRE understands: the server checks it.
    }

    return true;
  }

  save() {
    const ok = this.editable().map((field) => field.type !== 'text' || this.checkPattern(field));
    if (ok.includes(false)) return Promise.reject(new Error('pattern'));

    const fields: Record<string, any> = {};
    const fieldVisibility: Record<string, string | null> = {};

    for (const field of this.editable()) {
      const value = this.answers[field.key];
      fields[field.key] = value === '' || (Array.isArray(value) && !value.length) || value === false ? null : value;
      if (field.memberMayNarrow) fieldVisibility[field.key] = this.levels[field.key];
    }

    return this.attrs.page.save('PATCH', '', { fields, fieldVisibility }, { errorHandler: this.onerror.bind(this) });
  }
}
