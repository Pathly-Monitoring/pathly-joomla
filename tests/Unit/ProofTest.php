<?php

namespace Pathly\Tests\Unit;

use Pathly\Plugin\System\Pathly\Api\Client;
use Pathly\Plugin\System\Pathly\Service\Proof;
use Pathly\Tests\FakePlatform;
use Pathly\Tests\FakeTransport;
use PHPUnit\Framework\TestCase;

final class ProofTest extends TestCase
{
    public function testTheRealAnswerOfTheApiGivesTheTag(): void
    {
        $answer = [
            'site' => 'shop.example',
            'verified' => false,
            'metaTag' => '<meta name="pathly-verification" content="mockTokenAbcDef0123456789">',
            'metaValue' => 'mockTokenAbcDef0123456789',
            'instructions' => [],
        ];
        $this->assertSame(['name' => 'pathly-verification', 'content' => 'mockTokenAbcDef0123456789'], Proof::sanitize($answer));
        $answer['metaTag'] = '<meta name="pathly-check" content="mockTokenAbcDef0123456789">';
        $this->assertSame('pathly-check', Proof::sanitize($answer)['name']);
    }

    public function testHarmfulAnswersAreDropped(): void
    {
        $this->assertNull(Proof::sanitize(['metaValue' => 'abcdefghijklmnop"><script>']));
        $this->assertNull(Proof::sanitize(['metaValue' => 'mockTokenAbcDef0123456789', 'metaTag' => '<meta name="Bad Name" content="x">']));
        $this->assertNull(Proof::sanitize('nope'));
    }

    public function testAnswerWithoutTokenIsDropped(): void
    {
        $this->assertNull(Proof::sanitize([]));
        $this->assertNull(Proof::sanitize(['metaValue' => ['not', 'a string']]));
    }

    public function testTagIsKeptOnlyOnAConnectedSiteAndPrintedOnThePublicSiteOnly(): void
    {
        $platform = new FakePlatform();
        $proof    = new Proof($platform, new Client(new FakeTransport(), 'sp_abcdefghijklmnopqrstuvwxyz012345', 'ua'));
        $platform->state = ['proof' => ['name' => 'pathly-verification', 'content' => 'mockTokenAbcDef0123456789']];

        $this->assertNull($proof->tag(), 'not connected: nothing to print');

        $platform->withKey();
        $this->assertSame('mockTokenAbcDef0123456789', $proof->tag()['content']);

        $platform->site_client = false;
        $this->assertFalse($proof->apply(), 'the administrator pages print nothing');
        $this->assertSame([], $platform->meta);

        $platform->site_client = true;
        $platform->state       = [];
        $this->assertFalse($proof->apply(), 'no tag kept yet');

        $platform->state = ['proof' => ['name' => 'pathly-verification', 'content' => 'mockTokenAbcDef0123456789']];
        $this->assertTrue($proof->apply());
        $this->assertSame(['pathly-verification' => 'mockTokenAbcDef0123456789'], $platform->meta);
    }
}
