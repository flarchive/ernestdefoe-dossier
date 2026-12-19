import selectBox from '../../common/selectBox';
import app from 'flarum/forum/app';
import UserPage from 'flarum/forum/components/UserPage';
import UserCard from 'flarum/forum/components/UserCard';
import Button from 'flarum/common/components/Button';
import Link from 'flarum/common/components/Link';
import Icon from 'flarum/common/components/Icon';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import Tooltip from 'flarum/common/components/Tooltip';
import { t, apiUrl } from '../util';
import useStyles from '../styles';
import Timeline from './Timeline';
import { monthLabel, LEVELS } from '../dates';

const SECTIONS = ['about', 'timeline', 'skills', 'languages', 'projects', 'series', 'builds', 'certificates', 'links', 'open_to', 'fields'];
/** The admin's layout: the main column and the sidebar; a module the admin hid is in neither. */
const layout = () => app.forum.attribute('dossierLayout') || { main: SECTIONS, sidebar: [], memberReorder: false };

/** An item's id: a module key, "field:key", or a section's id. */
const itemId = (item) => (typeof item === 'string' ? item : item.section);
const LINKED = { projects: 'projects.none', series: 'series.none', builds: 'builds.none' };

/** Anthology lets the admin call a series a novel, a story or a book; Dossier's strings follow. */
const noun = () => app.forum.attribute('anthologyNoun') || 'series';
const title = (key) => t(`sections.${key}`, { noun: noun() });
const VISIBILITY_ICONS = { everyone: 'fas fa-globe', members: 'fas fa-user-friends', private: 'fas fa-lock' };
const LISTS = ['timeline', 'skills', 'languages', 'certificates', 'links'];

/** Does the dossier hold anything at all (as this viewer sees it)? */
export const isEmpty = (d) => !d.about && !(d.openTo || []).length && !(d.fields || []).length && LISTS.every((key) => !(d[key] || []).length);

/**
 * Profile → Dossier: the member's professional profile, and the place they
 * edit it. Edit mode adds, changes, deletes and orders entries per section,
 * through modals fetched when first opened.
 */
export default class DossierPage extends UserPage {
  oninit(vnode) {
    super.oninit(vnode);
    useStyles();
    this.dossierPage = true;
    this.dossier = null;
    this.failed = false;
    this.editing = false;
    this.loadUser(m.route.param('username'));
  }

  show(user) {
    super.show(user);
    if (this.loadedFor === user.id()) return;
    this.loadedFor = user.id();

    app
      .request({ method: 'GET', url: apiUrl(`/dossiers/${user.id()}`), errorHandler: () => {} })
      .then((response) => this.update(response))
      .catch(() => {
        this.failed = true;
        m.redraw();
      });
  }

  /** Every write answers with the whole dossier again: it replaces what is shown. */
  update(response) {
    this.dossier = response.data;

    if (this.dossier.canEdit && this.user) {
      this.user.pushAttributes({ hasDossier: !isEmpty(this.dossier) });
    }

    m.redraw();
    return response;
  }

  save(method, path, body, options = {}) {
    return app.request({ method, url: apiUrl(`/dossiers/${this.user.id()}${path}`), body, ...options }).then((response) => this.update(response));
  }

  hero() {
    const headline = this.dossier?.about?.headline;

    return (
      <UserCard
        user={this.user}
        className="Hero UserHero"
        editable={this.user.canEdit() || this.user.canEditAvatar()}
        controlsButtonClassName="Button"
        dossierHeadline={headline}
      />
    );
  }

