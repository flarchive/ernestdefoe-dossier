<?php

/*
 * This file is part of ernestdefoe/dossier.
 *
 * A member's professional profile: About, a timeline, skills, languages,
 * projects, certificates, links and what they are open to.
 */

use ErnestDefoe\Dossier\Anthology;
use ErnestDefoe\Dossier\Api;
use ErnestDefoe\Dossier\Fields\Value;
use ErnestDefoe\Dossier\Garage;
use ErnestDefoe\Dossier\Gdpr;
use ErnestDefoe\Dossier\Layout;
use ErnestDefoe\Dossier\Listener\DeleteDossier;
use ErnestDefoe\Dossier\Listener\RequiredFields;
use ErnestDefoe\Dossier\Listener\SaveLayout;
use ErnestDefoe\Dossier\Listener\SignupRequired;
use ErnestDefoe\Dossier\Projects;
use ErnestDefoe\Dossier\Search\FieldFilter;
use ErnestDefoe\Dossier\Syllabus;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\ForumResource;
use Flarum\Api\Resource\PostResource;
use Flarum\Api\Resource\UserResource;
use Flarum\Discussion\Event\Saving as DiscussionSaving;
use Flarum\Extend;
use Flarum\Foundation\Paths;
use Flarum\Http\UrlGenerator;
use Flarum\Post\Event\Saving as PostSaving;
use Flarum\Search\Database\DatabaseSearchDriver;
use Flarum\Settings\Event\Saved as SettingsSaved;
use Flarum\Settings\Event\Saving as SettingsSaving;
use Flarum\User\Event\Deleting;
use Flarum\User\Event\Saving as UserSaving;
use Flarum\User\Search\UserSearcher;
use Flarum\User\User;

