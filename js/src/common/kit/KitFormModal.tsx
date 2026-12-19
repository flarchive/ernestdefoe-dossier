import app from 'flarum/common/app';
import FormModal, { type IFormModalAttrs } from 'flarum/common/components/FormModal';
import Button from 'flarum/common/components/Button';
import type RequestError from 'flarum/common/utils/RequestError';
import type Mithril from 'mithril';

/**
 * A modal with a real <form> (a plain Modal has none, so Enter does nothing and the submit button is
 * not a submit button). Subclasses give title(), className(), fields() and save(); this one renders
 * the Submit button, shows it loading while save() runs, keeps the modal open and re-enables it when
 * save() rejects, and closes it when it resolves. save() may reject with an API error (shown by
 * core) or with anything else after setting its own FormRow error.
 */
export default abstract class KitFormModal<Attrs extends IFormModalAttrs = IFormModalAttrs> extends FormModal<Attrs> {
  abstract fields(): Mithril.Children;
  abstract save(): Promise<unknown>;

  /**
   * The submit button's label: "Save Changes". Not core.ref.save_changes: core.ref.* keys are resolved when the
   * locale compiles and never reach the browser, so the button showed the raw key (Dossier, kit 1.0.4).
   */
  submitLabel(): Mithril.Children {
    return app.translator.trans('core.lib.edit_user.submit_button');
  }

  content() {
    return (
      <div className="Modal-body">
        <div className="Form">
          {this.fields()}
          <div className="Form-group">
            <Button type="submit" className="Button Button--primary Button--block" loading={this.loading}>
              {this.submitLabel()}
            </Button>
          </div>
        </div>
      </div>
    );
  }

  onsubmit(e: SubmitEvent): void {
    e.preventDefault();
    this.loading = true;
    this.save().then(
      () => this.hide(),
      (error: unknown) => {
        this.loading = false;
        // An API error gets core's alert and field focus; anything else (save() set its own
        // FormRow error) only re-enables the form.
        if (error && typeof error === 'object' && 'alert' in error) this.onerror(error as RequestError);
        m.redraw();
      }
    );
  }
}