  content() {
    const d = this.dossier;

    if (this.failed) {
      return <p className="DossierPage-message">{t('page.unavailable')}</p>;
    }

    if (!d) return <LoadingIndicator />;

    const own = app.session.user === this.user;
    const empty = isEmpty(d);

    return (
      <div className={'DossierPage' + (this.editing ? ' DossierPage--editing' : '')}>
        {d.canEdit && !(empty && !this.editing) ? (
          <div className="DossierPage-toolbar">
            {this.editing ? <p className="DossierPage-editHint">{t('page.edit_hint')}</p> : null}
            <Button
              className={'Button ' + (this.editing ? 'Button--primary' : '')}
              icon={this.editing ? 'fas fa-check' : 'fas fa-pen'}
              onclick={() => (this.editing = !this.editing)}
            >
              {this.editing ? t('page.done') : t('page.edit')}
            </Button>
          </div>
        ) : null}

        {this.nudge(own)}

        {empty && !this.editing ? (
          d.canEdit ? (
            <div className="DossierEmpty DossierEmpty--cta">
              <Icon name="fas fa-id-card" className="DossierEmpty-icon" />
              <h2 className="DossierEmpty-title">{own ? t('page.cta_title') : t('page.cta_title_other')}</h2>
              <p className="DossierEmpty-text">{t('page.cta_text')}</p>
              <Button className="Button Button--primary" icon="fas fa-pen" onclick={() => (this.editing = true)}>
                {own ? t('page.cta_button') : t('page.edit')}
              </Button>
            </div>
          ) : (
            <p className="DossierPage-message">{t('page.empty')}</p>
          )
        ) : (
          this.zones()
        )}
      </div>
    );
  }

  /**
   * The main column (in the member's own order, when the admin lets members reorder) and the sidebar,
   * which follows the main column on a narrow screen.
   */
  zones() {
    const zones = layout();
    const d = this.dossier;
    let main = zones.main.slice();

    if (zones.memberReorder && d.order) {
      const rank = (item) => (d.order.includes(itemId(item)) ? d.order.indexOf(itemId(item)) : d.order.length + main.indexOf(item));
      main.sort((a, b) => rank(a) - rank(b));
    }

    // Fields placed on their own or in a section; "fields" shows the rest.
    this.placed = [];
    for (const item of [...zones.main, ...zones.sidebar]) {
      if (typeof item !== 'string') this.placed.push(...item.fields);
      else if (item.startsWith('field:')) this.placed.push(item.slice(6));
    }

    const reorder = zones.memberReorder && this.editing ? main.map(itemId) : null;
    const render = (item, index) => this.item(item, reorder ? { order: reorder, index } : null);
    const side = zones.sidebar.map((item) => render(item)).filter(Boolean);

    return (
      <div className={'DossierLayout' + (side.length ? ' DossierLayout--sidebar' : '')}>
        <div className="DossierLayout-main">{main.map(render).filter(Boolean)}</div>
        {side.length ? <aside className="DossierLayout-side">{side}</aside> : null}
      </div>
    );
  }

  /** One layout item: a built-in module, a section of custom fields, or one custom field. */
  item(item, move) {
    const answers = this.dossier.fields || [];

    if (typeof item !== 'string') {
      const fields = item.fields.map((key) => answers.find((f) => f.key === key)).filter(Boolean);
      return this.fieldSection(item.section, item.title, fields, move);
    }

    if (item.startsWith('field:')) {
      const field = answers.find((f) => f.key === item.slice(6));
      return field ? this.fieldSection(item, null, [field], move) : null;
    }

    if (item === 'fields') {
      const rest = this.dossier.fields ? answers.filter((f) => !this.placed.includes(f.key)) : this.dossier.fields;
      return this.section('fields', rest, move);
    }

    return this.section(item, undefined, move);
  }

  /** A section the admin made (or one field on its own): the answers in it, drawn like the Profile module. */
  fieldSection(id, heading, fields, move) {
    const editable = this.editing && (this.dossier.customFields || []).some((field) => field.canEdit);
    if (!fields.length && !editable) return null;

    return (
      <section className={'DossierSection DossierSection--fields DossierSection--custom' + (heading ? '' : ' DossierSection--single')} key={id}>
        {heading || this.editing ? (
          <header className="DossierSection-header">
            <h3 className="DossierSection-title">{heading || fields[0]?.name}</h3>
            {this.editing ? [this.moveControls(move), this.sectionControls('fields')] : null}
          </header>
        ) : null}
        {fields.length ? this.render_fields(fields) : <p className="DossierSection-none">{t('page.section_empty')}</p>}
      </section>
    );
  }

