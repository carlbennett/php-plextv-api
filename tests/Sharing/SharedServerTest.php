<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Sharing;

use \CarlBennett\PlexTvAPI\Exceptions\NotFoundException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Http\HttpRequest;
use \CarlBennett\PlexTvAPI\Sharing\LibrarySection;
use \CarlBennett\PlexTvAPI\Sharing\SharedSection;
use \CarlBennett\PlexTvAPI\Sharing\SharedServer;
use \CarlBennett\PlexTvAPI\Sharing\SharingSettings;
use \CarlBennett\PlexTvAPI\Tests\Auth\SecretTest;
use \CarlBennett\PlexTvAPI\Tests\Support\ApiTestCase;
use \CarlBennett\PlexTvAPI\Tests\Support\Fixture;
use \PHPUnit\Framework\Attributes\DataProvider;

class SharedServerTest extends ApiTestCase
{
    private const string MACHINE = 'fedcba9876543210';

    public function testGetSections(): void
    {
        $this->transport->queue(200, 'application/xml', Fixture::read('sharing/server.xml'));
        $sections = LibrarySection::getSections(self::TOKEN, self::MACHINE);

        $this->assertRequest('GET', '/api/servers/' . self::MACHINE);
        $this->assertSame([111, 112, 113], \array_map(fn (LibrarySection $s): int => $s->getId(), $sections));
        $this->assertSame('1', $sections[0]->getKey());
        $this->assertSame('Movies', $sections[0]->getTitle());
        $this->assertSame('movie', $sections[0]->getType());
        $this->assertSame(['id' => 112, 'key' => '2', 'title' => 'TV Shows', 'type' => 'show'], $sections[1]->jsonSerialize());
    }

    public function testGetSharedServers(): void
    {
        $this->transport->queue(200, 'application/xml', Fixture::read('sharing/shared-servers.xml'));
        [$bob, $carol] = SharedServer::getSharedServers(self::TOKEN, self::MACHINE);

        $this->assertRequest('GET', '/api/servers/' . self::MACHINE . '/shared_servers');
        $this->assertSame(9001, $bob->getId());
        $this->assertSame(1002, $bob->getUserId());
        $this->assertSame('bob', $bob->getUsername());
        $this->assertSame('bob@example.com', $bob->getEmail());
        $this->assertSame('Living Room', $bob->getName());
        $this->assertFalse($bob->isOwned());
        $this->assertFalse($bob->hasAllLibraries());
        $this->assertSame('2025-12-31T00:00:00+00:00', $bob->getInvitedAt()?->format(\DATE_ATOM));
        $this->assertSame('2026-01-01T00:00:00+00:00', $bob->getAcceptedAt()?->format(\DATE_ATOM));
        $this->assertTrue($bob->getSettings()->getAllowSync());
        $this->assertTrue($bob->getSettings()->getAllowChannels());
        $this->assertFalse($bob->getSettings()->getAllowTuners());
        $this->assertSame('label=kids', $bob->getSettings()->getFilterMovies());
        $this->assertSame([true, false], \array_map(fn (SharedSection $s): bool => $s->isShared(), $bob->getSections()));
        $this->assertSame('TV Shows', $bob->getSections()[1]->getTitle());
        $this->assertSame('show', $bob->getSections()[1]->getType());
        $this->assertSame('2', $bob->getSections()[1]->getKey());

        // a self-closing SharedServer has no sections, and must not take the previous one's
        $this->assertSame(9002, $carol->getId());
        $this->assertNull($carol->getUserId());
        $this->assertNull($carol->getUsername());
        $this->assertNull($carol->getAcceptedAt());
        $this->assertTrue($carol->hasAllLibraries());
        $this->assertSame([], $carol->getSections());
        $this->assertFalse($carol->getSettings()->getAllowSync());
    }

