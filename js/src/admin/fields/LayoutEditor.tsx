import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import Switch from 'flarum/common/components/Switch';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import saveSettings from 'flarum/admin/utils/saveSettings';
import Pill from '../../common/kit/Pill';
import { GLYPHS, loadFields, type FieldRecord } from './types';
import { t } from '../util';

const KEY = 'ernestdefoe-dossier.layout';
const MODULES = ['about', 'timeline', 'skills', 'languages', 'projects', 'series', 'builds', 'certificates', 'links', 'open_to', 'fields'];
const CARD_MAX = 4;
const POST_MAX = 2;
const CARD_TYPES = ['text', 'number', 'dropdown', 'multi', 'checkbox', 'date', 'url'];
const POST_TYPES = ['text', 'number', 'dropdown', 'checkbox', 'date', 'url'];

type Section = { section: string; title: string; fields: string[] };
type Item = string | Section;
type Zone = 'main' | 'sidebar';

interface LayoutState {
  main: Item[];
  sidebar: Item[];
  hidden: string[];
  card: string[];
  post: string[];
  memberReorder: boolean;
}

const idOf = (item: Item) => (typeof item === 'string' ? item : item.section);

/**
 * Where everything goes: the profile's main column and sidebar (built-in modules, single custom fields and
 * sections of fields), the modules hidden everywhere, the fields on the card (at most 4) and beside a
 * member's name on posts (at most 2), and whether members may reorder their own main column. Every action
 * is a button or a select, so it all works from the keyboard and on a phone; rows can also be dragged.
 * The server checks the limits again when it is saved.
 */
export default class LayoutEditor extends Component {
  layout!: LayoutState;
  fields: FieldRecord[] | null = null;
  dirty = false;
  saving = false;
  dragged: { zone: Zone; index: number } | null = null;

  oninit(vnode: any) {
    super.oninit(vnode);
    const cleaned = app.forum.attribute<any>('dossierLayout') || { main: MODULES, sidebar: [], card: [], post: [], memberReorder: false };
    let hidden: string[] = [];
    try {
      hidden = JSON.parse(app.data.settings[KEY] || '{}').hidden || [];
    } catch (e) {
      hidden = [];
    }
    this.layout = JSON.parse(JSON.stringify({ ...cleaned, hidden: hidden.filter((key) => MODULES.includes(key)) }));
    loadFields().then((fields) => {
      this.fields = fields;
      m.redraw();
    });
  }

  view() {
    if (!this.fields) return <LoadingIndicator />;
    const L = this.layout;

    return (
      <div className="DossierLayoutEditor">
        <div className="DossierAdmin-fieldsHead">
          <div>
            <h3>{t('layout.heading')}</h3>
            <p className="helpText">{t('layout.help')}</p>
          </div>
          <Button className="Button Button--primary" icon="fas fa-check" loading={this.saving} disabled={!this.dirty} onclick={() => this.save()}>
            {t('layout.save')}
          </Button>
        </div>

        <div className="DossierLayoutEditor-zones">{(['main', 'sidebar'] as Zone[]).map((zone) => this.zone(zone))}</div>

        {this.addBar()}

        {this.hiddenList()}

        <div className="DossierLayoutEditor-zones">
          {this.picker('card', CARD_MAX, CARD_TYPES)}
          {this.picker('post', POST_MAX, POST_TYPES)}
        </div>

        <div className="Form-group">
          <Switch state={L.memberReorder} onchange={(on: boolean) => this.change(() => (L.memberReorder = on))}>
            {t('layout.member_reorder')}
          </Switch>
          <p className="helpText">{t('layout.member_reorder_help')}</p>
        </div>
      </div>
    );
  }

  /** "Add a section" and "Place a field on its own". */
  addBar() {
    const L = this.layout;

    return (
      <div className="DossierLayoutEditor-add">
        <Button className="Button" icon="fas fa-layer-group" onclick={() => this.addSection()}>
          {t('layout.add_section')}
        </Button>
        {this.unplaced().length ? (
          <span className="Select">
            <select
              className="Select-input FormControl"
              aria-label={t('layout.place_field')}
              value=""
              onchange={(e: Event) => {
                this.change(() => L.main.push(`field:${(e.target as HTMLSelectElement).value}`));
              }}
            >
              <option value="">{t('layout.place_field')}</option>
              {this.unplaced().map((f) => (
                <option value={f.attributes.key}>{f.attributes.name}</option>
              ))}
            </select>
            <i aria-hidden="true" className="icon fas fa-sort Select-caret" />
          </span>
        ) : null}
      </div>
    );
  }

