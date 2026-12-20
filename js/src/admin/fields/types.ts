import app from 'flarum/admin/app';
import type DossierField from './DossierField';

/** The custom field types, each with the short glyph its tile shows and its tint. */
export const TYPES = ['text', 'textarea', 'number', 'dropdown', 'multi', 'checkbox', 'date', 'url'] as const;

export type FieldType = (typeof TYPES)[number];

export const GLYPHS: Record<FieldType, string> = {
  text: 'Aa',
  textarea: '¶',
  number: '#',
  dropdown: '▾',
  multi: '≡',
  checkbox: '✓',
  date: '31',
  url: '↗',
};

export const LEVELS = ['everyone', 'members', 'staff', 'owner'] as const;

export const REQUIRED = ['none', 'nudge', 'posting'] as const;

export interface FieldOption {
  key?: string;
  label: string;
}

export interface FieldAttributes {
  key: string;
  type: FieldType;
  name: string;
  help: string | null;
  icon: string | null;
  config: Record<string, any>;
  visibility: (typeof LEVELS)[number];
  memberMayNarrow: boolean;
  editBy: 'owner' | 'staff';
  groupIds: number[];
  required: (typeof REQUIRED)[number];
  onSignup: boolean;
  searchable: boolean;
  position?: number;
  answerCount?: number;
}

export interface FieldRecord {
  id: string;
  attributes: FieldAttributes;
  model: DossierField;
}

/** The admin's fields through the store, in their order. */
export function loadFields(): Promise<FieldRecord[]> {
  return app.store
    .find<DossierField[]>('dossier-fields')
    .then((fields) => fields.map((model) => ({ id: model.id()!, attributes: model.data.attributes as unknown as FieldAttributes, model })));
}

/** A field key from its name, as the server takes it: a letter, then letters, digits and _ (2 to 40). */
export function keyFrom(name: string): string {
  const key = name
    .toLowerCase()
    .normalize('NFKD')
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^[^a-z]+|_+$/g, '')
    .slice(0, 40);

  return key.length >= 2 ? key : key ? `${key}_field` : '';
}