    public function testShareAccessTokenIsNeverStored(): void
    {
        $this->transport->queue(200, 'application/xml', Fixture::read('sharing/shared-servers.xml'));
        $shares = SharedServer::getSharedServers(self::TOKEN, self::MACHINE);

        $json = (string) \json_encode($shares, \JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('accessToken', $json);
        $this->assertStringNotContainsString(self::TOKEN, SecretTest::dumps($shares));
    }

    public function testInvite(): void
    {
        $this->transport->queue(200, 'application/xml', Fixture::read('sharing/shared-server-invite.xml'));
        $settings = new SharingSettings(allowSync: true, filterMovies: 'label=kids');
        $share = SharedServer::invite(self::TOKEN, self::MACHINE, ' dave@example.com ', [111, 113], $settings);

        $this->assertSame(9003, $share->getId());
        $this->assertSame('dave', $share->getUsername());
        $this->assertCount(1, $share->getSections());
        $this->assertRequest('POST', '/api/servers/' . self::MACHINE . '/shared_servers');

        $request = $this->transport->lastRequest();
        $this->assertSame('application/json', $request['form_mime_type']);
        $this->assertNotNull($request['form']);
        $this->assertSame(
            '{"server_id":"fedcba9876543210","shared_server":{"library_section_ids":[111,113],"invited_email":"dave@example.com"},'
            . '"sharing_settings":{"allowSync":1,"allowCameraUpload":0,"allowChannels":0,"allowTuners":0,"allowSubtitleAdmin":0,'
            . '"filterAll":"","filterMovies":"label=kids","filterMusic":"","filterPhotos":"","filterTelevision":""}}',
            HttpRequest::encodeForm($request['form_mime_type'], $request['form'])
        );
    }

    public function testInviteWithAllLibrariesAndDefaultSettings(): void
    {
        $this->transport->queue(201, 'application/xml', Fixture::read('sharing/shared-server-invite.xml'));
        SharedServer::invite(self::TOKEN, self::MACHINE, 'dave', SharedServer::ALL_LIBRARIES);

        $request = $this->transport->lastRequest();
        $this->assertNotNull($request['form']);
        $body = HttpRequest::encodeForm($request['form_mime_type'], $request['form']);
        $this->assertStringContainsString('"library_section_ids":[]', $body);
        $this->assertStringContainsString('"allowSync":0', $body);
    }

    public function testInviteWithoutSharedServerInReplyThrows(): void
    {
        $this->transport->queue(200, 'application/xml', '<MediaContainer size="0"/>');
        $this->expectException(UnexpectedResponseException::class);
        SharedServer::invite(self::TOKEN, self::MACHINE, 'dave', [1]);
    }

    public function testUpdate(): void
    {
        $this->transport->queue(200, 'application/xml', '<MediaContainer/>');
        SharedServer::update(self::TOKEN, self::MACHINE, 9001, [111]);

        $this->assertRequest('PUT', '/api/servers/' . self::MACHINE . '/shared_servers/9001');
        $request = $this->transport->lastRequest();
        $this->assertNotNull($request['form']);
        $this->assertSame(
            '{"server_id":"fedcba9876543210","shared_server":{"library_section_ids":[111]}}',
            HttpRequest::encodeForm($request['form_mime_type'], $request['form'])
        );
    }

    public function testUpdateWithSettings(): void
    {
        $this->transport->queue(204);
        SharedServer::update(self::TOKEN, self::MACHINE, 9001, SharedServer::ALL_LIBRARIES, new SharingSettings(allowTuners: true));

        $form = $this->transport->lastRequest()['form'];
        $this->assertIsArray($form);
        $this->assertSame([], $form['shared_server']['library_section_ids'] ?? null);

        $form = $this->transport->lastRequest()['form'];
        $this->assertIsArray($form);
        $this->assertSame(1, $form['sharing_settings']['allowTuners'] ?? null);
    }

    public function testRemove(): void
    {
        $this->transport->queue(200, 'application/xml', '<MediaContainer/>');
        SharedServer::remove(self::TOKEN, self::MACHINE, 9001);

        $this->assertRequest('DELETE', '/api/servers/' . self::MACHINE . '/shared_servers/9001');
        $this->assertNull($this->transport->lastRequest()['form']);
    }

    /**
     * @return array<string, array{\Closure(string): mixed}>
     */
    public static function missingShareProvider(): array
    {
        return [
            'update' => [fn (#[\SensitiveParameter] string $token) => SharedServer::update($token, self::MACHINE, 9999, [1])],
            'remove' => [fn (#[\SensitiveParameter] string $token) => SharedServer::remove($token, self::MACHINE, 9999)],
        ];
    }

    /**
     * @param \Closure(string): mixed $call
     */
    #[DataProvider('missingShareProvider')]
    public function testMissingShareIsNotFound(\Closure $call): void
    {
        $this->transport->queue(404, 'text/html', 'Not Found');
        $this->expectException(NotFoundException::class);
        $call(self::TOKEN);
    }

    /**
     * @return array<string, array{\Closure(string): mixed}>
     */
    public static function invalidArgumentProvider(): array
    {
        $t = 'unused';
        return [
            'machine id traversal' => [fn () => SharedServer::getSharedServers($t, '../users')],
            'machine id with slash' => [fn () => LibrarySection::getSections($t, 'a/b')],
            'machine id empty' => [fn () => SharedServer::remove($t, '', 1)],
            'zero share id' => [fn () => SharedServer::remove($t, self::MACHINE, 0)],
            'negative share id' => [fn () => SharedServer::update($t, self::MACHINE, -1, [1])],
            'empty invitee' => [fn () => SharedServer::invite($t, self::MACHINE, '  ', [1])],
            'invitee not UTF-8' => [fn () => SharedServer::invite($t, self::MACHINE, "\xff@example.com", [1])],
            'filter not UTF-8' => [fn () => SharedServer::invite($t, self::MACHINE, 'dave', [1], new SharingSettings(filterAll: "label=\xff"))],
            'invitee with newline' => [fn () => SharedServer::invite($t, self::MACHINE, "a\nb", [1])],
            // an empty list must not mean "every library"; that needs SharedServer::ALL_LIBRARIES
            'empty section list on invite' => [fn () => SharedServer::invite($t, self::MACHINE, 'dave', self::untyped('[]'))],
            'empty section list on update' => [fn () => SharedServer::update($t, self::MACHINE, 1, self::untyped('[]'))],
            'other string instead of ids' => [fn () => SharedServer::update($t, self::MACHINE, 1, self::untyped('"everything"'))],
            'zero section id' => [fn () => SharedServer::invite($t, self::MACHINE, 'dave', [0])],
            // untyped callers bypass PHPStan, so the runtime check must catch these
            'string section id' => [fn () => SharedServer::update($t, self::MACHINE, 1, self::untyped('["1"]'))],
            'keyed section ids' => [fn () => SharedServer::update($t, self::MACHINE, 1, self::untyped('{"a":1}'))],
        ];
    }

    private static function untyped(string $json): mixed
    {
        return \json_decode($json, true);
    }

    /**
     * @param \Closure(string): mixed $call
     */
    #[DataProvider('invalidArgumentProvider')]
    public function testInvalidArgumentsAreRejectedBeforeSending(\Closure $call): void
    {
        try
        {
            $call(self::TOKEN);
            $this->fail('expected an exception');
        }
        catch (\InvalidArgumentException)
        {
            $this->assertSame([], $this->transport->requests);
        }
    }

    public function testSharingSettingsDefaults(): void
    {
        $settings = new SharingSettings();
        $this->assertFalse($settings->getAllowSync());
        $this->assertFalse($settings->getAllowCameraUpload());
        $this->assertFalse($settings->getAllowChannels());
        $this->assertFalse($settings->getAllowSubtitleAdmin());
        $this->assertSame('', $settings->getFilterAll());
        $this->assertSame('', $settings->getFilterMusic());
        $this->assertSame('', $settings->getFilterPhotos());
        $this->assertSame('', $settings->getFilterTelevision());
        $this->assertFalse($settings->jsonSerialize()['allowTuners']);
    }
}