  /** The hidden modules, each with a Show button. */
  hiddenList() {
    const L = this.layout;

    return L.hidden.length ? (
      <div className="DossierLayoutEditor-hidden">
        <h4>{t('layout.hidden')}</h4>
        <p className="helpText">{t('layout.hidden_help')}</p>
        <div className="DossierLayoutEditor-chips">
          {L.hidden.map((key) => (
            <Pill
              tone="muted"
              icon="fas fa-eye-slash"
              onclick={() => this.change(() => ((L.hidden = L.hidden.filter((k) => k !== key)), L.main.push(key)))}
            >
              {t('layout.show', { name: this.label(key) })}
            </Pill>
          ))}
        </div>
      </div>
    ) : null;
  }

  zone(zone: Zone) {
    const items = this.layout[zone];

    return (
      <div
        className="DossierLayoutEditor-zone"
        ondragover={(e: DragEvent) => e.preventDefault()}
        ondrop={(e: DragEvent) => {
          e.preventDefault();
          if (this.dragged) this.moveTo(this.dragged.zone, this.dragged.index, zone, items.length);
        }}
      >
        <h4>{t(`layout.zone_${zone}`)}</h4>
        <ol className="DossierLayoutEditor-items">{items.map((item, index) => this.row(zone, item, index))}</ol>
        {!items.length ? <p className="helpText">{t('layout.zone_empty')}</p> : null}
      </div>
    );
  }

  row(zone: Zone, item: Item, index: number) {
    const section = typeof item === 'string' ? null : item;
    const field = typeof item === 'string' && item.startsWith('field:') ? this.field(item.slice(6)) : null;

    return (
      <li
        key={idOf(item)}
        className={'DossierLayoutEditor-item' + (section ? ' DossierLayoutEditor-item--section' : '')}
        draggable="true"
        ondragstart={() => (this.dragged = { zone, index })}
        ondragend={() => (this.dragged = null)}
        ondrop={(e: DragEvent) => {
          e.preventDefault();
          e.stopPropagation();
          if (this.dragged) this.moveTo(this.dragged.zone, this.dragged.index, zone, index);
        }}
      >
        <div className="DossierLayoutEditor-itemHead">
          <span className="DossierLayoutEditor-grip" aria-hidden="true">
            ⋮⋮
          </span>
          {field ? <span className={`DossierAdmin-glyph DossierAdmin-glyph--${field.attributes.type}`}>{GLYPHS[field.attributes.type]}</span> : null}
          {this.rowName(item, section, field)}
          {this.rowActions(zone, item, index)}
        </div>
        {section ? this.sectionFields(section) : null}
      </li>
    );
  }

  /** A row's name: a section's editable title, or a module's or field's name, and what kind it is. */
  rowName(item: Item, section: Section | null, field: FieldRecord | null | undefined) {
    return (
      <div className="DossierLayoutEditor-name">
        {section ? (
          <input
            className="FormControl"
            maxlength={60}
            aria-label={t('layout.section_title')}
            value={section.title}
            oninput={(e: InputEvent) => this.change(() => (section.title = (e.target as HTMLInputElement).value))}
          />
        ) : (
          <strong>{this.label(item as string)}</strong>
        )}
        <span className="DossierLayoutEditor-kind">
          {section ? t('layout.kind_section', { count: section.fields.length }) : field ? t('layout.kind_field') : t('layout.kind_module')}
        </span>
      </div>
    );
  }

  /** Up, down, to the other zone, and hide (a built-in) or remove (a field or section). */
  rowActions(zone: Zone, item: Item, index: number) {
    const items = this.layout[zone];
    const other: Zone = zone === 'main' ? 'sidebar' : 'main';

    return (
      <div className="DossierLayoutEditor-actions">
        <Button
          className="Button Button--icon"
          icon="fas fa-arrow-up"
          aria-label={t('layout.move_up', { name: this.title(item) })}
          disabled={index === 0}
          onclick={() => this.moveTo(zone, index, zone, index - 1)}
        />
        <Button
          className="Button Button--icon"
          icon="fas fa-arrow-down"
          aria-label={t('layout.move_down', { name: this.title(item) })}
          disabled={index === items.length - 1}
          onclick={() => this.moveTo(zone, index, zone, index + 2)}
        />
        <Button className="Button" onclick={() => this.moveTo(zone, index, other, this.layout[other].length)}>
          {t(`layout.to_${other}`)}
        </Button>
        {typeof item === 'string' && MODULES.includes(item) ? (
          <Button
            className="Button Button--icon"
            icon="fas fa-eye-slash"
            aria-label={t('layout.hide', { name: this.title(item) })}
            onclick={() => this.change(() => (items.splice(index, 1), this.layout.hidden.push(item)))}
          />
        ) : (
          <Button
            className="Button Button--icon"
            icon="fas fa-times"
            aria-label={t('layout.remove', { name: this.title(item) })}
            onclick={() => this.change(() => items.splice(index, 1))}
          />
        )}
      </div>
    );
  }

