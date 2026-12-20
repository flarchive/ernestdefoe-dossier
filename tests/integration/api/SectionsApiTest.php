<?php

namespace ErnestDefoe\Dossier\Tests\integration\api;

use ErnestDefoe\Dossier\Event\Saved;
use ErnestDefoe\Dossier\Sections;
use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use Illuminate\Contracts\Events\Dispatcher;
use PHPUnit\Framework\Attributes\Test;

/**
 * The public API other extensions use: Sections::filled() says which of the
 * member's own sections hold something, and Saved is dispatched once per save.
 */
class SectionsApiTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-dossier');

        $this->prepareDatabase([
            User::class => [$this->normalUser(), ['id' => 3, 'username' => 'owner', 'email' => 'owner@machine.local', 'is_email_confirmed' => 1]],
            'group_user' => [['user_id' => 3, 'group_id' => Group::MEMBER_ID]],
        ]);
    }

    private function filled(): array
    {
        return $this->app()->getContainer()->make(Sections::class)->filled(User::query()->findOrFail(3));
    }

    private function call(string $method, string $path, array $json): int
    {
        return $this->send($this->request($method, $path, ['authenticatedAs' => 3, 'json' => $json]))->getStatusCode();
    }

    #[Test]
    public function filled_lists_the_members_own_sections_and_saves_are_announced(): void
    {
        $this->app();
        $saved = [];
        $this->app()->getContainer()->make(Dispatcher::class)->listen(Saved::class, function (Saved $e) use (&$saved) {
            $saved[] = [$e->owner->id, $e->actor->id];
        });

        $this->assertSame([], $this->filled());

        // Visibility alone fills nothing in.
        $this->assertSame(200, $this->call('PATCH', '/api/dossiers/3', ['visibility' => ['skills' => 'private']]));
        $this->assertSame([], $this->filled());

        $this->assertSame(200, $this->call('PATCH', '/api/dossiers/3', ['headline' => 'Designer']));
        $this->assertSame(201, $this->call('POST', '/api/dossiers/3/entries', ['section' => 'links', 'kind' => 'website', 'url' => 'https://example.com', 'visibility' => 'private']));

        $this->assertSame(['about', 'links'], $this->filled(), 'a private link still counts');
        $this->assertSame([[3, 3], [3, 3], [3, 3]], $saved, 'one Saved per save, the visibility one included');
    }
}