  /** Up and down for the member's own order of the main column, when the admin allows it. */
  moveControls(move) {
    if (!move) return null;
    const { order, index } = move;
    const swap = (by) => {
      const next = order.slice();
      [next[index], next[index + by]] = [next[index + by], next[index]];
      this.save('PATCH', '', { order: next });
    };

    return (
      <div className="DossierSection-move">
        <Button
          className="Button Button--icon"
          icon="fas fa-arrow-up"
          aria-label={t('page.move_section_up')}
          disabled={index === 0}
          onclick={() => swap(-1)}
        />
        <Button
          className="Button Button--icon"
          icon="fas fa-arrow-down"
          aria-label={t('page.move_section_down')}
          disabled={index === order.length - 1}
          onclick={() => swap(1)}
        />
      </div>
    );
  }

  section(key, override, move) {
    const d = this.dossier;
    const data = override !== undefined ? override : key === 'open_to' ? d.openTo : d[key];

    // null: hidden from this viewer, or (projects, series, builds) Projects, Anthology or Garage is not installed.
    if (data === null || data === undefined) {
      if (!(this.editing && key === 'about')) return null;
    }

    // Custom fields: in edit mode only when this editor has some to fill in.
    if (key === 'fields' && this.editing && !(d.customFields || []).some((field) => field.canEdit) && !data.length) return null;

    const filled = Array.isArray(data) ? data.length > 0 : !!data;
    if (!filled && !this.editing) return null;

    return (
      <section className={`DossierSection DossierSection--${key}`} key={key}>
        <header className="DossierSection-header">
          <h3 className="DossierSection-title">{title(key)}</h3>
          {this.editing ? [this.moveControls(move), this.sectionControls(key)] : null}
        </header>
        {filled ? this[`render_${key}`](data) : <p className="DossierSection-none">{t(LINKED[key] || 'page.section_empty', { noun: noun() })}</p>}
      </section>
    );
  }

  sectionControls(key) {
    // Each custom field has its own visibility, set by the admin (and narrowed by the member in the window).
    if (key === 'fields') {
      if (!(this.dossier.customFields || []).some((field) => field.canEdit)) return null;

      return (
        <div className="DossierSection-controls">
          <Button className="Button Button--primary DossierSection-add" icon="fas fa-pen" onclick={() => this.open('FieldsModal')}>
            {t('page.edit_section')}
          </Button>
        </div>
      );
    }

    const level = (this.dossier.visibility || {})[key] || 'everyone';
    const add = {
      about: () => this.open('AboutModal'),
      open_to: () => this.open('OpenToModal'),
      skills: () => this.open('SkillModal'),
      projects: null,
      series: null,
      builds: this.dossier.pinLimit && (this.dossier.buildChoices || []).length ? () => this.open('PinBuildsModal') : null,
    }[key];
    const addEntry = LISTS.includes(key) && key !== 'skills' ? () => this.open('EntryModal', { section: key }) : null;
    const action = add !== undefined ? add : addEntry;

    return (
      <div className="DossierSection-controls">
        <label className="DossierVisibility">
          <Icon name={VISIBILITY_ICONS[level]} />
          <span className="visually-hidden">{t('visibility.label')}</span>
          {selectBox(
            <select
              className="Select-input FormControl"
              value={level}
              aria-label={t('visibility.label_for', { section: title(key) })}
              onchange={(e) => this.save('PATCH', '', { visibility: { [key]: e.target.value } })}
            >
              {['everyone', 'members', 'private'].map((value) => (
                <option value={value}>{t(`visibility.${value}`)}</option>
              ))}
            </select>,
            'DossierVisibility-select'
          )}
        </label>
        {action ? (
          <Button
            className="Button Button--primary DossierSection-add"
            icon={key === 'builds' ? 'fas fa-thumbtack' : key === 'about' || key === 'open_to' ? 'fas fa-pen' : 'fas fa-plus'}
            onclick={action}
          >
            {key === 'builds' ? t('builds.pin') : key === 'about' || key === 'open_to' ? t('page.edit_section') : t('page.add')}
          </Button>
        ) : null}
      </div>
    );
  }

