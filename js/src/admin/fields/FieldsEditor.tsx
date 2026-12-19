import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import List, { ListRow } from '../../common/kit/List';
import Pill, { type PillTone } from '../../common/kit/Pill';
import EmptyState from '../../common/kit/EmptyState';
import FieldModal from './FieldModal';
import { GLYPHS, loadFields, type FieldRecord } from './types';
import { t, api } from '../util';

const TONES: Record<string, PillTone> = { everyone: 'success', members: 'primary', staff: 'warning', owner: 'muted' };

/**
 * The admin's custom profile fields: the list in the order members see them,
 * with buttons to move, edit and delete each one, and "New field".
 */
export default class FieldsEditor extends Component {
  fields: FieldRecord[] | null = null;

  oninit(vnode: any) {
    super.oninit(vnode);
    this.load();
  }

  load() {
    loadFields().then((fields) => {
      this.fields = fields;
      m.redraw();
    });
  }

  view() {
    return (
      <div className="DossierAdmin-fields">
        <div className="DossierAdmin-fieldsHead">
          <div>
            <h3>{t('fields.heading')}</h3>
            <p className="helpText">{t('fields.help')}</p>
          </div>
          <Button className="Button Button--primary" icon="fas fa-plus" onclick={() => this.edit(null)}>
            {t('fields.new')}
          </Button>
        </div>
        {this.fields === null ? <LoadingIndicator /> : this.fields.length ? this.list(this.fields) : this.empty()}
      </div>
    );
  }

  list(fields: FieldRecord[]) {
    return (
      <List className="DossierAdmin-fieldList">
        {fields.map((field, index) => {
          const a = field.attributes;

          return (
            <ListRow
              key={field.id}
              lead={<span className={`DossierAdmin-glyph DossierAdmin-glyph--${a.type}`}>{GLYPHS[a.type]}</span>}
              title={a.name}
              meta={[
                t(`fields.types.${a.type}`),
                a.required !== 'none' ? ` · ${t(`fields.required_${a.required}`)}` : '',
                a.editBy === 'staff' ? ` · ${t('fields.staff_edit')}` : '',
                a.groupIds.length ? ` · ${t('fields.groups_only', { count: a.groupIds.length })}` : '',
                ` · ${t('fields.answers', { count: a.answerCount || 0 })}`,
              ].join('')}
              actions={this.actions(field, index, fields.length)}
            />
          );
        })}
      </List>
    );
  }

  /** The visibility pill, then move, edit and delete. */
  actions(field: FieldRecord, index: number, count: number) {
    const a = field.attributes;

    return [
      <Pill tone={TONES[a.visibility]}>{t(`fields.levels.${a.visibility}`)}</Pill>,
      <Button
        className="Button Button--icon"
        icon="fas fa-arrow-up"
        aria-label={t('fields.move_up', { name: a.name })}
        disabled={index === 0}
        onclick={() => this.move(index, -1)}
      />,
      <Button
        className="Button Button--icon"
        icon="fas fa-arrow-down"
        aria-label={t('fields.move_down', { name: a.name })}
        disabled={index === count - 1}
        onclick={() => this.move(index, 1)}
      />,
      <Button className="Button Button--icon" icon="fas fa-pen" aria-label={t('fields.edit', { name: a.name })} onclick={() => this.edit(field)} />,
      <Button
        className="Button Button--icon"
        icon="fas fa-trash-alt"
        aria-label={t('fields.delete', { name: a.name })}
        onclick={() => this.remove(field)}
      />,
    ];
  }

  empty() {
    return (
      <EmptyState
        icon="fas fa-sliders-h"
        title={t('fields.empty_title')}
        text={t('fields.empty_text')}
        action={
          <Button className="Button Button--primary" icon="fas fa-plus" onclick={() => this.edit(null)}>
            {t('fields.new')}
          </Button>
        }
      />
    );
  }

  edit(field: FieldRecord | null) {
    app.modal.show(FieldModal, { field, onsaved: () => this.load() });
  }

  move(index: number, by: number) {
    const fields = this.fields!.slice();
    [fields[index], fields[index + by]] = [fields[index + by], fields[index]];
    this.fields = fields;
    app.request({ method: 'POST', url: api('/dossier-fields/order'), body: { ids: fields.map((f) => Number(f.id)) } });
  }

  remove(field: FieldRecord) {
    const count = field.attributes.answerCount || 0;
    const question = count
      ? t('fields.delete_confirm_answers', { name: field.attributes.name, count })
      : t('fields.delete_confirm', { name: field.attributes.name });

    if (!confirm(question)) return;

    field.model.delete().then(() => this.load());
  }
}
