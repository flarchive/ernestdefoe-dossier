import Component from 'flarum/common/Component';
import Link from 'flarum/common/components/Link';
import Avatar from 'flarum/common/components/Avatar';
import type User from 'flarum/common/models/User';
import type Mithril from 'mithril';
import k, { cx, type KitAttrs } from './k';

/** A plain list of ListRows (ul, no bullets). */
export default class List extends Component<KitAttrs> {
  view(vnode: Mithril.Vnode<KitAttrs, this>) {
    const { className, ...rest } = this.attrs;

    return (
      <ul className={cx(k('List'), className)} {...rest}>
        {vnode.children}
      </ul>
    );
  }
}

export interface ListRowAttrs extends KitAttrs {
  /** Shows the member's avatar at the start of the row. */
  user?: User | null;
  /** Anything else at the start (an Icon, a picture) when there is no user. */
  lead?: Mithril.Children;
  title: Mithril.Children;
  href?: string;
  meta?: Mithril.Children;
  /** Buttons at the end of the row; they never push the title off the screen. */
  actions?: Mithril.Children;
}

/** One row: avatar or icon, a title that cuts off with an ellipsis, a muted meta line, actions at the end. */
export class ListRow extends Component<ListRowAttrs> {
  view() {
    const { user, lead, title, href, meta, actions, className, ...rest } = this.attrs;
    const start = user !== undefined ? <Avatar user={user} className={k('ListRow', 'avatar')} /> : lead;

    return (
      <li className={cx(k('ListRow'), className)} {...rest}>
        {start ? <div className={k('ListRow', 'lead')}>{start}</div> : null}
        <div className={k('ListRow', 'main')}>
          <div className={k('ListRow', 'title')}>{href ? <Link href={href}>{title}</Link> : title}</div>
          {meta ? <div className={k('ListRow', 'meta')}>{meta}</div> : null}
        </div>
        {actions ? <div className={k('ListRow', 'actions')}>{actions}</div> : null}
      </li>
    );
  }
}