  /** "Finish your profile": the required fields the member hasn't filled in, on their own dossier. */
  nudge(own) {
    const missing = this.dossier.missingFields || [];
    if (!own || !missing.length) return null;

    const names = (this.dossier.customFields || []).filter((field) => missing.includes(field.key)).map((field) => field.name);

    return (
      <div className="DossierNudge" role="status">
        <Icon name="fas fa-clipboard-check" className="DossierNudge-icon" />
        <div className="DossierNudge-text">
          <strong>{t('fields.nudge_title')}</strong>
          <span>{t('fields.nudge_text', { fields: names.join(', ') })}</span>
        </div>
        <Button className="Button Button--primary" onclick={() => this.open('FieldsModal')}>
          {t('fields.nudge_button')}
        </Button>
      </div>
    );
  }

  /** The editor's modals are their own chunk, fetched the first time one opens. */
  open(name, attrs = {}) {
    app.modal.show(() => import('../modals').then((modals) => ({ default: modals[name] })), { page: this, ...attrs });
  }

  /** Edit, up, down and delete buttons on one entry, in edit mode. */
  entryControls(section, entry, list) {
    if (!this.editing) return null;
    const index = list.indexOf(entry);
    const move = (by) => {
      const ids = list.map((e) => e.id);
      ids.splice(index, 1);
      ids.splice(index + by, 0, entry.id);
      this.save('POST', '/order', { section, ids });
    };
    const canMove = section !== 'timeline';

    return (
      <div className="DossierEntry-controls">
        <Tooltip text={t('page.edit_entry')}>
          <Button
            className="Button Button--icon Button--flat"
            icon="fas fa-pen"
            aria-label={t('page.edit_entry')}
            onclick={() => this.open(section === 'skills' ? 'SkillModal' : 'EntryModal', { section, entry })}
          />
        </Tooltip>
        {canMove ? (
          <Button
            className="Button Button--icon Button--flat"
            icon="fas fa-arrow-up"
            aria-label={t('page.move_up')}
            disabled={index === 0}
            onclick={() => move(-1)}
          />
        ) : null}
        {canMove ? (
          <Button
            className="Button Button--icon Button--flat"
            icon="fas fa-arrow-down"
            aria-label={t('page.move_down')}
            disabled={index === list.length - 1}
            onclick={() => move(1)}
          />
        ) : null}
        <Tooltip text={t('page.delete_entry')}>
          <Button
            className="Button Button--icon Button--flat DossierEntry-delete"
            icon="fas fa-trash-alt"
            aria-label={t('page.delete_entry')}
            onclick={() => {
              if (confirm(t('page.delete_confirm'))) this.save('DELETE', `/entries/${entry.id}`);
            }}
          />
        </Tooltip>
      </div>
    );
  }

  render_about(about) {
    return (
      <div className="DossierAbout">
        {this.editing && about.headline ? (
          <p className="DossierAbout-headline">
            <span className="DossierLabel">{t('about.headline')}</span> {about.headline}
          </p>
        ) : null}
        {about.role ? (
          <p className="DossierAbout-role">
            <Icon name="fas fa-briefcase" /> <span className="DossierLabel">{t('about.role')}</span> {about.role}
          </p>
        ) : null}
        {about.bio ? <p className="DossierAbout-bio">{about.bio}</p> : null}
        {this.chips(t('about.specializations'), about.specializations)}
        {this.chips(t('about.interests'), about.interests)}
      </div>
    );
  }

  chips(label, list) {
    if (!list || !list.length) return null;

    return (
      <div className="DossierChips">
        <span className="DossierLabel">{label}</span>
        <ul className="DossierChips-list">
          {list.map((chip) => (
            <li className="DossierChip">{chip}</li>
          ))}
        </ul>
      </div>
    );
  }

  render_timeline(entries) {
    return <Timeline entries={entries} controls={(entry) => this.entryControls('timeline', entry, entries)} />;
  }

  render_skills(skills) {
    const groups = new Map();
    const order = [...skills].sort((a, b) => (a.categoryPosition ?? 9999) - (b.categoryPosition ?? 9999));
    order.forEach((skill) => {
      const key = skill.category || '';
      if (!groups.has(key)) groups.set(key, []);
      groups.get(key).push(skill);
    });

    return (
      <div className="DossierSkills">
        {[...groups.entries()].map(([category, list]) => (
          <div className="DossierSkills-group">
            <h4 className="DossierSkills-category">{category || t('skills.other')}</h4>
            <ul className="DossierBars">
              {list.map((skill) => (
                <li className="DossierBar">
                  <div className="DossierBar-label">
                    <span className="DossierBar-name">{skill.name}</span>
                    {skill.verified ? this.verifiedBadge(skill.verified) : null}
                    <span className="DossierBar-value">{skill.level}%</span>
                  </div>
                  <div
                    className="DossierBar-track"
                    role="meter"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-valuenow={skill.level}
                    aria-label={skill.name}
                  >
                    <div className="DossierBar-fill" style={{ width: skill.level + '%' }} />
                  </div>
                  {this.entryControls('skills', skill, skills)}
                </li>
              ))}
            </ul>
          </div>
        ))}
      </div>
    );
  }