  /** The fields in a section: tick to put one in (each field sits in one place only). */
  sectionFields(section: Section) {
    const free = new Set([...section.fields, ...this.unplaced().map((f) => f.attributes.key)]);

    return (
      <div className="DossierLayoutEditor-sectionFields" role="group" aria-label={t('layout.section_fields', { title: section.title })}>
        {this.fields!.filter((f) => free.has(f.attributes.key)).map((f) => {
          const on = section.fields.includes(f.attributes.key);
          return (
            <label className="checkbox">
              <input
                type="checkbox"
                checked={on}
                onchange={() =>
                  this.change(
                    () => (section.fields = on ? section.fields.filter((k) => k !== f.attributes.key) : [...section.fields, f.attributes.key])
                  )
                }
              />
              {f.attributes.name}
            </label>
          );
        })}
        {!free.size ? <span className="helpText">{t('layout.no_free_fields')}</span> : null}
      </div>
    );
  }

  /** The card or post-header zone: up to `max` fields of the types that fit, in order. */
  picker(zone: 'card' | 'post', max: number, types: string[]) {
    const keys = this.layout[zone];
    const choices = this.fields!.filter((f) => types.includes(f.attributes.type) && !keys.includes(f.attributes.key));

    return (
      <div className="DossierLayoutEditor-zone">
        <h4>
          {t(`layout.zone_${zone}`)} <span className="DossierLayoutEditor-count">{t('layout.count', { count: keys.length, max })}</span>
        </h4>
        <p className="helpText">{t(`layout.zone_${zone}_help`)}</p>
        <ol className="DossierLayoutEditor-items">{keys.map((key, index) => this.pickerRow(keys, key, index))}</ol>
        {keys.length < max && choices.length ? (
          <span className="Select">
            <select
              className="Select-input FormControl"
              aria-label={t(`layout.add_${zone}`)}
              value=""
              onchange={(e: Event) => this.change(() => keys.push((e.target as HTMLSelectElement).value))}
            >
              <option value="">{t(`layout.add_${zone}`)}</option>
              {choices.map((f) => (
                <option value={f.attributes.key}>{f.attributes.name}</option>
              ))}
            </select>
            <i aria-hidden="true" className="icon fas fa-sort Select-caret" />
          </span>
        ) : null}
      </div>
    );
  }

  /** One field in the card or post-header zone: up, and remove. */
  pickerRow(keys: string[], key: string, index: number) {
    return (
      <li key={key} className="DossierLayoutEditor-item">
        <div className="DossierLayoutEditor-itemHead">
          <div className="DossierLayoutEditor-name">
            <strong>{this.field(key)?.attributes.name || key}</strong>
          </div>
          <div className="DossierLayoutEditor-actions">
            <Button
              className="Button Button--icon"
              icon="fas fa-arrow-up"
              aria-label={t('layout.move_up', { name: this.field(key)?.attributes.name || key })}
              disabled={index === 0}
              onclick={() => this.change(() => keys.splice(index - 1, 0, ...keys.splice(index, 1)))}
            />
            <Button
              className="Button Button--icon"
              icon="fas fa-times"
              aria-label={t('layout.remove', { name: this.field(key)?.attributes.name || key })}
              onclick={() => this.change(() => keys.splice(index, 1))}
            />
          </div>
        </div>
      </li>
    );
  }

  field(key: string) {
    return this.fields!.find((f) => f.attributes.key === key);
  }

  label(key: string) {
    return key.startsWith('field:') ? this.field(key.slice(6))?.attributes.name || key : t(`layout.modules.${key}`);
  }

  title(item: Item) {
    return typeof item === 'string' ? this.label(item) : item.title;
  }

  /** Fields not on their own and not in a section: these show in the Profile module. */
  unplaced() {
    const placed = new Set<string>();
    for (const item of [...this.layout.main, ...this.layout.sidebar]) {
      if (typeof item !== 'string') item.fields.forEach((k) => placed.add(k));
      else if (item.startsWith('field:')) placed.add(item.slice(6));
    }

    return this.fields!.filter((f) => !placed.has(f.attributes.key));
  }

  addSection() {
    const n = [...this.layout.main, ...this.layout.sidebar].filter((i) => typeof i !== 'string').length + 1;
    this.change(() => this.layout.main.push({ section: `s-${Date.now().toString(36)}`, title: t('layout.new_section', { number: n }), fields: [] }));
  }

  /** Move an item to `to` (an index in the target list, counted before the item is taken out). */
  moveTo(from: Zone, index: number, zone: Zone, to: number) {
    this.change(() => {
      const [item] = this.layout[from].splice(index, 1);
      const at = from === zone && to > index ? to - 1 : to;
      this.layout[zone].splice(Math.max(0, Math.min(at, this.layout[zone].length)), 0, item);
    });
  }

  change(fn: () => unknown) {
    fn();
    this.dirty = true;
  }

  save() {
    this.saving = true;
    saveSettings({ [KEY]: JSON.stringify({ v: 2, ...this.layout }) })
      .then(() => {
        this.dirty = false;
        app.alerts.show({ type: 'success' }, t('layout.saved'));
      })
      .finally(() => {
        this.saving = false;
        m.redraw();
      });
  }
}
