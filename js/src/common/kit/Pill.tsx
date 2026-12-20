import Component from 'flarum/common/Component';
import Icon from 'flarum/common/components/Icon';
import Link from 'flarum/common/components/Link';
import type Mithril from 'mithril';
import k, { cx, type KitAttrs } from './k';

export type PillTone = 'neutral' | 'primary' | 'success' | 'warning' | 'danger' | 'muted';

export interface PillAttrs extends KitAttrs {
  tone?: PillTone;
  icon?: string;
  /** Makes the pill a button. */
  onclick?: (e: MouseEvent) => void;
  /** Makes the pill a link (a tag, a filter page). Its colours still beat a theme's link colour. */
  href?: string;
  /** For a button pill: pressed (a filter that is on). */
  active?: boolean;
}

/**
 * A short status or label. Tones tint it with the forum's own success/warning/danger colours and keep the
 * text in --text-color, so it stays readable in light and dark. Colour is never the only signal: give a
 * toned pill words (and an icon) that say what it means.
 */
export default class Pill extends Component<PillAttrs> {
  view(vnode: Mithril.Vnode<PillAttrs, this>) {
    const { tone = 'neutral', icon, onclick, href, active, className, ...rest } = this.attrs;
    const classes = cx(k('Pill'), k('Pill', tone), (onclick || href) && k('Pill', 'button'), active && 'is-active', className);
    // The text in its own box: an ellipsis never applies to text sitting directly in a flex container.
    const content = [icon ? <Icon name={icon} className={k('Pill', 'icon')} /> : null, <span className={k('Pill', 'text')}>{vnode.children}</span>];

    if (href) {
      return (
        <Link href={href} className={classes} onclick={onclick} {...rest}>
          {content}
        </Link>
      );
    }

    return onclick ? (
      <button type="button" className={classes} onclick={onclick} aria-pressed={active === undefined ? undefined : String(!!active)} {...rest}>
        {content}
      </button>
    ) : (
      <span className={classes} {...rest}>
        {content}
      </span>
    );
  }
}