  /** "Verified": a course earned this skill. The tooltip (and screen readers) name the course. */
  verifiedBadge(courses) {
    const label = t('skills.verified_by', { courses: courses.join(', ') });

    return (
      <Tooltip text={label}>
        <span className="DossierVerified" tabindex="0" aria-label={label}>
          <Icon name="fas fa-check-circle" /> {t('skills.verified')}
        </span>
      </Tooltip>
    );
  }

  render_languages(languages) {
    return (
      <ul className="DossierBars DossierLanguages">
        {languages.map((language) => (
          <li className="DossierBar">
            <div className="DossierBar-label">
              <span className="DossierBar-name">{language.name}</span>
              <span className="DossierLevel">{language.level === 'native' ? t('languages.native') : language.level}</span>
              {language.percent !== null && language.percent !== undefined ? <span className="DossierBar-value">{language.percent}%</span> : null}
            </div>
            {language.percent !== null && language.percent !== undefined ? (
              <div
                className="DossierBar-track"
                role="meter"
                aria-valuemin="0"
                aria-valuemax="100"
                aria-valuenow={language.percent}
                aria-label={language.name}
              >
                <div className="DossierBar-fill" style={{ width: language.percent + '%' }} />
              </div>
            ) : null}
            {LEVELS[language.level] ? <span className="DossierLanguages-meaning">{t(`languages.levels.${LEVELS[language.level]}`)}</span> : null}
            {this.entryControls('languages', language, languages)}
          </li>
        ))}
      </ul>
    );
  }

  render_projects(projects) {
    const show = app.routes['projects.show'];
    const all = app.routes['user.projects'];

    return (
      <div className="DossierProjects">
        <ul className="DossierProjects-list">
          {projects.map((project) => (
            <li className="DossierProject">
              <Link className="DossierProject-link" href={show ? app.route('projects.show', { slug: project.slug }) : `/projects/p/${project.slug}`}>
                <span className="DossierProject-image">
                  {project.image ? <img src={project.image} alt="" loading="lazy" decoding="async" /> : <Icon name="fas fa-cube" />}
                </span>
                <span className="DossierProject-text">
                  <span className="DossierProject-title">{project.title}</span>
                  {project.excerpt ? <span className="DossierProject-excerpt">{project.excerpt}</span> : null}
                </span>
              </Link>
            </li>
          ))}
        </ul>
        {all ? (
          <Link className="DossierMore" href={app.route('user.projects', { username: this.user.slug() })}>
            {t('projects.all')} <Icon name="fas fa-arrow-right" />
          </Link>
        ) : null}
      </div>
    );
  }

  render_series(series) {
    const show = app.routes['anthology.series'];

    return (
      <div className="DossierProjects DossierSeries">
        <ul className="DossierProjects-list">
          {series.map((item) => {
            const id = item.id + (item.slug ? '-' + item.slug : '');

            return (
              <li className="DossierProject">
                <Link className="DossierProject-link" href={show ? app.route('anthology.series', { id }) : `/series/${id}`}>
                  <span className="DossierProject-image">
                    {item.cover ? <img src={item.cover} alt="" loading="lazy" decoding="async" /> : <Icon name="fas fa-book-open" />}
                  </span>
                  <span className="DossierProject-text">
                    <span className="DossierProject-title">{item.title}</span>
                    <span className="DossierProject-excerpt">
                      {[t('series.chapters', { count: item.chapters }), item.complete ? t('series.complete') : null].filter(Boolean).join(' · ')}
                    </span>
                  </span>
                </Link>
              </li>
            );
          })}
        </ul>
        {app.routes['user.anthology'] ? (
          <Link className="DossierMore" href={app.route('user.anthology', { username: this.user.slug() })}>
            {t('series.all', { noun: noun() })} <Icon name="fas fa-arrow-right" />
          </Link>
        ) : null}
      </div>
    );
  }

