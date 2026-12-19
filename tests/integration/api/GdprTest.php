<?php

namespace ErnestDefoe\Dossier\Tests\integration\api;

use ErnestDefoe\Dossier\Gdpr\DossierData;
use Flarum\Gdpr\DataProcessor;
use Flarum\Group\Group;
use Flarum\Http\UrlGenerator;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Database\ConnectionInterface;
use Laminas\Diactoros\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Contracts\Translation\TranslatorInterface;

class GdprTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-gdpr', 'ernestdefoe-dossier');

        $this->prepareDatabase([
            User::class => [
                ['id' => 3, 'username' => 'owner', 'email' => 'owner@machine.local', 'is_email_confirmed' => 1],
                ['id' => 4, 'username' => 'other', 'email' => 'other@machine.local', 'is_email_confirmed' => 1],
            ],
            'group_user' => [
                ['user_id' => 3, 'group_id' => Group::MEMBER_ID],
                ['user_id' => 4, 'group_id' => Group::MEMBER_ID],
            ],
        ]);
    }

    private function post(string $path, array $json, int $as = 3): int
    {
        return $this->send($this->request('POST', $path, ['authenticatedAs' => $as, 'json' => $json]))->getStatusCode();
    }

    private function fill(int $entries = 1): void
    {
        $this->send($this->request('PATCH', '/api/dossiers/3', ['authenticatedAs' => 3, 'json' => ['headline' => 'Backend developer', 'openTo' => ['mentoring'], 'visibility' => ['languages' => 'private']]]));

        for ($i = 0; $i < $entries; $i++) {
            $this->assertSame(201, $this->post('/api/dossiers/3/entries', ['section' => 'skills', 'name' => "Typed skill $i", 'level' => 50]));
            $this->assertSame(201, $this->post('/api/dossiers/3/entries', ['section' => 'certificates', 'title' => "Cert $i"]));
        }
    }

    private function uploadPicture(): void
    {
        $entry = $this->database()->table('dossier_entries')->where('user_id', 3)->where('section', 'certificates')->value('id');
        $png = tempnam(sys_get_temp_dir(), 'dossier');
        imagepng(imagecreatetruecolor(40, 30), $png);
        $request = $this->request('POST', "/api/dossiers/3/entries/$entry/image", ['authenticatedAs' => 3])
            ->withUploadedFiles(['image' => new UploadedFile($png, filesize($png), UPLOAD_ERR_OK, 'cert.png', 'image/png')]);
        $this->assertSame(200, $this->send($request)->getStatusCode());
    }

    private function data(int $user = 3): DossierData
    {
        $c = $this->app()->getContainer();

        return new DossierData(User::query()->findOrFail($user), null, $c->make(Factory::class), $c->make(SettingsRepositoryInterface::class), $c->make(UrlGenerator::class), $c->make(TranslatorInterface::class));
    }

    /** @return array<string, string> */
    private function files(?array $export): array
    {
        return array_merge(...array_values($export ?? [[]]));
    }

    #[Test]
    public function the_dossier_is_registered_with_flarum_gdpr(): void
    {
        $this->assertContains(DossierData::class, array_keys($this->app()->getContainer()->make(DataProcessor::class)->types()));
    }

    #[Test]
    public function the_export_holds_the_whole_dossier_private_parts_and_pictures_included(): void
    {
        $this->fill();
        $this->assertSame(201, $this->post('/api/dossiers/3/entries', ['section' => 'languages', 'name' => 'German', 'level' => 'B2']));
        $this->uploadPicture();

        $files = $this->files($this->data()->export());
        $json = json_decode($files['dossier/profile.json'], true);

        $this->assertSame('Backend developer', $json['profile']['headline']);
        $this->assertSame('private', $json['profile']['visibility']['languages']);
        $this->assertSame(['mentoring'], $json['profile']['open_to']);
        $this->assertSame(['certificates', 'languages', 'skills'], array_column($json['entries'], 'section'));
        $this->assertSame('Typed skill 0', $json['entries'][2]['skill']);

        $picture = $json['entries'][0]['picture'];
        $this->assertArrayHasKey($picture, $files);
        $this->assertStringStartsWith('RIFF', $files[$picture]);
    }

    #[Test]
    public function a_member_with_no_dossier_adds_nothing_to_the_export(): void
    {
        $this->assertNull($this->data(4)->export());
    }

    #[Test]
    public function an_export_costs_the_same_queries_with_one_entry_or_twenty(): void
    {
        $count = function (): int {
            $db = $this->app()->getContainer()->make(ConnectionInterface::class);
            $data = $this->data();
            $db->flushQueryLog();
            $db->enableQueryLog();
            $data->export();
            $queries = count($db->getQueryLog());
            $db->disableQueryLog();

            return $queries;
        };

        $this->fill();
        $one = $count();
        $this->database()->table('dossier_entries')->where('user_id', 3)->delete();
        $this->fill(20);

        $this->assertSame($one, $count());
        // Dossier row, entries, custom field answers (and their ticked options only when there are any).
        $this->assertSame(3, $one);
    }

    #[Test]
    public function erasing_or_anonymising_leaves_nothing_of_the_dossier(): void
    {
        foreach (['anonymize', 'delete'] as $action) {
            $this->fill();
            $this->uploadPicture();
            // Another member uses one of the owner's typed skills: the skill stays, without the owner's name on it.
            $skill = $this->database()->table('dossier_skills')->where('slug', 'typed skill 0')->value('id');
            $this->database()->table('dossier_entries')->insert(['user_id' => 4, 'section' => 'skills', 'position' => 1, 'skill_id' => $skill, 'data' => '{"level":10}']);
            $image = $this->database()->table('dossier_entries')->where('user_id', 3)->whereNotNull('image')->value('image');
            $disk = $this->app()->getContainer()->make(Factory::class)->disk('ernestdefoe-dossier');
            $this->assertTrue($disk->exists($image));

            $this->data()->{$action}();

            $this->assertSame(0, $this->database()->table('dossier_entries')->where('user_id', 3)->count(), $action);
            $this->assertSame(0, $this->database()->table('dossiers')->where('user_id', 3)->count(), $action);
            $this->assertFalse($disk->exists($image), $action);
            $this->assertSame(0, $this->database()->table('dossier_skills')->where('created_by', 3)->count(), $action);
            $this->assertNotNull($this->database()->table('dossier_skills')->find($skill), $action);
            $this->assertSame(0, (int) $this->database()->table('users')->where('id', 3)->value('dossier_reach'), $action);

            // Clean the other member's skill so the next round starts the same way.
            $this->database()->table('dossier_entries')->where('user_id', 4)->delete();
            $this->database()->table('dossier_skills')->where('approved', false)->delete();
        }
    }
}
