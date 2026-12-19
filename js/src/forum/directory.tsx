import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import Dropdown from 'flarum/common/components/Dropdown';
import Button from 'flarum/common/components/Button';
import Separator from 'flarum/common/components/Separator';
import type ItemList from 'flarum/common/utils/ItemList';
import type Mithril from 'mithril';
import { t } from './util';

interface SearchField {
  key: string;
  type: 'dropdown' | 'multi' | 'number' | 'checkbox';
  name: string;
  options: { key: string; label: string }[];
  min: number | null;
  max: number | null;
  label: string | null;
}

/**
 * With fof/user-directory, its toolbar gets a "Profile fields" filter: one choice per field the viewer may
 * find members by (an option, a ticked checkbox, or a number at least a quarter, half or three quarters of
 * the way up its range). The server decides what matches (filter[dossier]); this only builds the terms.
 */
export default function directory() {
  if (!('fof-user-directory' in flarum.extensions)) return;

  extend('ext:fof/user-directory/forum/components/UserDirectoryPage', 'viewItems', function (this: any, items: ItemList<Mithril.Children>) {
    const fields: SearchField[] = app.forum.attribute('dossierSearchFields') || [];
    if (!fields.length) return;

    this.dossierTerms ??= {};
    const terms: Record<string, string> = this.dossierTerms;
    const pick = (key: string, term: string | null) => {
      if (term === null || terms[key] === term) delete terms[key];
      else terms[key] = term;

      const params = { ...this.state.getParams() };
      const filter = { ...(params.filter || {}) };
      if (Object.keys(terms).length) filter.dossier = Object.values(terms);
      else delete filter.dossier;
      this.state.refreshParams({ ...params, filter }, 1);
    };

    const choices = menu(fields, terms, pick);

    const active = Object.keys(terms).length;

    items.add(
      'dossierFields',
      <Dropdown
        caretIcon="fas fa-sliders-h"
        label={active ? t('fields.directory_filter_active', { count: active }) : t('fields.directory_filter')}
        buttonClassName="Button"
        className="DossierDirectoryFilter"
      >
        {choices}
        {active ? <Separator /> : null}
        {active ? (
          <Button icon="fas fa-times" onclick={() => (Object.keys(terms).forEach((key) => delete terms[key]), pick('', null))}>
            {t('fields.directory_clear')}
          </Button>
        ) : null}
      </Dropdown>,
      90
    );
  });
}

/** The menu: per field its name, then one choice per option (or "yes", or a few number thresholds). */
function menu(fields: SearchField[], terms: Record<string, string>, pick: (key: string, term: string | null) => void): Mithril.Children[] {
  const choices: Mithril.Children[] = [];
  fields.forEach((field, index) => {
    if (index) choices.push(<Separator />);
    choices.push(<li className="Dropdown-header">{field.name}</li>);

    const option = (term: string, label: string) => (
      <Button icon={terms[field.key] === term ? 'fas fa-check' : true} active={terms[field.key] === term} onclick={() => pick(field.key, term)}>
        {label}
      </Button>
    );

    if (field.type === 'checkbox') choices.push(option(`${field.key}:1`, field.label || t('fields.directory_yes')));
    else if (field.type === 'number' && field.min !== null && field.max !== null && field.max > field.min) {
      for (const share of [0.25, 0.5, 0.75]) {
        const at = Math.round(field.min + (field.max - field.min) * share);
        choices.push(option(`${field.key}>=${at}`, t('fields.directory_at_least', { number: at })));
      }
    } else for (const o of field.options) choices.push(option(`${field.key}:${o.key}`, o.label));
  });

  return choices;
}