  render_builds(builds) {
    const show = app.routes['garage.build'];

    return (
      <div className="DossierProjects DossierBuilds">
        <ul className="DossierProjects-list">
          {builds.map((build) => {
            const id = build.id + (build.slug ? '-' + build.slug : '');

            return (
              <li className="DossierProject">
                <Link className="DossierProject-link" href={show ? app.route('garage.build', { id }) : `/garage/${id}`}>
                  <span className="DossierProject-image">
                    {build.cover ? <img src={build.cover} alt="" loading="lazy" decoding="async" /> : <Icon name="fas fa-wrench" />}
                  </span>
                  <span className="DossierProject-text">
                    <span className="DossierProject-title">
                      {build.pinned ? (
                        <span className="DossierBuild-pin" title={t('builds.pinned')}>
                          <Icon name="fas fa-thumbtack" />
                          <span className="visually-hidden">{t('builds.pinned')}</span>
                        </span>
                      ) : null}
                      {build.title}
                    </span>
                    {build.role !== null && build.role !== undefined ? (
                      // A build they're on the team of, not their own: their role there, if they have one.
                      <span className="DossierBuild-role">{build.role ? t('builds.role', { role: build.role }) : t('builds.team')}</span>
                    ) : null}
                    <span className="DossierProject-excerpt">
                      {[build.finishedAt ? t('builds.finished', { date: dayjs(build.finishedAt).format('MMM YYYY') }) : null, ...build.specs]
                        .filter(Boolean)
                        .join(' · ')}
                    </span>
                  </span>
                </Link>
              </li>
            );
          })}
        </ul>
        {app.routes['user.garage'] ? (
          <Link className="DossierMore" href={app.route('user.garage', { username: this.user.slug() })}>
            {t('builds.all')} <Icon name="fas fa-arrow-right" />
          </Link>
        ) : null}
      </div>
    );
  }

  render_certificates(certificates) {
    // Only the member's own certificates can be edited and reordered; course certificates come from Syllabus.
    const own = certificates.filter((c) => !c.syllabus);

    return (
      <ul className="DossierCertificates">
        {certificates.map((certificate) => (
          <li
            className={
              'DossierCertificate' +
              (certificate.syllabus ? ' DossierCertificate--course' : '') +
              (certificate.hidden ? ' DossierCertificate--hidden' : '')
            }
          >
            {certificate.syllabus ? (
              <span className="DossierCertificate-image DossierCertificate-image--none">
                <Icon name="fas fa-graduation-cap" />
              </span>
            ) : certificate.thumb ? (
              <a className="DossierCertificate-image" href={certificate.image} target="_blank" rel="noopener">
                <img src={certificate.thumb} alt={t('certificates.picture_of', { title: certificate.title })} loading="lazy" decoding="async" />
              </a>
            ) : (
              <span className="DossierCertificate-image DossierCertificate-image--none">
                <Icon name="fas fa-award" />
              </span>
            )}
            <div className="DossierCertificate-text">
              <span className="DossierCertificate-title">{certificate.title}</span>
              <span className="DossierCertificate-meta">
                {[certificate.issuer, certificate.issued ? monthLabel(certificate.issued) : null].filter(Boolean).join(' · ')}
              </span>
              {certificate.syllabus ? (
                <span className="DossierCertificate-source">
                  {t('certificates.from_course')}
                  {certificate.hidden ? ' · ' + t('certificates.hidden') : ''}
                </span>
              ) : null}
              {certificate.url ? (
                <a className="DossierCertificate-verify" href={certificate.url} target="_blank" rel="nofollow noopener noreferrer">
                  <Icon name="fas fa-external-link-alt" /> {t('certificates.verify')}
                </a>
              ) : null}
            </div>
            {certificate.syllabus ? this.courseCertificateControls(certificate) : this.entryControls('certificates', certificate, own)}
          </li>
        ))}
      </ul>
    );
  }

