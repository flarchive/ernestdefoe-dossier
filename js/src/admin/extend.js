import Extend, { Admin } from 'flarum/common/extenders';
import DossierField from './fields/DossierField';
import DossierPage from './DossierPage';
import { t } from './util';

// Callbacks, not values: this module runs before the app has booted.
export default [
  // The admin's custom profile fields (the dossier-fields API resource).
  new Extend.Store().add('dossier-fields', DossierField),

  new Admin()
    .page(DossierPage)
    .setting(() => ({
      setting: 'ernestdefoe-dossier.default_tab',
      type: 'boolean',
      label: t('settings.default_tab_label'),
      help: t('settings.default_tab_help'),
    }))
    .setting(() => ({
      setting: 'ernestdefoe-dossier.custom_skills',
      type: 'boolean',
      label: t('settings.custom_skills_label'),
      help: t('settings.custom_skills_help'),
    }))
    .setting(() => ({
      setting: 'ernestdefoe-dossier.pinned_builds',
      type: 'number',
      min: 0,
      max: 6,
      label: t('settings.pinned_builds_label'),
      help: t('settings.pinned_builds_help'),
    }))
    .permission(
      () => ({ icon: 'fas fa-id-card', label: t('permissions.view'), permission: 'ernestdefoe-dossier.view', allowGuest: true }),
      'view',
      90
    )
    .permission(() => ({ icon: 'fas fa-id-card', label: t('permissions.have'), permission: 'ernestdefoe-dossier.have' }), 'start', 90)
    .permission(() => ({ icon: 'fas fa-user-edit', label: t('permissions.edit_any'), permission: 'ernestdefoe-dossier.editAny' }), 'moderate', 90)
    .permission(
      () => ({ icon: 'fas fa-user-shield', label: t('permissions.see_staff_fields'), permission: 'ernestdefoe-dossier.seeStaffFields' }),
      'moderate',
      89
    ),
];
