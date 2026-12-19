import ExtensionPage from 'flarum/admin/components/ExtensionPage';
import CatalogueEditor from './CatalogueEditor';
import OpenToEditor from './OpenToEditor';
import FieldsEditor from './fields/FieldsEditor';
import LayoutEditor from './fields/LayoutEditor';

/** Settings, the custom profile fields, the layout, the "Open to" chips, the skill catalogue, then permissions. */
export default class DossierPage extends ExtensionPage {
  sections(vnode) {
    const items = super.sections(vnode);
    items.setPriority('content', 40);
    items.add(
      'fields',
      <div className="ExtensionPage-settings DossierAdmin-section">
        <div className="container">
          <FieldsEditor />
        </div>
      </div>,
      35
    );
    items.add(
      'layout',
      <div className="ExtensionPage-settings DossierAdmin-section">
        <div className="container">
          <LayoutEditor />
        </div>
      </div>,
      34
    );
    items.add(
      'openTo',
      <div className="ExtensionPage-settings DossierAdmin-section">
        <div className="container">
          <OpenToEditor />
        </div>
      </div>,
      30
    );
    items.add(
      'catalogue',
      <div className="ExtensionPage-settings DossierAdmin-section">
        <div className="container">
          <CatalogueEditor />
        </div>
      </div>,
      20
    );
    items.setPriority('permissions', 10);
    return items;
  }
}