  /** A course certificate can't be edited here, only hidden from the dossier or shown again. */
  courseCertificateControls(certificate) {
    if (!this.editing) return null;

    const toggle = () => this.save('PATCH', '', { certificate: { code: certificate.code, hidden: !certificate.hidden } });

    return (
      <div className="DossierEntry-controls">
        <Button
          className="Button Button--flat DossierCertificate-toggle"
          icon={certificate.hidden ? 'fas fa-eye' : 'fas fa-eye-slash'}
          aria-pressed={certificate.hidden ? 'true' : 'false'}
          aria-label={t(certificate.hidden ? 'certificates.show_on' : 'certificates.hide_from', { title: certificate.title })}
          onclick={toggle}
        >
          {t(certificate.hidden ? 'certificates.show' : 'certificates.hide')}
        </Button>
      </div>
    );
  }

  render_links(links) {
    return (
      <ul className="DossierLinks">
        {links.map((link) => (
          <li className="DossierLinks-item">
            <a className="DossierLink" href={link.url} target="_blank" rel="me nofollow noopener noreferrer">
              <Icon name={link.icon} />
              <span className="DossierLink-label">
                {link.label || (link.kind === 'website' || link.kind === 'custom' ? link.site : t(`links.kinds.${link.kind}`))}
              </span>
            </a>
            {this.editing && link.visibility ? (
              <Tooltip text={t(`visibility.${link.visibility}`)}>
                <span className="DossierLinks-visibility" aria-label={t(`visibility.${link.visibility}`)}>
                  <Icon name={VISIBILITY_ICONS[link.visibility]} />
                </span>
              </Tooltip>
            ) : null}
            {this.entryControls('links', link, links)}
          </li>
        ))}
      </ul>
    );
  }

  render_open_to(options) {
    return (
      <ul className="DossierChips-list DossierOpenTo">
        {options.map((option) => (
          <li className="DossierChip DossierChip--open">
            <Icon name="fas fa-check" /> {option.label}
          </li>
        ))}
      </ul>
    );
  }

  /** The admin's custom fields: a grid of answers, each drawn for its type. */
  render_fields(fields) {
    const wide = (field) => field.type === 'textarea' || field.type === 'multi';

    return (
      <dl className="DossierFields">
        {fields.map((field) => (
          <div className={`DossierField DossierField--${field.type}` + (wide(field) ? ' DossierField--wide' : '')} key={field.key}>
            <dt className="DossierField-name">
              {field.icon ? <Icon name={field.icon} className="DossierField-icon" /> : null}
              {field.name}
            </dt>
            <dd className="DossierField-value">{this.fieldValue(field)}</dd>
          </div>
        ))}
      </dl>
    );
  }

  fieldValue(field) {
    switch (field.type) {
      case 'multi':
        return (
          <ul className="DossierChips-list">
            {field.display.map((label) => (
              <li className="DossierChip">{label}</li>
            ))}
          </ul>
        );
      case 'dropdown':
        return <span className="DossierChip DossierChip--pick">{field.display}</span>;
      case 'checkbox':
        return (
          <span className="DossierField-check">
            <Icon name="fas fa-check" /> {field.display}
          </span>
        );
      case 'textarea':
        // Rendered on the server from light Markdown: bold, italic, http(s) links and lists, everything else escaped.
        return <div className="DossierField-text">{m.trust(field.html)}</div>;
      case 'url':
        return (
          <a className="DossierField-link" href={field.value} rel="nofollow ugc noopener" target="_blank">
            {field.display}
          </a>
        );
      case 'date':
        return field.month ? monthLabel(field.value) : dayjs(field.value).format('LL');
      case 'number':
        if (field.min === undefined) return <span className="DossierField-number">{field.display}</span>;

        return (
          <div className="DossierField-meter">
            <span className="DossierField-number">{field.display}</span>
            <div
              className="DossierField-track"
              role="progressbar"
              aria-label={field.name}
              aria-valuemin={field.min}
              aria-valuemax={field.max}
              aria-valuenow={field.value}
            >
              <div
                className="DossierField-fill"
                style={{ width: `${Math.max(0, Math.min(100, ((field.value - field.min) / (field.max - field.min)) * 100))}%` }}
              />
            </div>
          </div>
        );
      default:
        return field.display;
    }
  }
}
