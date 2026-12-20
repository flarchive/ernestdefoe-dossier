<?php

namespace ErnestDefoe\Dossier\Tests\integration\api;

use Flarum\Group\Group;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

class LayoutTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-dossier');

        $this->prepareDatabase([
            User::class => [
                ['id' => 3, 'username' => 'owner', 'email' => 'owner@machine.local', 'is_email_confirmed' => 1],
            ],
            'group_user' => [
                ['user_id' => 3, 'group_id' => Group::MEMBER_ID],
            ],
        ]);
    }

    private function layout(?string $json): void
    {
        $this->app()->getContainer()->make(SettingsRepositoryInterface::class)->set('ernestdefoe-dossier.layout', $json);
    }

    /** @return array<string, mixed> */
    private function get(string $path, ?int $as): array
    {
        $response = $this->send($this->request('GET', $path, $as ? ['authenticatedAs' => $as] : []));
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true);
    }

    #[Test]
    public function without_a_layout_every_module_is_in_the_main_column_in_the_old_order(): void
    {
        $this->assertSame(
            ['main' => ['about', 'timeline', 'skills', 'languages', 'projects', 'series', 'builds', 'certificates', 'links', 'open_to', 'fields'], 'sidebar' => [], 'card' => [], 'post' => [], 'memberReorder' => false],
            $this->get('/api', null)['data']['attributes']['dossierLayout']
        );
    }

    #[Test]
    public function the_forum_gets_the_zones_with_unknown_keys_dropped_and_missing_modules_appended(): void
    {
        $this->layout(json_encode(['v' => 1, 'main' => ['links', 'about', 'nonsense', 'about'], 'sidebar' => ['languages'], 'hidden' => ['timeline']]));

        $this->assertSame(
            ['main' => ['links', 'about', 'skills', 'projects', 'series', 'builds', 'certificates', 'open_to', 'fields'], 'sidebar' => ['languages'], 'card' => [], 'post' => [], 'memberReorder' => false],
            $this->get('/api', null)['data']['attributes']['dossierLayout']
        );
    }

    #[Test]
    public function a_broken_setting_reads_as_the_default(): void
    {
        $this->layout('not json');
        $this->assertCount(11, $this->get('/api', null)['data']['attributes']['dossierLayout']['main']);
    }

    #[Test]
    public function a_hidden_module_is_left_out_for_everyone_and_keeps_its_data(): void
    {
        $add = fn () => $this->send($this->request('POST', '/api/dossiers/3/entries', ['authenticatedAs' => 3, 'json' => ['section' => 'timeline', 'kind' => 'work', 'title' => 'Developer', 'start' => '2020-01', 'ongoing' => true]]));
        $this->assertSame(201, $add()->getStatusCode());

        $this->layout(json_encode(['v' => 1, 'hidden' => ['timeline']]));

        // Not even the owner or an admin receives it: hidden is the admin's choice for the whole forum.
        foreach ([null, 3, 1] as $as) {
            $this->assertNull($this->get('/api/dossiers/3', $as)['data']['timeline'], 'as '.($as ?? 'guest'));
        }

        $this->assertSame(1, $this->database()->table('dossier_entries')->where('user_id', 3)->where('section', 'timeline')->count());

        // The member's tab follows: with their only section hidden, the profile says there is nothing to see.
        $this->send($this->request('PATCH', '/api/dossiers/3', ['authenticatedAs' => 3, 'json' => []]));
        $this->assertFalse($this->get('/api/users/3', null)['data']['attributes']['hasDossier']);

        $this->layout(null);
        $this->send($this->request('PATCH', '/api/dossiers/3', ['authenticatedAs' => 3, 'json' => []]));
        $this->assertTrue($this->get('/api/users/3', null)['data']['attributes']['hasDossier']);
        $this->assertSame('Developer', $this->get('/api/dossiers/3', null)['data']['timeline'][0]['title']);
    }
}
