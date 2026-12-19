<?php

namespace ErnestDefoe\Dossier\Tests\integration\api;

use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

class FieldsTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    private const OWNER = 3;

    private const MEMBER = 4;

    /** In a group with "See staff-only profile fields" and nothing else. */
    private const STAFF = 5;

    private const MODERATOR = 6;

    private const STAFF_GROUP = 10;

    private const GAMERS = 11;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-dossier');

        $this->prepareDatabase([
            User::class => [
                ['id' => 3, 'username' => 'owner', 'email' => 'owner@machine.local', 'is_email_confirmed' => 1],
                ['id' => 4, 'username' => 'member', 'email' => 'member@machine.local', 'is_email_confirmed' => 1],
                ['id' => 5, 'username' => 'staff', 'email' => 'staff@machine.local', 'is_email_confirmed' => 1],
                ['id' => 6, 'username' => 'moderator', 'email' => 'moderator@machine.local', 'is_email_confirmed' => 1],
            ],
            Group::class => [
                ['id' => self::STAFF_GROUP, 'name_singular' => 'Staff', 'name_plural' => 'Staff', 'is_hidden' => 0],
                ['id' => self::GAMERS, 'name_singular' => 'Gamer', 'name_plural' => 'Gamers', 'is_hidden' => 0],
            ],
            'group_user' => [
                ['user_id' => 3, 'group_id' => Group::MEMBER_ID],
                ['user_id' => 4, 'group_id' => Group::MEMBER_ID],
                ['user_id' => 5, 'group_id' => Group::MEMBER_ID],
                ['user_id' => 5, 'group_id' => self::STAFF_GROUP],
                ['user_id' => 6, 'group_id' => Group::MEMBER_ID],
                ['user_id' => 6, 'group_id' => Group::MODERATOR_ID],
            ],
            'group_permission' => [
                ['group_id' => self::STAFF_GROUP, 'permission' => 'ernestdefoe-dossier.seeStaffFields'],
            ],
        ]);
    }

    /** @param array<string, mixed>|null $json */
    private function call(string $method, string $path, ?int $as = null, ?array $json = null): ResponseInterface
    {
        return $this->send($this->request($method, $path, array_filter(['authenticatedAs' => $as, 'json' => $json], fn ($v) => $v !== null)));
    }

    /** @return array<string, mixed> */
    private function json(ResponseInterface $response): array
    {
        return json_decode((string) $response->getBody(), true) ?? [];
    }

    /** @param array<string, mixed> $attributes */
    private function field(array $attributes, int $status = 201): array
    {
        $response = $this->call('POST', '/api/dossier-fields', 1, ['data' => ['type' => 'dossier-fields', 'attributes' => $attributes + ['type' => 'text', 'name' => 'Field']]]);
        $this->assertSame($status, $response->getStatusCode(), (string) $response->getBody());

        return $this->json($response);
    }

    /** @param array<string, mixed> $answers */
    private function answer(array $answers, int $as = self::OWNER, array $levels = [], int $owner = self::OWNER): ResponseInterface
    {
        return $this->call('PATCH', "/api/dossiers/$owner", $as, ['fields' => $answers] + ($levels ? ['fieldVisibility' => $levels] : []));
    }

    /** @return array<string, mixed> */
    private function dossier(?int $as, int $owner = self::OWNER): array
    {
        $response = $this->call('GET', "/api/dossiers/$owner", $as);
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return $this->json($response)['data'];
    }

    /** @return list<string> */
    private function shownKeys(?int $as): array
    {
        return array_column($this->dossier($as)['fields'] ?? [], 'key');
    }

    #[Test]
    public function only_admins_manage_fields(): void
    {
        $body = ['data' => ['type' => 'dossier-fields', 'attributes' => ['key' => 'gamertag', 'type' => 'text', 'name' => 'Gamertag']]];
        $this->assertSame(403, $this->call('POST', '/api/dossier-fields', self::MODERATOR, $body)->getStatusCode());
        $this->assertSame(403, $this->call('GET', '/api/dossier-fields', self::OWNER)->getStatusCode());
        $this->assertSame(201, $this->call('POST', '/api/dossier-fields', 1, $body)->getStatusCode());
        $this->assertSame(['gamertag'], array_column(array_column($this->json($this->call('GET', '/api/dossier-fields', 1))['data'], 'attributes'), 'key'));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function patterns(): array
    {
        return [
            'nested repeat' => ['^(a+)+$', 'pattern_slow'],
            'repeat of a group with a space' => ['^(\w+\s?)*$', 'pattern_slow'],
            'alternation that overlaps' => ['^(a|aa)+$', 'pattern_slow'],
            'needs a literal to show' => ['^([a-z]+)*@x$', 'pattern_slow'],
            'does not compile' => ['([a-z]', 'pattern_invalid'],
        ];
    }

    #[Test]
    #[DataProvider('patterns')]
    public function a_pattern_that_could_stall_a_request_is_refused_when_saved(string $pattern, string $error): void
    {
        $json = $this->field(['key' => 'tag', 'config' => ['pattern' => $pattern]], 422);
        $this->assertStringContainsString(
            $this->app()->getContainer()->make(\Flarum\Locale\TranslatorInterface::class)->trans("ernestdefoe-dossier.api.$error", ['max' => 200]),
            $json['errors'][0]['detail']
        );
    }

    #[Test]
    public function a_text_answer_must_match_the_pattern_on_the_server(): void
    {
        $this->field(['key' => 'gamertag', 'config' => ['pattern' => '^[A-Za-z0-9_ ]{3,16}$', 'patternMessage' => '3 to 16 letters', 'prefix' => '@']]);

        $response = $this->answer(['gamertag' => 'x!']);
        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('3 to 16 letters', $this->json($response)['errors'][0]['detail']);

        $this->assertSame(200, $this->answer(['gamertag' => 'Night Owl_99'])->getStatusCode());
        $this->assertSame(['@Night Owl_99'], array_column($this->dossier(null)['fields'], 'display'));
    }

    #[Test]
    public function every_type_checks_and_shows_its_answers(): void
    {
        $this->field(['key' => 'platform', 'type' => 'dropdown', 'config' => ['options' => [['label' => 'PC'], ['label' => 'PlayStation'], ['label' => '2024']]]]);
        $this->field(['key' => 'games', 'type' => 'multi', 'config' => ['options' => [['key' => 'ow', 'label' => 'Overwatch'], ['key' => 'drg', 'label' => 'Deep Rock'], ['key' => 'rl', 'label' => 'Rocket League']], 'maxPicks' => 2]]);
        $this->field(['key' => 'rank', 'type' => 'number', 'config' => ['min' => 0, 'max' => 100, 'unit' => 'pts']]);
        $this->field(['key' => 'kd', 'type' => 'number', 'config' => ['decimals' => 2]]);
        $this->field(['key' => 'squad', 'type' => 'checkbox', 'config' => ['label' => 'Open to squad invites']]);
        $this->field(['key' => 'since', 'type' => 'date', 'config' => ['month' => true]]);
        $this->field(['key' => 'twitch', 'type' => 'url', 'config' => ['domains' => ['https://twitch.tv/']]]);
        $this->field(['key' => 'setup', 'type' => 'textarea']);

        // Option keys are strings that don't look like numbers (UI rule 9), even for a label like "2024".
        $options = $this->json($this->call('GET', '/api/dossier-fields', 1))['data'][0]['attributes']['config']['options'];
        $this->assertSame(['o-pc', 'o-playstation', 'o-2024'], array_column($options, 'key'));

        foreach ([
            ['platform', 'xbox'], ['games', ['ow', 'nope']], ['games', ['ow', 'drg', 'rl']], ['rank', 101], ['rank', 5.5],
            ['since', '2024-13'], ['twitch', 'https://youtube.com/x'], ['twitch', 'javascript:alert(1)'], ['squad', 'yes'],
        ] as [$key, $bad]) {
            $this->assertSame(422, $this->answer([$key => $bad])->getStatusCode(), "$key: ".json_encode($bad));
        }

        $this->assertSame(200, $this->answer([
            'platform' => 'o-pc', 'games' => ['drg', 'ow'], 'rank' => 78, 'kd' => '1.456', 'squad' => true,
            'since' => '2009-06', 'twitch' => 'https://www.twitch.tv/nightowl', 'setup' => "**Bold** and <b>no html</b> <img src=x onerror=alert(1)> [bad](javascript:alert(1)) [data](data:text/html,x)\n- one\n- two",
        ])->getStatusCode());

        $shown = array_column($this->dossier(null)['fields'], null, 'key');
        $this->assertSame('PC', $shown['platform']['display']);
        $this->assertSame(['Deep Rock', 'Overwatch'], $shown['games']['display']);
        $this->assertSame(['drg', 'ow'], $shown['games']['value']);
        $this->assertSame('78 pts', $shown['rank']['display']);
        $this->assertSame('1.46', $shown['kd']['display']);
        $this->assertSame('Open to squad invites', $shown['squad']['display']);
        $this->assertSame('2009-06-01', $shown['since']['value']);
        $this->assertSame('twitch.tv/nightowl', $shown['twitch']['display']);
        $this->assertStringContainsString('<strong>Bold</strong>', $shown['setup']['html']);
        $this->assertStringContainsString('&lt;b&gt;no html&lt;/b&gt;', $shown['setup']['html']);
        $this->assertStringContainsString('<li>one</li>', $shown['setup']['html']);
        // Nothing runs: no tag but the five allowed, no javascript: or data: link.
        $this->assertStringNotContainsString('<img', $shown['setup']['html']);
        $this->assertStringNotContainsString('href="javascript', $shown['setup']['html']);
        $this->assertStringNotContainsString('href="data', $shown['setup']['html']);

        // null clears an answer.
        $this->assertSame(200, $this->answer(['games' => null, 'squad' => false])->getStatusCode());
        $this->assertNotContains('games', $this->shownKeys(null));
        $this->assertNotContains('squad', $this->shownKeys(null));
        $this->assertSame(0, $this->database()->table('dossier_field_choices')->count());
    }

    #[Test]
    public function each_viewer_receives_only_the_answers_their_level_allows(): void
    {
        foreach (['everyone', 'members', 'staff', 'owner'] as $level) {
            $this->field(['key' => "f_$level", 'name' => ucfirst($level), 'visibility' => $level]);
        }
        $this->assertSame(200, $this->answer(['f_everyone' => 'a', 'f_members' => 'b', 'f_staff' => 'c', 'f_owner' => 'd'])->getStatusCode());

        $this->assertSame(['f_everyone'], $this->shownKeys(null));
        $this->assertSame(['f_everyone', 'f_members'], $this->shownKeys(self::MEMBER));
        $this->assertSame(['f_everyone', 'f_members', 'f_staff'], $this->shownKeys(self::STAFF));
        $this->assertSame(['f_everyone', 'f_members', 'f_staff', 'f_owner'], $this->shownKeys(self::OWNER));
        // Whoever may edit any dossier sees every level, since they edit it.
        $this->assertSame(['f_everyone', 'f_members', 'f_staff', 'f_owner'], $this->shownKeys(self::MODERATOR));
        $this->assertSame(['f_everyone', 'f_members', 'f_staff', 'f_owner'], $this->shownKeys(1));

        // Nothing of a hidden answer is sent: not its value, not its name.
        $guestBody = (string) $this->call('GET', '/api/dossiers/3')->getBody();
        foreach (['"b"', '"c"', '"d"', 'Members', 'Staff', 'Owner', 'f_owner'] as $secret) {
            $this->assertStringNotContainsString($secret, $guestBody);
        }

        // Only editors get the field list and stored answers.
        $this->assertArrayNotHasKey('customFields', $this->dossier(self::STAFF));
        $this->assertSame('d', array_column($this->dossier(self::OWNER)['customFields'], 'value', 'key')['f_owner']);
    }

    #[Test]
    public function a_member_may_narrow_an_answer_only_where_the_field_allows_and_never_widen_it(): void
    {
        $this->field(['key' => 'gamertag', 'visibility' => 'members', 'memberMayNarrow' => true]);
        $this->field(['key' => 'fixed', 'visibility' => 'members']);
        $this->assertSame(200, $this->answer(['gamertag' => 'Owl', 'fixed' => 'x'])->getStatusCode());

        $this->assertSame(422, $this->answer([], levels: ['fixed' => 'owner'])->getStatusCode());
        $this->assertSame(200, $this->answer([], levels: ['gamertag' => 'owner'])->getStatusCode());
        $this->assertSame(['fixed'], $this->shownKeys(self::MEMBER));

        // "everyone" is wider than the field's "members": it is kept at members.
        $this->assertSame(200, $this->answer([], levels: ['gamertag' => 'everyone'])->getStatusCode());
        $this->assertSame([], $this->shownKeys(null));
        $this->assertSame(['gamertag', 'fixed'], $this->shownKeys(self::MEMBER));
    }

    #[Test]
    public function a_staff_only_field_is_filled_in_by_staff_and_a_refusal_saves_nothing(): void
    {
        $this->field(['key' => 'clan_role', 'editBy' => 'staff']);
        $this->field(['key' => 'gamertag']);

        $this->assertSame(403, $this->answer(['gamertag' => 'Owl', 'clan_role' => 'Officer'])->getStatusCode());
        $this->assertSame(0, $this->database()->table('dossier_values')->count());

        $this->assertSame(200, $this->answer(['clan_role' => 'Officer'], self::MODERATOR)->getStatusCode());
        $this->assertSame(['clan_role'], $this->shownKeys(null));
        $editor = array_column($this->dossier(self::OWNER)['customFields'], 'canEdit', 'key');
        $this->assertSame(['clan_role' => false, 'gamertag' => true], $editor);
    }

    #[Test]
    public function a_field_limited_to_groups_exists_only_for_their_members(): void
    {
        $this->field(['key' => 'gamertag', 'groupIds' => [self::GAMERS, Group::MEMBER_ID, 999]]);
        $this->assertSame([self::GAMERS], $this->json($this->call('GET', '/api/dossier-fields', 1))['data'][0]['attributes']['groupIds']);

        $this->assertSame(422, $this->answer(['gamertag' => 'Owl'])->getStatusCode());
        $this->assertSame([], array_column($this->dossier(self::OWNER)['customFields'], 'key'));

        $this->database()->table('group_user')->insert(['user_id' => self::OWNER, 'group_id' => self::GAMERS]);
        $this->assertSame(200, $this->answer(['gamertag' => 'Owl'])->getStatusCode());
        $this->assertSame(['gamertag'], $this->shownKeys(null));
    }

    #[Test]
    public function a_field_keeps_its_key_and_type_once_answered_and_takes_its_answers_with_it(): void
    {
        $id = $this->field(['key' => 'gamertag'])['data']['id'];
        $this->answer(['gamertag' => 'Owl']);
        $patch = fn (array $attributes) => $this->call('PATCH', "/api/dossier-fields/$id", 1, ['data' => ['type' => 'dossier-fields', 'id' => $id, 'attributes' => $attributes]])->getStatusCode();

        $this->assertSame(422, $patch(['type' => 'number']));
        $this->assertSame(422, $patch(['key' => 'tag']));
        $this->assertSame(200, $patch(['name' => 'Gamer tag']));
        $this->assertSame(1, $this->json($this->call('GET', '/api/dossier-fields', 1))['data'][0]['attributes']['answerCount']);
        $this->assertSame('Gamer tag', $this->dossier(null)['fields'][0]['name']);

        $this->assertSame(204, $this->call('DELETE', "/api/dossier-fields/$id", 1)->getStatusCode());
        $this->assertSame(0, $this->database()->table('dossier_values')->count());
        // With no fields left the answer is again exactly what Dossier 1.7 sent.
        $this->assertArrayNotHasKey('fields', $this->dossier(null));
    }

    #[Test]
    public function fields_can_be_reordered_in_one_statement(): void
    {
        $a = $this->field(['key' => 'aa'])['data']['id'];
        $b = $this->field(['key' => 'bb'])['data']['id'];
        $c = $this->field(['key' => 'cc'])['data']['id'];
        $this->assertSame(204, $this->call('POST', '/api/dossier-fields/order', 1, ['ids' => [$c, $a, $b]])->getStatusCode());
        $this->answer(['aa' => '1', 'bb' => '2', 'cc' => '3']);
        $this->assertSame(['cc', 'aa', 'bb'], $this->shownKeys(null));
    }

    #[Test]
    public function a_field_required_before_posting_stops_new_posts_until_it_is_filled_in(): void
    {
        $this->field(['key' => 'gamertag', 'name' => 'Gamertag', 'required' => 'posting']);
        $this->field(['key' => 'nudged', 'required' => 'nudge']);
        $start = fn () => $this->call('POST', '/api/discussions', self::OWNER, ['data' => ['type' => 'discussions', 'attributes' => ['title' => 'Hello there', 'content' => 'A first post on the forum.']]]);

        $response = $start();
        $this->assertSame(422, $response->getStatusCode());
        $this->assertStringContainsString('Gamertag', $this->json($response)['errors'][0]['detail']);
        $this->assertSame(['gamertag', 'nudged'], $this->dossier(self::OWNER)['missingFields']);

        $this->answer(['gamertag' => 'Owl']);
        $this->assertSame(201, $start()->getStatusCode());
        $this->assertSame(['nudged'], $this->dossier(self::OWNER)['missingFields']);
    }

    #[Test]
    public function a_dossier_with_only_custom_answers_shows_its_tab_to_whoever_may_see_them(): void
    {
        $this->field(['key' => 'gamertag', 'visibility' => 'members']);
        $this->answer(['gamertag' => 'Owl']);
        $has = fn (?int $as) => $this->json($this->call('GET', '/api/users/3', $as))['data']['attributes']['hasDossier'];

        $this->assertFalse($has(null));
        $this->assertTrue($has(self::MEMBER));
    }

    #[Test]
    public function reading_costs_the_same_queries_with_one_field_or_twenty_and_one_member_or_twenty(): void
    {
        $count = function (?int $as): int {
            $this->call('GET', '/api/dossiers/3', $as);
            $db = $this->app()->getContainer()->make(ConnectionInterface::class);
            $db->flushQueryLog();
            $db->enableQueryLog();
            $this->assertSame(200, $this->call('GET', '/api/dossiers/3', $as)->getStatusCode());
            $queries = count($db->getQueryLog());
            $db->disableQueryLog();

            return $queries;
        };
        $add = function (int $from, int $to) {
            for ($i = $from; $i < $to; $i++) {
                $this->field(['key' => "f$i", 'type' => 'multi', 'visibility' => ['everyone', 'members', 'staff', 'owner'][$i % 4], 'config' => ['options' => [['key' => 'a', 'label' => 'A'], ['key' => 'b', 'label' => 'B']]]]);
                $this->assertSame(200, $this->answer(["f$i" => ['a', 'b']])->getStatusCode());
            }
        };

        $add(0, 1);
        $one = array_map($count, [null, self::MEMBER, self::STAFF, self::OWNER, 1]);

        $add(1, 20);
        // Nineteen more members with answers of their own change nothing either.
        for ($user = 100; $user < 119; $user++) {
            $this->database()->table('users')->insert(['id' => $user, 'username' => "u$user", 'email' => "u$user@machine.local", 'is_email_confirmed' => 1, 'password' => '', 'joined_at' => '2026-01-01 00:00:00']);
            $this->database()->table('dossier_values')->insert(['field_id' => $this->database()->table('dossier_fields')->value('id'), 'user_id' => $user, 'value_text' => 'x']);
        }

        $this->assertSame($one, array_map($count, [null, self::MEMBER, self::STAFF, self::OWNER, 1]));
        $this->assertCount(20, $this->dossier(self::OWNER)['fields']);
        $this->assertCount(5, $this->dossier(null)['fields']);
    }
}
