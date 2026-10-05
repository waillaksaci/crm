<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Session payloads are encrypted at rest. The framework keeps the full URL of
 * every GET in the session, so a link that carries a token (an invitation link)
 * would otherwise leave that token in the session store in plain text.
 */
class SessionEncryptionTest extends TestCase
{
    use RefreshDatabase;

    private const MARKER = 'plain-text-marker-7f3a91c2';

    public function test_session_encryption_is_on(): void
    {
        $this->assertTrue(config('session.encrypt'));
    }

    public function test_a_value_in_the_session_is_not_in_the_handlers_raw_payload(): void
    {
        session()->put('marker', self::MARKER);
        session()->save();

        $raw = session()->getHandler()->read(session()->getId());

        $this->assertNotEmpty($raw);
        $this->assertStringNotContainsString(self::MARKER, $raw);
        // The control: it is in there once decrypted, so the check could fail.
        $this->assertStringContainsString(self::MARKER, Crypt::decrypt($raw));
    }

    public function test_a_value_in_the_sessions_table_is_not_readable(): void
    {
        config(['session.driver' => 'database']);

        session()->put('marker', self::MARKER);
        session()->save();

        $row = DB::table('sessions')->where('id', session()->getId())->first();
        $this->assertNotNull($row, 'nothing was written to the sessions table');

        // What a reader of the table sees: the column, and the column decoded.
        $this->assertStringNotContainsString(self::MARKER, $row->payload);
        $this->assertStringNotContainsString(self::MARKER, (string) base64_decode($row->payload, true));
        $this->assertStringContainsString(self::MARKER, Crypt::decrypt(base64_decode($row->payload, true)));
    }
}
