<?php

declare(strict_types=1);

namespace Clientik\Sdk\Tests\Unit\Token;

use Clientik\Sdk\Token\FileTokenStorage;
use Clientik\Sdk\Token\TokenSet;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class FileTokenStorageTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/clientik-sdk-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    public function testSavesReadsAndDeletes(): void
    {
        $storage = new FileTokenStorage($this->directory);
        $tokens = new TokenSet('access', 'refresh', new DateTimeImmutable('2026-12-01T11:00:00Z'));

        self::assertNull($storage->get('42'));
        $storage->save('42', $tokens);

        $restored = (new FileTokenStorage($this->directory))->get('42');
        self::assertSame('refresh', $restored?->refreshToken);
        self::assertSame('2026-12-01T11:00:00+00:00', $restored->expiresAt->format(DATE_ATOM));

        $storage->delete('42');
        self::assertNull($storage->get('42'));
        $storage->delete('42');
    }

    public function testFilesAreReadableOnlyByOwner(): void
    {
        $storage = new FileTokenStorage($this->directory);
        $storage->save('../../etc/passwd', new TokenSet('access', 'refresh', new DateTimeImmutable()));

        $files = glob($this->directory . '/*') ?: [];
        self::assertCount(1, $files, 'Ключ не выходит за пределы каталога');
        self::assertSame('0600', substr(sprintf('%o', fileperms($files[0])), -4));
    }

    public function testTokenSetSerialization(): void
    {
        $tokens = TokenSet::fromArray(['accessToken' => 'a', 'refreshToken' => 'r', 'expiresAt' => '2026-12-01T11:00:00+00:00']);

        self::assertSame(['accessToken' => 'a', 'refreshToken' => 'r', 'expiresAt' => '2026-12-01T11:00:00+00:00'], $tokens->toArray());
        self::assertTrue($tokens->expiresWithin(new DateTimeImmutable('2026-12-01T10:59:30Z'), 60));
        self::assertFalse($tokens->expiresWithin(new DateTimeImmutable('2026-12-01T10:58:00Z'), 60));
    }
}
