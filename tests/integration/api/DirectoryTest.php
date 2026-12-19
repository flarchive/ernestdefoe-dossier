<?php

namespace ErnestDefoe\Dossier\Tests\integration\api;

use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

/** With fof/user-directory: its filter bar gets the fields this viewer may find members by. */
class DirectoryTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    private function setUpWith(string ...$extensions): void
    {
        $this->extension(...$extensions);
        $this->prepareDatabase([
            User::class => [['id' => 3, 'username' => 'member', 'email' => 'member@machine.local', 'is_email_confirmed' => 1]],
            'group_user' => [['user_id' => 3, 'group_id' => Group::MEMBER_ID]],
        ]);
    }

    private function field(array $attributes): void
    {
        $response = $this->send($this->request('POST', '/api/dossier-fields', ['authenticatedAs' => 1, 'json' => ['data' => ['type' => 'dossier-fields', 'attributes' => $attributes + ['name' => ucfirst($attributes['key'])]]]]));
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());
    }

    /** @return array<string, mixed> */
    private function forum(?int $as): array
    {
        return json_decode((string) $this->send($this->request('GET', '/api', $as ? ['authenticatedAs' => $as] : []))->getBody(), true)['data']['attributes'];
    }

    #[Test]
    public function the_directory_offers_only_searchable_fields_the_viewer_may_see(): void
    {
        $this->setUpWith('fof-user-directory', 'ernestdefoe-dossier');
        $this->field(['key' => 'platform', 'type' => 'dropdown', 'searchable' => true, 'config' => ['options' => [['key' => 'pc', 'label' => 'PC']]]]);
        $this->field(['key' => 'squad', 'type' => 'checkbox', 'searchable' => true, 'visibility' => 'members']);
        $this->field(['key' => 'secret', 'type' => 'dropdown', 'searchable' => true, 'visibility' => 'staff', 'config' => ['options' => [['key' => 'x', 'label' => 'X']]]]);
        $this->field(['key' => 'region', 'type' => 'dropdown', 'config' => ['options' => [['key' => 'eu', 'label' => 'EU']]]]);
        $this->field(['key' => 'gamertag', 'type' => 'text', 'searchable' => true]);

        $this->assertSame(['platform'], array_column($this->forum(null)['dossierSearchFields'], 'key'));
        $this->assertSame(['platform', 'squad'], array_column($this->forum(3)['dossierSearchFields'], 'key'));
        $this->assertSame(['platform', 'squad', 'secret'], array_column($this->forum(1)['dossierSearchFields'], 'key'));
        $this->assertSame([['key' => 'pc', 'label' => 'PC']], $this->forum(null)['dossierSearchFields'][0]['options']);
    }

    #[Test]
    public function without_the_directory_nothing_is_added(): void
    {
        $this->setUpWith('ernestdefoe-dossier');
        $this->field(['key' => 'platform', 'type' => 'dropdown', 'searchable' => true, 'config' => ['options' => [['key' => 'pc', 'label' => 'PC']]]]);

        $this->assertArrayNotHasKey('dossierSearchFields', $this->forum(1));
    }
}
