import Component from 'flarum/common/Component';
import Icon from 'flarum/common/components/Icon';
import type Mithril from 'mithril';
import k, { cx, type KitAttrs } from './k';

export interface EmptyStateAttrs extends KitAttrs {
  icon?: string;
  title: Mithril.Children;
  text?: Mithril.Children;
  /** A Button that gets the member started. */
  action?: Mithril.Children;
}

/** What a list shows when there is nothing in it yet: an icon, one line that says so, and what to do next. */
export default class EmptyState extends Component<EmptyStateAttrs> {
  view() {
    const { icon, title, text, action, className, ...rest } = this.attrs;

    return (
      <div className={cx(k('Empty'), className)} {...rest}>
        {icon ? <Icon name={icon} className={k('Empty', 'icon')} /> : null}
        <p className={k('Empty', 'title')}>{title}</p>
        {text ? <p className={k('Empty', 'text')}>{text}</p> : null}
        {action ? <div className={k('Empty', 'action')}>{action}</div> : null}
      </div>
    );
  }
}
