import Model from 'flarum/common/Model';

/** A custom profile field, as the admin's dossier-fields resource serves it. */
export default class DossierField extends Model {
  key = Model.attribute<string>('key');
  name = Model.attribute<string>('name');
  type = Model.attribute<string>('type');
  answerCount = Model.attribute<number>('answerCount');
}
