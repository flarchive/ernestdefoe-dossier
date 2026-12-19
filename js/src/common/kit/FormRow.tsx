import Component from 'flarum/common/Component';
import type Mithril from 'mithril';
import k, { cx, type KitAttrs } from './k';

export interface FormRowAttrs extends KitAttrs {
  label: Mithril.Children;
  /** The id of the control, so a click on the label focuses it. */
  for?: string;
  help?: Mithril.Children;
  /** A validation message; shown in the forum's error colour and read aloud. */
  error?: Mithril.Children;
}

/**
 * One labelled field in a form on the forum side (a modal, a settings page). Built on core's
 * .Form-group / .helpText, so themes that style core forms style this too. Group rows with core's
 * FieldSet (flarum/common/components/FieldSet) for a titled section.
 */
export default class FormRow extends Component<FormRowAttrs> {
  view(vnode: Mithril.Vnode<FormRowAttrs, this>) {
    const { label, help, error, className } = this.attrs;

    return (
      <div className={cx('Form-group', k('FormRow'), error ? 'has-error' : null, className)}>
        <label for={this.attrs.for}>{label}</label>
        {help ? <div className="helpText">{help}</div> : null}
        <div className={k('FormRow', 'control')}>{vnode.children}</div>
        {error ? (
          <div className={k('FormRow', 'error')} role="alert">
            {error}
          </div>
        ) : null}
      </div>
    );
  }
}