return [
    // The page and its editor are chunks fetched when a dossier is opened;
    // without jsDirectory they 404. No server route: core's /u/{username}[/{filter}]
    // already answers /u/{username}/dossier (and /posts) with the profile preloaded.
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        // The page's styles come with its chunk (less/page.less); forum.less is only what shows on
        // every page: custom fields beside names on posts, on the card and on the sign-up form.
        ->css(__DIR__.'/less/forum.less')
        ->jsDirectory(__DIR__.'/js/dist/forum'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js')
        ->css(__DIR__.'/less/admin.less'),

    new Extend\Locales(__DIR__.'/locale'),

    (new Extend\Filesystem())
        ->disk('ernestdefoe-dossier', fn (Paths $paths, UrlGenerator $url) => [
            'root' => "$paths->public/assets/dossier",
            'url' => $url->to('forum')->path('assets/dossier'),
            'visibility' => 'public',
        ]),

    // String literals, not Settings:: constants: reading a class here autoloads it at boot,
    // and while a deploy swaps composer's autoload map that fatals every request.
    (new Extend\Settings())
        ->default('ernestdefoe-dossier.default_tab', true)
        ->default('ernestdefoe-dossier.custom_skills', true)
        ->default('ernestdefoe-dossier.open_to', '[{"id":"collaboration"},{"id":"mentoring"},{"id":"freelance"},{"id":"jobs"}]')
        ->default('ernestdefoe-dossier.pinned_builds', 3)
        ->serializeToForum('dossierDefault', 'ernestdefoe-dossier.default_tab', 'boolval')
        // Where each module goes on the profile (hidden ones left out); Layout reads the stored JSON.
        ->serializeToForum('dossierLayout', 'ernestdefoe-dossier.layout', Layout::class),

    (new Extend\Routes('api'))
        ->get('/dossiers/{id:\d+}', 'dossier.show', Api\ShowDossier::class)
        ->patch('/dossiers/{id:\d+}', 'dossier.update', Api\UpdateDossier::class)
        ->post('/dossiers/{id:\d+}/entries', 'dossier.entries.create', Api\SaveEntry::class)
        ->patch('/dossiers/{id:\d+}/entries/{entry:\d+}', 'dossier.entries.update', Api\SaveEntry::class)
        ->delete('/dossiers/{id:\d+}/entries/{entry:\d+}', 'dossier.entries.delete', Api\DeleteEntry::class)
        ->post('/dossiers/{id:\d+}/entries/{entry:\d+}/image', 'dossier.entries.image', Api\CertificateImage::class)
        ->delete('/dossiers/{id:\d+}/entries/{entry:\d+}/image', 'dossier.entries.image.delete', Api\CertificateImage::class)
        ->post('/dossiers/{id:\d+}/order', 'dossier.order', Api\OrderEntries::class)
        ->get('/dossier-catalogue', 'dossier.catalogue', Api\Catalogue::class)
        ->post('/dossier-catalogue/categories', 'dossier.categories.create', Api\Admin\SaveCategory::class)
        ->post('/dossier-catalogue/categories/order', 'dossier.categories.order', Api\Admin\SaveCategory::class)
        ->patch('/dossier-catalogue/categories/{id:\d+}', 'dossier.categories.update', Api\Admin\SaveCategory::class)
        ->delete('/dossier-catalogue/categories/{id:\d+}', 'dossier.categories.delete', Api\Admin\SaveCategory::class)
        ->post('/dossier-catalogue/skills', 'dossier.skills.create', Api\Admin\SaveSkill::class)
        ->patch('/dossier-catalogue/skills/{id:\d+}', 'dossier.skills.update', Api\Admin\SaveSkill::class)
        ->delete('/dossier-catalogue/skills/{id:\d+}', 'dossier.skills.delete', Api\Admin\SaveSkill::class),

    // The profile tab's permissions and the sign-up form's fields (Api\ForumFields).
    (new Extend\ApiResource(ForumResource::class))
        ->fields(Api\ForumFields::class),

    // hasDossier, the card's and the post header's fields, and the sign-up answers (Api\UserFields).
    (new Extend\ApiResource(UserResource::class))
        ->fields(Api\UserFields::class),

    // The post header's answers, for every author on the page at once: one query for 1 post or 20.
    // A discussion page loads its posts through the posts endpoint (filter[discussion], page[near]).
    // The relation is limited to the fields the admin put in the post header, and is loaded only while
    // there are any.
    (new Extend\Model(User::class))
        ->relationship('dossierPostValues', fn (User $user) => $user->hasMany(Value::class, 'user_id')
            ->whereIn('field_id', array_map(fn ($field) => $field->id, resolve(Layout::class)->postFields()))),
    (new Extend\ApiResource(PostResource::class))
        ->endpoint([Endpoint\Index::class, Endpoint\Show::class], fn (Endpoint\Index|Endpoint\Show $endpoint) => $endpoint
            ->eagerLoad(fn () => resolve(Layout::class)->postFields() ? ['user.dossierPostValues'] : [])),

    // Members found by a searchable custom field: /api/users?filter[dossier]=platform:o-pc
    (new Extend\SearchDriver(DatabaseSearchDriver::class))
        ->addFilter(UserSearcher::class, FieldFilter::class),

    (new Extend\Event())
        ->listen(Deleting::class, DeleteDossier::class)
        ->listen(PostSaving::class, RequiredFields::class)
        ->listen(DiscussionSaving::class, RequiredFields::class)
        ->listen(UserSaving::class, SignupRequired::class)
        ->listen(SettingsSaving::class, SaveLayout::class)
        ->listen(SettingsSaved::class, [SaveLayout::class, 'saved']),

    // The admin's custom profile fields (admins only; members get theirs with the dossier).
    new Extend\ApiResource(Api\Resource\FieldResource::class),

    // Optional extensions: each one's reader is bound only while it is enabled; otherwise a class
    // that returns nothing stands in, and nothing of the absent extension is ever loaded.
    (new Extend\Conditional())
        ->whenExtensionEnabled('flarum-gdpr', fn () => [
            (new \Flarum\Gdpr\Extend\UserData())->addType(Gdpr\DossierData::class),
        ])
        // fof/user-directory's filter bar offers the searchable custom fields.
        ->whenExtensionEnabled('fof-user-directory', fn () => [
            (new Extend\ApiResource(ForumResource::class))->fields(Api\SearchFields::class),
        ])
        ->whenExtensionEnabled('ernestdefoe-syllabus', fn () => [
            (new Extend\ServiceProvider())->register(Syllabus\SyllabusServiceProvider::class),
        ])
        ->whenExtensionEnabled('ernestdefoe-garage', fn () => [
            (new Extend\ServiceProvider())->register(Garage\GarageServiceProvider::class),
        ])
        ->whenExtensionEnabled('ernestdefoe-projects', fn () => [
            (new Extend\ServiceProvider())->register(Projects\ProjectsServiceProvider::class),
        ])
        ->whenExtensionEnabled('ernestdefoe-anthology', fn () => [
            (new Extend\ServiceProvider())->register(Anthology\AnthologyServiceProvider::class),
        ]),
];
