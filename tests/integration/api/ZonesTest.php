<?php

namespace ErnestDefoe\Dossier\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

/** Phase 3: the layout's zones (card, post header, sections, member order), sign-up fields and the member filter. */
class ZonesTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-dossier');

        $users = [];
        $groups = [];
        for ($id = 3; $id <= 24; $id++) {
            $users[] = ['id' => $id, 'username' => "user$id", 'email' => "user$id@machine.local", 'is_email_confirmed' => 1];
            $groups[] = ['user_id' => $id, 'group_id' => Group::MEMBER_ID];
        }

        $this->prepareDatabase([User::class => $users, 'group_user' => $groups]);
    }

    /** @param array<string, mixed>|null $json */
    private function call(string $method, string $path, ?int $as = null, ?array $json = null, array $query = []): ResponseInterface
    {
        return $this->send($this->request($method, $path, array_filter(['authenticatedAs' => $as, 'json' => $json], fn ($v) => $v !== null))->withQueryParams($query));
    }

    /** The posts endpoint as a discussion page calls it. */
    private function posts(?int $as): ResponseInterface
    {
        return $this->call('GET', '/api/posts', $as, null, ['filter' => ['discussion' => '1'], 'page' => ['near' => '1']]);
    }

    /** @return array<string, mixed> */
    private function json(ResponseInterface $response): array
    {
        return json_decode((string) $response->getBody(), true) ?? [];
    }

    private function field(array $attributes): void
    {
        $response = $this->call('POST', '/api/dossier-fields', 1, ['data' => ['type' => 'dossier-fields', 'attributes' => $attributes + ['name' => ucfirst($attributes['key'])]]]);
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());
    }

    private function layout(array $layout): ResponseInterface
    {
        return $this->call('POST', '/api/settings', 1, ['ernestdefoe-dossier.layout' => json_encode($layout)]);
    }

    private function answer(int $user, array $answers): void
    {
        $response = $this->call('PATCH', "/api/dossiers/$user", $user, ['fields' => $answers]);
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
    }

    private function gamingFields(): void
    {
        $this->field(['key' => 'gamertag', 'type' => 'text', 'visibility' => 'members']);
        $this->field(['key' => 'platform', 'type' => 'dropdown', 'config' => ['options' => [['key' => 'pc', 'label' => 'PC'], ['key' => 'ps', 'label' => 'PlayStation']]], 'searchable' => true]);
        $this->field(['key' => 'games', 'type' => 'multi', 'config' => ['options' => [['key' => 'ow', 'label' => 'Overwatch'], ['key' => 'rl', 'label' => 'Rocket League']]], 'searchable' => true]);
        $this->field(['key' => 'rank', 'type' => 'number', 'config' => ['min' => 0, 'max' => 100], 'searchable' => true]);
        $this->field(['key' => 'squad', 'type' => 'checkbox', 'searchable' => true, 'visibility' => 'members']);
        $this->field(['key' => 'setup', 'type' => 'textarea']);
    }

    #[Test]
    public function the_card_holds_at_most_four_fields_and_the_post_header_two_and_only_types_that_fit(): void
    {
        $this->gamingFields();
        $this->field(['key' => 'extra', 'type' => 'text']);

        $this->assertSame(422, $this->layout(['card' => ['gamertag', 'platform', 'games', 'rank', 'squad']])->getStatusCode());
        $this->assertSame(422, $this->layout(['post' => ['gamertag', 'platform', 'rank']])->getStatusCode());
        $this->assertSame(422, $this->layout(['card' => ['setup']])->getStatusCode());
        $this->assertSame(422, $this->layout(['post' => ['games']])->getStatusCode());
        $this->assertSame(204, $this->layout(['card' => ['gamertag', 'platform', 'games', 'rank'], 'post' => ['gamertag', 'rank']])->getStatusCode());

        $layout = $this->json($this->call('GET', '/api'))['data']['attributes']['dossierLayout'];
        $this->assertSame(['gamertag', 'platform', 'games', 'rank'], $layout['card']);
        $this->assertSame(['gamertag', 'rank'], $layout['post']);

        // A setting written around the API (a direct database edit) is still read within the limits.
        $this->app()->getContainer()->make(\Flarum\Settings\SettingsRepositoryInterface::class)
            ->set('ernestdefoe-dossier.layout', json_encode(['card' => ['gamertag', 'platform', 'games', 'rank', 'squad', 'extra'], 'post' => ['gamertag', 'rank', 'extra', 'setup']]));
        $layout = $this->app()->getContainer()->make(\ErnestDefoe\Dossier\Layout::class)->zones();
        $this->assertCount(4, $layout['card']);
        $this->assertSame(['gamertag', 'rank'], $layout['post']);
    }

    #[Test]
    public function sections_and_single_fields_take_their_place_and_the_rest_stay_in_profile(): void
    {
        $this->gamingFields();
        $this->assertSame(204, $this->layout([
            'main' => ['about', ['section' => 's-gaming', 'title' => 'Gaming', 'fields' => ['gamertag', 'platform', 'nope']], 'timeline'],
            'sidebar' => ['field:rank', 'languages', ['section' => 'BAD id', 'title' => 'x']],
            'hidden' => ['certificates'],
        ])->getStatusCode());

        $layout = $this->json($this->call('GET', '/api'))['data']['attributes']['dossierLayout'];
        $this->assertSame(['about', ['section' => 's-gaming', 'title' => 'Gaming', 'fields' => ['gamertag', 'platform']], 'timeline', 'skills', 'projects', 'series', 'builds', 'links', 'open_to', 'fields'], $layout['main']);
        $this->assertSame(['field:rank', 'languages'], $layout['sidebar']);
        $this->assertArrayNotHasKey('hidden', $layout);
    }

    #[Test]
    public function the_post_header_shows_each_authors_fields_as_the_viewer_may_see_them(): void
    {
        $this->gamingFields();
        $this->layout(['post' => ['gamertag', 'platform']]);
        $this->answer(3, ['gamertag' => 'Owl', 'platform' => 'pc']);
        $this->discussion([3]);

        $user = fn (?int $as) => collect($this->json($this->posts($as))['included'])->firstWhere(fn ($r) => $r['type'] === 'users' && $r['id'] === '3')['attributes'];

        $this->assertSame(['PC'], array_column($user(null)['dossierPost'], 'display'));
        $this->assertSame(['Owl', 'PC'], array_column($user(4)['dossierPost'], 'display'));
        // The card's fields ride only on a profile, never on users in a discussion.
        $this->assertArrayNotHasKey('dossierCard', $user(4));
    }

    #[Test]
    public function the_post_header_costs_the_same_queries_for_one_post_or_twenty_by_twenty_authors(): void
    {
        $this->gamingFields();
        $this->layout(['post' => ['gamertag', 'rank']]);
        for ($id = 3; $id <= 22; $id++) {
            $this->answer($id, ['gamertag' => "Gamer $id", 'rank' => $id]);
        }

        $count = function (?int $as): int {
            $this->posts($as);
            $db = $this->app()->getContainer()->make(ConnectionInterface::class);
            $db->flushQueryLog();
            $db->enableQueryLog();
            $response = $this->posts($as);
            $queries = count($db->getQueryLog());
            $db->disableQueryLog();
            $this->assertSame(200, $response->getStatusCode());

            return $queries;
        };

        $this->discussion([3]);
        $one = [$count(null), $count(23), $count(1)];
        $this->assertSame(1, collect($this->json($this->posts(23))['included'])->where('type', 'users')->filter(fn ($u) => ! empty($u['attributes']['dossierPost']))->count());

        $this->database()->table('discussions')->update(['first_post_id' => null, 'last_post_id' => null]);
        $this->database()->table('posts')->delete();
        $this->database()->table('discussions')->delete();
        $this->discussion(range(3, 22));
        $twenty = [$count(null), $count(23), $count(1)];

        $this->assertSame($one, $twenty);
        $this->assertSame(20, collect($this->json($this->posts(23))['included'])->where('type', 'users')->filter(fn ($u) => count($u['attributes']['dossierPost'] ?? []) === 2)->count());
    }

    #[Test]
    public function the_card_shows_on_the_profile_within_its_limit(): void
    {
        $this->gamingFields();
        $this->layout(['card' => ['gamertag', 'games', 'squad']]);
        $this->answer(3, ['gamertag' => 'Owl', 'games' => ['rl', 'ow'], 'squad' => true]);

        $card = fn (?int $as) => $this->json($this->call('GET', '/api/users/3', $as))['data']['attributes']['dossierCard'] ?? null;
        $this->assertSame([['Rocket League', 'Overwatch']], array_column($card(null), 'display'));
        $this->assertSame(['Owl', ['Rocket League', 'Overwatch'], 'Squad'], array_column($card(4), 'display'));
    }

    #[Test]
    public function sign_up_fields_are_checked_on_the_server_with_the_same_pattern_guard(): void
    {
        $this->field(['key' => 'gamertag', 'type' => 'text', 'onSignup' => true, 'required' => 'nudge', 'config' => ['pattern' => '^[A-Za-z0-9_]{3,16}$', 'patternMessage' => 'Letters only']]);
        $this->field(['key' => 'platform', 'type' => 'dropdown', 'onSignup' => true, 'config' => ['options' => [['key' => 'pc', 'label' => 'PC']]]]);
        $this->field(['key' => 'secret', 'type' => 'text']);

        $this->assertSame(['gamertag', 'platform'], array_column($this->json($this->call('GET', '/api'))['data']['attributes']['dossierSignupFields'], 'key'));

        // A guest signs up through the API (the sign-up form's own request).
        $register2 = fn (string $name, ?array $fields) => $this->send($this->request('POST', '/api/users', ['json' => ['data' => ['type' => 'users', 'attributes' => array_filter(['username' => $name, 'email' => "$name@machine.local", 'password' => 'too-obvious-1', 'dossierFields' => $fields], fn ($v) => $v !== null)]]])->withAttribute('bypassCsrfToken', true));

        $r = $register2('nofields', null);
        $this->assertSame(422, $r->getStatusCode(), (string) $r->getBody());
        $this->assertSame(422, $register2('badtag', ['gamertag' => 'no spaces!'])->getStatusCode());
        $this->assertSame(422, $register2('slow', ['gamertag' => str_repeat('a', 300)])->getStatusCode());
        $this->assertSame(422, $register2('other', ['gamertag' => 'Owl_1', 'secret' => 'x'])->getStatusCode());
        $this->assertSame(0, $this->database()->table('users')->whereIn('username', ['nofields', 'badtag', 'slow', 'other'])->count());

        $response = $register2('newbie', ['gamertag' => 'Owl_1', 'platform' => 'pc']);
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());
        $id = (int) $this->json($response)['data']['id'];
        $this->assertSame(['Owl_1', 'pc'], $this->database()->table('dossier_values')->where('user_id', $id)->orderBy('field_id')->pluck('value_text')->all());
    }

    #[Test]
    public function members_are_found_by_searchable_fields_with_indexed_lookups_and_only_by_what_the_viewer_may_see(): void
    {
        $this->gamingFields();
        $this->field(['key' => 'region', 'type' => 'dropdown', 'config' => ['options' => [['key' => 'eu', 'label' => 'EU']]]]);
        $this->answer(3, ['platform' => 'pc', 'games' => ['ow'], 'rank' => 80, 'squad' => true, 'region' => 'eu']);
        $this->answer(4, ['platform' => 'ps', 'games' => ['ow', 'rl'], 'rank' => 40]);
        $this->answer(5, ['platform' => 'pc', 'rank' => 95]);

        $find = function (array|string $terms, ?int $as = 1, string $key = 'dossier') {
            $response = $this->call('GET', '/api/users', $as, null, ['filter' => [$key => $terms]]);
            $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());

            return array_map('intval', array_column($this->json($response)['data'], 'id'));
        };

        $this->assertSame([3, 5], $find('platform:pc'));
        $this->assertSame([3, 4], $find('games:ow'));
        $this->assertSame([4], $find('games:rl'));
        $this->assertSame([3, 5], $find('rank>=50'));
        $this->assertSame([4], $find('rank<=50'));
        $this->assertSame([5], $find(['platform:pc', 'rank>=90']));
        $this->assertSame([3], $find('squad:1'));
        $this->assertNotContains(3, $find('platform:pc', 1, '-dossier'));
        // Not searchable, not a field, or not a searchable type: nothing.
        $this->assertSame([], $find('region:eu'));
        $this->assertSame([], $find('nope:1'));
        $this->assertSame([], $find('setup:x'));
        // Any other operator on an option is no match, on every database (PostgreSQL refuses a NUL byte).
        $this->assertSame([], $find('platform>=1'));
        $this->assertSame([], $find('games<=1'));
        // A field limited to a group finds only members still in it.
        $this->database()->table('groups')->insert(['id' => 10, 'name_singular' => 'Clan', 'name_plural' => 'Clans', 'is_hidden' => 0]);
        $this->database()->table('group_user')->insert(['user_id' => 3, 'group_id' => 10]);
        $this->field(['key' => 'clan', 'type' => 'dropdown', 'searchable' => true, 'groupIds' => [10], 'config' => ['options' => [['key' => 'red', 'label' => 'Red']]]]);
        $this->answer(3, ['clan' => 'red']);
        $this->assertSame([3], $find('clan:red'));
        $this->database()->table('group_user')->where('user_id', 3)->where('group_id', 10)->delete();
        $this->assertSame([], $find('clan:red'));

        // squad is for members: a member finds by it; a guest's search can't reach it.
        $this->assertSame([3], $find('squad:1', 4));

        // Every term is an equality or range on an indexed column, or a choice key: never LIKE.
        $db = $this->app()->getContainer()->make(ConnectionInterface::class);
        $db->flushQueryLog();
        $db->enableQueryLog();
        $find(['platform:pc', 'games:ow', 'rank>=10', 'squad:1']);
        $sql = implode("\n", array_column($db->getQueryLog(), 'query'));
        $db->disableQueryLog();
        $this->assertStringNotContainsStringIgnoringCase(' like ', $sql);
        $this->assertStringContainsString('option_key', $sql);
    }

    #[Test]
    public function members_reorder_their_main_column_only_when_the_admin_allows_it(): void
    {
        $order = ['open_to', 'about'];
        $this->assertSame(422, $this->call('PATCH', '/api/dossiers/3', 3, ['order' => $order])->getStatusCode());

        $this->layout(['memberReorder' => true]);
        $this->assertSame(422, $this->call('PATCH', '/api/dossiers/3', 3, ['order' => ['nope']])->getStatusCode());
        $this->assertSame(200, $this->call('PATCH', '/api/dossiers/3', 3, ['order' => $order])->getStatusCode());
        $this->assertSame($order, $this->json($this->call('GET', '/api/dossiers/3'))['data']['order']);

        // Turned off again: the member's order is kept but no longer used.
        $this->layout(['memberReorder' => false]);
        $this->assertArrayNotHasKey('order', $this->json($this->call('GET', '/api/dossiers/3'))['data']);
    }

    #[Test]
    public function with_the_profile_module_hidden_fields_placed_elsewhere_still_show_and_the_rest_are_not_sent(): void
    {
        $this->gamingFields();
        $this->answer(3, ['gamertag' => 'Owl', 'platform' => 'pc', 'rank' => 50]);
        $this->assertSame(204, $this->layout(['main' => [['section' => 's-gaming', 'title' => 'Gaming', 'fields' => ['platform']], 'field:rank'], 'hidden' => ['fields']])->getStatusCode());

        $dossier = $this->json($this->call('GET', '/api/dossiers/3', 4))['data'];
        $this->assertSame(['platform', 'rank'], array_column($dossier['fields'], 'key'));
        $this->assertSame(['platform', 'rank'], array_column($this->json($this->call('GET', '/api/dossiers/3', 3))['data']['customFields'], 'key'));
    }

    #[Test]
    public function a_bad_order_refuses_the_save_before_any_answer_is_stored(): void
    {
        $this->gamingFields();
        $this->layout(['memberReorder' => true]);

        $response = $this->call('PATCH', '/api/dossiers/3', 3, ['fields' => ['gamertag' => 'Owl'], 'order' => ['nope']]);
        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(0, $this->database()->table('dossier_values')->count());
    }

    #[Test]
    public function the_tab_follows_an_admin_change_to_who_sees_a_field_without_the_member_saving(): void
    {
        $this->field(['key' => 'gamertag', 'type' => 'text']);
        $this->answer(3, ['gamertag' => 'Owl']);
        $has = fn () => $this->json($this->call('GET', '/api/users/3'))['data']['attributes']['hasDossier'];
        $this->assertTrue($has());

        $id = $this->database()->table('dossier_fields')->value('id');
        $this->call('PATCH', "/api/dossier-fields/$id", 1, ['data' => ['type' => 'dossier-fields', 'id' => (string) $id, 'attributes' => ['visibility' => 'owner']]]);
        $this->assertFalse($has());

        // And when the admin hides the module that shows it.
        $this->call('PATCH', "/api/dossier-fields/$id", 1, ['data' => ['type' => 'dossier-fields', 'id' => (string) $id, 'attributes' => ['visibility' => 'everyone']]]);
        $this->assertTrue($has());
        $this->layout(['hidden' => ['fields']]);
        $this->assertFalse($has());
    }

    /** One discussion whose posts are by these users, one post each. */
    private function discussion(array $authors): void
    {
        $now = Carbon::now();
        $this->database()->table('discussions')->insert(['id' => 1, 'title' => 'Squad up', 'slug' => 'squad-up', 'created_at' => $now, 'user_id' => $authors[0], 'first_post_id' => null, 'last_post_id' => null, 'comment_count' => count($authors), 'participant_count' => count($authors), 'last_posted_at' => $now, 'last_posted_user_id' => end($authors), 'is_private' => 0]);
        foreach ($authors as $i => $author) {
            $this->database()->table('posts')->insert(['id' => $i + 1, 'discussion_id' => 1, 'number' => $i + 1, 'created_at' => $now, 'user_id' => $author, 'type' => 'comment', 'content' => '<t><p>Hi</p></t>', 'is_private' => 0]);
        }
        // The posts first, then the discussion's pointers to them (the foreign keys hold on MySQL and PostgreSQL).
        $this->database()->table('discussions')->where('id', 1)->update(['first_post_id' => 1, 'last_post_id' => count($authors)]);
    }
}
